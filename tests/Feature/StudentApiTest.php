<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanReceipt;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

test('student can register and receives a sanctum token', function () {
    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2026999',
        'kelas_tingkat' => 'X',
        'kelas_huruf' => 'A',
        'angkatan' => '2026',
        'email' => 'siswabaru@example.com',
        'phone' => '081234567890',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(201)
        ->assertJsonStructure(['success', 'message', 'token', 'user' => ['id', 'nis_nip', 'name', 'email', 'role', 'kelas']])
        ->assertJson([
            'success' => true,
            'user' => [
                'nis_nip' => '2026999',
                'role' => 'murid',
                'kelas' => 'X-A',
            ],
        ]);

    $this->assertDatabaseHas('users', [
        'nis_nip' => '2026999',
        'email' => 'siswabaru@example.com',
        'role' => 'murid',
    ]);
});

test('student can login with nisn or email, fetch profile, and logout', function () {
    $student = User::factory()->create([
        'nis_nip' => '2024555',
        'email' => 'ahmad555@example.com',
        'password' => Hash::make('secret123'),
        'role' => 'murid',
    ]);

    $loginByNis = $this->postJson('/api/v1/auth/login', [
        'login' => '2024555',
        'password' => 'secret123',
    ])->assertOk()
        ->assertJson(['success' => true, 'user' => ['id' => $student->id]]);

    $token = $loginByNis->json('token');

    $this->withToken($token)->getJson('/api/v1/auth/me')
        ->assertOk()
        ->assertJson(['success' => true, 'user' => ['nis_nip' => '2024555']]);

    $this->withToken($token)->postJson('/api/v1/auth/logout')
        ->assertOk()
        ->assertJson(['success' => true]);

    $this->assertDatabaseCount('personal_access_tokens', 0);
});

test('librarian cannot login to student api endpoint', function () {
    User::factory()->create([
        'nis_nip' => 'LIB999',
        'password' => Hash::make('secret123'),
        'role' => 'pustakawan',
    ]);

    $this->postJson('/api/v1/auth/login', [
        'login' => 'LIB999',
        'password' => 'secret123',
    ])->assertStatus(403)
        ->assertJson(['success' => false]);
});

test('student can browse, filter, and view book details', function () {
    $student = User::factory()->create(['nis_nip' => '2024101', 'role' => 'murid']);
    Sanctum::actingAs($student);

    $catA = Category::create(['code' => '800', 'name' => 'Sastra']);
    $catB = Category::create(['code' => '500', 'name' => 'Sains']);

    $book1 = Book::create([
        'category_id' => $catA->id,
        'isbn' => '9781111111111',
        'title' => 'Laskar Pelangi',
        'author' => 'Andrea Hirata',
        'sinopsis' => 'Kisah inspiratif dari Belitung.',
        'total_stock' => 3,
        'available_stock' => 2,
    ]);

    Book::create([
        'category_id' => $catB->id,
        'isbn' => '9782222222222',
        'title' => 'Fisika Dasar',
        'author' => 'Tim Penulis',
        'total_stock' => 2,
        'available_stock' => 0,
    ]);

    $this->getJson('/api/v1/books?search=Laskar')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Laskar Pelangi');

    $this->getJson('/api/v1/books?available=1')
        ->assertOk()
        ->assertJsonCount(1, 'data');

    $this->getJson('/api/v1/books?category_id='.$catB->id)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.title', 'Fisika Dasar');

    $this->getJson('/api/v1/books/'.$book1->id)
        ->assertOk()
        ->assertJsonPath('data.sinopsis', 'Kisah inspiratif dari Belitung.');
});

test('student can checkout cart into a loan receipt, view it, and cancel it', function () {
    $student = User::factory()->create(['nis_nip' => '2024201', 'role' => 'murid']);
    $otherStudent = User::factory()->create(['nis_nip' => '2024202', 'role' => 'murid']);
    $category = Category::create(['code' => '800', 'name' => 'Sastra']);

    $book1 = Book::create([
        'category_id' => $category->id,
        'isbn' => '9783333333331',
        'title' => 'Buku Satu',
        'total_stock' => 2,
        'available_stock' => 2,
    ]);
    $book2 = Book::create([
        'category_id' => $category->id,
        'isbn' => '9783333333332',
        'title' => 'Buku Dua',
        'total_stock' => 2,
        'available_stock' => 2,
    ]);

    Sanctum::actingAs($student);

    $checkout = $this->postJson('/api/v1/loan-receipts', [
        'book_ids' => [$book1->id, $book2->id],
    ])->assertStatus(201)
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.status', LoanReceipt::STATUS_PENDING)
        ->assertJsonCount(2, 'data.loans');

    $receiptId = $checkout->json('data.id');

    // Second checkout blocked while pending receipt exists
    $this->postJson('/api/v1/loan-receipts', [
        'book_ids' => [$book1->id],
    ])->assertStatus(422);

    // Owner can view receipt
    $this->getJson('/api/v1/loan-receipts/'.$receiptId)
        ->assertOk()
        ->assertJsonPath('data.id', $receiptId);

    // Other student cannot view receipt
    Sanctum::actingAs($otherStudent);
    $this->getJson('/api/v1/loan-receipts/'.$receiptId)
        ->assertStatus(403);

    // Owner cancels pending receipt
    Sanctum::actingAs($student);
    $this->postJson('/api/v1/loan-receipts/'.$receiptId.'/cancel')
        ->assertOk()
        ->assertJsonPath('data.status', LoanReceipt::STATUS_REJECTED);
});

test('graduated student cannot checkout books', function () {
    $alumni = User::factory()->create(['nis_nip' => '2021001', 'role' => 'murid', 'status' => 'lulus']);
    $category = Category::create(['code' => '800', 'name' => 'Sastra']);
    $book = Book::create([
        'category_id' => $category->id,
        'isbn' => '9784444444441',
        'title' => 'Buku Alumni',
        'total_stock' => 1,
        'available_stock' => 1,
    ]);

    Sanctum::actingAs($alumni);

    $this->postJson('/api/v1/loan-receipts', [
        'book_ids' => [$book->id],
    ])->assertStatus(403);
});

test('student can request extension on eligible active receipt', function () {
    $student = User::factory()->create(['nis_nip' => '2024301', 'role' => 'murid']);
    $category = Category::create(['code' => '800', 'name' => 'Sastra']);
    $book = Book::create([
        'category_id' => $category->id,
        'isbn' => '9785555555551',
        'title' => 'Buku Perpanjang',
        'total_stock' => 2,
        'available_stock' => 1,
    ]);

    $receipt = LoanReceipt::create([
        'receipt_number' => 'LN-TEST-00001',
        'user_id' => $student->id,
        'loan_date' => now()->toDateString(),
        'due_date' => now()->addDays(5)->toDateString(),
        'status' => LoanReceipt::STATUS_APPROVED,
    ]);

    Loan::create([
        'user_id' => $student->id,
        'book_id' => $book->id,
        'quantity' => 1,
        'loan_date' => now()->toDateString(),
        'due_date' => now()->addDays(5)->toDateString(),
        'status' => 'dipinjam',
        'loan_receipt_id' => $receipt->id,
    ]);

    Sanctum::actingAs($student);

    $this->postJson('/api/v1/loan-receipts/'.$receipt->id.'/extend')
        ->assertOk()
        ->assertJsonPath('data.extension_status', LoanReceipt::EXTENSION_PENDING);

    // Requesting again while pending is rejected
    $this->postJson('/api/v1/loan-receipts/'.$receipt->id.'/extend')
        ->assertStatus(422);
});

test('dashboard and visits endpoints are scoped to authenticated student', function () {
    $student = User::factory()->create(['nis_nip' => '2024401', 'role' => 'murid']);
    $other = User::factory()->create(['nis_nip' => '2024402', 'role' => 'murid']);

    Visit::create(['user_id' => $student->id, 'visit_date' => now()->toDateString(), 'purpose' => 'Membaca']);
    Visit::create(['user_id' => $other->id, 'visit_date' => now()->toDateString(), 'purpose' => 'Meminjam']);

    Sanctum::actingAs($student);

    $this->getJson('/api/v1/visits')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.purpose', 'Membaca');

    $this->getJson('/api/v1/dashboard')
        ->assertOk()
        ->assertJsonPath('stats.total_visits', 1)
        ->assertJsonStructure(['success', 'stats', 'recent_receipts', 'best_reading_books', 'categories']);
});
