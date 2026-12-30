@extends('layouts.master-admin')

@section('title', 'Plans, Pricing & Add-ons')
@section('page_title', 'Master Admin — Subscription Plans & Add-ons')

@section('content')
    <div class="mb-4">
        <h1 class="h4 fw-bold mb-1">Plans, Pricing &amp; Add-on Catalog</h1>
        <p class="small text-muted mb-0">
            Seluruh harga komersial dan batas kuota dapat diatur dari sini. Paket komersial berstatus <strong>Draft</strong> tidak dapat diaktifkan pada harga IDR 0 demi keamanan.
        </p>
    </div>

    <div class="row g-3 mb-4">
        @foreach ($plans as $plan)
            <div class="col-12 col-lg-6">
                <x-nb.card>
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                        <div>
                            <h2 class="h6 fw-bold mb-0">{{ $plan->name }} <span class="small text-muted">({{ $plan->code }})</span></h2>
                            <div class="small text-muted">{{ $plan->subscriptions_count }} langganan terdaftar</div>
                        </div>
                        <x-nb.badge :variant="$plan->status === 'active' ? 'pass' : ($plan->status === 'draft' ? 'warning' : 'neutral')">
                            {{ strtoupper($plan->status) }}
                        </x-nb.badge>
                    </div>

                    <form method="POST" action="{{ route('master-admin.plans.update', $plan) }}">
                        @csrf
                        @method('PUT')
                        <div class="row g-2">
                            <div class="col-12 col-sm-6">
                                <label class="nb-label">Nama Paket</label>
                                <input type="text" name="name" value="{{ $plan->name }}" class="form-control nb-input" required>
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="nb-label">Harga/Bln (IDR)</label>
                                <input type="number" name="price_amount" min="0" value="{{ $plan->price_amount }}" class="form-control nb-input" required>
                            </div>
                            <div class="col-6 col-sm-3">
                                <label class="nb-label">Trial (Hari)</label>
                                <input type="number" name="trial_days" min="0" max="365" value="{{ $plan->trial_days }}" class="form-control nb-input" required>
                            </div>
                            <div class="col-4">
                                <label class="nb-label">Max Website</label>
                                <input type="number" name="max_websites" min="1" value="{{ $plan->max_websites }}" class="form-control nb-input" placeholder="∞">
                            </div>
                            <div class="col-4">
                                <label class="nb-label">Max User</label>
                                <input type="number" name="max_users" min="1" value="{{ $plan->max_users }}" class="form-control nb-input" placeholder="∞">
                            </div>
                            <div class="col-4">
                                <label class="nb-label">Crawl/Bln</label>
                                <input type="number" name="max_crawls_per_month" min="1" value="{{ $plan->max_crawls_per_month }}" class="form-control nb-input" placeholder="∞">
                            </div>
                            <div class="col-6">
                                <label class="nb-label">AI Credits/Bln</label>
                                <input type="number" name="ai_credits_monthly" min="0" value="{{ $plan->ai_credits_monthly }}" class="form-control nb-input" placeholder="∞">
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Status Katalog</label>
                                <select name="status" class="form-select nb-input">
                                    <option value="draft" @selected($plan->status === 'draft')>Draft</option>
                                    <option value="active" @selected($plan->status === 'active')>Active</option>
                                    <option value="archived" @selected($plan->status === 'archived')>Archived</option>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn-nb btn-nb-primary btn-nb-sm mt-3">Simpan Paket</button>
                    </form>
                </x-nb.card>
            </div>
        @endforeach
    </div>

    <x-nb.card title="Katalog Add-on ({{ $addOns->count() }})" class="mb-4">
        <div class="row g-3">
            @foreach ($addOns as $addOn)
                <div class="col-12 col-md-6">
                    <form method="POST" action="{{ route('master-admin.add-ons.update', $addOn) }}" class="p-3 border border-dark rounded">
                        @csrf
                        @method('PUT')
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <strong class="small">{{ $addOn->name }}</strong>
                            <x-nb.badge :variant="$addOn->status === 'active' ? 'pass' : 'warning'">{{ strtoupper($addOn->status) }}</x-nb.badge>
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <label class="nb-label">Nama</label>
                                <input type="text" name="name" value="{{ $addOn->name }}" class="form-control nb-input" required>
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Harga (IDR)</label>
                                <input type="number" name="price_amount" min="0" value="{{ $addOn->price_amount }}" class="form-control nb-input" required>
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Increment ({{ $addOn->entitlement_key ?: 'fitur' }})</label>
                                <input type="number" name="entitlement_increment" min="1" value="{{ $addOn->entitlement_increment }}" class="form-control nb-input">
                            </div>
                            <div class="col-6">
                                <label class="nb-label">Status</label>
                                <select name="status" class="form-select nb-input">
                                    <option value="draft" @selected($addOn->status === 'draft')>Draft</option>
                                    <option value="active" @selected($addOn->status === 'active')>Active</option>
                                    <option value="archived" @selected($addOn->status === 'archived')>Archived</option>
                                </select>
                            </div>
                        </div>
                        <button type="submit" class="btn-nb btn-nb-sm mt-2">Update Add-on</button>
                    </form>
                </div>
            @endforeach
        </div>
    </x-nb.card>

    <x-nb.card title="Buat Add-on Baru (Draft)">
        <form method="POST" action="{{ route('master-admin.add-ons.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-12 col-md-3">
                <label class="nb-label">Nama Add-on</label>
                <input type="text" name="name" class="form-control nb-input" required placeholder="Extra 5 Websites">
            </div>
            <div class="col-6 col-md-2">
                <label class="nb-label">Kategori</label>
                <select name="category" class="form-select nb-input">
                    <option value="capacity">Capacity</option>
                    <option value="ai">AI</option>
                    <option value="reporting">Reporting</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="nb-label">Entitlement Key</label>
                <select name="entitlement_key" class="form-select nb-input">
                    <option value="max_websites">max_websites</option>
                    <option value="max_users">max_users</option>
                    <option value="max_crawls_per_month">max_crawls_per_month</option>
                    <option value="ai_credits_monthly">ai_credits_monthly</option>
                    <option value="history_retention_days">history_retention_days</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="nb-label">Tambahan Kuota</label>
                <input type="number" name="entitlement_increment" min="1" value="1" class="form-control nb-input">
            </div>
            <div class="col-6 col-md-2">
                <label class="nb-label">Harga (IDR)</label>
                <input type="number" name="price_amount" min="0" value="0" class="form-control nb-input">
            </div>
            <div class="col-12 col-md-1">
                <button type="submit" class="btn-nb btn-nb-primary w-100">Buat</button>
            </div>
        </form>
    </x-nb.card>
@endsection
