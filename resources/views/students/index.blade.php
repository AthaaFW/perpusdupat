@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="{
    bulkModal: false,
    bulkAction: 'graduate',
    selectedAngkatan: '',
    confirmModal: false,
    confirmData: {
        mode: 'delete',
        url: '',
        name: '',
        nis: ''
    },
    openConfirm(mode, url, name, nis) {
        this.confirmData = { mode, url, name, nis };
        this.confirmModal = true;
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="text-xs font-semibold text-[#1a4f8b] tracking-wide mb-1">
                Manajemen Keanggotaan
            </div>
            <h1 class="text-2xl font-bold text-gray-900 tracking-tight">Data Siswa, Alumni &amp; Siswa Keluar</h1>
            <p class="text-xs text-gray-500 mt-1">
                Tandai siswa <strong>Lulus</strong> (tetap bisa login lihat katalog, tidak bisa pinjam) atau <strong>Hapus</strong> siswa keluar (nonaktif login).
            </p>
        </div>

        @if($angkatanList->isNotEmpty())
            <button type="button"
                    @click="bulkAction = 'graduate'; bulkModal = true"
                    class="btn-press inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#1a4f8b] hover:bg-[#153e75] text-white font-medium text-xs shadow-xs transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z" />
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" />
                </svg>
                <span>Aksi Massal per Angkatan</span>
            </button>
        @endif
    </div>

    <!-- Status Tabs -->
    <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
        <a href="{{ route('students.index', ['status' => 'active']) }}"
           class="px-4 py-2 rounded-xl text-xs font-semibold transition {{ $status === 'active' ? 'bg-[#1a4f8b] text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">
            Siswa Aktif ({{ number_format($activeCount) }})
        </a>
        <a href="{{ route('students.index', ['status' => 'lulus']) }}"
           class="px-4 py-2 rounded-xl text-xs font-semibold transition {{ $status === 'lulus' ? 'bg-amber-600 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">
            Siswa Lulus / Alumni ({{ number_format($lulusCount) }})
        </a>
        <a href="{{ route('students.index', ['status' => 'trashed']) }}"
           class="px-4 py-2 rounded-xl text-xs font-semibold transition {{ $status === 'trashed' ? 'bg-slate-800 text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' }}">
            Siswa Keluar / Dihapus ({{ number_format($trashedCount) }})
        </a>
    </div>

    <!-- Search & Filter Bar -->
    <form method="GET" action="{{ route('students.index') }}" class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs flex flex-col sm:flex-row gap-3">
        <input type="hidden" name="status" value="{{ $status }}">

        <div class="flex-1">
            <input type="text"
                   name="search"
                   value="{{ $search }}"
                   placeholder="Cari nama siswa, NISN, atau kelas..."
                   class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
        </div>

        <div class="w-full sm:w-48">
            <select name="angkatan"
                    class="w-full px-3.5 py-2 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none bg-white">
                <option value="">Semua Angkatan</option>
                @foreach($angkatanList as $item)
                    <option value="{{ $item }}" @selected($angkatan === $item)>Angkatan {{ $item }}</option>
                @endforeach
            </select>
        </div>

        <div class="flex items-center gap-2">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#1a4f8b] hover:bg-[#153e75] text-white text-xs font-semibold transition">
                Filter
            </button>
            @if($search !== '' || $angkatan !== '')
                <a href="{{ route('students.index', ['status' => $status]) }}" class="px-3.5 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50 transition">
                    Reset
                </a>
            @endif
        </div>
    </form>

    <!-- Students Table -->
    <div class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-xs">
                <thead class="bg-slate-50 text-slate-600 uppercase tracking-wider text-[11px]">
                    <tr>
                        <th class="px-4 py-3 text-left font-semibold">Siswa</th>
                        <th class="px-4 py-3 text-left font-semibold">NISN</th>
                        <th class="px-4 py-3 text-left font-semibold">Kelas / Angkatan</th>
                        <th class="px-4 py-3 text-center font-semibold">Pinjaman Aktif</th>
                        <th class="px-4 py-3 text-center font-semibold">Total Kunjungan</th>
                        <th class="px-4 py-3 text-right font-semibold">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($students as $student)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 flex items-center gap-1.5">
                                    <span>{{ $student->name }}</span>
                                    @if($student->status === 'lulus')
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                            Lulus
                                        </span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-slate-400">{{ $student->email ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono text-slate-700">
                                {{ $student->nis_nip }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="font-medium text-slate-800">{{ $student->kelas ?? '-' }}</span>
                                @if($student->angkatan)
                                    <span class="ml-1 inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-medium bg-blue-50 text-[#1a4f8b] border border-blue-200">
                                        {{ $student->angkatan }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($student->active_loans_count > 0)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                        {{ $student->active_loans_count }} Aktif
                                    </span>
                                @else
                                    <span class="text-slate-400">0</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center font-mono text-slate-700">
                                {{ number_format($student->visits_count) }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if($status === 'active')
                                        <button type="button"
                                                @if($student->active_loans_count > 0)
                                                    disabled
                                                    title="Masih memiliki pinjaman aktif"
                                                @else
                                                    @click="openConfirm('graduate', '{{ route('students.graduate', $student) }}', '{{ addslashes($student->name) }}', '{{ $student->nis_nip }}')"
                                                @endif
                                                class="px-3 py-1.5 rounded-lg text-[11px] font-semibold transition {{ $student->active_loans_count > 0 ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-amber-50 text-amber-700 hover:bg-amber-100 border border-amber-200' }}">
                                            Tandai Lulus
                                        </button>
                                        <button type="button"
                                                @if($student->active_loans_count > 0)
                                                    disabled
                                                    title="Masih memiliki pinjaman aktif"
                                                @else
                                                    @click="openConfirm('delete', '{{ route('students.destroy', $student) }}', '{{ addslashes($student->name) }}', '{{ $student->nis_nip }}')"
                                                @endif
                                                class="px-3 py-1.5 rounded-lg text-[11px] font-semibold transition {{ $student->active_loans_count > 0 ? 'bg-slate-100 text-slate-400 cursor-not-allowed' : 'bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200' }}">
                                            Hapus (Keluar)
                                        </button>
                                    @elseif($status === 'lulus')
                                        <form method="POST" action="{{ route('students.reactivate', $student) }}" class="inline-block">
                                            @csrf
                                            <button type="submit"
                                                    class="px-3 py-1.5 rounded-lg text-[11px] font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition">
                                                Aktifkan Kembali
                                            </button>
                                        </form>
                                        <button type="button"
                                                @click="openConfirm('delete', '{{ route('students.destroy', $student) }}', '{{ addslashes($student->name) }}', '{{ $student->nis_nip }}')"
                                                class="px-3 py-1.5 rounded-lg text-[11px] font-semibold bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200 transition">
                                            Hapus Akun
                                        </button>
                                    @else
                                        <form method="POST" action="{{ route('students.restore', $student->id) }}" class="inline-block">
                                            @csrf
                                            <button type="submit"
                                                    class="px-3 py-1.5 rounded-lg text-[11px] font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 border border-emerald-200 transition">
                                                Pulihkan Akun
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-12 text-center text-slate-400">
                                @if($status === 'active')
                                    Tidak ada data siswa aktif yang sesuai.
                                @elseif($status === 'lulus')
                                    Belum ada data siswa berstatus Lulus (Alumni).
                                @else
                                    Belum ada data siswa keluar yang dihapus.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($students->hasPages())
            <div class="px-4 py-3 border-t border-slate-200">
                {{ $students->links() }}
            </div>
        @endif
    </div>

    <!-- Single Action Confirmation Modal (Graduate / Delete) -->
    <div x-cloak
         x-show="confirmModal"
         x-transition.opacity
         @keydown.escape.window="confirmModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200" @click.away="confirmModal = false">
            <div class="flex items-start gap-3.5">
                <div class="w-10 h-10 rounded-xl flex items-center justify-center shrink-0"
                     :class="confirmData.mode === 'graduate' ? 'bg-amber-100 text-amber-600' : 'bg-rose-100 text-rose-600'">
                    <svg x-show="confirmData.mode === 'graduate'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l9-5-9-5-9 5 9 5z" />
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 14l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z" />
                    </svg>
                    <svg x-show="confirmData.mode === 'delete'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                    </svg>
                </div>
                <div>
                    <h3 class="text-base font-bold text-slate-900"
                        x-text="confirmData.mode === 'graduate' ? 'Tandai Siswa Lulus (Alumni)?' : 'Hapus Akun Siswa (Keluar)?'"></h3>
                    <p class="text-xs text-slate-500 mt-1 leading-relaxed">
                        Siswa: <span class="font-semibold text-slate-800" x-text="confirmData.name"></span>
                        (<span class="font-mono text-slate-700" x-text="'NISN: ' + confirmData.nis"></span>)
                    </p>
                    <div class="mt-3 p-2.5 rounded-xl bg-slate-50 border border-slate-200/80 text-[11px] text-slate-600 leading-relaxed"
                         x-text="confirmData.mode === 'graduate'
                            ? 'Siswa masih bisa login untuk melihat katalog dan riwayat, tetapi tidak bisa meminjam buku.'
                            : 'Siswa tidak akan bisa login atau presensi di Kiosk lagi, namun riwayat peminjaman dan kunjungan tetap tersimpan untuk laporan.'">
                    </div>
                </div>
            </div>

            <form method="POST" :action="confirmData.url" class="mt-5 flex items-center justify-end gap-2">
                @csrf
                <template x-if="confirmData.mode === 'delete'">
                    <input type="hidden" name="_method" value="DELETE">
                </template>
                <button type="button"
                        @click="confirmModal = false"
                        class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit"
                        class="px-4 py-2 rounded-xl text-white text-xs font-semibold shadow-xs transition"
                        :class="confirmData.mode === 'graduate' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-rose-600 hover:bg-rose-700'"
                        x-text="confirmData.mode === 'graduate' ? 'Ya, Tandai Lulus' : 'Ya, Hapus Akun'">
                </button>
            </form>
        </div>
    </div>

    <!-- Bulk Action Modal -->
    <div x-cloak
         x-show="bulkModal"
         x-transition.opacity
         @keydown.escape.window="bulkModal = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200" @click.away="bulkModal = false">
            <h3 class="text-base font-bold text-slate-900">Aksi Massal per Angkatan</h3>
            <p class="text-xs text-slate-500 mt-1">
                Pilih tindakan untuk seluruh siswa pada tahun angkatan tertentu. Siswa yang masih memiliki tanggungan pinjaman akan otomatis dilewati.
            </p>

            <form method="POST"
                  :action="bulkAction === 'graduate' ? '{{ route('students.bulk-graduate') }}' : '{{ route('students.bulk-delete') }}'"
                  class="mt-4 space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Jenis Tindakan</label>
                    <div class="grid grid-cols-2 gap-2">
                        <button type="button"
                                @click="bulkAction = 'graduate'"
                                :class="bulkAction === 'graduate' ? 'border-amber-500 bg-amber-50 text-amber-800 ring-2 ring-amber-500/20' : 'border-slate-200 bg-white text-slate-600'"
                                class="p-2.5 rounded-xl border text-left transition">
                            <div class="text-xs font-bold">Tandai Lulus</div>
                            <div class="text-[10px] opacity-80 mt-0.5">Bisa login, tidak bisa pinjam</div>
                        </button>
                        <button type="button"
                                @click="bulkAction = 'delete'"
                                :class="bulkAction === 'delete' ? 'border-rose-500 bg-rose-50 text-rose-800 ring-2 ring-rose-500/20' : 'border-slate-200 bg-white text-slate-600'"
                                class="p-2.5 rounded-xl border text-left transition">
                            <div class="text-xs font-bold">Hapus Akun</div>
                            <div class="text-[10px] opacity-80 mt-0.5">Nonaktif login (Keluar)</div>
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1.5">Pilih Angkatan</label>
                    <select name="angkatan" x-model="selectedAngkatan" required
                            class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 bg-white focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                        <option value="">-- Pilih Angkatan --</option>
                        @foreach($angkatanList as $item)
                            <option value="{{ $item }}">Angkatan {{ $item }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="bulkModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50">
                        Batal
                    </button>
                    <button type="submit"
                            class="px-4 py-2 rounded-xl text-white text-xs font-semibold transition"
                            :class="bulkAction === 'graduate' ? 'bg-amber-600 hover:bg-amber-700' : 'bg-rose-600 hover:bg-rose-700'"
                            x-text="bulkAction === 'graduate' ? 'Tandai Lulus Angkatan Ini' : 'Hapus Angkatan Ini'">
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
