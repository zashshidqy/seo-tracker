@extends('layouts.app')

@section('title', 'Subscription Management')
@section('breadcrumb', 'SEO TRACKER / Configuration / Subscriptions')
@section('page_title', 'Subscription & Entitlement Management')

@section('content')
    <x-nb.page-header
        title="Subscription Foundation — Internal & Commercial Mode"
        description="Kelola mode operasional (Internal Mode vs Commercial Mode), konfigurasi paket, durasi trial, pengecualian akun internal, dan batas penggunaan secara terpusat di backend."
        :accent="true"
    >
        <x-slot:badges>
            <x-nb.badge variant="primary">{{ $mode->label() }}</x-nb.badge>
            <x-nb.badge variant="neutral">Payment Gateway: {{ $paymentGatewayEnabled ? 'Aktif' : 'Belum Diaktifkan' }}</x-nb.badge>
        </x-slot:badges>
    </x-nb.page-header>

    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Total Websites" :value="number_format($usageOverview['websites'])" icon="bi-globe2" accent="primary" source="Usage" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Artikel Aktif" :value="number_format($usageOverview['articles'])" icon="bi-file-earmark-text" accent="support" source="Usage" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Akun Internal Exempt" :value="number_format($usageOverview['internal_exempt'])" icon="bi-shield-check" accent="secondary" source="Internal" />
        </div>
        <div class="col-6 col-xl-3">
            <x-nb.metric-card label="Akun Trial Aktif" :value="number_format($usageOverview['trials'])" icon="bi-hourglass-split" :meta="'Durasi trial default: '.$defaultTrialDays.' hari'" source="Trial" />
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Subscription Mode & Trial Settings" :accent="true" class="h-100">
                <form method="POST" action="{{ route('admin.subscriptions.settings.update') }}" data-submit-lock>
                    @csrf
                    @method('PUT')
                    <x-nb.select
                        name="subscription_mode"
                        label="Mode Operasional Aplikasi"
                        :options="collect($modes)->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all()"
                        :selected="$mode->value"
                        :required="true"
                        helper="Internal Mode: operasional perusahaan tanpa kewajiban pembayaran/trial. Commercial Mode: enforce paket, trial, dan usage limit."
                    />
                    <x-nb.input
                        name="default_trial_days"
                        type="number"
                        label="Durasi Trial Default (Hari)"
                        :value="$defaultTrialDays"
                        min="1"
                        max="90"
                        :required="true"
                        helper="Misal 7, 14, atau 30 hari. Ketika trial berakhir, data pengguna tetap dipertahankan aman."
                    />
                    <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">
                        Simpan Pengaturan Mode
                    </x-nb.button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Assign Paket / Trial / Internal Exemption" class="h-100">
                <form method="POST" action="{{ route('admin.subscriptions.assign') }}" class="row g-3" data-submit-lock>
                    @csrf
                    <div class="col-12 col-md-6">
                        <label for="user_id" class="nb-label mb-1">Akun Pengguna</label>
                        <select id="user_id" name="user_id" class="form-select nb-input" required>
                            @foreach ($users as $u)
                                <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->email }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="subscription_plan_id" class="nb-label mb-1">Paket</label>
                        <select id="subscription_plan_id" name="subscription_plan_id" class="form-select nb-input" required>
                            @foreach ($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->name }} ({{ $plan->currency }} {{ number_format($plan->price_amount) }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="status" class="nb-label mb-1">Status Lifecycle</label>
                        <select id="status" name="status" class="form-select nb-input" required>
                            @foreach ($statuses as $st)
                                <option value="{{ $st->value }}">{{ $st->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="trial_days" class="nb-label mb-1">Override Trial (Hari, Opsional)</label>
                        <input id="trial_days" type="number" name="trial_days" class="form-control nb-input" min="1" max="90" placeholder="Default: {{ $defaultTrialDays }}">
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input id="is_internal_exempt" type="checkbox" name="is_internal_exempt" value="1" class="form-check-input nb-checkbox">
                            <label for="is_internal_exempt" class="form-check-label small fw-semibold">
                                Berikan Internal Exemption (bebas pembayaran &amp; bebas trial, diverifikasi backend)
                            </label>
                        </div>
                    </div>
                    <div class="col-12">
                        <x-nb.button type="submit" variant="primary" icon="bi-check2-circle" loading-text="Menyimpan...">
                            Terapkan Paket Pengguna
                        </x-nb.button>
                    </div>
                </form>
            </x-nb.card>
        </div>
    </div>

    <x-nb.table caption="Daftar Paket Subscription" class="mb-4">
        <x-slot:toolbar>
            <div class="fw-bold">Subscription Plans ({{ $plans->count() }})</div>
            <x-nb.button size="sm" variant="primary" icon="bi-plus-lg" data-bs-toggle="modal" data-bs-target="#createPlanModal">
                Tambah Paket
            </x-nb.button>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @forelse ($plans as $plan)
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <div class="nb-mobile-card-title">{{ $plan->name }}</div>
                        <x-nb.badge :variant="$plan->is_active ? 'pass' : 'neutral'">{{ $plan->is_active ? 'Aktif' : 'Nonaktif' }}</x-nb.badge>
                    </div>
                    <div class="small fw-semibold">{{ $plan->currency }} {{ number_format($plan->price_amount) }} / {{ $plan->duration_days }} hari</div>
                    <div class="nb-mobile-card-meta">
                        <span>Websites: {{ $plan->max_websites ?? 'Unlimited' }}</span>
                        <span>Keywords: {{ $plan->max_keywords ?? 'Unlimited' }}</span>
                        <span>AI/hari: {{ $plan->ai_credits_daily ?? 'Unlimited' }}</span>
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" title="Belum ada paket subscription" />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th>Paket</th>
                <th>Harga &amp; Durasi</th>
                <th>Batas Penggunaan</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($plans as $plan)
            <tr>
                <td>
                    <div class="fw-bold">{{ $plan->name }} <code class="small">{{ $plan->code }}</code></div>
                    <div class="small text-muted">{{ $plan->description }}</div>
                </td>
                <td class="small">
                    <div class="fw-bold">{{ $plan->currency }} {{ number_format($plan->price_amount) }}</div>
                    <div class="text-muted">{{ $plan->duration_days }} hari &middot; Trial {{ $plan->trial_days }} hari</div>
                </td>
                <td class="small">
                    Websites: <strong>{{ $plan->max_websites ?? 'Unlimited' }}</strong> &middot;
                    Artikel: <strong>{{ $plan->max_articles ?? 'Unlimited' }}</strong> &middot;
                    Keywords: <strong>{{ $plan->max_keywords ?? 'Unlimited' }}</strong> &middot;
                    AI/hari: <strong>{{ $plan->ai_credits_daily ?? 'Unlimited' }}</strong>
                </td>
                <td>
                    <x-nb.badge :variant="$plan->is_active ? 'pass' : 'neutral'">
                        {{ $plan->is_active ? 'Aktif' : 'Nonaktif' }}
                    </x-nb.badge>
                </td>
                <td class="text-end">
                    <form method="POST" action="{{ route('admin.subscriptions.plans.toggle', $plan) }}">
                        @csrf
                        @method('PATCH')
                        <x-nb.button type="submit" size="sm">{{ $plan->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</x-nb.button>
                    </form>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="p-4"><x-nb.state variant="empty" title="Belum ada paket subscription" /></td>
            </tr>
        @endforelse
    </x-nb.table>

    <x-nb.table caption="Daftar Langganan Pengguna">
        <x-slot:toolbar>
            <div class="fw-bold">Langganan Pengguna ({{ $subscriptions->count() }})</div>
        </x-slot:toolbar>

        <x-slot:head>
            <tr>
                <th>Pengguna</th>
                <th>Paket</th>
                <th>Status</th>
                <th>Masa Aktif / Trial</th>
            </tr>
        </x-slot:head>

        @forelse ($subscriptions as $sub)
            <tr>
                <td>
                    <div class="fw-bold">{{ $sub->user?->name }}</div>
                    <div class="small text-muted">{{ $sub->user?->email }}</div>
                </td>
                <td class="fw-semibold">{{ $sub->plan?->name }}</td>
                <td>
                    <x-nb.badge :variant="$sub->status->badgeVariant()">{{ $sub->status->label() }}</x-nb.badge>
                    @if ($sub->is_internal_exempt)
                        <x-nb.badge variant="primary">Internal Exempt</x-nb.badge>
                    @endif
                </td>
                <td class="small text-muted">
                    @if ($sub->trial_ends_at)
                        Trial s.d. {{ $sub->trial_ends_at->format('d M Y') }}
                    @elseif ($sub->ends_at)
                        Aktif s.d. {{ $sub->ends_at->format('d M Y') }}
                    @else
                        Tanpa batas akhir
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="p-4"><x-nb.state variant="empty" title="Belum ada langganan tercatat" /></td>
            </tr>
        @endforelse
    </x-nb.table>

    <x-nb.modal id="createPlanModal" title="Tambah Paket Subscription">
        <form method="POST" action="{{ route('admin.subscriptions.plans.store') }}" data-submit-lock>
            @csrf
            <x-nb.input name="name" label="Nama Paket" placeholder="Misal: Starter" :required="true" />
            <div class="row g-2">
                <div class="col-8">
                    <x-nb.input name="price_amount" type="number" label="Harga" value="0" min="0" :required="true" />
                </div>
                <div class="col-4">
                    <x-nb.input name="currency" label="Mata Uang" value="IDR" :required="true" />
                </div>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <x-nb.input name="duration_days" type="number" label="Durasi (Hari)" value="30" min="1" :required="true" />
                </div>
                <div class="col-6">
                    <x-nb.input name="trial_days" type="number" label="Trial (Hari)" value="14" min="0" :required="true" />
                </div>
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <x-nb.input name="max_websites" type="number" label="Maks. Websites" placeholder="Kosong = Unlimited" />
                </div>
                <div class="col-6">
                    <x-nb.input name="max_keywords" type="number" label="Maks. Keywords" placeholder="Kosong = Unlimited" />
                </div>
            </div>
            <x-nb.textarea name="description" label="Deskripsi" :rows="2" />
            <div class="d-flex justify-content-end gap-2">
                <x-nb.button data-bs-dismiss="modal">Batal</x-nb.button>
                <x-nb.button type="submit" variant="primary" icon="bi-save" loading-text="Menyimpan...">Simpan Paket</x-nb.button>
            </div>
        </form>
    </x-nb.modal>
@endsection
