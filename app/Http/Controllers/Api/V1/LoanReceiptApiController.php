<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\CartController;
use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Loan;
use App\Models\LoanReceipt;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class LoanReceiptApiController extends Controller
{
    /**
     * List the authenticated student's loan receipts.
     */
    public function index(Request $request): JsonResponse
    {
        LoanReceipt::cancelExpiredPendingReceipts();

        $query = LoanReceipt::with(['loans.book:id,title,isbn,author,cover_image,rack_location'])
            ->where('user_id', $request->user()->id)
            ->latest('id');

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);
        $receipts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => collect($receipts->items())->map(fn (LoanReceipt $r) => self::formatReceipt($r))->values(),
            'meta' => [
                'current_page' => $receipts->currentPage(),
                'last_page' => $receipts->lastPage(),
                'per_page' => $receipts->perPage(),
                'total' => $receipts->total(),
            ],
        ]);
    }

    /**
     * Submit a borrow cart as a single LoanReceipt with one or more Loan rows.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->isLulus()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun berstatus Lulus (Alumni) hanya dapat melihat katalog dan tidak dapat meminjam buku.',
            ], 403);
        }

        if ($user->hasUnfinishedLoans()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum dapat mengajukan peminjaman baru karena masih memiliki peminjaman yang belum selesai.',
            ], 422);
        }

        $validated = $request->validate([
            'book_ids' => ['required', 'array', 'min:1', 'max:'.CartController::MAX_ITEMS],
            'book_ids.*' => ['required', 'integer', 'distinct', 'exists:books,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'book_ids.required' => 'Pilih minimal 1 buku untuk dipinjam.',
            'book_ids.min' => 'Pilih minimal 1 buku untuk dipinjam.',
            'book_ids.max' => 'Maksimal '.CartController::MAX_ITEMS.' judul buku dalam sekali pengajuan.',
            'book_ids.*.distinct' => 'Setiap judul buku hanya dapat diajukan satu kali.',
            'book_ids.*.exists' => 'Salah satu buku yang dipilih tidak ditemukan.',
        ]);

        $bookIds = array_values(array_map('intval', $validated['book_ids']));
        $notes = $validated['notes'] ?? null;

        try {
            $receipt = DB::transaction(function () use ($user, $bookIds, $notes) {
                $books = Book::whereIn('id', $bookIds)->lockForUpdate()->get()->keyBy('id');

                foreach ($bookIds as $bookId) {
                    $book = $books->get($bookId);
                    if (! $book || $book->available_stock <= 0) {
                        $title = $book?->title ?? "#{$bookId}";
                        throw new \DomainException("Maaf, stok buku '{$title}' sedang kosong.");
                    }
                }

                $today = Carbon::today();
                $due = $today->copy()->addDays(7);

                $receipt = LoanReceipt::create([
                    'receipt_number' => 'TEMP-'.uniqid(),
                    'user_id' => $user->id,
                    'loan_date' => $today->toDateString(),
                    'due_date' => $due->toDateString(),
                    'status' => LoanReceipt::STATUS_PENDING,
                ]);

                $receipt->update([
                    'receipt_number' => LoanReceipt::numberFor($receipt),
                ]);

                foreach ($bookIds as $bookId) {
                    Loan::create([
                        'user_id' => $user->id,
                        'book_id' => $bookId,
                        'quantity' => 1,
                        'loan_date' => $today->toDateString(),
                        'due_date' => $due->toDateString(),
                        'status' => 'menunggu_persetujuan',
                        'librarian_notes' => $notes,
                        'loan_receipt_id' => $receipt->id,
                    ]);
                }

                return $receipt;
            });
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $receipt->load(['loans.book:id,title,isbn,author,cover_image,rack_location']);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan peminjaman berhasil dikirim. Silakan tunjukkan nomor struk ke pustakawan.',
            'data' => self::formatReceipt($receipt),
        ], 201);
    }

    /**
     * Show a single loan receipt (scoped to owner or librarian via Policy).
     */
    public function show(LoanReceipt $receipt): JsonResponse
    {
        LoanReceipt::cancelExpiredPendingReceipts();

        Gate::authorize('view', $receipt);

        $receipt->load([
            'user:id,name,nis_nip,phone,kelas',
            'processor:id,name',
            'loans.book:id,title,isbn,author,cover_image,rack_location',
        ]);

        return response()->json([
            'success' => true,
            'data' => self::formatReceipt($receipt),
        ]);
    }

    /**
     * Cancel a pending receipt owned by the authenticated student.
     */
    public function cancel(LoanReceipt $receipt): JsonResponse
    {
        Gate::authorize('cancel', $receipt);

        try {
            DB::transaction(function () use ($receipt) {
                $locked = LoanReceipt::whereKey($receipt->id)->lockForUpdate()->firstOrFail();

                if (! $locked->isPending()) {
                    throw new \DomainException('Pengajuan ini sudah diproses dan tidak dapat dibatalkan.');
                }

                $notes = auth()->user()->isPustakawan()
                    ? 'Dibatalkan oleh pustakawan.'
                    : 'Dibatalkan oleh siswa peminjam.';

                $locked->loans()->update([
                    'status' => 'ditolak',
                    'librarian_notes' => $notes,
                ]);

                $locked->update([
                    'status' => LoanReceipt::STATUS_REJECTED,
                    'processed_by' => auth()->id(),
                ]);
            });
        } catch (\DomainException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        $receipt->refresh()->load(['loans.book:id,title,isbn,author,cover_image,rack_location']);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan peminjaman berhasil dibatalkan.',
            'data' => self::formatReceipt($receipt),
        ]);
    }

    /**
     * Request a one-time extension for an active approved receipt.
     */
    public function requestExtension(LoanReceipt $receipt): JsonResponse
    {
        if ($receipt->user_id !== auth()->id()) {
            abort(403, 'Anda tidak memiliki izin untuk memperpanjang struk ini.');
        }

        if (! $receipt->canBeExtended()) {
            return response()->json([
                'success' => false,
                'message' => 'Peminjaman ini tidak memenuhi syarat untuk diperpanjang.',
            ], 422);
        }

        $receipt->update([
            'extension_status' => LoanReceipt::EXTENSION_PENDING,
            'extension_requested_at' => now(),
        ]);

        $receipt->refresh()->load(['loans.book:id,title,isbn,author,cover_image,rack_location']);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan perpanjangan peminjaman berhasil dikirim. Menunggu persetujuan pustakawan.',
            'data' => self::formatReceipt($receipt),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function formatReceipt(LoanReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'receipt_number' => $receipt->receipt_number,
            'status' => $receipt->status,
            'loan_type' => $receipt->loan_type,
            'loan_date' => $receipt->loan_date?->toDateString(),
            'due_date' => $receipt->due_date?->toDateString(),
            'created_at' => $receipt->created_at?->toIso8601String(),
            'extension_status' => $receipt->extension_status,
            'extension_count' => $receipt->extension_count,
            'extension_requested_at' => $receipt->extension_requested_at?->toIso8601String(),
            'extension_notes' => $receipt->extension_notes,
            'can_be_extended' => $receipt->canBeExtended(),
            'can_be_cancelled' => $receipt->isPending(),
            'loans_count' => $receipt->loans->count(),
            'loans' => $receipt->loans->map(fn (Loan $loan) => [
                'id' => $loan->id,
                'book_id' => $loan->book_id,
                'quantity' => max(1, (int) $loan->quantity),
                'status' => $loan->status,
                'loan_date' => $loan->loan_date?->toDateString(),
                'due_date' => $loan->due_date?->toDateString(),
                'return_date' => $loan->return_date?->toDateString(),
                'librarian_notes' => $loan->librarian_notes,
                'book' => $loan->book ? [
                    'id' => $loan->book->id,
                    'isbn' => $loan->book->isbn,
                    'title' => $loan->book->title,
                    'author' => $loan->book->author,
                    'rack_location' => $loan->book->rack_location,
                    'cover_url' => $loan->book->cover_url,
                ] : null,
            ])->values(),
        ];
    }
}
