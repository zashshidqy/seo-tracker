@extends('layouts.master-admin')

@section('title', 'Platform Dashboard')
@section('page_title', 'Master Admin — Platform Overview')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Master Admin Dashboard</h1>
            <p class="small text-muted mb-0">Pemantauan seluruh tenant perusahaan, langganan, email transactional, dan kesehatan platform.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('master-admin.companies.index') }}" class="btn-nb btn-nb-primary btn-nb-sm">
                <i class="bi bi-buildings" aria-hidden="true"></i> Kelola Perusahaan
            </a>
            <a href="{{ route('master-admin.plans.index') }}" class="btn-nb btn-nb-sm">
                <i class="bi bi-layers" aria-hidden="true"></i> Plans &amp; Pricing
            </a>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Total Perusahaan" :value="(string) $metrics['total_companies']" icon="bi-buildings" :source="$metrics['active_companies'].' aktif'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Trial Aktif" :value="(string) $metrics['active_trials']" icon="bi-hourglass-split" :source="$metrics['expiring_trials'].' berakhir <= 3 hari'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Total User / Website" :value="$metrics['total_users'].' / '.$metrics['total_websites']" icon="bi-globe2" source="Lintas Tenant" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card
                label="Verified Revenue (IDR)"
                :value="'Rp '.number_format($metrics['verified_revenue_idr'])"
                icon="bi-cash-stack"
                :source="$metrics['verified_payments_count'] > 0 ? $metrics['verified_payments_count'].' transaksi terverifikasi' : 'Belum ada pembayaran terverifikasi'"
            />
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <x-nb.card title="Status Transactional Email (30 Hari)">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted">Terkirim</span>
                    <x-nb.badge variant="pass">{{ $metrics['email_sent_30d'] }}</x-nb.badge>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="small text-muted">Gagal</span>
                    <x-nb.badge :variant="$metrics['email_failed_30d'] > 0 ? 'fail' : 'neutral'">{{ $metrics['email_failed_30d'] }}</x-nb.badge>
                </div>
                <a href="{{ route('master-admin.email-provider.index') }}" class="btn-nb btn-nb-sm w-100">Konfigurasi Email Provider</a>
            </x-nb.card>
        </div>

        <div class="col-12 col-md-4">
            <x-nb.card title="Antrean & Infrastruktur">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted">Pending Jobs</span>
                    <span class="fw-bold">{{ $metrics['pending_jobs'] }}</span>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="small text-muted">Failed Jobs</span>
                    <x-nb.badge :variant="$metrics['failed_jobs'] > 0 ? 'fail' : 'pass'">{{ $metrics['failed_jobs'] }}</x-nb.badge>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="small text-muted">Mode Subscription</span>
                    <x-nb.badge variant="info">{{ strtoupper($subscriptionMode->value) }}</x-nb.badge>
                </div>
                <a href="{{ route('operations.index') }}" class="btn-nb btn-nb-sm w-100">Monitor Operations</a>
            </x-nb.card>
        </div>

        <div class="col-12 col-md-4">
            <x-nb.card title="Status Payment Gateway">
                <p class="small mb-2">
                    Provider aktif: <strong>{{ $paymentGateway->providerName() }}</strong>
                </p>
                <p class="small text-muted mb-3">
                    {{ $paymentGateway->isEnabled() ? 'Payment gateway otomatis aktif.' : 'Payment gateway otomatis belum terhubung. Seluruh verifikasi pembayaran dilakukan secara manual melalui Master Admin.' }}
                </p>
                <a href="{{ route('master-admin.billing.index') }}" class="btn-nb btn-nb-sm w-100">Buka Billing &amp; Invoices</a>
            </x-nb.card>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <x-nb.card title="Perusahaan Terbaru">
                @if ($recentCompanies->isEmpty())
                    <x-nb.state variant="empty" title="Belum ada perusahaan" description="Perusahaan yang mendaftar atau dibuat via backfill akan tampil di sini." />
                @else
                    <x-nb.table>
                        <x-slot:head>
                            <tr>
                                <th>Perusahaan</th>
                                <th>Paket</th>
                                <th>Status</th>
                                <th>Tim / Web</th>
                                <th></th>
                            </tr>
                        </x-slot:head>
                        @foreach ($recentCompanies as $company)
                            <tr>
                                <td>
                                    <div class="fw-bold">{{ $company->name }}</div>
                                    <div class="small text-muted">{{ $company->slug }}</div>
                                </td>
                                <td class="small">{{ $company->latestSubscription?->plan?->name ?? 'Belum dipilih' }}</td>
                                <td>
                                    <x-nb.badge :variant="$company->isSuspended() ? 'fail' : ($company->is_internal ? 'info' : 'pass')">
                                        {{ $company->isSuspended() ? 'Suspended' : ($company->is_internal ? 'Internal' : ucfirst($company->status)) }}
                                    </x-nb.badge>
                                </td>
                                <td class="small">{{ $company->memberships_count }} / {{ $company->websites_count }}</td>
                                <td class="text-end">
                                    <a href="{{ route('master-admin.companies.show', $company) }}" class="btn-nb btn-nb-sm">Detail</a>
                                </td>
                            </tr>
                        @endforeach
                    </x-nb.table>
                @endif
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-5">
            <x-nb.card title="Platform Audit Events">
                @if ($recentLogs->isEmpty())
                    <p class="small text-muted mb-0">Belum ada aktivitas platform tercatat.</p>
                @else
                    <ul class="list-unstyled mb-0 small">
                        @foreach ($recentLogs as $log)
                            <li class="py-2 border-bottom">
                                <div class="d-flex justify-content-between align-items-baseline gap-2">
                                    <strong class="text-truncate" title="{{ $log->action }}">
                                        {{ \Illuminate\Support\Str::of((string) $log->action)->replace(['master_admin.', '.', '_'], ['', ' · ', ' '])->title() }}
                                    </strong>
                                    <span class="text-muted text-nowrap flex-shrink-0">{{ $log->created_at?->diffForHumans() }}</span>
                                </div>
                                <div class="text-muted text-truncate">
                                    {{ $log->user?->name ?? 'System' }}
                                    @if ($log->company)
                                        &bull; {{ $log->company->name }}
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-nb.card>
        </div>
    </div>
@endsection
