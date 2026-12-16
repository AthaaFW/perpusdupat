<?php

use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('new student can self-register from registration page', function () {
    $response = $this->post('/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2026999',
        'kelas_tingkat' => 'X',
        'kelas_huruf' => 'A',
        'angkatan' => '2026',
        'email' => 'siswabaru@example.com',
        'phone' => '08123456789',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('login'));

    $this->assertDatabaseHas('users', [
        'nis_nip' => '2026999',
        'name' => 'Siswa Baru',
        'kelas' => 'X-A',
        'angkatan' => '2026',
        'role' => 'murid',
    ]);
});

test('new student can self-register from kiosk station', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);

    $response = $this->actingAs($librarian)->postJson(route('kiosk.register'), [
        'name' => 'Siswa Kiosk',
        'nis_nip' => '2026888',
        'kelas' => 'X-2',
        'angkatan' => '2026',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertStatus(201);
    $response->assertJson(['success' => true]);

    $this->assertDatabaseHas('users', [
        'nis_nip' => '2026888',
        'kelas' => 'X-2',
        'angkatan' => '2026',
        'role' => 'murid',
    ]);
});

test('librarian can soft-delete graduated student while preserving visit history', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'nis_nip' => '2023001',
        'role' => 'murid',
        'kelas' => 'XII IPA 1',
        'angkatan' => '2023',
        'password' => Hash::make('password'),
    ]);

    Visit::create([
        'user_id' => $student->id,
        'visit_date' => Carbon::today()->toDateString(),
        'purpose' => 'Presensi',
    ]);

    $response = $this->actingAs($librarian)->delete(route('students.destroy', $student));
    $response->assertRedirect();
    $response->assertSessionHas('success');

    $this->assertSoftDeleted('users', ['id' => $student->id]);

    // Graduated student can no longer check in at Kiosk
    $kioskRes = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '2023001',
        'password' => 'password',
        'purpose' => 'Presensi',
    ]);
    $kioskRes->assertStatus(422);

    // Visit history still resolves user name via withTrashed
    $visit = Visit::where('user_id', $student->id)->first();
    expect($visit->user)->not->toBeNull();
    expect($visit->user->name)->toBe($student->name);
});

test('librarian cannot delete student who still has active loans', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create(['nis_nip' => '2023002', 'role' => 'murid', 'angkatan' => '2023']);
    $category = Category::create(['code' => '800', 'name' => 'Sastra']);
    $book = Book::create([
        'category_id' => $category->id,
        'isbn' => '9781234567890',
        'title' => 'Buku Wajib',
        'total_stock' => 2,
        'available_stock' => 1,
    ]);

    Loan::create([
        'user_id' => $student->id,
        'book_id' => $book->id,
        'loan_date' => Carbon::today()->toDateString(),
        'due_date' => Carbon::today()->addDays(7)->toDateString(),
        'status' => 'dipinjam',
    ]);

    $response = $this->actingAs($librarian)->delete(route('students.destroy', $student));
    $response->assertRedirect();
    $response->assertSessionHas('error');

    $this->assertNotSoftDeleted('users', ['id' => $student->id]);
});

test('librarian can bulk delete graduated students by angkatan and restore if needed', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $grad1 = User::factory()->create(['nis_nip' => '2023101', 'role' => 'murid', 'angkatan' => '2023']);
    $grad2 = User::factory()->create(['nis_nip' => '2023102', 'role' => 'murid', 'angkatan' => '2023']);
    $active = User::factory()->create(['nis_nip' => '2025101', 'role' => 'murid', 'angkatan' => '2025']);

    $response = $this->actingAs($librarian)->post(route('students.bulk-delete'), [
        'angkatan' => '2023',
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    $this->assertSoftDeleted('users', ['id' => $grad1->id]);
    $this->assertSoftDeleted('users', ['id' => $grad2->id]);
    $this->assertNotSoftDeleted('users', ['id' => $active->id]);

    // Restore one student
    $restoreRes = $this->actingAs($librarian)->post(route('students.restore', $grad1->id));
    $restoreRes->assertRedirect();
    $this->assertNotSoftDeleted('users', ['id' => $grad1->id]);
});


test('graduated student can still login and browse but cannot borrow books', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'nis_nip' => '2023555',
        'role' => 'murid',
        'angkatan' => '2023',
        'status' => 'aktif',
    ]);
    $category = Category::create(['code' => '800', 'name' => 'Sastra']);
    $book = Book::create([
        'category_id' => $category->id,
        'isbn' => '9789999999999',
        'title' => 'Novel Alumni',
        'total_stock' => 3,
        'available_stock' => 3,
    ]);

    // Mark graduated
    $this->actingAs($librarian)
        ->post(route('students.graduate', $student))
        ->assertRedirect()
        ->assertSessionHas('success');

    $student->refresh();
    expect($student->status)->toBe('lulus');

    // Graduated student can still access dashboard and book catalog
    $this->actingAs($student)->get(route('student.dashboard'))->assertStatus(200)->assertSee('Siswa Lulus (Alumni)');
    $this->actingAs($student)->get(route('books.index'))->assertStatus(200);

    // Graduated student cannot add to cart or borrow
    $cartRes = $this->actingAs($student)->postJson(route('cart.add', $book));
    $cartRes->assertStatus(422)->assertJson(['success' => false]);

    $loanRes = $this->actingAs($student)->postJson(route('loans.store'), [
        'book_ids' => [$book->id],
    ]);
    $loanRes->assertStatus(422)->assertJson(['success' => false]);
});

test('librarian can bulk graduate and reactivate students', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $s1 = User::factory()->create(['nis_nip' => '2022001', 'role' => 'murid', 'angkatan' => '2022', 'status' => 'aktif']);
    $s2 = User::factory()->create(['nis_nip' => '2022002', 'role' => 'murid', 'angkatan' => '2022', 'status' => 'aktif']);

    $this->actingAs($librarian)
        ->post(route('students.bulk-graduate'), ['angkatan' => '2022'])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($s1->fresh()->status)->toBe('lulus');
    expect($s2->fresh()->status)->toBe('lulus');

    $this->actingAs($librarian)
        ->post(route('students.reactivate', $s1))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($s1->fresh()->status)->toBe('aktif');
});
