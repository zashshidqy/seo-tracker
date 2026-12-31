@extends('layouts.guest')

@section('title', 'Daftar Akun')

@section('content')
    <div class="nb-auth-card">
        <div class="nb-card">
            <div class="nb-card-header nb-card-header-accent">
                <div class="d-flex align-items-center gap-3">
                    <x-nb.brand-logo size="lg" />
                    <div class="min-w-0">
                        <h1 class="nb-card-title fs-5 mb-0">Buat Akun {{ config('app.name', 'SEO TRACKER') }}</h1>
                        <div class="small fw-semibold">
                            Free Trial {{ $trialDays ?? 7 }} Hari &middot; Hingga {{ $trialMaxArticles ?? 10 }} Artikel
                        </div>
                    </div>
                </div>
            </div>

            <div class="nb-card-body">
                @if (session('error'))
                    <div class="nb-alert nb-alert-fail mb-3" role="alert">
                        <i class="bi bi-exclamation-octagon-fill flex-shrink-0" aria-hidden="true"></i>
                        <span>{{ session('error') }}</span>
                    </div>
                @endif

                <form method="POST" action="{{ route('register.store') }}" data-submit-lock novalidate>
                    @csrf
                    <input type="hidden" name="phone_field_present" value="1">
                    <input type="hidden" name="plan_interest" value="{{ old('plan_interest', $planInterest ?? 'free_trial') }}">
                    <input type="hidden" name="registration_source" value="{{ old('registration_source', $registrationSource ?? 'organic_web') }}">

                    <div class="mb-3">
                        <label for="name" class="nb-label">Nama Lengkap</label>
                        <input
                            id="name"
                            type="text"
                            name="name"
                            value="{{ old('name') }}"
                            class="form-control nb-input @error('name') is-invalid @enderror"
                            required
                            autofocus
                            autocomplete="name"
                            placeholder="Nama lengkap Anda"
                        >
                        @error('name')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="company_name" class="nb-label">Nama Perusahaan</label>
                        <input
                            id="company_name"
                            type="text"
                            name="company_name"
                            value="{{ old('company_name') }}"
                            class="form-control nb-input @error('company_name') is-invalid @enderror"
                            autocomplete="organization"
                            placeholder="PT Contoh Teknologi Indonesia"
                        >
                        @error('company_name')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="email" class="nb-label">Email Kerja</label>
                        <input
                            id="email"
                            type="email"
                            name="email"
                            value="{{ old('email') }}"
                            class="form-control nb-input @error('email') is-invalid @enderror"
                            required
                            autocomplete="email"
                            placeholder="nama@perusahaan.com"
                        >
                        @error('email')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="phone_number" class="nb-label">Nomor Telepon Aktif</label>
                        <div class="input-group nb-phone-group">
                            <select
                                id="phone_country_code"
                                name="phone_country_code"
                                class="form-select nb-input flex-grow-0"
                                style="max-width: 118px;"
                                aria-label="Kode negara telepon"
                            >
                                @foreach (($countryCodes ?? ['+62' => 'Indonesia (+62)']) as $code => $label)
                                    <option value="{{ $code }}" @selected(old('phone_country_code', '+62') === $code)>
                                        {{ $code }}
                                    </option>
                                @endforeach
                            </select>
                            <input
                                id="phone_number"
                                type="tel"
                                name="phone_number"
                                value="{{ old('phone_number') }}"
                                class="form-control nb-input @error('phone_number') is-invalid @enderror"
                                required
                                autocomplete="tel-national"
                                inputmode="tel"
                                placeholder="812 3456 7890"
                            >
                        </div>
                        <div class="form-text small">Digunakan untuk keamanan akun dan bantuan onboarding (otomatis dinormalisasi ke format E.164).</div>
                        @error('phone_number')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password" class="nb-label">Password</label>
                        <input
                            id="password"
                            type="password"
                            name="password"
                            class="form-control nb-input @error('password') is-invalid @enderror"
                            required
                            autocomplete="new-password"
                            placeholder="Minimal 8 karakter"
                        >
                        @error('password')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-3">
                        <label for="password_confirmation" class="nb-label">Konfirmasi Password</label>
                        <input
                            id="password_confirmation"
                            type="password"
                            name="password_confirmation"
                            class="form-control nb-input"
                            required
                            autocomplete="new-password"
                            placeholder="Ulangi password"
                        >
                    </div>

                    <div class="mb-3 form-check">
                        <input
                            id="accept_terms"
                            type="checkbox"
                            name="accept_terms"
                            value="1"
                            class="form-check-input nb-checkbox @error('accept_terms') is-invalid @enderror"
                            @checked(old('accept_terms'))
                            required
                        >
                        <label for="accept_terms" class="form-check-label small">
                            Saya menyetujui
                            <a href="{{ route('legal.terms') }}" target="_blank" class="fw-semibold text-decoration-underline">Ketentuan Layanan</a>
                            dan
                            <a href="{{ route('legal.privacy') }}" target="_blank" class="fw-semibold text-decoration-underline">Kebijakan Privasi</a>
                            (wajib untuk transaksi &amp; keamanan akun).
                        </label>
                        @error('accept_terms')
                            <div class="nb-error-text" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="mb-4 form-check">
                        <input
                            id="marketing_consent"
                            type="checkbox"
                            name="marketing_consent"
                            value="1"
                            class="form-check-input nb-checkbox"
                            @checked(old('marketing_consent'))
                        >
                        <label for="marketing_consent" class="form-check-label small text-muted">
                            Saya bersedia menerima informasi promo, update fitur, dan penawaran produk SEO TRACKER melalui email atau WhatsApp/telepon. <em>(Opsional — dapat dicabut kapan saja melalui Profil.)</em>
                        </label>
                    </div>

                    <button type="submit" class="btn-nb btn-nb-primary w-100 py-2" data-loading-text="Membuat akun...">
                        <i class="bi bi-person-plus-fill" aria-hidden="true"></i>
                        <span>Daftar &amp; Mulai Free Trial {{ $trialDays ?? 7 }} Hari</span>
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top border-dark text-center small">
                    Sudah memiliki akun?
                    <a href="{{ route('login') }}" class="fw-bold text-decoration-underline">Masuk di sini</a>
                </div>
            </div>
        </div>
    </div>
@endsection
