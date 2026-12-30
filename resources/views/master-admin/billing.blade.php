@extends('layouts.master-admin')

@section('title', 'Billing & Invoices')
@section('page_title', 'Master Admin — Billing & Invoices')

@section('content')
    <div class="mb-4">
        <h1 class="h4 fw-bold mb-1">Billing, Invoices &amp; Verifikasi Pembayaran</h1>
        <p class="small text-muted mb-0">
            Hanya menampilkan invoice dan transaksi pembayaran yang benar-benar diverifikasi. Tidak ada angka revenue simulasi.
        </p>
    </div>

    @if (! $paymentGateway->isEnabled())
        <x-nb.alert variant="warning" title="Payment Gateway Otomatis Belum Dikonfigurasi" class="mb-4">
            Provider aktif: <strong>{{ $paymentGateway->providerName() }}</strong>. Pembayaran dicatat dan diverifikasi secara manual pada halaman detail masing-masing perusahaan di menu <strong>Company Directory</strong>.
        </x-nb.alert>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <x-nb.metric-card label="Verified Revenue (IDR)" :value="'Rp '.number_format($verifiedRevenue)" icon="bi-cash-coin" source="Verified Payments Only" />
        </div>
        <div class="col-6 col-md-4">
            <x-nb.metric-card label="Total Invoice" :value="(string) $invoices->total()" icon="bi-receipt" source="All Tenants" />
        </div>
        <div class="col-6 col-md-4">
            <x-nb.metric-card label="Transaksi Pembayaran" :value="(string) $payments->count()" icon="bi-credit-card-2-front" source="20 Terbaru" />
        </div>
    </div>

    <x-nb.card title="Daftar Invoice">
        @if ($invoices->isEmpty())
            <x-nb.state variant="empty" title="Belum ada invoice" description="Invoice akan terbuat saat Master Admin mencatat pembayaran manual atau saat payment gateway aktif." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Nomor Invoice</th>
                        <th>Perusahaan</th>
                        <th>Paket</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Tanggal</th>
                    </tr>
                </x-slot:head>
                @foreach ($invoices as $inv)
                    <tr>
                        <td class="fw-semibold small">{{ $inv->invoice_number }}</td>
                        <td class="small">{{ $inv->company?->name ?? '-' }}</td>
                        <td class="small">{{ $inv->subscription?->plan?->name ?? '-' }}</td>
                        <td class="fw-bold small">{{ $inv->currency }} {{ number_format((int) $inv->total_amount) }}</td>
                        <td><x-nb.badge :variant="$inv->status === 'paid' ? 'pass' : 'warning'">{{ strtoupper($inv->status) }}</x-nb.badge></td>
                        <td class="small text-muted">{{ $inv->paid_at?->format('d M Y') ?? $inv->created_at?->format('d M Y') }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
            <div class="mt-3">{{ $invoices->links() }}</div>
        @endif
    </x-nb.card>
@endsection
