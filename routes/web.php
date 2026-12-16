<?php

use App\Http\Controllers\AnnualReportController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\KioskController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\LoanReceiptController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\VisitController;
use Illuminate\Support\Facades\Route;

// Root redirect
Route::get('/', function () {
    if (auth()->check()) {
        return auth()->user()->isPustakawan()
            ? redirect()->route('librarian.dashboard')
            : redirect()->route('student.dashboard');
    }

    return redirect()->route('login');
});

// Public Kiosk Routes (Student Self-Service Station)
Route::get('/kiosk', [KioskController::class, 'index'])->name('kiosk.index');
Route::get('/kiosk/books', [KioskController::class, 'books'])->name('kiosk.books');
Route::post('/kiosk/check-in', [KioskController::class, 'checkIn'])->name('kiosk.check-in');
Route::post('/kiosk/loans', [KioskController::class, 'borrow'])->name('kiosk.loans');
Route::post('/kiosk/register', [KioskController::class, 'registerStudent'])->name('kiosk.register');

// Guest Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store']);
});

// Authenticated Routes
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    // Role-specific Dashboards
    Route::middleware('role:pustakawan')->group(function () {
        Route::get('/librarian/dashboard', [DashboardController::class, 'librarian'])->name('librarian.dashboard');

        // Librarian Books Management
        Route::get('/books/create', [BookController::class, 'create'])->name('books.create');
        Route::post('/books', [BookController::class, 'store'])->name('books.store');
        Route::get('/books/{book}/edit', [BookController::class, 'edit'])->name('books.edit');
        Route::put('/books/{book}', [BookController::class, 'update'])->name('books.update');
        Route::delete('/books/{book}', [BookController::class, 'destroy'])->name('books.destroy');
        Route::post('/books/import', [BookController::class, 'import'])->name('books.import');
        Route::get('/books/template', [BookController::class, 'downloadTemplate'])->name('books.template');

        // Librarian Exports & Admin Actions
        Route::get('/visits/export', [VisitController::class, 'export'])->name('visits.export');
        Route::delete('/visits/{visit}', [VisitController::class, 'destroy'])->name('visits.destroy');
        Route::post('/loans/{loan}/approve', [LoanController::class, 'approve'])->name('loans.approve');
        Route::post('/loans/{loan}/reject', [LoanController::class, 'reject'])->name('loans.reject');
        Route::post('/loans/{loan}/return', [LoanController::class, 'returnBook'])->name('loans.return');
        Route::get('/loans/export', [LoanController::class, 'export'])->name('loans.export');
        Route::get('/reports/annual', [AnnualReportController::class, 'export'])->name('reports.annual');

        // Manajemen Siswa (Aktif, Lulus/Alumni, Keluar/Dihapus)
        Route::get('/students', [StudentController::class, 'index'])->name('students.index');
        Route::post('/students/{student}/graduate', [StudentController::class, 'markGraduated'])->name('students.graduate');
        Route::post('/students/{student}/reactivate', [StudentController::class, 'reactivate'])->name('students.reactivate');
        Route::post('/students/bulk-graduate', [StudentController::class, 'bulkGraduate'])->name('students.bulk-graduate');
        Route::delete('/students/{student}', [StudentController::class, 'destroy'])->name('students.destroy');
        Route::post('/students/bulk-delete', [StudentController::class, 'bulkDestroy'])->name('students.bulk-delete');
        Route::post('/students/{id}/restore', [StudentController::class, 'restore'])->name('students.restore');

        // Visits
        Route::post('/visits', [VisitController::class, 'store'])->name('visits.store');

    });

    Route::middleware('role:murid')->group(function () {
        Route::get('/student/dashboard', [DashboardController::class, 'student'])->name('student.dashboard');
    });

    // Shared Authenticated Routes (Guarded internally by Policies)
    Route::get('/books', [BookController::class, 'index'])->name('books.index');

    Route::get('/visits', [VisitController::class, 'index'])->name('visits.index');

    Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
    Route::post('/loans', [LoanController::class, 'store'])->name('loans.store');
    Route::prefix('cart')->name('cart.')->group(function () {
        Route::get('/', [CartController::class, 'index'])->name('index');
        Route::post('/books/{book}', [CartController::class, 'add'])->name('add');
        Route::delete('/books/{book}', [CartController::class, 'remove'])->name('remove');
        Route::delete('/', [CartController::class, 'clear'])->name('clear');
    });

    Route::get('/loan-receipts/{receipt}', [LoanReceiptController::class, 'show'])->name('loan-receipts.show');
    Route::post('/loan-receipts/{receipt}/approve', [LoanReceiptController::class, 'approve'])->name('loan-receipts.approve');
    Route::post('/loan-receipts/{receipt}/reject', [LoanReceiptController::class, 'reject'])->name('loan-receipts.reject');
    Route::post('/loan-receipts/{receipt}/cancel', [LoanReceiptController::class, 'cancel'])->name('loan-receipts.cancel');
    Route::post('/loan-receipts/{receipt}/return', [LoanReceiptController::class, 'returnAll'])->name('loan-receipts.return');
    Route::post('/loan-receipts/{receipt}/extend', [LoanReceiptController::class, 'requestExtension'])->name('loan-receipts.extend');
    Route::post('/loan-receipts/{receipt}/approve-extension', [LoanReceiptController::class, 'approveExtension'])->name('loan-receipts.approve-extension');
    Route::post('/loan-receipts/{receipt}/reject-extension', [LoanReceiptController::class, 'rejectExtension'])->name('loan-receipts.reject-extension');
});
