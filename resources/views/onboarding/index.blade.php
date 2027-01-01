@extends('layouts.app')

@section('title', 'Onboarding Perusahaan')

@section('content')
    <div class="mx-auto" style="max-width: 860px;">
        <div class="mb-4">
            <h1 class="h4 fw-bold mb-1">Selamat Datang di {{ config('app.name', 'SEO TRACKER') }}</h1>
            <p class="small text-muted mb-0">Selesaikan 4 langkah cepat berikut agar website perusahaan Anda siap dipantau.</p>
        </div>

        @if (session('duplicate_company_warning'))
            <x-nb.alert variant="warning" title="Perhatian: Kemungkinan Nama Perusahaan Serupa" class="mb-4">
                <p class="small mb-2">{{ session('duplicate_company_warning') }}</p>
                <a href="{{ route('company.verification.index') }}" class="btn-nb btn-nb-sm">Ajukan Verifikasi Perusahaan / Klaim Identitas</a>
            </x-nb.alert>
        @endif

        @if (session('domain_conflict_domain'))
            <x-nb.alert variant="warning" title="Domain Sudah Terdaftar di Workspace Lain" class="mb-4">
                <p class="small mb-2">Domain <code>{{ session('domain_conflict_domain') }}</code> tidak dipindahkan otomatis. Jika perusahaan Anda pemilik resmi domain tersebut, ajukan klaim kepemilikan untuk ditinjau Master Admin.</p>
                <a href="{{ route('company.verification.index', ['claim_type' => 'website_claim', 'claim_domain' => session('domain_conflict_domain')]) }}" class="btn-nb btn-nb-sm btn-nb-primary">Ajukan Klaim Website</a>
                <a href="{{ route('company.verification.index', ['claim_type' => 'access_request', 'claim_domain' => session('domain_conflict_domain')]) }}" class="btn-nb btn-nb-sm ms-1">Minta Akses</a>
            </x-nb.alert>
        @endif

        <div class="row g-2 mb-4">
            @php
                $steps = [
                    1 => '1. Profil Perusahaan',
                    2 => '2. Free Trial / Paket',
                    3 => '3. Tambah Website',
                    4 => '4. Verifikasi & GSC',
                ];
            @endphp
            @foreach ($steps as $num => $label)
                <div class="col-6 col-md-3">
                    <div class="p-2 border border-dark rounded text-center small fw-bold {{ $step === $num ? 'bg-warning' : ($step > $num ? 'bg-success-subtle' : 'bg-white text-muted') }}">
                        @if ($step > $num)
                            <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>
                        @endif
                        {{ $label }}
                    </div>
                </div>
            @endforeach
        </div>

        @if ($step === 1)
            <x-nb.card title="Langkah 1: Buat Workspace Perusahaan Anda" :accent="true">
                <form method="POST" action="{{ route('onboarding.company.store') }}" data-submit-lock>
                    @csrf
                    <div class="mb-3">
                        <label for="company_name" class="nb-label">Nama Perusahaan / Brand</label>
                        <input id="company_name" type="text" name="company_name" value="{{ old('company_name') }}" class="form-control nb-input @error('company_name') is-invalid @enderror" required autofocus placeholder="Contoh: PT Maju Digital Indonesia">
                        @error('company_name')
                            <div class="nb-error-text">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="billing_email" class="nb-label">Email Billing / Administrasi</label>
                            <input id="billing_email" type="email" name="billing_email" value="{{ old('billing_email', auth()->user()?->email) }}" class="form-control nb-input">
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="timezone" class="nb-label">Zona Waktu</label>
                            <select id="timezone" name="timezone" class="form-select nb-input">
                                <option value="Asia/Jakarta" selected>Asia/Jakarta (WIB)</option>
                                <option value="Asia/Makassar">Asia/Makassar (WITA)</option>
                                <option value="Asia/Jayapura">Asia/Jayapura (WIT)</option>
                                <option value="UTC">UTC</option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Membuat workspace...">
                        <i class="bi bi-arrow-right-circle" aria-hidden="true"></i> Buat Workspace &amp; Lanjutkan
                    </button>
                </form>
            </x-nb.card>
        @elseif ($step === 2)
            <x-nb.card title="Langkah 2: Mulai Free Trial untuk {{ $company->name }}" :accent="true">
                <p class="small text-muted mb-3">
                    Aktifkan masa percobaan <strong>Free Trial {{ $trialPlan?->trial_days ?: 7 }} hari</strong> tanpa kartu kredit untuk langsung menguji Audit SEO, Website Connections, dan Google Search Console.
                </p>

                <div class="row g-3">
                    @if ($trialPlan)
                        <div class="col-12 col-md-6">
                            <div class="p-3 border border-dark rounded bg-light h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <h2 class="h6 fw-bold mb-0">{{ $trialPlan->name }}</h2>
                                        <x-nb.badge variant="pass">Direkomendasikan</x-nb.badge>
                                    </div>
                                    <div class="fs-5 fw-bold mb-2">Gratis {{ $trialPlan->trial_days ?: 14 }} Hari</div>
                                    <ul class="small ps-3 mb-3">
                                        <li>Maksimal {{ $trialPlan->max_websites ?? '∞' }} website</li>
                                        <li>Maksimal {{ $trialPlan->max_users ?? '∞' }} anggota tim</li>
                                        <li>Hingga {{ $trialPlan->max_crawls_per_month ?? '∞' }} audit SEO / bulan</li>
                                    </ul>
                                </div>
                                <form method="POST" action="{{ route('onboarding.plan.select') }}">
                                    @csrf
                                    <input type="hidden" name="plan_code" value="{{ $trialPlan->code }}">
                                    <button type="submit" class="btn-nb btn-nb-primary w-100">Mulai Free Trial Sekarang</button>
                                </form>
                            </div>
                        </div>
                    @endif

                    @foreach ($activePaidPlans as $plan)
                        <div class="col-12 col-md-6">
                            <div class="p-3 border border-dark rounded bg-white h-100 d-flex flex-column justify-content-between">
                                <div>
                                    <h2 class="h6 fw-bold mb-1">{{ $plan->name }}</h2>
                                    <div class="fs-5 fw-bold mb-2">Rp {{ number_format($plan->price_amount) }}<span class="small fw-normal text-muted">/bulan</span></div>
                                    <ul class="small ps-3 mb-3">
                                        <li>Maksimal {{ $plan->max_websites ?? '∞' }} website</li>
                                        <li>Maksimal {{ $plan->max_users ?? '∞' }} anggota tim</li>
                                        <li>Hingga {{ $plan->max_crawls_per_month ?? '∞' }} audit SEO / bulan</li>
                                    </ul>
                                </div>
                                <form method="POST" action="{{ route('onboarding.plan.select') }}">
                                    @csrf
                                    <input type="hidden" name="plan_code" value="{{ $plan->code }}">
                                    <button type="submit" class="btn-nb w-100">Mulai Trial {{ $plan->trial_days ?: 14 }} Hari</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            </x-nb.card>
        @elseif ($step === 3)
            <x-nb.card title="Langkah 3: Tambahkan Website Pertama Anda" :accent="true">
                <p class="small text-muted mb-3">
                    Masukkan domain website perusahaan Anda. Setelah disimpan, Anda akan diarahkan ke panduan verifikasi kepemilikan dan koneksi Google Search Console.
                </p>
                <form method="POST" action="{{ route('onboarding.website.store') }}" data-submit-lock>
                    @csrf
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-6">
                            <label for="name" class="nb-label">Nama Website</label>
                            <input id="name" type="text" name="name" value="{{ old('name') }}" class="form-control nb-input @error('name') is-invalid @enderror" required placeholder="Website Utama Perusahaan">
                            @error('name')
                                <div class="nb-error-text">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="platform" class="nb-label">Platform / CMS</label>
                            <select id="platform" name="platform" class="form-select nb-input" required>
                                @foreach ($platforms as $platform)
                                    <option value="{{ $platform->value }}" @selected(old('platform') === $platform->value)>{{ $platform->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="base_url" class="nb-label">URL Website</label>
                            <input id="base_url" type="url" name="base_url" value="{{ old('base_url') }}" class="form-control nb-input @error('base_url') is-invalid @enderror" required placeholder="https://perusahaananda.com">
                            @error('base_url')
                                <div class="nb-error-text">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                    <button type="submit" class="btn-nb btn-nb-primary" data-loading-text="Menyimpan website...">
                        <i class="bi bi-globe2" aria-hidden="true"></i> Simpan Website &amp; Lanjut Verifikasi
                    </button>
                </form>
            </x-nb.card>
        @else
            <x-nb.card title="Langkah 4: Workspace Siap Digunakan!" :accent="true">
                <p class="small mb-3">
                    Workspace <strong>{{ $company->name }}</strong> telah aktif dengan {{ $websites->count() }} website terdaftar. Anda dapat langsung membuka Dashboard atau melanjutkan verifikasi kepemilikan website &amp; koneksi Google Search Console.
                </p>
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('dashboard') }}" class="btn-nb btn-nb-primary">Buka Dashboard</a>
                    @if ($websites->first())
                        <a href="{{ route('websites.show', $websites->first()) }}" class="btn-nb">Lanjutkan Setup Website &amp; GSC</a>
                    @endif
                </div>
            </x-nb.card>
        @endif
    </div>
@endsection
