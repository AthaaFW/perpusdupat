<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    /**
     * Display the registration view.
     */
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return Auth::user()->isPustakawan()
                ? redirect()->route('librarian.dashboard')
                : redirect()->route('student.dashboard');
        }

        return view('auth.register');
    }

    /**
     * Handle an incoming registration request.
     */
    public function store(Request $request): RedirectResponse
    {
        $tingkat = $request->input('kelas_tingkat');
        $allowedLetters = $tingkat === 'XI'
            ? range('A', 'L')
            : range('A', 'J');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nis_nip' => [
                'required',
                'string',
                'max:30',
                'unique:users,nis_nip',
            ],
            'kelas_tingkat' => ['required', 'string', Rule::in(['X', 'XI', 'XII'])],
            'kelas_huruf' => ['required', 'string', Rule::in($allowedLetters)],
            'angkatan' => ['required', 'string', 'max:10'],
            'email' => [
                'required',
                'string',
                'lowercase',
                'email:rfc',
                'regex:/^[^@\s]+@[^@\s]+\.[^@\s]{2,}$/i',
                'max:255',
                'unique:users,email',
            ],
            'phone' => ['required', 'string', 'regex:/^(\+?62|0)8[0-9]{8,12}$/'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'nis_nip.required' => 'Nomor Induk Siswa Nasional (NISN) wajib diisi.',
            'nis_nip.unique' => 'NISN ini sudah terdaftar di sistem.',
            'kelas_tingkat.required' => 'Tingkat kelas wajib dipilih.',
            'kelas_tingkat.in' => 'Tingkat kelas harus X, XI, atau XII.',
            'kelas_huruf.required' => 'Rombel kelas wajib dipilih.',
            'kelas_huruf.in' => 'Rombel kelas tidak valid untuk tingkat yang dipilih.',
            'angkatan.required' => 'Tahun angkatan wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.regex' => 'Format email harus lengkap dengan domain (contoh: nama@email.com).',
            'email.unique' => 'Alamat email ini sudah terdaftar.',
            'phone.required' => 'Nomor HP / WhatsApp wajib diisi.',
            'phone.regex' => 'Format nomor HP tidak valid (gunakan nomor Indonesia, misal 081234567890).',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        User::create([
            'name' => $validated['name'],
            'nis_nip' => trim($validated['nis_nip']),
            'kelas' => $validated['kelas_tingkat'].'-'.$validated['kelas_huruf'],
            'angkatan' => trim($validated['angkatan']),
            'email' => trim($validated['email']),
            'phone' => trim($validated['phone']),
            'password' => Hash::make($validated['password']),
            'role' => 'murid',
        ]);

        if ($request->input('from') === 'kiosk') {
            return redirect()->route('kiosk.index')->with(
                'success',
                'Pendaftaran berhasil! Akun Anda telah aktif, silakan langsung lakukan presensi atau peminjaman di Kiosk.'
            );
        }

        return redirect()->route('login')->with(
            'success',
            'Pendaftaran berhasil! Akun Anda telah aktif, silakan masuk dengan NISN atau Email dan kata sandi Anda.'
        );
    }
}
