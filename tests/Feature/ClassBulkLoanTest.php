<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanReceipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('ketua kelas can borrow bulk textbook copies for class and librarian approves and returns stock accurately', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $ketuaKelas = User::factory()->create([
        'nis_nip' => '2025001',
        'role' => 'murid',
        'kelas' => 'XI IPA 2',
        'angkatan' => '2025',
    ]);

    $textbookCat = Category::create([
        'code' => 'BP-TEST',
        'name' => 'Buku Pelajaran / Bahan Ajar',
        'is_bulk_loanable' => true,
    ]);

    $book = Book::create([
        'category_id' => $textbookCat->id,
        'isbn' => '9781000000001',
        'title' => 'Matematika Wajib Kelas XI',
        'total_stock' => 40,
        'available_stock' => 40,
    ]);

    // 1. Ketua kelas requests 30 copies for XI IPA 2
    $res = $this->actingAs($ketuaKelas)->postJson(route('loans.store'), [
        'book_ids' => [$book->id],
        'loan_type' => 'kelas',
        'class_name' => 'XI IPA 2',
        'quantities' => [$book->id => 30],
    ]);

    $res->assertStatus(200)->assertJson(['success' => true]);

    $receipt = LoanReceipt::latest('id')->first();
    expect($receipt->loan_type)->toBe('kelas');
    expect($receipt->class_name)->toBe('XI IPA 2');
    expect($receipt->status)->toBe(LoanReceipt::STATUS_PENDING);

    $loan = $receipt->loans()->first();
    expect($loan->quantity)->toBe(30);
    // Stock not deducted until librarian approves
    expect($book->fresh()->available_stock)->toBe(40);

    // 2. Librarian approves -> stock decreases by 30
    $this->actingAs($librarian)
        ->post(route('loan-receipts.approve', $receipt))
        ->assertRedirect();

    expect($receipt->fresh()->status)->toBe(LoanReceipt::STATUS_APPROVED);
    expect($book->fresh()->available_stock)->toBe(10);

    // 3. Librarian processes return -> stock restored by 30
    $this->actingAs($librarian)
        ->post(route('loan-receipts.return', $receipt), [
            'return_date' => now()->toDateString(),
        ])
        ->assertRedirect();

    expect($receipt->fresh()->status)->toBe(LoanReceipt::STATUS_RETURNED);
    expect($book->fresh()->available_stock)->toBe(40);
});

test('non-textbook categories cannot be borrowed in bulk for class', function () {
    $student = User::factory()->create(['nis_nip' => '2025002', 'role' => 'murid', 'kelas' => 'X-1']);
    $novelCat = Category::create([
        'code' => '800',
        'name' => 'Sastra',
        'is_bulk_loanable' => false,
    ]);

    $novel = Book::create([
        'category_id' => $novelCat->id,
        'isbn' => '9781000000002',
        'title' => 'Laskar Pelangi',
        'total_stock' => 10,
        'available_stock' => 10,
    ]);

    $res = $this->actingAs($student)->postJson(route('loans.store'), [
        'book_ids' => [$novel->id],
        'loan_type' => 'kelas',
        'class_name' => 'X-1',
        'quantities' => [$novel->id => 5],
    ]);

    $res->assertStatus(422)->assertJson(['success' => false]);
    expect(Loan::count())->toBe(0);
});
