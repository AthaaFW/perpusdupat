<?php

namespace App\Http\Controllers;

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanReceipt;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class KioskController extends Controller
{
    public const MAX_BORROW_BOOKS = 2;

    /**
     * Show self-service kiosk check-in screen for Student Client PC station.
     */
    public function index(): View
    {
        $today = Carbon::today()->toDateString();

        $todayVisits = Visit::with('user:id,name,nis_nip')
            ->whereDate('visit_date', $today)
            ->latest('id')
            ->take(15)
            ->get();

        $visitCountToday = Visit::whereDate('visit_date', $today)->count();

        $categories = Category::orderBy('code')->orderBy('name')->get(['id', 'name', 'code', 'type', 'is_bulk_loanable']);
        $initialBooks = Book::with('category:id,name,code,type,is_bulk_loanable')
            ->latest('id')
            ->paginate(12);

        return view('kiosk.index', compact('todayVisits', 'visitCountToday', 'categories', 'initialBooks'));
    }

    /**
     * Public JSON catalog search endpoint for the Kiosk station.
     */
    public function books(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $categoryId = $request->query('category_id');
        $availability = $request->query('availability');

        $query = Book::with('category:id,name,code,type,is_bulk_loanable')
            ->search($search);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        if ($availability === 'available') {
            $query->available();
        } elseif ($availability === 'out_of_stock') {
            $query->where('available_stock', '<=', 0);
        }

        $books = $query->latest('id')->paginate(12);

        return response()->json([
            'books' => $books->items(),
            'pagination' => [
                'current_page' => $books->currentPage(),
                'last_page' => $books->lastPage(),
                'total' => $books->total(),
                'has_more' => $books->hasMorePages(),
            ],
        ]);
    }

    /**
     * Fast AJAX check-in endpoint for kiosk (email/NIS + password).
     */
    public function checkIn(Request $request): JsonResponse
    {
        $allowedPurposes = [
            'Presensi',
            'Pinjam Buku',
            'Membaca Buku / Referensi',
            'Meminjam / Mengembalikan Buku',
            'Mengerjakan Tugas',
            'Diskusi Belajar Kelompok',
            'Lainnya',
        ];

        $validated = $request->validate([
            'email' => ['required_without:login', 'nullable', 'string'],
            'login' => ['required_without:email', 'nullable', 'string'],
            'password' => ['required', 'string'],
            'purpose' => ['required', Rule::in($allowedPurposes)],
            'other_purpose' => ['required_if:purpose,Lainnya', 'nullable', 'string', 'max:80'],
        ], [
            'other_purpose.required_if' => 'Keperluan lainnya wajib diisi jika memilih Lainnya.',
        ]);

        $identifier = trim($validated['login'] ?? $validated['email'] ?? '');

        if ($identifier === '') {
            return response()->json([
                'success' => false,
                'message' => 'Email atau NISN wajib diisi.',
            ], 422);
        }

        $fieldType = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'nis_nip';
        $userIdentifier = $fieldType === 'email' ? Str::lower($identifier) : $identifier;

        // Batasi percobaan brute force per identifier + IP kiosk
        $throttleKey = 'kiosk-checkin|'.$userIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        // validate() hanya mengecek kredensial, tidak membuat sesi login di PC kiosk
        if (! Auth::validate([$fieldType => $userIdentifier, 'password' => $validated['password']])) {
            RateLimiter::hit($throttleKey, 60);

            $errorMessage = $fieldType === 'email' ? 'Email atau kata sandi salah.' : 'NISN atau kata sandi salah.';

            return response()->json([
                'success' => false,
                'message' => $errorMessage,
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        $user = User::where($fieldType, $userIdentifier)->firstOrFail();

        if ($remaining = Visit::cooldownRemainingText($user->id)) {
            return response()->json([
                'success' => false,
                'message' => "Anda baru saja melakukan presensi. Silakan coba lagi dalam {$remaining}.",
            ], 429);
        }

        $today = Carbon::today()->toDateString();

        $purposeToSave = $validated['purpose'] === 'Lainnya'
            ? 'Lainnya: '.trim((string) ($validated['other_purpose'] ?? ''))
            : $validated['purpose'];

        $visit = Visit::create([
            'user_id' => $user->id,
            'visit_date' => $today,
            'purpose' => $purposeToSave,
            'notes' => 'Presensi Mandiri Kiosk LAN',
        ]);

        $todayVisitsCount = Visit::whereDate('visit_date', $today)->count();

        return response()->json([
            'success' => true,
            'message' => "Selamat datang, {$user->name}! Presensi berhasil dicatat.",
            'redirect' => null,
            'data' => [
                'id' => $visit->id,
                'name' => $user->name,
                'nis' => $user->nis_nip,
                'purpose' => $visit->purpose,
                'time' => $visit->created_at->format('H:i'),
                'total_today' => $todayVisitsCount,
            ],
        ]);
    }

    /**
     * Public self-service loan request endpoint from Kiosk without creating a persistent session.
     */
    public function borrow(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'book_ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_BORROW_BOOKS],
            'book_ids.*' => ['integer', 'distinct', 'exists:books,id'],
            'loan_type' => ['nullable', Rule::in(['reguler', 'kelas'])],
            'class_name' => ['nullable', 'string', 'max:50'],
            'quantities' => ['nullable', 'array'],
            'quantities.*' => ['integer', 'min:1', 'max:100'],
        ], [
            'login.required' => 'Email atau NISN wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
            'book_ids.required' => 'Pilih minimal 1 buku untuk dipinjam.',
            'book_ids.min' => 'Pilih minimal 1 buku untuk dipinjam.',
            'book_ids.max' => 'Maksimal '.self::MAX_BORROW_BOOKS.' judul buku dalam sekali pengajuan.',
        ]);

        $identifier = trim($validated['login']);
        $fieldType = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'nis_nip';
        $userIdentifier = $fieldType === 'email' ? Str::lower($identifier) : $identifier;

        $throttleKey = 'kiosk-borrow|'.$userIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        if (! Auth::validate([$fieldType => $userIdentifier, 'password' => $validated['password']])) {
            RateLimiter::hit($throttleKey, 60);

            return response()->json([
                'success' => false,
                'message' => $fieldType === 'email' ? 'Email atau kata sandi salah.' : 'NISN atau kata sandi salah.',
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        $borrower = User::where($fieldType, $userIdentifier)->firstOrFail();

        if (! $borrower->isMurid()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya akun siswa yang dapat mengajukan peminjaman melalui Kiosk.',
            ], 422);
        }

        if ($borrower->isLulus()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda berstatus Lulus (Alumni) sehingga tidak dapat meminjam buku.',
            ], 422);
        }

        if ($borrower->hasUnfinishedLoans()) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum dapat mengajukan peminjaman baru karena masih memiliki peminjaman sebelumnya yang belum selesai.',
            ], 422);
        }

        $hasOverdue = Loan::where('user_id', $borrower->id)
            ->where('status', 'dipinjam')
            ->whereDate('due_date', '<', Carbon::today())
            ->exists();

        if ($hasOverdue) {
            return response()->json([
                'success' => false,
                'message' => 'Peminjaman tidak dapat diproses karena Anda masih memiliki buku yang melewati batas jatuh tempo.',
            ], 422);
        }

        $bookIds = array_values(array_unique(array_map('intval', $validated['book_ids'])));

        $duplicate = Loan::where('user_id', $borrower->id)
            ->whereIn('book_id', $bookIds)
            ->whereIn('status', ['dipinjam', 'menunggu_persetujuan'])
            ->with('book:id,title')
            ->first();

        if ($duplicate) {
            return response()->json([
                'success' => false,
                'message' => "Anda masih memiliki pinjaman/permintaan aktif untuk buku '{$duplicate->book->title}'.",
            ], 422);
        }

        $loanDate = Carbon::today();
        $dueDate = $loanDate->copy()->addDays(7);
        $loanType = $validated['loan_type'] ?? 'reguler';
        $className = $loanType === 'kelas' ? trim((string) ($validated['class_name'] ?? $borrower->kelas ?? '')) : null;
        $quantitiesInput = (array) ($validated['quantities'] ?? []);

        try {
            $receipt = DB::transaction(function () use ($bookIds, $borrower, $loanDate, $dueDate, $loanType, $className, $quantitiesInput) {
                $books = Book::with('category')->whereIn('id', $bookIds)->lockForUpdate()->get();

                if ($books->count() !== count($bookIds)) {
                    throw new \DomainException('Beberapa buku yang dipilih sudah tidak tersedia.');
                }

                foreach ($books as $book) {
                    $qty = $loanType === 'kelas' ? max(1, (int) ($quantitiesInput[$book->id] ?? 1)) : 1;

                    if ($loanType === 'kelas' && ! $book->isBulkLoanable()) {
                        throw new \DomainException("Hanya buku kategori Pelajaran yang dapat dipinjam banyak untuk satu kelas. Buku '{$book->title}' bukan kategori Pelajaran.");
                    }

                    if ($book->available_stock < $qty) {
                        throw new \DomainException("Maaf, stok tersedia buku '{$book->title}' hanya {$book->available_stock} eksemplar.");
                    }
                }

                $receipt = LoanReceipt::create([
                    'user_id' => $borrower->id,
                    'processed_by' => null,
                    'loan_date' => $loanDate->toDateString(),
                    'due_date' => $dueDate->toDateString(),
                    'status' => LoanReceipt::STATUS_PENDING,
                    'loan_type' => $loanType,
                    'class_name' => $className,
                ]);

                $receipt->update(['receipt_number' => LoanReceipt::numberFor($receipt)]);

                foreach ($books as $book) {
                    $qty = $loanType === 'kelas' ? max(1, (int) ($quantitiesInput[$book->id] ?? 1)) : 1;

                    Loan::create([
                        'receipt_id' => $receipt->id,
                        'user_id' => $borrower->id,
                        'book_id' => $book->id,
                        'quantity' => $qty,
                        'loan_date' => $loanDate->toDateString(),
                        'due_date' => $dueDate->toDateString(),
                        'status' => 'menunggu_persetujuan',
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

        return response()->json([
            'success' => true,
            'message' => "Pengajuan pinjaman {$borrower->name} berhasil dicatat (Struk {$receipt->receipt_number}). Silakan konfirmasi ke petugas perpustakaan.",
            'data' => [
                'receipt_number' => $receipt->receipt_number,
                'borrower_name' => $borrower->name,
                'due_date' => $dueDate->format('d/m/Y'),
            ],
        ], 201);
    }

    /**
     * Self-registration endpoint for new students directly from the Kiosk station.
     */
    public function registerStudent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nis_nip' => ['required', 'string', 'max:30', 'unique:users,nis_nip'],
            'kelas' => ['required', 'string', 'max:30'],
            'angkatan' => ['required', 'string', 'max:10'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'nis_nip.required' => 'NISN wajib diisi.',
            'nis_nip.unique' => 'NISN ini sudah terdaftar di sistem.',
            'kelas.required' => 'Kelas wajib diisi.',
            'angkatan.required' => 'Tahun angkatan wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $student = User::create([
            'name' => trim($validated['name']),
            'nis_nip' => trim($validated['nis_nip']),
            'kelas' => trim($validated['kelas']),
            'angkatan' => trim($validated['angkatan']),
            'email' => ! empty($validated['email']) ? Str::lower(trim($validated['email'])) : null,
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'password' => Hash::make($validated['password']),
            'role' => 'murid',
        ]);

        return response()->json([
            'success' => true,
            'message' => "Akun siswa {$student->name} berhasil didaftarkan! Silakan langsung lakukan presensi.",
            'data' => [
                'nis' => $student->nis_nip,
                'name' => $student->name,
            ],
        ], 201);
    }
}
