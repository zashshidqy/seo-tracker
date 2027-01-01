@extends('layouts.master-admin')

@section('title', 'Company Directory')
@section('page_title', 'Master Admin — Company Directory')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Daftar Perusahaan (Tenants)</h1>
            <p class="small text-muted mb-0">Kelola seluruh workspace perusahaan, status aktif/suspend, paket langganan, dan add-on.</p>
        </div>
        <a href="{{ route('master-admin.companies.create') }}" class="btn-nb btn-nb-primary">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
            <span>Add Company</span>
        </a>
    </div>

    @php
        $companyActiveFilters = collect([$filters['q'], $filters['status']])->filter(fn ($v) => $v !== '' && $v !== null)->count();
    @endphp
    <x-nb.filter-panel
        title="Filter Perusahaan"
        :active-count="$companyActiveFilters"
        :reset-url="route('master-admin.companies.index')"
    >
        <form method="GET" action="{{ route('master-admin.companies.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-6">
                <label for="q" class="nb-label">Cari Nama / Slug / Email Billing</label>
                <input id="q" type="text" name="q" value="{{ $filters['q'] }}" class="form-control nb-input" placeholder="Cari perusahaan...">
            </div>
            <div class="col-12 col-sm-6 col-md-3">
                <label for="status" class="nb-label">Status</label>
                <select id="status" name="status" class="form-select nb-input">
                    <option value="">Semua Status</option>
                    <option value="active" @selected($filters['status'] === 'active')>Active</option>
                    <option value="trial" @selected($filters['status'] === 'trial')>Trial</option>
                    <option value="suspended" @selected($filters['status'] === 'suspended')>Suspended</option>
                </select>
            </div>
            <div class="col-12 col-sm-6 col-md-3 d-flex gap-2">
                <button type="submit" class="btn-nb btn-nb-primary flex-grow-1">Filter</button>
                <a href="{{ route('master-admin.companies.index') }}" class="btn-nb">Reset</a>
            </div>
        </form>
    </x-nb.filter-panel>

    <x-nb.card title="Perusahaan Terdaftar ({{ $companies->total() }})">
        @if ($companies->isEmpty())
            <x-nb.state variant="empty" title="Tidak ada perusahaan ditemukan" description="Ubah filter pencarian atau tunggu perusahaan baru mendaftar." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Perusahaan</th>
                        <th>Paket &amp; Status Sub</th>
                        <th>Anggota</th>
                        <th>Website</th>
                        <th>Artikel</th>
                        <th>Status Tenant</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </x-slot:head>
                @foreach ($companies as $company)
                    @php $sub = $company->latestSubscription; @endphp
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $company->name }}</div>
                            <div class="small text-muted">{{ $company->billing_email ?: $company->slug }}</div>
                        </td>
                        <td class="small">
                            <div class="fw-semibold">{{ $sub?->plan?->name ?? 'Belum ada paket' }}</div>
                            @if ($sub)
                                <span class="text-muted">{{ $sub->status->label() }}</span>
                            @endif
                        </td>
                        <td>{{ $company->memberships_count }}</td>
                        <td>{{ $company->websites_count }}</td>
                        <td>{{ $company->articles_count }}</td>
                        <td>
                            <x-nb.badge :variant="$company->isSuspended() ? 'fail' : ($company->is_internal ? 'info' : 'pass')">
                                {{ $company->isSuspended() ? 'Suspended' : ($company->is_internal ? 'Internal' : ucfirst($company->status)) }}
                            </x-nb.badge>
                        </td>
                        <td class="text-end">
                            <a href="{{ route('master-admin.companies.show', $company) }}" class="btn-nb btn-nb-sm btn-nb-primary">Kelola</a>
                        </td>
                    </tr>
                @endforeach
            </x-nb.table>

            <div class="mt-3">{{ $companies->links() }}</div>
        @endif
    </x-nb.card>
@endsection
