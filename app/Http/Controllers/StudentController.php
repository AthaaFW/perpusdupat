<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentController extends Controller
{
    /**
     * Display list of active, graduated (lulus), and deleted (keluar) students.
     */
    public function index(Request $request): View
    {
        $status = $request->input('status', 'active');
        $search = trim((string) $request->input('search', ''));
        $angkatan = trim((string) $request->input('angkatan', ''));

        $query = User::query()
            ->where('role', 'murid')
            ->withCount([
                'loans as active_loans_count' => fn ($q) => $q->active(),
                'visits as visits_count',
            ]);

        if ($status === 'trashed') {
            $query->onlyTrashed();
        } elseif ($status === 'lulus') {
            $query->where('status', 'lulus');
        } else {
            $query->where(function ($q) {
                $q->where('status', 'aktif')->orWhereNull('status');
            });
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('nis_nip', 'like', "%{$search}%")
                    ->orWhere('kelas', 'like', "%{$search}%");
            });
        }

        if ($angkatan !== '') {
            $query->where('angkatan', $angkatan);
        }

        $students = $query->orderByDesc('angkatan')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $angkatanList = User::query()
            ->where('role', 'murid')
            ->whereNotNull('angkatan')
            ->where('angkatan', '!=', '')
            ->distinct()
            ->orderByDesc('angkatan')
            ->pluck('angkatan');

        $activeCount = User::where('role', 'murid')
            ->where(fn ($q) => $q->where('status', 'aktif')->orWhereNull('status'))
            ->count();
        $lulusCount = User::where('role', 'murid')->where('status', 'lulus')->count();
        $trashedCount = User::onlyTrashed()->where('role', 'murid')->count();

        return view('students.index', compact(
            'students',
            'angkatanList',
            'status',
            'search',
            'angkatan',
            'activeCount',
            'lulusCount',
            'trashedCount'
        ));
    }

    /**
     * Mark a student as graduated (lulus): can still log in to browse, cannot borrow books.
     */
    public function markGraduated(User $student): RedirectResponse
    {
        if (! $student->isMurid()) {
            return back()->with('error', 'Hanya akun siswa yang dapat ditandai lulus.');
        }

        if ($student->hasUnfinishedLoans()) {
            return back()->with(
                'error',
                "Siswa {$student->name} ({$student->nis_nip}) masih memiliki pinjaman aktif/menunggu persetujuan dan belum dapat ditandai lulus."
            );
        }

        $student->update(['status' => 'lulus']);

        return back()->with(
            'success',
            "Siswa {$student->name} (NISN: {$student->nis_nip}) ditandai Lulus (Alumni). Akun tetap bisa login untuk melihat katalog/riwayat, tetapi tidak dapat meminjam buku."
        );
    }

    /**
     * Bulk mark students by angkatan as graduated (lulus).
     */
    public function bulkGraduate(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'angkatan' => ['required', 'string', 'max:10'],
        ], [
            'angkatan.required' => 'Pilih tahun angkatan yang akan ditandai lulus.',
        ]);

        $angkatan = trim($validated['angkatan']);

        $students = User::where('role', 'murid')
            ->where('angkatan', $angkatan)
            ->where(fn ($q) => $q->where('status', 'aktif')->orWhereNull('status'))
            ->get();

        if ($students->isEmpty()) {
            return back()->with('error', "Tidak ada siswa aktif pada angkatan {$angkatan}.");
        }

        $updatedCount = 0;
        $skippedCount = 0;

        foreach ($students as $student) {
            if ($student->hasUnfinishedLoans()) {
                $skippedCount++;

                continue;
            }

            $student->update(['status' => 'lulus']);
            $updatedCount++;
        }

        if ($updatedCount === 0 && $skippedCount > 0) {
            return back()->with(
                'error',
                "Seluruh {$skippedCount} siswa angkatan {$angkatan} masih memiliki tanggungan pinjaman aktif."
            );
        }

        $message = "Berhasil menandai {$updatedCount} siswa angkatan {$angkatan} sebagai Lulus (Alumni).";
        if ($skippedCount > 0) {
            $message .= " ({$skippedCount} siswa dilewati karena masih memiliki tanggungan pinjaman aktif).";
        }

        return back()->with('success', $message);
    }

    /**
     * Reactivate a graduated student back to active status.
     */
    public function reactivate(User $student): RedirectResponse
    {
        if (! $student->isMurid()) {
            return back()->with('error', 'Hanya akun siswa yang dapat diaktifkan kembali.');
        }

        $student->update(['status' => 'aktif']);

        return back()->with('success', "Status siswa {$student->name} ({$student->nis_nip}) dikembalikan menjadi Aktif.");
    }

    /**
     * Soft-delete a student who left/dropped out (keluar): cannot log in anymore.
     */
    public function destroy(User $student): RedirectResponse
    {
        if (! $student->isMurid()) {
            return back()->with('error', 'Hanya akun siswa yang dapat dihapus melalui menu ini.');
        }

        if ($student->hasUnfinishedLoans()) {
            return back()->with(
                'error',
                "Siswa {$student->name} ({$student->nis_nip}) masih memiliki pinjaman aktif/menunggu persetujuan dan belum dapat dihapus."
            );
        }

        $name = $student->name;
        $nis = $student->nis_nip;
        $student->delete();

        return back()->with(
            'success',
            "Akun siswa {$name} (NISN: {$nis}) telah dihapus (Keluar). Siswa tidak dapat login lagi, namun riwayat laporan tetap tersimpan."
        );
    }

    /**
     * Bulk soft-delete students by angkatan.
     */
    public function bulkDestroy(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'angkatan' => ['required', 'string', 'max:10'],
        ], [
            'angkatan.required' => 'Pilih tahun angkatan yang akan dihapus.',
        ]);

        $angkatan = trim($validated['angkatan']);

        $students = User::where('role', 'murid')
            ->where('angkatan', $angkatan)
            ->get();

        if ($students->isEmpty()) {
            return back()->with('error', "Tidak ada siswa pada angkatan {$angkatan}.");
        }

        $deletedCount = 0;
        $skippedCount = 0;

        foreach ($students as $student) {
            if ($student->hasUnfinishedLoans()) {
                $skippedCount++;

                continue;
            }

            $student->delete();
            $deletedCount++;
        }

        if ($deletedCount === 0 && $skippedCount > 0) {
            return back()->with(
                'error',
                "Seluruh {$skippedCount} siswa angkatan {$angkatan} masih memiliki tanggungan pinjaman aktif sehingga belum dapat dihapus."
            );
        }

        $message = "Berhasil menghapus {$deletedCount} akun siswa angkatan {$angkatan}.";
        if ($skippedCount > 0) {
            $message .= " ({$skippedCount} siswa dilewati karena masih memiliki tanggungan pinjaman aktif).";
        }

        return back()->with('success', $message);
    }

    /**
     * Restore a soft-deleted student account.
     */
    public function restore(int $id): RedirectResponse
    {
        $student = User::onlyTrashed()
            ->where('role', 'murid')
            ->findOrFail($id);

        $student->restore();

        return back()->with('success', "Akun siswa {$student->name} ({$student->nis_nip}) berhasil dipulihkan.");
    }
}
