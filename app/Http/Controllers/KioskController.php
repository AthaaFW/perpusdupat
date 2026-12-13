<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class KioskController extends Controller
{
    /**
     * Show self-service kiosk check-in screen for Student Client PC station.
     */
    public function index(): View
    {
        $today = Carbon::today()->toDateString();

        $todayVisits = Visit::with('user:id,name,nis_nip')
            ->whereDate('visit_date', $today)
            ->latest('id')
            ->take(15)
            ->get();

        $visitCountToday = Visit::whereDate('visit_date', $today)->count();

        return view('kiosk.index', compact('todayVisits', 'visitCountToday'));
    }

    /**
     * Fast AJAX check-in endpoint for kiosk (email/NIS + password).
     */
    public function checkIn(Request $request): JsonResponse
    {
        $allowedPurposes = [
            'Presensi',
            'Pinjam Buku',
            'Membaca Buku / Referensi',
            'Meminjam / Mengembalikan Buku',
            'Mengerjakan Tugas',
            'Diskusi Belajar Kelompok',
            'Lainnya',
        ];

        $validated = $request->validate([
            'email' => ['required_without:login', 'nullable', 'string'],
            'login' => ['required_without:email', 'nullable', 'string'],
            'password' => ['required', 'string'],
            'purpose' => ['required', Rule::in($allowedPurposes)],
            'other_purpose' => ['required_if:purpose,Lainnya', 'nullable', 'string', 'max:80'],
        ], [
            'other_purpose.required_if' => 'Keperluan lainnya wajib diisi jika memilih Lainnya.',
        ]);

        $identifier = trim($validated['login'] ?? $validated['email'] ?? '');

        if ($identifier === '') {
            return response()->json([
                'success' => false,
                'message' => 'Email atau NIS wajib diisi.',
            ], 422);
        }

        $fieldType = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'nis_nip';
        $userIdentifier = $fieldType === 'email' ? Str::lower($identifier) : $identifier;

        // Batasi percobaan brute force per identifier + IP kiosk
        $throttleKey = 'kiosk-checkin|'.$userIdentifier.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'success' => false,
                'message' => "Terlalu banyak percobaan. Coba lagi dalam {$seconds} detik.",
            ], 429);
        }

        // validate() hanya mengecek kredensial, tidak membuat sesi login di PC kiosk
        if (! Auth::validate([$fieldType => $userIdentifier, 'password' => $validated['password']])) {
            RateLimiter::hit($throttleKey, 60);

            $errorMessage = $fieldType === 'email' ? 'Email atau kata sandi salah.' : 'NIS atau kata sandi salah.';

            return response()->json([
                'success' => false,
                'message' => $errorMessage,
            ], 422);
        }

        RateLimiter::clear($throttleKey);

        $user = User::where($fieldType, $userIdentifier)->firstOrFail();

        if ($remaining = Visit::cooldownRemainingText($user->id)) {
            return response()->json([
                'success' => false,
                'message' => "Anda baru saja melakukan presensi. Silakan coba lagi dalam {$remaining}.",
            ], 429);
        }

        $today = Carbon::today()->toDateString();

        $purposeToSave = $validated['purpose'] === 'Lainnya'
            ? 'Lainnya: '.trim((string) ($validated['other_purpose'] ?? ''))
            : $validated['purpose'];

        $visit = Visit::create([
            'user_id' => $user->id,
            'visit_date' => $today,
            'purpose' => $purposeToSave,
            'notes' => 'Presensi Mandiri Kiosk LAN',
        ]);

        $todayVisitsCount = Visit::whereDate('visit_date', $today)->count();

        // Pinjam Buku: loginkan siswa agar bisa membuka halaman katalog buku
        $redirect = null;
        if (in_array($validated['purpose'], ['Pinjam Buku', 'Meminjam / Mengembalikan Buku'], true)) {
            Auth::login($user);
            $request->session()->regenerate();
            $redirect = route('books.index');
        }

        return response()->json([
            'success' => true,
            'message' => "Selamat datang, {$user->name}! Presensi berhasil dicatat.",
            'redirect' => $redirect,
            'data' => [
                'id' => $visit->id,
                'name' => $user->name,
                'nis' => $user->nis_nip,
                'purpose' => $visit->purpose,
                'time' => $visit->created_at->format('H:i'),
                'total_today' => $todayVisitsCount,
            ],
        ]);
    }

    /**
     * Self-registration endpoint for new students directly from the Kiosk station.
     */
    public function registerStudent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'nis_nip' => ['required', 'string', 'max:30', 'unique:users,nis_nip'],
            'kelas' => ['required', 'string', 'max:30'],
            'angkatan' => ['required', 'string', 'max:10'],
            'email' => ['nullable', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'nis_nip.required' => 'NIS wajib diisi.',
            'nis_nip.unique' => 'NIS ini sudah terdaftar di sistem.',
            'kelas.required' => 'Kelas wajib diisi.',
            'angkatan.required' => 'Tahun angkatan wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.unique' => 'Email ini sudah terdaftar.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $student = User::create([
            'name' => trim($validated['name']),
            'nis_nip' => trim($validated['nis_nip']),
            'kelas' => trim($validated['kelas']),
            'angkatan' => trim($validated['angkatan']),
            'email' => ! empty($validated['email']) ? Str::lower(trim($validated['email'])) : null,
            'phone' => ! empty($validated['phone']) ? trim($validated['phone']) : null,
            'password' => Hash::make($validated['password']),
            'role' => 'murid',
        ]);

        return response()->json([
            'success' => true,
            'message' => "Akun siswa {$student->name} berhasil didaftarkan! Silakan langsung lakukan presensi.",
            'data' => [
                'nis' => $student->nis_nip,
                'name' => $student->name,
            ],
        ], 201);
    }
}
