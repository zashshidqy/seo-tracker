@extends('layouts.app')

@section('title', 'Langganan & Kuota Perusahaan')
@section('breadcrumb', 'SEO TRACKER / Subscription')
@section('page_title', 'My Subscription')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">My Subscription — {{ $company->name }}</h1>
            <p class="small text-muted mb-0">Pantau paket aktif, sisa masa percobaan, kuota penggunaan, add-on aktif, dan riwayat invoice.</p>
        </div>
        <a href="{{ route('company.settings.edit') }}" class="btn-nb btn-nb-outline btn-nb-sm">Company Settings</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Paket Aktif" :value="$subscription?->plan?->name ?? 'Belum Dipilih'" icon="bi-layers" :source="$subscription?->status?->label() ?? 'Tidak ada'" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Website" :value="$usage['websites']['current'].' / '.($usage['websites']['limit'] ?? '∞')" icon="bi-globe2" source="Plan + Add-on" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Anggota Tim" :value="$usage['users']['current'].' / '.($usage['users']['limit'] ?? '∞')" icon="bi-people" source="Plan + Add-on" />
        </div>
        <div class="col-6 col-lg-3">
            <x-nb.metric-card label="Audit Bulan Ini" :value="$usage['audits_monthly']['current'].' / '.($usage['audits_monthly']['limit'] ?? '∞')" icon="bi-search" source="Plan + Add-on" />
        </div>
    </div>

    @if ($subscription && $subscription->status->value === 'trial' && $subscription->trial_ends_at)
        <x-nb.alert variant="warning" title="Masa Percobaan (Free Trial) Aktif" class="mb-4">
            Free Trial berakhir pada <strong>{{ $subscription->trial_ends_at->format('d M Y') }}</strong>. Setelah berakhir, seluruh data SEO dan histori audit perusahaan Anda tetap disimpan dengan aman.
        </x-nb.alert>
    @endif

    @if ($activeAddOns->isNotEmpty())
        <x-nb.card title="Add-on Aktif" class="mb-4">
            <div class="d-flex flex-wrap gap-2">
                @foreach ($activeAddOns as $item)
                    <x-nb.badge variant="info">{{ $item->addOn?->name }} &times; {{ $item->quantity }}</x-nb.badge>
                @endforeach
            </div>
        </x-nb.card>
    @endif

    <div class="mb-4">
        <div class="mb-3">
            <h2 class="h5 fw-bold mb-1">Pilihan Paket Komersial</h2>
            @if (! $paymentGateway->isEnabled())
                <p class="small text-muted mb-0">
                    Permintaan upgrade atau downgrade akan diteruskan kepada Master Admin untuk verifikasi &amp; aktivasi.
                </p>
            @endif
        </div>

        @if ($availablePlans->isEmpty())
            <x-nb.state variant="empty" title="Paket komersial sedang disiapkan" description="Master Admin belum mempublikasikan paket berbayar. Anda tetap dapat menggunakan paket saat ini." />
        @else
            <div class="saas-grid-cards">
                @foreach ($availablePlans as $plan)
                    @php
                        $isCurrent = $subscription && (int) $subscription->subscription_plan_id === (int) $plan->id;
                        $impacts = $downgradeImpacts[$plan->id] ?? [];
                    @endphp
                    <article class="saas-entity-card {{ $isCurrent ? 'border-primary' : '' }}">
                        <div class="saas-entity-card-header">
                            <div class="saas-entity-card-title-group">
                                <h3 class="saas-entity-card-title">{{ $plan->name }}</h3>
                                <div class="saas-entity-card-meta">{{ $plan->billing_cycle === 'annual' ? 'Tagihan Tahunan' : 'Tagihan Bulanan' }}</div>
                            </div>
                            @if ($isCurrent)
                                <div class="saas-entity-card-badge">
                                    <x-nb.badge variant="pass">Paket Aktif</x-nb.badge>
                                </div>
                            @endif
                        </div>

                        <div class="saas-entity-card-body">
                            <div class="saas-entity-card-price">
                                Rp {{ number_format((int) $plan->price_amount) }}
                                <small>/{{ $plan->billing_cycle === 'annual' ? 'tahun' : 'bulan' }}</small>
                            </div>

                            <div class="saas-entity-card-specs">
                                <div class="saas-limit-pill"><span class="text-muted">Websites</span><strong>{{ $plan->max_websites ?? 'Unlimited' }}</strong></div>
                                <div class="saas-limit-pill"><span class="text-muted">Team Seats</span><strong>{{ $plan->max_users ?? 'Unlimited' }}</strong></div>
                                <div class="saas-limit-pill"><span class="text-muted">Audit / Bln</span><strong>{{ $plan->max_crawls_per_month ?? 'Unlimited' }}</strong></div>
                                <div class="saas-limit-pill"><span class="text-muted">AI Credits</span><strong>{{ $plan->ai_credits_monthly ?? 'Unlimited' }}</strong></div>
                            </div>

                            @if ($impacts !== [])
                                <div class="small text-danger bg-danger-subtle rounded p-2">
                                    <strong>Catatan Downgrade:</strong> {{ implode(' ', $impacts) }}
                                </div>
                            @endif
                        </div>

                        <div class="saas-entity-card-footer">
                            <div class="saas-entity-card-footer-info">
                                {{ $plan->trial_days > 0 ? "Trial {$plan->trial_days} hari" : 'Aktif instan' }}
                            </div>
                            <div class="saas-entity-card-actions">
                                @if (! $isCurrent)
                                    <form method="POST" action="{{ route('company.subscription.change') }}" data-submit-lock>
                                        @csrf
                                        <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                        <input type="hidden" name="action" value="{{ $impacts !== [] ? 'downgrade' : 'upgrade' }}">
                                        <button type="submit" class="btn-nb btn-nb-sm {{ $impacts !== [] ? 'btn-nb-outline' : 'btn-nb-primary' }}" data-loading-text="Memproses...">
                                            {{ $impacts !== [] ? 'Ajukan Downgrade' : 'Ajukan Upgrade' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="small fw-semibold text-primary">Sedang Digunakan</span>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
            </div>
        @endif

        @if ($subscription && ! $subscription->is_internal_exempt && $subscription->status->value === 'active')
            <div class="mt-3">
                <form method="POST" action="{{ route('company.subscription.change') }}" data-confirm="Batalkan perpanjangan langganan? Seluruh data historis perusahaan Anda tetap disimpan." data-submit-lock>
                    @csrf
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="btn-nb btn-nb-ghost btn-nb-sm text-danger">Batalkan Perpanjangan Otomatis</button>
                </form>
            </div>
        @endif
    </div>

    <x-nb.card title="Riwayat Invoice Perusahaan">
        @if ($invoices->isEmpty())
            <p class="small text-muted mb-0">Belum ada invoice tercatat untuk perusahaan Anda.</p>
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr><th>Nomor</th><th>Total</th><th>Status</th><th>Tanggal</th></tr>
                </x-slot:head>
                @foreach ($invoices as $inv)
                    <tr>
                        <td class="fw-semibold small">{{ $inv->invoice_number }}</td>
                        <td class="small">{{ $inv->currency }} {{ number_format((int) $inv->total_amount) }}</td>
                        <td><x-nb.badge :variant="$inv->status === 'paid' ? 'pass' : 'warning'">{{ strtoupper($inv->status) }}</x-nb.badge></td>
                        <td class="small text-muted">{{ $inv->created_at?->format('d M Y') }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
        @endif
    </x-nb.card>
@endsection
