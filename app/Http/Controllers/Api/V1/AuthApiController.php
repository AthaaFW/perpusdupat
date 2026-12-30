<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AuthApiController extends Controller
{
    /**
     * Authenticate a student using email or NISN and issue a Sanctum token.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ], [
            'login.required' => 'NISN atau email wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $throttleKey = Str::transliterate(Str::lower($validated['login']).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        $login = trim($validated['login']);
        $fieldType = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'nis_nip';

        $user = User::where($fieldType, $login)->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey);

            return response()->json([
                'success' => false,
                'message' => 'NISN/Email atau kata sandi tidak sesuai.',
            ], 401);
        }

        if (! $user->isMurid()) {
            return response()->json([
                'success' => false,
                'message' => 'Aplikasi ini hanya tersedia untuk akun siswa.',
            ], 403);
        }

        RateLimiter::clear($throttleKey);

        $deviceName = $validated['device_name'] ?? 'perpusdupat-android';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'token' => $token,
            'user' => $this->formatUser($user),
        ]);
    }

    /**
     * Self-register a student account and issue a Sanctum token.
     */
    public function register(Request $request): JsonResponse
    {
        $tingkat = $request->input('kelas_tingkat');
        $allowedLetters = $tingkat === 'XI'
            ? range('A', 'L')
            : range('A', 'J');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nis_nip' => ['required', 'string', 'max:30', 'unique:users,nis_nip'],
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
            'device_name' => ['nullable', 'string', 'max:100'],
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

        $user = User::create([
            'name' => $validated['name'],
            'nis_nip' => trim($validated['nis_nip']),
            'kelas' => $validated['kelas_tingkat'].'-'.$validated['kelas_huruf'],
            'angkatan' => trim($validated['angkatan']),
            'email' => trim($validated['email']),
            'phone' => trim($validated['phone']),
            'password' => Hash::make($validated['password']),
            'role' => 'murid',
        ]);

        $deviceName = $validated['device_name'] ?? 'perpusdupat-android';
        $token = $user->createToken($deviceName)->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Pendaftaran berhasil! Akun Anda telah aktif.',
            'token' => $token,
            'user' => $this->formatUser($user),
        ], 201);
    }

    /**
     * Return the currently authenticated user's profile.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'success' => true,
            'user' => $this->formatUser($request->user()),
        ]);
    }

    /**
     * Revoke the current access token.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()?->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatUser(User $user): array
    {
        return [
            'id' => $user->id,
            'nis_nip' => $user->nis_nip,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'phone' => $user->phone,
            'kelas' => $user->kelas,
            'angkatan' => $user->angkatan,
            'status' => $user->status ?? 'aktif',
            'is_lulus' => $user->isLulus(),
            'has_unfinished_loans' => $user->isMurid() ? $user->hasUnfinishedLoans() : false,
        ];
    }
}
