<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanReceipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('user whatsappUrl normalizes Indonesian phone numbers into wa.me links', function () {
    $localFormat = User::factory()->make(['phone' => '0812-3456-7890']);
    $intlFormat = User::factory()->make(['phone' => '+62 812 3456 7890']);
    $noPhone = User::factory()->make(['phone' => null]);

    expect($localFormat->whatsappUrl('Halo'))->toBe('https://wa.me/6281234567890?text=Halo');
    expect($intlFormat->whatsappUrl())->toBe('https://wa.me/6281234567890');
    expect($noPhone->whatsappUrl())->toBeNull();
});

test('librarian sees Hubungi button with WhatsApp link for overdue loans on loans index and dashboard', function () {
    $librarian = User::factory()->create(['role' => 'pustakawan', 'nis_nip' => 'LIB001']);
    $student = User::factory()->create([
        'role' => 'murid',
        'nis_nip' => '2024901',
        'name' => 'Siti Aminah',
        'phone' => '081298765432',
    ]);

    $category = Category::create([
        'code' => '000',
        'name' => 'Karya Umum',
        'type' => 'golongan',
    ]);

    $book = Book::create([
        'isbn' => '9786020000001',
        'title' => 'Dasar Pemrograman',
        'author' => 'Penulis Uji',
        'publisher' => 'Penerbit Uji',
        'publication_year' => 2024,
        'category_id' => $category->id,
        'total_stock' => 5,
        'available_stock' => 4,
    ]);

    $receipt = LoanReceipt::create([
        'receipt_number' => 'STR-2026-0001',
        'user_id' => $student->id,
        'loan_type' => 'reguler',
        'status' => LoanReceipt::STATUS_APPROVED,
        'loan_date' => now()->subDays(10)->toDateString(),
        'due_date' => now()->subDays(3)->toDateString(),
    ]);

    Loan::create([
        'receipt_id' => $receipt->id,
        'user_id' => $student->id,
        'book_id' => $book->id,
        'quantity' => 1,
        'loan_date' => now()->subDays(10)->toDateString(),
        'due_date' => now()->subDays(3)->toDateString(),
        'status' => 'terlambat',
    ]);

    $loansResponse = $this->actingAs($librarian)->get(route('loans.index'));
    $loansResponse->assertOk();
    $loansResponse->assertSee('https://wa.me/6281298765432', false);
    $loansResponse->assertSee('Hubungi');

    $dashboardResponse = $this->actingAs($librarian)->get(route('librarian.dashboard'));
    $dashboardResponse->assertOk();
    $dashboardResponse->assertSee('https://wa.me/6281298765432', false);
    $dashboardResponse->assertSee('Hubungi');
});

test('Hubungi button is not shown for active non-overdue loans', function () {
    $librarian = User::factory()->create(['role' => 'pustakawan', 'nis_nip' => 'LIB002']);
    $student = User::factory()->create([
        'role' => 'murid',
        'nis_nip' => '2024902',
        'phone' => '081311112222',
    ]);

    $category = Category::create([
        'code' => '100',
        'name' => 'Filsafat',
        'type' => 'golongan',
    ]);

    $book = Book::create([
        'isbn' => '9786020000002',
        'title' => 'Logika Dasar',
        'author' => 'Penulis Uji',
        'publisher' => 'Penerbit Uji',
        'publication_year' => 2024,
        'category_id' => $category->id,
        'total_stock' => 5,
        'available_stock' => 4,
    ]);

    $receipt = LoanReceipt::create([
        'receipt_number' => 'STR-2026-0002',
        'user_id' => $student->id,
        'loan_type' => 'reguler',
        'status' => LoanReceipt::STATUS_APPROVED,
        'loan_date' => now()->toDateString(),
        'due_date' => now()->addDays(5)->toDateString(),
    ]);

    Loan::create([
        'receipt_id' => $receipt->id,
        'user_id' => $student->id,
        'book_id' => $book->id,
        'quantity' => 1,
        'loan_date' => now()->toDateString(),
        'due_date' => now()->addDays(5)->toDateString(),
        'status' => 'dipinjam',
    ]);

    $loansResponse = $this->actingAs($librarian)->get(route('loans.index'));
    $loansResponse->assertOk();
    $loansResponse->assertDontSee('https://wa.me/6281311112222', false);
});
