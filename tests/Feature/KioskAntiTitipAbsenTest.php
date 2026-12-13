<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

test('kiosk screen can be rendered by librarian session', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);

    $response = $this->actingAs($librarian)->get(route('kiosk.index'));
    $response->assertStatus(200);
    $response->assertSee('Kiosk Presensi Mandiri');
});

test('kiosk check-in requires email and password', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);

    $response = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'email' => '',
        'password' => '',
        'purpose' => '',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors(['email', 'password', 'purpose']);
});

test('kiosk check-in rejects incorrect password', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'nis_nip' => '9999002',
        'email' => 'siswa@perpusdupat.sch.id',
        'role' => 'murid',
        'password' => Hash::make('correctpassword'),
    ]);

    $response = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'email' => 'siswa@perpusdupat.sch.id',
        'password' => 'wrongpassword',
        'purpose' => 'Presensi',
    ]);

    $response->assertStatus(422);
    $response->assertJson([
        'success' => false,
        'message' => 'Email atau kata sandi salah.',
    ]);
});

test('kiosk check-in succeeds with valid password for Presensi without session login', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'email' => 'siswa1@perpusdupat.sch.id',
        'nis_nip' => '9999003',
        'role' => 'murid',
        'password' => Hash::make('studentpass'),
    ]);

    $response = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'email' => 'siswa1@perpusdupat.sch.id',
        'password' => 'studentpass',
        'purpose' => 'Presensi',
    ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'redirect' => null,
        'data' => [
            'nis' => '9999003',
            'purpose' => 'Presensi',
        ],
    ]);

    $this->assertDatabaseHas('visits', [
        'user_id' => $student->id,
        'purpose' => 'Presensi',
    ]);
});

test('kiosk check-in for Pinjam Buku logs student in and redirects to catalog', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'email' => 'siswa2@perpusdupat.sch.id',
        'nis_nip' => '9999004',
        'role' => 'murid',
        'password' => Hash::make('studentpass'),
    ]);

    $response = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'email' => 'siswa2@perpusdupat.sch.id',
        'password' => 'studentpass',
        'purpose' => 'Pinjam Buku',
    ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'redirect' => route('books.index'),
        'data' => [
            'nis' => '9999004',
            'purpose' => 'Pinjam Buku',
        ],
    ]);

    $this->assertAuthenticatedAs($student);
});

test('kiosk check-in succeeds with NIS and password', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'email' => 'siswa_nis@perpusdupat.sch.id',
        'nis_nip' => '20241099',
        'role' => 'murid',
        'password' => Hash::make('passwordnis'),
    ]);

    $response = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '20241099',
        'password' => 'passwordnis',
        'purpose' => 'Presensi',
    ]);

    $response->assertStatus(200);
    $response->assertJson([
        'success' => true,
        'data' => [
            'nis' => '20241099',
            'purpose' => 'Presensi',
        ],
    ]);

    $this->assertDatabaseHas('visits', [
        'user_id' => $student->id,
        'purpose' => 'Presensi',
    ]);
});

test('kiosk check-in supports Lainnya purpose with custom text and requires other_purpose', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'email' => 'siswa_lainnya@perpusdupat.sch.id',
        'nis_nip' => '20241100',
        'role' => 'murid',
        'password' => Hash::make('password123'),
    ]);

    $failResponse = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '20241100',
        'password' => 'password123',
        'purpose' => 'Lainnya',
        'other_purpose' => '',
    ]);

    $failResponse->assertStatus(422)
        ->assertJsonValidationErrors(['other_purpose']);

    $okResponse = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '20241100',
        'password' => 'password123',
        'purpose' => 'Lainnya',
        'other_purpose' => 'Mengikuti kegiatan literasi',
    ]);

    $okResponse->assertStatus(200)
        ->assertJson([
            'success' => true,
            'data' => [
                'nis' => '20241100',
                'purpose' => 'Lainnya: Mengikuti kegiatan literasi',
            ],
        ]);

    $this->assertDatabaseHas('visits', [
        'user_id' => $student->id,
        'purpose' => 'Lainnya: Mengikuti kegiatan literasi',
    ]);
});

test('librarian visit store supports Lainnya purpose with custom text', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create(['nis_nip' => '20241101', 'role' => 'murid']);

    $response = $this->actingAs($librarian)->postJson(route('visits.store'), [
        'nis_nip' => '20241101',
        'purpose' => 'Lainnya',
        'other_purpose' => 'Konsultasi lomba karya tulis',
    ]);

    $response->assertStatus(200)
        ->assertJson(['success' => true]);

    $this->assertDatabaseHas('visits', [
        'user_id' => $student->id,
        'purpose' => 'Lainnya: Konsultasi lomba karya tulis',
    ]);
});

test('same student cannot check in again within 3 minutes and can check in after 3 minutes', function () {
    $librarian = User::factory()->create(['nis_nip' => 'LIB001', 'role' => 'pustakawan']);
    $student = User::factory()->create([
        'email' => 'siswa_cooldown@perpusdupat.sch.id',
        'nis_nip' => '20241102',
        'role' => 'murid',
        'password' => Hash::make('password123'),
    ]);

    // First check-in succeeds
    $first = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '20241102',
        'password' => 'password123',
        'purpose' => 'Membaca Buku / Referensi',
    ]);
    $first->assertStatus(200);

    // Immediate second check-in is blocked with 429
    $second = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '20241102',
        'password' => 'password123',
        'purpose' => 'Mengerjakan Tugas',
    ]);
    $second->assertStatus(429)
        ->assertJson(['success' => false]);

    // After 3 minutes, check-in succeeds again
    $this->travel(3)->minutes();

    $third = $this->actingAs($librarian)->postJson(route('kiosk.check-in'), [
        'login' => '20241102',
        'password' => 'password123',
        'purpose' => 'Mengerjakan Tugas',
    ]);
    $third->assertStatus(200)
        ->assertJson(['success' => true]);
});
