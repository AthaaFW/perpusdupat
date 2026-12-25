<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanReceipt;
use App\Models\Visit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardApiController extends Controller
{
    /**
     * Return student dashboard summary counts and recent activity.
     */
    public function index(Request $request): JsonResponse
    {
        LoanReceipt::cancelExpiredPendingReceipts();

        $user = $request->user();

        $stats = [
            'pending_loans' => Loan::where('user_id', $user->id)
                ->where('status', 'menunggu_persetujuan')
                ->count(),
            'active_loans' => Loan::where('user_id', $user->id)
                ->whereIn('status', ['dipinjam', 'terlambat', 'menunggu_persetujuan'])
                ->count(),
            'completed_loans' => Loan::where('user_id', $user->id)
                ->where('status', 'kembali')
                ->count(),
            'total_visits' => Visit::where('user_id', $user->id)->count(),
            'has_unfinished_loans' => $user->hasUnfinishedLoans(),
        ];

        $recentReceipts = LoanReceipt::with(['loans.book:id,title,isbn,author,cover_image,rack_location'])
            ->where('user_id', $user->id)
            ->latest('id')
            ->take(5)
            ->get()
            ->map(fn (LoanReceipt $receipt) => LoanReceiptApiController::formatReceipt($receipt));

        $bestReadingBooks = Book::with('category:id,name,code,type')
            ->orderByDesc('available_stock')
            ->latest('id')
            ->take(6)
            ->get();

        $categories = Category::withCount('books')
            ->orderByDesc('books_count')
            ->take(8)
            ->get(['id', 'code', 'name', 'type']);

        return response()->json([
            'success' => true,
            'stats' => $stats,
            'recent_receipts' => $recentReceipts,
            'best_reading_books' => $bestReadingBooks,
            'categories' => $categories,
        ]);
    }
}
