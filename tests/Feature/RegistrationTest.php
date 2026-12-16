<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('registration screen can be rendered for guests', function () {
    $response = $this->get('/register');

    $response->assertStatus(200);
    $response->assertSee('Daftar Akun Siswa Baru');
});

test('authenticated student is redirected away from registration screen', function () {
    $student = User::factory()->create(['nis_nip' => 'STD999', 'role' => 'murid']);

    $response = $this->actingAs($student)->get('/register');

    $response->assertRedirect('/');
});

test('new student can register with email and valid data', function () {
    $response = $this->post('/register', [
        'name' => 'Budi Santoso',
        'nis_nip' => '2024109',
        'kelas_tingkat' => 'X',
        'kelas_huruf' => 'A',
        'angkatan' => '2024',
        'email' => 'budi.santoso@gmail.com',
        'phone' => '081234567890',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('login'));
    $response->assertSessionHas('success', 'Pendaftaran berhasil! Akun Anda telah aktif, silakan masuk dengan NISN atau Email dan kata sandi Anda.');

    $this->assertDatabaseHas('users', [
        'name' => 'Budi Santoso',
        'nis_nip' => '2024109',
        'kelas' => 'X-A',
        'email' => 'budi.santoso@gmail.com',
        'phone' => '081234567890',
        'role' => 'murid',
    ]);

    $user = User::where('email', 'budi.santoso@gmail.com')->first();
    expect($user)->not->toBeNull();
    expect(Hash::check('password123', $user->password))->toBeTrue();
});

test('registration fails if nis is already registered', function () {
    User::factory()->create([
        'nis_nip' => '2024101',
        'email' => 'existing@gmail.com',
    ]);

    $response = $this->post('/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2024101',
        'email' => 'new@gmail.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertSessionHasErrors(['nis_nip']);
    $this->assertDatabaseMissing('users', [
        'email' => 'new@gmail.com',
    ]);
});

test('registration fails if email is already registered', function () {
    User::factory()->create([
        'nis_nip' => '2024101',
        'email' => 'same.email@gmail.com',
    ]);

    $response = $this->post('/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2024102',
        'email' => 'same.email@gmail.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertSessionHasErrors(['email']);
});

test('registration fails if password confirmation does not match', function () {
    $response = $this->post('/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2024103',
        'email' => 'test@gmail.com',
        'password' => 'password123',
        'password_confirmation' => 'mismatched-password',
    ]);

    $response->assertSessionHasErrors(['password']);
});

test('registration requires a valid indonesian phone number', function () {
    $missingPhone = $this->post('/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2024110',
        'kelas_tingkat' => 'X',
        'kelas_huruf' => 'A',
        'angkatan' => '2024',
        'email' => 'nophone@gmail.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $missingPhone->assertSessionHasErrors(['phone']);

    $invalidPhone = $this->post('/register', [
        'name' => 'Siswa Baru',
        'nis_nip' => '2024111',
        'kelas_tingkat' => 'X',
        'kelas_huruf' => 'A',
        'angkatan' => '2024',
        'email' => 'badphone@gmail.com',
        'phone' => '12345',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $invalidPhone->assertSessionHasErrors(['phone']);
});

test('registration enforces class letter limits per grade level', function () {
    // XI allows up to L
    $xiResponse = $this->post('/register', [
        'name' => 'Siswa Sebelas',
        'nis_nip' => '2024112',
        'kelas_tingkat' => 'XI',
        'kelas_huruf' => 'L',
        'angkatan' => '2024',
        'email' => 'xi.l@gmail.com',
        'phone' => '081234567891',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $xiResponse->assertRedirect(route('login'));
    $this->assertDatabaseHas('users', [
        'nis_nip' => '2024112',
        'kelas' => 'XI-L',
    ]);

    // X rejects K/L
    $xInvalid = $this->post('/register', [
        'name' => 'Siswa Sepuluh',
        'nis_nip' => '2024113',
        'kelas_tingkat' => 'X',
        'kelas_huruf' => 'K',
        'angkatan' => '2024',
        'email' => 'x.k@gmail.com',
        'phone' => '081234567892',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $xInvalid->assertSessionHasErrors(['kelas_huruf']);

    // XII rejects K/L
    $xiiInvalid = $this->post('/register', [
        'name' => 'Siswa Duabelas',
        'nis_nip' => '2024114',
        'kelas_tingkat' => 'XII',
        'kelas_huruf' => 'L',
        'angkatan' => '2024',
        'email' => 'xii.l@gmail.com',
        'phone' => '081234567893',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $xiiInvalid->assertSessionHasErrors(['kelas_huruf']);
});

test('registration rejects invalid email formats without proper domain', function () {
    foreach (['bukan-email', 'siswa@localhost', 'siswa@domain'] as $badEmail) {
        $response = $this->post('/register', [
            'name' => 'Siswa Email',
            'nis_nip' => '2024120',
            'kelas_tingkat' => 'X',
            'kelas_huruf' => 'A',
            'angkatan' => '2024',
            'email' => $badEmail,
            'phone' => '081234567890',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertSessionHasErrors(['email']);
    }
});

test('student registering from kiosk is redirected back to kiosk without saving session', function () {
    $response = $this->post('/register', [
        'from' => 'kiosk',
        'name' => 'Siswa Kiosk',
        'nis_nip' => '2024130',
        'kelas_tingkat' => 'XI',
        'kelas_huruf' => 'K',
        'angkatan' => '2024',
        'email' => 'siswa.kiosk@gmail.com',
        'phone' => '081234567899',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('kiosk.index'));
    $response->assertSessionHas('success');
    $this->assertGuest();

    $this->assertDatabaseHas('users', [
        'nis_nip' => '2024130',
        'kelas' => 'XI-K',
        'role' => 'murid',
    ]);
});

test('student logout redirects to kiosk while librarian logout redirects to login', function () {
    $student = User::factory()->create(['nis_nip' => '2024140', 'role' => 'murid']);
    $librarian = User::factory()->create(['nis_nip' => 'LIB140', 'role' => 'pustakawan']);

    $studentLogout = $this->actingAs($student)->post(route('logout'));
    $studentLogout->assertRedirect(route('kiosk.index'));
    $this->assertGuest();

    $librarianLogout = $this->actingAs($librarian)->post(route('logout'));
    $librarianLogout->assertRedirect(route('login'));
    $this->assertGuest();
});
