<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-50">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Kiosk Presensi Mandiri - 24 Library | SMA Negeri 24 Bandung</title>

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="h-full font-sans antialiased text-slate-800 bg-slate-50 flex flex-col justify-between p-4 sm:p-6 lg:p-8 select-none"
      x-data="{
        email: '',
        password: '',
        showPassword: false,
        purpose: 'Membaca Buku / Referensi',
        purposeOpen: false,
        purposeOptions: [
            { value: 'Membaca Buku / Referensi', label: 'Membaca Buku / Referensi', desc: 'Baca di area perpustakaan' },
            { value: 'Meminjam / Mengembalikan Buku', label: 'Meminjam / Mengembalikan Buku', desc: 'Buka katalog peminjaman langsung' },
            { value: 'Mengerjakan Tugas', label: 'Mengerjakan Tugas', desc: 'Belajar mandiri / tugas sekolah' },
            { value: 'Diskusi Belajar Kelompok', label: 'Diskusi Belajar Kelompok', desc: 'Diskusi bersama teman' },
            { value: 'Lainnya', label: 'Lainnya', desc: 'Tuliskan keperluan khusus Anda' }
        ],
        otherPurpose: '',
        isLoading: false,
        totalToday: {{ $visitCountToday }},
        recentVisits: {{ json_encode($todayVisits->map(function($v) {
            return [
                'id' => $v->id,
                'name' => $v->user?->name ?? 'Tamu',
                'nis' => $v->user?->nis_nip ?? '-',
                'purpose' => $v->purpose,
                'time' => $v->created_at->format('H:i')
            ];
        })) }},
        currentTime: '',
        currentDate: '',

        // Navigation Tab ('presensi' | 'katalog')
        activeTab: 'presensi',

        // Kiosk Catalog & Borrowing State
        books: @js($initialBooks->items()),
        booksPagination: {
            current_page: {{ $initialBooks->currentPage() }},
            last_page: {{ $initialBooks->lastPage() }},
            total: {{ $initialBooks->total() }},
            has_more: {{ $initialBooks->hasMorePages() ? 'true' : 'false' }}
        },
        bookSearch: '',
        bookCategory: '',
        bookAvailability: '',
        isLoadingBooks: false,
        bookSearchTimer: null,

        borrowCart: [],
        showBorrowModal: false,
        borrowLogin: '',
        borrowPassword: '',
        showBorrowPassword: false,
        borrowLoanType: 'reguler',
        borrowQuantities: {},
        isBorrowing: false,
        borrowError: '',
        borrowSuccess: null,

        // Success Confirmation Modal
        showSuccessModal: false,
        successStudent: null,
        resetCountdown: 4,
        countdownTimer: null,

        // New Student Self-Registration Modal
        showRegisterModal: false,
        isRegistering: false,
        regError: '',
        regForm: {
            name: '',
            nis_nip: '',
            kelas: '',
            angkatan: '{{ date('Y') }}',
            email: '',
            phone: '',
            password: '',
            password_confirmation: ''
        },

        init() {
            this.updateClock();
            setInterval(() => this.updateClock(), 1000);
            @if(session('success'))
                this.$nextTick(() => {
                    if (window.Alpine && Alpine.store('toast')) {
                        Alpine.store('toast').notify(@js(session('success')), 'success');
                    }
                });
            @endif
            this.$nextTick(() => {
                this.$refs.emailInput.focus();
            });
        },

        updateClock() {
            const now = new Date();
            this.currentTime = now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
            this.currentDate = now.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
        },

        setPurpose(p) {
            this.purpose = p;
            this.$refs.emailInput.focus();
        },

        debouncedFetchBooks() {
            if (this.bookSearchTimer) clearTimeout(this.bookSearchTimer);
            this.bookSearchTimer = setTimeout(() => this.fetchKioskBooks(1), 300);
        },

        fetchKioskBooks(page = 1) {
            this.isLoadingBooks = true;
            const params = new URLSearchParams({ page });
            if (this.bookSearch.trim()) params.set('search', this.bookSearch.trim());
            if (this.bookCategory) params.set('category_id', this.bookCategory);
            if (this.bookAvailability) params.set('availability', this.bookAvailability);

            fetch('{{ route('kiosk.books') }}?' + params.toString(), {
                headers: { 'Accept': 'application/json' }
            })
            .then(res => res.json())
            .then(data => {
                this.books = data.books || [];
                this.booksPagination = data.pagination || { current_page: 1, last_page: 1, total: 0, has_more: false };
                this.isLoadingBooks = false;
            })
            .catch(() => {
                this.isLoadingBooks = false;
            });
        },

        isInBorrowCart(bookId) {
            return this.borrowCart.some(b => b.id === bookId);
        },

        toggleBorrowCart(book) {
            if (this.isInBorrowCart(book.id)) {
                this.borrowCart = this.borrowCart.filter(b => b.id !== book.id);
                delete this.borrowQuantities[book.id];
            } else {
                if (book.available_stock <= 0) return;
                if (this.borrowCart.length >= {{ \App\Http\Controllers\KioskController::MAX_BORROW_BOOKS }}) {
                    if (window.Alpine && Alpine.store('toast')) {
                        Alpine.store('toast').notify('Maksimal {{ \App\Http\Controllers\KioskController::MAX_BORROW_BOOKS }} judul buku dalam sekali pengajuan.', 'warning');
                    }
                    return;
                }
                this.borrowCart.push(book);
                this.borrowQuantities[book.id] = 1;
            }
        },

        openBorrowModal() {
            if (this.borrowCart.length === 0) return;
            this.borrowError = '';
            this.borrowSuccess = null;
            this.borrowLogin = '';
            this.borrowPassword = '';
            this.borrowLoanType = 'reguler';
            this.showBorrowModal = true;
        },

        closeBorrowModal() {
            this.showBorrowModal = false;
            this.borrowError = '';
            this.borrowLogin = '';
            this.borrowPassword = '';
        },

        get canUseClassLoan() {
            return this.borrowCart.length > 0 && this.borrowCart.every(b => b.category && b.category.is_bulk_loanable);
        },

        submitKioskBorrow() {
            if (!this.borrowLogin.trim() || !this.borrowPassword) {
                this.borrowError = 'Harap masukkan NISN/Email dan kata sandi siswa.';
                return;
            }

            this.isBorrowing = true;
            this.borrowError = '';

            fetch('{{ route('kiosk.loans') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content
                },
                body: JSON.stringify({
                    login: this.borrowLogin.trim(),
                    password: this.borrowPassword,
                    book_ids: this.borrowCart.map(b => b.id),
                    loan_type: this.borrowLoanType,
                    quantities: this.borrowQuantities
                })
            })
            .then(async res => {
                const data = await res.json();
                return { ok: res.ok, data };
            })
            .then(({ ok, data }) => {
                this.isBorrowing = false;
                if (ok && data.success) {
                    this.borrowSuccess = data.data;
                    this.borrowCart = [];
                    this.borrowQuantities = {};
                    this.borrowLogin = '';
                    this.borrowPassword = '';
                    this.fetchKioskBooks(this.booksPagination.current_page);
                    if (window.Alpine && Alpine.store('toast')) {
                        Alpine.store('toast').notify(data.message, 'success');
                    }
                } else {
                    if (data.errors) {
                        const firstKey = Object.keys(data.errors)[0];
                        this.borrowError = data.errors[firstKey][0];
                    } else {
                        this.borrowError = data.message || 'Gagal mengajukan peminjaman.';
                    }
                }
            })
            .catch(() => {
                this.isBorrowing = false;
                this.borrowError = 'Gagal menghubungi server perpustakaan.';
            });
        },

        closeSuccessModal() {
            if (this.countdownTimer) clearInterval(this.countdownTimer);
            this.showSuccessModal = false;
            this.successStudent = null;
            this.email = '';
            this.password = '';
            this.$nextTick(() => {
                this.$refs.emailInput.focus();
            });
        },

        submitCheckIn() {
            if (!this.email.trim() || !this.password) {
                Alpine.store('toast').notify('Harap masukkan email/NISN dan kata sandi akun Anda.', 'warning');
                (this.email.trim() ? this.$refs.passwordInput : this.$refs.emailInput).focus();
                return;
            }

            if (this.purpose === 'Lainnya' && !this.otherPurpose.trim()) {
                Alpine.store('toast').notify('Harap isi keperluan kunjungan lainnya.', 'warning');
                this.$nextTick(() => {
                    this.$refs.otherPurposeInput?.focus();
                });
                return;
            }

            this.isLoading = true;

            fetch('{{ route('kiosk.check-in') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    login: this.email.trim(),
                    email: this.email.trim(),
                    password: this.password,
                    purpose: this.purpose,
                    other_purpose: this.purpose === 'Lainnya' ? this.otherPurpose.trim() : null
                })
            })
            .then(res => res.json())
            .then(data => {
                this.isLoading = false;
                this.password = '';

                if (data.success) {
                    // Update antrean kunjungan
                    this.recentVisits.unshift(data.data);
                    if (this.recentVisits.length > 15) {
                        this.recentVisits.pop();
                    }
                    this.totalToday = data.data.total_today;

                    // Jika Pinjam Buku, arahkan langsung ke halaman katalog
                    if (data.redirect) {
                        Alpine.store('toast').notify(data.message + ' Mengarahkan ke katalog buku...', 'success');
                        setTimeout(() => {
                            window.location.href = data.redirect;
                        }, 1000);
                        return;
                    }

                    // Jika hanya Presensi, tampilkan modal konfirmasi dengan auto-reset
                    Alpine.store('toast').notify(data.message, 'success');
                    this.successStudent = data.data;
                    this.showSuccessModal = true;
                    this.resetCountdown = 4;

                    if (this.countdownTimer) clearInterval(this.countdownTimer);
                    this.countdownTimer = setInterval(() => {
                        this.resetCountdown--;
                        if (this.resetCountdown <= 0) {
                            this.closeSuccessModal();
                        }
                    }, 1000);
                } else {
                    Alpine.store('toast').notify(data.message || 'Email atau kata sandi salah.', 'error');
                    this.$refs.passwordInput.focus();
                }
            })
            .catch(() => {
                this.isLoading = false;
                this.password = '';
                Alpine.store('toast').notify('Gagal menghubungi server perpustakaan.', 'error');
                this.$refs.emailInput.focus();
            });
        },

        closeSuccessModal() {
            if (this.countdownTimer) {
                clearInterval(this.countdownTimer);
                this.countdownTimer = null;
            }
            this.showSuccessModal = false;
            this.successStudent = null;
            this.$nextTick(() => {
                this.$refs.emailInput.focus();
            });
        },

        openRegisterModal() {
            this.regError = '';
            this.showRegisterModal = true;
            this.$nextTick(() => {
                this.$refs.regNameInput.focus();
            });
        },

        closeRegisterModal() {
            this.showRegisterModal = false;
            this.regError = '';
            this.$nextTick(() => {
                this.$refs.emailInput.focus();
            });
        },

        submitRegistration() {
            this.isRegistering = true;
            this.regError = '';

            fetch('{{ route('kiosk.register') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(this.regForm)
            })
            .then(async res => {
                const data = await res.json();
                return { ok: res.ok, data };
            })
            .then(({ ok, data }) => {
                this.isRegistering = false;
                if (ok && data.success) {
                    if (window.Alpine && Alpine.store('toast')) {
                        Alpine.store('toast').notify(data.message, 'success');
                    }
                    this.email = this.regForm.nis_nip.trim();
                    this.password = this.regForm.password;
                    this.regForm = {
                        name: '',
                        nis_nip: '',
                        kelas: '',
                        angkatan: '{{ date('Y') }}',
                        email: '',
                        phone: '',
                        password: '',
                        password_confirmation: ''
                    };
                    this.showRegisterModal = false;
                    this.$nextTick(() => {
                        this.$refs.emailInput.focus();
                    });
                } else {
                    if (data.errors) {
                        const firstKey = Object.keys(data.errors)[0];
                        this.regError = data.errors[firstKey][0];
                    } else {
                        this.regError = data.message || 'Gagal mendaftar. Periksa kembali data Anda.';
                    }
                }
            })
            .catch(() => {
                this.isRegistering = false;
                this.regError = 'Gagal menghubungi server perpustakaan.';
            });
        }
      }">

    <!-- Top Header Navigation -->
    <header class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-5">
        <div class="flex items-center gap-3.5">
            <div class="w-12 h-12 rounded-2xl bg-white border border-slate-200 flex items-center justify-center p-1 shadow-sm overflow-hidden shrink-0">
                <img src="/images/logo-sman24.jpg" alt="Logo SMAN 24" class="w-full h-full object-contain">
            </div>
            <div>
                <h1 class="text-lg font-bold text-slate-900 tracking-tight leading-none">24 LIBRARY</h1>
                <p class="text-xs text-slate-500 mt-1">Presensi Kehadiran Siswa &bull; SMA Negeri 24 Bandung</p>
            </div>
        </div>

        <!-- Live Clock & Date Badge -->
        <div class="flex items-center gap-3 self-end sm:self-auto bg-white px-4 py-2.5 rounded-2xl border border-slate-200 shadow-xs">
            <div class="text-right">
                <div class="text-base font-bold text-slate-900 font-mono tracking-tight" x-text="currentTime + ' WIB'"></div>
                <div class="text-[11px] text-slate-500 font-medium" x-text="currentDate"></div>
            </div>
            <div class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></div>
        </div>
    </header>

    <!-- Top Tab Navigation -->
    <div class="max-w-7xl w-full mx-auto pt-5">
        <div class="inline-flex p-1 rounded-2xl bg-slate-200/70 border border-slate-200 gap-1">
            <button type="button"
                    @click="activeTab = 'presensi'"
                    :class="activeTab === 'presensi' ? 'bg-white text-[#1a4f8b] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    class="px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span>Presensi Kunjungan</span>
            </button>
            <button type="button"
                    @click="activeTab = 'katalog'"
                    :class="activeTab === 'katalog' ? 'bg-white text-[#1a4f8b] shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                    class="px-4 py-2 rounded-xl text-xs font-semibold transition flex items-center gap-2">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                </svg>
                <span>Katalog &amp; Pinjam Buku</span>
                <span x-show="borrowCart.length > 0"
                      x-cloak
                      x-text="borrowCart.length"
                      class="px-1.5 py-0.5 rounded-full bg-[#1a4f8b] text-white text-[10px] font-bold leading-none"></span>
            </button>
        </div>
    </div>

    <!-- Main Interactive Grid (Tab 1: Presensi) -->
    <main x-show="activeTab === 'presensi'" class="my-auto py-6 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start max-w-7xl w-full mx-auto">
        <!-- Left: Form Check-in -->
        <div class="lg:col-span-6 bg-white rounded-3xl p-6 sm:p-8 border border-slate-200 shadow-sm space-y-6">
            <div>
                <h2 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">Presensi Mandiri Siswa</h2>
                <p class="text-xs text-slate-500 mt-1">Masukkan email atau NISN & kata sandi akun untuk mencatat kehadiran secara sah.</p>
            </div>

            <form @submit.prevent="submitCheckIn()" class="space-y-4">
                <!-- Email or NISN Input -->
                <div>
                    <label for="kiosk-email" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                        Email atau NISN Siswa
                    </label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 12a4 4 0 10-8 0 4 4 0 008 0zm0 0v1.5a2.5 2.5 0 005 0V12a9 9 0 10-9 9m4.5-1.206a8.959 8.959 0 01-4.5 1.206" />
                            </svg>
                        </div>
                        <input type="text"
                               id="kiosk-email"
                               name="email"
                               x-ref="emailInput"
                               x-model="email"
                               required
                               placeholder="Contoh: 2024101 atau nama@siswa.perpusdupat.sch.id"
                               class="w-full pl-10 pr-4 py-3 rounded-xl border border-slate-200 text-sm font-medium text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none transition bg-slate-50/70 hover:bg-white focus:bg-white">
                    </div>
                </div>

                <!-- Password Input -->
                <div>
                    <label for="kiosk-password" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                        Kata Sandi Akun
                    </label>
                    <div class="relative">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                        </div>
                        <input :type="showPassword ? 'text' : 'password'"
                               id="kiosk-password"
                               name="password"
                               x-ref="passwordInput"
                               x-model="password"
                               required
                               placeholder="••••••••"
                               class="w-full pl-10 pr-10 py-3 rounded-xl border border-slate-200 text-sm font-medium text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none transition bg-slate-50/70 hover:bg-white focus:bg-white">
                        <button type="button"
                                @click="showPassword = !showPassword"
                                class="absolute inset-y-0 right-0 pr-3.5 flex items-center text-slate-400 hover:text-slate-700 transition">
                            <svg x-show="!showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg>
                            <svg x-show="showPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="display: none;">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Purpose Selector (Custom Dropdown) -->
                <div>
                    <label class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                        Tujuan Kunjungan
                    </label>
                    <div class="relative" @click.outside="purposeOpen = false" @keydown.escape.window="purposeOpen = false">
                        <button type="button"
                                @click="purposeOpen = !purposeOpen"
                                :class="purposeOpen ? 'ring-2 ring-[#1a4f8b]/20 border-[#1a4f8b] bg-white' : 'border-slate-200 bg-slate-50/70 hover:bg-white'"
                                class="w-full pl-10 pr-10 py-3 rounded-xl border text-left transition flex items-center justify-between outline-none">
                            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-[#1a4f8b]">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                                </svg>
                            </div>
                            <span class="text-sm font-medium text-slate-900 truncate" x-text="purpose"></span>
                            <div class="absolute inset-y-0 right-0 pr-3.5 flex items-center pointer-events-none text-slate-400">
                                <svg class="w-4 h-4 transition-transform duration-200" :class="purposeOpen ? 'rotate-180 text-[#1a4f8b]' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
                                </svg>
                            </div>
                        </button>

                        <div x-cloak
                             x-show="purposeOpen"
                             x-transition:enter="transition ease-out duration-150"
                             x-transition:enter-start="opacity-0 -translate-y-1 scale-[0.98]"
                             x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                             x-transition:leave="transition ease-in duration-100"
                             x-transition:leave-start="opacity-100 translate-y-0 scale-100"
                             x-transition:leave-end="opacity-0 -translate-y-1 scale-[0.98]"
                             class="absolute left-0 right-0 mt-2 bg-white rounded-2xl border border-slate-200 shadow-xl shadow-slate-900/10 py-1.5 z-40 overflow-hidden">
                            <template x-for="opt in purposeOptions" :key="opt.value">
                                <button type="button"
                                        @click="purpose = opt.value; purposeOpen = false; if (opt.value === 'Lainnya') { $nextTick(() => $refs.otherPurposeInput?.focus()); } else { otherPurpose = ''; }"
                                        :class="purpose === opt.value ? 'bg-blue-50/90 text-[#1a4f8b]' : 'text-slate-700 hover:bg-slate-50'"
                                        class="w-full px-4 py-2.5 text-left flex items-center justify-between gap-3 transition">
                                    <div class="min-w-0">
                                        <div class="text-xs font-semibold leading-tight" x-text="opt.label"></div>
                                        <div class="text-[10px] mt-0.5" :class="purpose === opt.value ? 'text-[#1a4f8b]/75' : 'text-slate-400'" x-text="opt.desc"></div>
                                    </div>
                                    <svg x-show="purpose === opt.value" class="w-4 h-4 text-[#1a4f8b] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                    </svg>
                                </button>
                            </template>
                        </div>
                    </div>

                    <div x-cloak x-show="purpose === 'Lainnya'" x-transition class="mt-3">
                        <label for="kiosk-other-purpose" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1.5">
                            Keperluan Lainnya <span class="text-rose-500">*</span>
                        </label>
                        <input type="text"
                               id="kiosk-other-purpose"
                               x-ref="otherPurposeInput"
                               x-model="otherPurpose"
                               :required="purpose === 'Lainnya'"
                               maxlength="80"
                               placeholder="Tuliskan keperluan kunjungan Anda..."
                               class="w-full px-4 py-3 rounded-xl border border-slate-200 text-sm font-medium text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none transition bg-slate-50/70 hover:bg-white focus:bg-white">
                    </div>
                </div>

                <!-- Submit Button -->
                <button type="submit"
                        :disabled="isLoading"
                        class="w-full py-3.5 px-6 rounded-xl bg-[#1a4f8b] hover:bg-[#153e75] active:scale-[0.99] disabled:opacity-70 text-white font-semibold text-sm shadow-md shadow-blue-900/15 transition flex items-center justify-center gap-2.5">
                    <span x-show="isLoading" class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                    <span x-text="isLoading ? 'Memverifikasi...' : 'Konfirmasi Kehadiran Sekarang'"></span>
                    <svg x-show="!isLoading" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                    </svg>
                </button>
            </form>

            <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-[11px] text-slate-400">
                <span>Gunakan akun yang sama dengan Portal Siswa.</span>
                <a href="{{ route('register', ['from' => 'kiosk']) }}"
                   class="font-semibold text-[#1a4f8b] hover:text-[#102a54] hover:underline text-left sm:text-right transition">
                    Siswa Baru? Daftar Akun Mandiri &rarr;
                </a>
            </div>
        </div>

        <!-- Right: Real-time Visitor Stream -->
        <div class="lg:col-span-6 bg-white rounded-3xl p-6 sm:p-8 border border-slate-200 shadow-sm space-y-5">
            <div class="flex items-center justify-between pb-3.5 border-b border-slate-100">
                <div>
                    <h3 class="text-base font-bold text-slate-900 tracking-tight">Antrean Kunjungan Terkini</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Daftar kehadiran siswa hari ini secara real-time</p>
                </div>
                <div class="text-right">
                    <span class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider block">Total Hari Ini</span>
                    <div class="text-xl font-bold text-[#1a4f8b]" x-text="totalToday + ' Siswa'"></div>
                </div>
            </div>

            <!-- List of visitors -->
            <div class="divide-y divide-slate-100 max-h-[380px] overflow-y-auto pr-1">
                <template x-for="item in recentVisits" :key="item.id">
                    <div class="py-3 flex items-center justify-between hover:bg-slate-50 rounded-xl px-2 transition">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-blue-50 text-[#1a4f8b] font-bold text-xs uppercase flex items-center justify-center border border-blue-100 shrink-0">
                                <span x-text="item.name ? item.name.substring(0, 2) : 'S'"></span>
                            </div>
                            <div>
                                <div class="text-xs font-semibold text-slate-900 truncate" x-text="item.name"></div>
                                <div class="text-[11px] text-slate-400 font-mono">NISN: <span x-text="item.nis"></span></div>
                            </div>
                        </div>

                        <div class="text-right">
                            <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold border"
                                  :class="item.purpose && item.purpose.toLowerCase().includes('pinjam') ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-800 border-emerald-200'"
                                  x-text="item.purpose"></span>
                            <div class="text-[10px] text-slate-400 font-mono mt-0.5" x-text="item.time + ' WIB'"></div>
                        </div>
                    </div>
                </template>

                <template x-if="recentVisits.length === 0">
                    <div class="py-12 text-center text-xs text-slate-400">
                        Belum ada siswa yang presensi hari ini. Jadilah yang pertama!
                    </div>
                </template>
            </div>
        </div>
    </main>

    <!-- Tab 2: Katalog & Pinjam Buku -->
    <section x-cloak x-show="activeTab === 'katalog'" class="my-auto py-6 max-w-7xl w-full mx-auto space-y-5">
        <!-- Search & Filter Bar -->
        <div class="bg-white rounded-3xl p-5 border border-slate-200 shadow-sm flex flex-col md:flex-row gap-3 items-stretch md:items-center justify-between">
            <div class="relative flex-1">
                <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <input type="text"
                       x-model="bookSearch"
                       @input="debouncedFetchBooks()"
                       placeholder="Cari judul buku, penulis, penerbit, atau ISBN..."
                       class="w-full pl-10 pr-4 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 placeholder:text-slate-400 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none bg-slate-50/70 hover:bg-white focus:bg-white transition">
            </div>

            <div class="flex flex-wrap sm:flex-nowrap items-center gap-2.5">
                <select x-model="bookCategory"
                        @change="fetchKioskBooks(1)"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-700 bg-slate-50/70 hover:bg-white focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    <option value="">Semua Kategori</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}">{{ $category->code }} - {{ $category->name }}</option>
                    @endforeach
                </select>

                <select x-model="bookAvailability"
                        @change="fetchKioskBooks(1)"
                        class="px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-700 bg-slate-50/70 hover:bg-white focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    <option value="">Semua Status</option>
                    <option value="available">Tersedia</option>
                    <option value="out_of_stock">Stok Habis</option>
                </select>

                <button type="button"
                        x-show="borrowCart.length > 0"
                        @click="openBorrowModal()"
                        class="px-4 py-2.5 rounded-xl bg-[#1a4f8b] hover:bg-[#153e75] text-white text-xs font-semibold transition flex items-center gap-2 shadow-sm shrink-0">
                    <span>Ajukan Pinjam</span>
                    <span class="px-1.5 py-0.5 rounded-full bg-white/20 text-[10px] font-bold" x-text="borrowCart.length + '/{{ \App\Http\Controllers\KioskController::MAX_BORROW_BOOKS }}'"></span>
                </button>
            </div>
        </div>

        <!-- Books Grid -->
        <div x-show="isLoadingBooks" class="py-12 text-center text-xs text-slate-500">
            Memuat katalog buku...
        </div>

        <div x-show="!isLoadingBooks" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
            <template x-for="book in books" :key="book.id">
                <div class="bg-white rounded-xl border border-[#e2e8f0] overflow-hidden flex flex-col justify-between shadow-xs hover:shadow-md transition group">
                    <!-- Top Section: Visual Cover + Meta Info -->
                    <div class="p-3.5 sm:p-4">
                        <div class="flex gap-3 sm:gap-3.5">
                            <!-- Book Cover with Fallback -->
                            <div class="relative shrink-0 w-16 sm:w-20 aspect-[2/3] rounded-lg overflow-hidden shadow-xs border border-[#e2e8f0] bg-gray-50">
                                <template x-if="book.cover_url">
                                    <img :src="book.cover_url"
                                         :alt="'Sampul ' + book.title"
                                         loading="lazy"
                                         class="w-full h-full object-cover group-hover:scale-105 transition duration-300">
                                </template>
                                <template x-if="!book.cover_url">
                                    <div class="w-full h-full bg-[#102a54] text-white flex flex-col items-center justify-center p-1 text-center group-hover:bg-[#1a4f8b] transition duration-300">
                                        <span class="text-[8px] font-mono text-amber-300 font-bold uppercase tracking-wider">DUPAT</span>
                                        <svg class="w-5 h-5 text-blue-200 mt-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253" />
                                        </svg>
                                    </div>
                                </template>
                                <div class="absolute top-1 left-1">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-mono font-bold bg-[#102a54]/80 text-white backdrop-blur-xs"
                                          x-text="book.category ? book.category.code : 'GEN'"></span>
                                </div>
                            </div>

                            <!-- Book Metadata -->
                            <div class="flex-1 min-w-0 space-y-1">
                                <span class="text-[10px] font-medium text-gray-400 uppercase tracking-wider block truncate"
                                      x-text="book.category ? book.category.name : 'Umum'"></span>
                                <h4 class="font-bold text-xs sm:text-sm text-gray-900 leading-snug line-clamp-2 group-hover:text-[#1a4f8b] transition"
                                    :title="book.title"
                                    x-text="book.title"></h4>
                                <p class="text-xs text-gray-600 truncate" x-text="book.author || 'Anonim'"></p>
                                <p x-show="book.sinopsis" class="text-[11px] text-gray-500 line-clamp-2 italic mt-1" x-text="book.sinopsis"></p>
                                <div class="pt-1 text-[11px] text-gray-500 space-y-0.5">
                                    <div class="font-mono text-[10px] text-gray-400" x-show="book.isbn" x-text="'ISBN: ' + book.isbn"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer: Stock & Borrow Action -->
                    <div class="p-2.5 sm:p-3.5 bg-[#e2e8f0]/25 border-t border-[#e2e8f0] flex items-center justify-between gap-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold border"
                              :class="book.available_stock > 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-rose-50 text-rose-700 border-rose-200'"
                              x-text="book.available_stock > 0 ? ('Tersedia: ' + book.available_stock + '/' + book.total_stock) : 'Stok Habis'"></span>
                        <button type="button"
                                @click="toggleBorrowCart(book)"
                                :disabled="book.available_stock <= 0"
                                :class="isInBorrowCart(book.id)
                                    ? 'bg-emerald-50 text-emerald-700 border-emerald-300 hover:bg-emerald-100'
                                    : (book.available_stock > 0
                                        ? 'bg-[#1a4f8b] text-white border-[#1a4f8b] hover:bg-[#153e75]'
                                        : 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed')"
                                class="px-3 py-1.5 rounded-lg border text-xs font-semibold transition flex items-center gap-1.5 shrink-0">
                            <span x-text="isInBorrowCart(book.id) ? '✓ Dipilih' : (book.available_stock > 0 ? '+ Pinjam' : 'Habis')"></span>
                        </button>
                    </div>
                </div>
            </template>
        </div>

        <div x-show="!isLoadingBooks && books.length === 0" class="bg-white rounded-2xl border border-slate-200 py-12 text-center text-xs text-slate-400">
            Tidak ada buku yang sesuai dengan pencarian.
        </div>

        <!-- Pagination -->
        <div x-show="booksPagination.last_page > 1" class="flex items-center justify-between bg-white rounded-2xl px-4 py-3 border border-slate-200 text-xs">
            <button type="button"
                    @click="fetchKioskBooks(booksPagination.current_page - 1)"
                    :disabled="booksPagination.current_page <= 1"
                    class="px-3 py-1.5 rounded-lg border border-slate-200 font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed">
                &larr; Sebelumnya
            </button>
            <span class="text-slate-500">
                Halaman <span class="font-semibold text-slate-900" x-text="booksPagination.current_page"></span> dari <span class="font-semibold text-slate-900" x-text="booksPagination.last_page"></span>
            </span>
            <button type="button"
                    @click="fetchKioskBooks(booksPagination.current_page + 1)"
                    :disabled="!booksPagination.has_more"
                    class="px-3 py-1.5 rounded-lg border border-slate-200 font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-40 disabled:cursor-not-allowed">
                Berikutnya &rarr;
            </button>
        </div>
    </section>

    <!-- Kiosk Self-Service Borrow Confirmation Modal -->
    <div x-cloak
         x-show="showBorrowModal"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity duration-200"
         @keydown.escape.window="closeBorrowModal()">
        <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-slate-200 relative max-h-[92vh] overflow-y-auto"
             @click.stop>
            <div class="flex items-start justify-between mb-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-blue-50 border border-blue-200 text-[#1a4f8b] text-[11px] font-semibold mb-1.5">
                        Peminjaman Mandiri Kiosk
                    </span>
                    <h3 class="text-lg font-bold text-slate-900">Konfirmasi Pinjam Buku</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Masukkan NISN/Email &amp; kata sandi Anda untuk mengajukan pinjaman (tanpa login permanen).</p>
                </div>
                <button type="button" @click="closeBorrowModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <!-- Success State -->
            <template x-if="borrowSuccess">
                <div class="p-5 rounded-2xl bg-emerald-50 border border-emerald-200 text-center space-y-3">
                    <div class="w-12 h-12 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center mx-auto">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                        </svg>
                    </div>
                    <h4 class="text-base font-bold text-emerald-900">Pengajuan Berhasil!</h4>
                    <p class="text-xs text-emerald-800">
                        Struk <span class="font-mono font-bold" x-text="borrowSuccess.receipt_number"></span> atas nama <span class="font-semibold" x-text="borrowSuccess.borrower_name"></span> telah dibuat.
                        Jatuh tempo: <span class="font-semibold" x-text="borrowSuccess.due_date"></span>.
                    </p>
                    <p class="text-[11px] text-emerald-700">Silakan konfirmasi ke petugas perpustakaan untuk mengambil buku.</p>
                    <button type="button" @click="closeBorrowModal()" class="w-full py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white text-xs font-semibold transition">
                        Selesai
                    </button>
                </div>
            </template>

            <!-- Borrow Form -->
            <template x-if="!borrowSuccess">
                <form @submit.prevent="submitKioskBorrow()" class="space-y-4">
                    <div x-show="borrowError" x-cloak class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium" x-text="borrowError"></div>

                    <!-- Selected Books List -->
                    <div class="bg-slate-50 rounded-2xl p-3 border border-slate-200 space-y-2 max-h-40 overflow-y-auto">
                        <div class="text-[11px] font-semibold text-slate-600 uppercase tracking-wider">Buku Dipilih (<span x-text="borrowCart.length"></span>)</div>
                        <template x-for="item in borrowCart" :key="item.id">
                            <div class="flex items-center justify-between gap-2 text-xs bg-white px-3 py-2 rounded-xl border border-slate-200/80">
                                <span class="font-medium text-slate-800 truncate" x-text="item.title"></span>
                                <div class="flex items-center gap-2 shrink-0">
                                    <input x-show="borrowLoanType === 'kelas'"
                                           type="number"
                                           min="1"
                                           :max="item.available_stock"
                                           x-model.number="borrowQuantities[item.id]"
                                           class="w-16 px-2 py-1 rounded-lg border border-slate-200 text-xs text-center font-mono">
                                    <button type="button" @click="toggleBorrowCart(item)" class="text-rose-500 hover:text-rose-700 text-xs font-semibold">&times;</button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="canUseClassLoan" class="flex items-center gap-3 text-xs">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" x-model="borrowLoanType" value="reguler" class="text-[#1a4f8b]">
                            <span>Pinjam Pribadi (1 buku)</span>
                        </label>
                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                            <input type="radio" x-model="borrowLoanType" value="kelas" class="text-[#1a4f8b]">
                            <span>Pinjam Satu Kelas (Banyak)</span>
                        </label>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">NISN atau Email Siswa <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="borrowLogin" required placeholder="Contoh: 2024101 atau siswa@email.com"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kata Sandi <span class="text-rose-500">*</span></label>
                        <div class="relative">
                            <input :type="showBorrowPassword ? 'text' : 'password'" x-model="borrowPassword" required placeholder="Masukkan kata sandi akun Anda"
                                   class="w-full px-3.5 pr-10 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                            <button type="button" @click="showBorrowPassword = !showBorrowPassword"
                                    class="absolute inset-y-0 right-0 pr-3 flex items-center text-slate-400 hover:text-slate-700">
                                <svg x-show="!showBorrowPassword" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="showBorrowPassword" x-cloak class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l18 18" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div class="pt-2 flex items-center justify-end gap-2">
                        <button type="button" @click="closeBorrowModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50 transition">
                            Batal
                        </button>
                        <button type="submit" :disabled="isBorrowing"
                                class="px-5 py-2.5 rounded-xl bg-[#1a4f8b] hover:bg-[#153e75] disabled:opacity-60 text-white text-xs font-semibold transition flex items-center gap-2">
                            <span x-show="isBorrowing" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                            <span x-text="isBorrowing ? 'Memproses...' : 'Ajukan Pinjaman'"></span>
                        </button>
                    </div>
                </form>
            </template>
        </div>
    </div>

    <!-- Success Confirmation Modal -->
    <div x-cloak x-show="showSuccessModal"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity duration-200"
         @keydown.escape.window="closeSuccessModal()">
        <div class="bg-white rounded-3xl max-w-md w-full p-6 sm:p-8 shadow-2xl border border-emerald-100 text-center relative animate-in fade-in zoom-in-95 duration-200">
            <!-- Green Verification Check Icon -->
            <div class="w-16 h-16 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center mx-auto mb-4 ring-8 ring-emerald-50">
                <svg class="w-8 h-8" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                </svg>
            </div>

            <div class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold mb-2">
                <span>Presensi Berhasil Terverifikasi</span>
            </div>

            <h3 class="text-xl font-bold text-slate-900 tracking-tight" x-text="successStudent ? 'Selamat Datang, ' + successStudent.name + '!' : 'Selamat Datang!'"></h3>
            <p class="text-xs text-slate-500 mt-1">Kehadiran fisik Anda di perpustakaan telah sah dicatat dalam log kunjungan.</p>

            <!-- Visitor Details Card -->
            <div class="mt-5 p-4 rounded-2xl bg-slate-50 border border-slate-200/80 text-left space-y-2 text-xs">
                <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                    <span class="text-slate-500">Nomor Induk Siswa Nasional (NISN)</span>
                    <span class="font-mono font-semibold text-slate-900" x-text="successStudent?.nis"></span>
                </div>
                <div class="flex items-center justify-between pb-2 border-b border-slate-200">
                    <span class="text-slate-500">Aktivitas Dipilih</span>
                    <span class="font-semibold text-[#1a4f8b]" x-text="successStudent?.purpose"></span>
                </div>
                <div class="flex items-center justify-between">
                    <span class="text-slate-500">Waktu Presensi</span>
                    <span class="font-mono font-medium text-slate-700" x-text="(successStudent?.time || '') + ' WIB'"></span>
                </div>
            </div>

            <!-- Auto Close Countdown Banner -->
            <div class="mt-6 flex flex-col sm:flex-row items-center gap-3">
                <button type="button"
                        @click="closeSuccessModal()"
                        class="w-full py-3 px-4 rounded-xl bg-[#102a54] hover:bg-[#1a4f8b] text-white font-medium text-xs transition flex items-center justify-center gap-2 shadow-sm">
                    <span>Selesai / Siswa Selanjutnya</span>
                    <span class="text-[11px] opacity-75 font-mono" x-text="'(' + resetCountdown + 's)'"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- New Student Self-Registration Modal -->
    <div x-cloak
         x-show="showRegisterModal"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs transition-opacity duration-200"
         @keydown.escape.window="closeRegisterModal()">
        <div class="bg-white rounded-3xl max-w-lg w-full p-6 sm:p-7 shadow-2xl border border-slate-200 relative max-h-[92vh] overflow-y-auto"
             @click.stop>
            <div class="flex items-start justify-between mb-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-blue-50 border border-blue-200 text-[#1a4f8b] text-[11px] font-semibold mb-1.5">
                        Pendaftaran Siswa Baru
                    </span>
                    <h3 class="text-lg font-bold text-slate-900">Daftar Akun Mandiri</h3>
                    <p class="text-xs text-slate-500 mt-0.5">Setelah mendaftar, akun langsung aktif untuk presensi &amp; peminjaman.</p>
                </div>
                <button type="button" @click="closeRegisterModal()" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            <div x-show="regError" x-cloak class="mb-4 p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-xs font-medium" x-text="regError"></div>

            <form @submit.prevent="submitRegistration()" class="space-y-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                    <input type="text" x-ref="regNameInput" x-model="regForm.name" required placeholder="Contoh: Ahmad Pratama"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">NISN <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="regForm.nis_nip" required placeholder="Contoh: 2026101"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kelas <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="regForm.kelas" required placeholder="Contoh: X-1"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Angkatan / Tahun Masuk <span class="text-rose-500">*</span></label>
                        <input type="text" x-model="regForm.angkatan" required placeholder="Contoh: {{ date('Y') }}"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs font-mono text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">No. HP <span class="text-slate-400 font-normal">(Opsional)</span></label>
                        <input type="tel" x-model="regForm.phone" placeholder="0812..."
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Email <span class="text-slate-400 font-normal">(Opsional)</span></label>
                    <input type="email" x-model="regForm.email" placeholder="nama@email.com"
                           class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Kata Sandi <span class="text-rose-500">*</span></label>
                        <input type="password" x-model="regForm.password" required placeholder="Minimal 8 karakter"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700 mb-1">Ulangi Kata Sandi <span class="text-rose-500">*</span></label>
                        <input type="password" x-model="regForm.password_confirmation" required placeholder="Ulangi kata sandi"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 text-xs text-slate-900 focus:ring-2 focus:ring-[#1a4f8b]/20 focus:border-[#1a4f8b] outline-none">
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <button type="button" @click="closeRegisterModal()" class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-medium text-slate-600 hover:bg-slate-50 transition">
                        Batal
                    </button>
                    <button type="submit" :disabled="isRegistering"
                            class="px-5 py-2.5 rounded-xl bg-[#1a4f8b] hover:bg-[#153e75] disabled:opacity-60 text-white text-xs font-semibold transition flex items-center gap-2">
                        <span x-show="isRegistering" class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                        <span x-text="isRegistering ? 'Mendaftarkan...' : 'Daftar & Lanjut Presensi'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Global Toast for Kiosk Notifications -->
    <div x-cloak x-show="$store.toast && $store.toast.show" x-transition class="fixed top-8 left-1/2 -translate-x-1/2 z-50 max-w-md w-full px-4">
        <div class="rounded-xl shadow-xl p-4 flex items-center justify-between border"
             :class="{
                'bg-emerald-50 text-emerald-800 border-emerald-200': $store.toast.type === 'success',
                'bg-rose-50 text-rose-800 border-rose-200': $store.toast.type === 'error',
                'bg-amber-50 text-amber-800 border-amber-200': $store.toast.type === 'warning',
                'bg-[#1a4f8b] text-white border-[#153e75]': $store.toast.type === 'info'
             }">
            <div class="flex items-center gap-3">
                <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <div class="text-xs font-semibold" x-text="$store.toast.message"></div>
            </div>
            <button @click="$store.toast.close()" class="p-1 rounded text-white/80 hover:text-white">&times;</button>
        </div>
    </div>

    <!-- Kiosk Footer -->
    <footer class="border-t border-slate-200 pt-4 flex flex-col sm:flex-row items-center justify-between text-xs text-slate-400 gap-2">
        <div>
            Perpustakaan Digital SMA Negeri 24 Bandung
        </div>
        <div>
            Tekan <kbd class="px-1.5 py-0.5 bg-slate-200 text-slate-700 rounded border border-slate-300 text-[10px] font-mono">F11</kbd> untuk Layar Penuh
        </div>
    </footer>
</body>
</html>
