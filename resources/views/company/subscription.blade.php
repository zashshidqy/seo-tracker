@extends('layouts.app')

@section('title', 'Langganan & Kuota Perusahaan')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">My Subscription &amp; Usage — {{ $company->name }}</h1>
            <p class="small text-muted mb-0">Pantau paket aktif, sisa masa percobaan, kuota penggunaan, add-on aktif, dan riwayat invoice.</p>
        </div>
        <a href="{{ route('company.settings.edit') }}" class="btn-nb btn-nb-sm">Company Settings</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <x-nb.metric-card
                label="Paket Aktif"
                :value="$subscription?->plan?->name ?? 'Belum Dipilih'"
                icon="bi-layers"
                :source="$subscription?->status?->label() ?? 'Tidak ada'"
            />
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

    <x-nb.card title="Pilihan Paket Komersial" class="mb-4">
        @if (! $paymentGateway->isEnabled())
            <p class="small text-muted mb-3">
                Pembayaran otomatis belum diaktifkan. Permintaan upgrade atau downgrade Anda akan diteruskan kepada Master Admin untuk aktivasi &amp; verifikasi tagihan.
            </p>
        @endif

        @if ($availablePlans->isEmpty())
            <x-nb.state variant="empty" title="Paket komersial sedang disiapkan" description="Master Admin belum mempublikasikan paket berbayar. Anda dapat tetap menggunakan paket saat ini." />
        @else
            <div class="row g-3">
                @foreach ($availablePlans as $plan)
                    @php
                        $isCurrent = $subscription && (int) $subscription->subscription_plan_id === (int) $plan->id;
                        $impacts = $downgradeImpacts[$plan->id] ?? [];
                    @endphp
                    <div class="col-12 col-md-4">
                        <div class="p-3 border border-dark rounded h-100 d-flex flex-column justify-content-between {{ $isCurrent ? 'bg-warning-subtle' : 'bg-white' }}">
                            <div>
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <h2 class="h6 fw-bold mb-0">{{ $plan->name }}</h2>
                                    @if ($isCurrent)
                                        <x-nb.badge variant="pass">Aktif</x-nb.badge>
                                    @endif
                                </div>
                                <div class="fs-5 fw-bold mb-2">Rp {{ number_format($plan->price_amount) }}<span class="small fw-normal text-muted">/bulan</span></div>
                                <ul class="small ps-3 mb-2">
                                    <li>Max {{ $plan->max_websites ?? '∞' }} website</li>
                                    <li>Max {{ $plan->max_users ?? '∞' }} anggota tim</li>
                                    <li>{{ $plan->max_crawls_per_month ?? '∞' }} audit / bulan</li>
                                </ul>
                                @if ($impacts !== [])
                                    <div class="small text-danger mb-2">
                                        <strong>Catatan Downgrade:</strong>
                                        {{ implode(' ', $impacts) }}
                                    </div>
                                @endif
                            </div>

                            @if (! $isCurrent)
                                <form method="POST" action="{{ route('company.subscription.change') }}">
                                    @csrf
                                    <input type="hidden" name="plan_id" value="{{ $plan->id }}">
                                    <input type="hidden" name="action" value="{{ $impacts !== [] ? 'downgrade' : 'upgrade' }}">
                                    <button type="submit" class="btn-nb btn-nb-sm {{ $impacts !== [] ? '' : 'btn-nb-primary' }} w-100">
                                        {{ $impacts !== [] ? 'Ajukan Downgrade' : 'Ajukan Upgrade' }}
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($subscription && ! $subscription->is_internal_exempt)
            <div class="mt-4 pt-3 border-top">
                <form method="POST" action="{{ route('company.subscription.change') }}" onsubmit="return confirm('Batalkan perpanjangan langganan? Seluruh data historis perusahaan Anda tetap disimpan.');">
                    @csrf
                    <input type="hidden" name="action" value="cancel">
                    <button type="submit" class="btn-nb btn-nb-sm">Batalkan Perpanjangan Otomatis</button>
                </form>
            </div>
        @endif
    </x-nb.card>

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
