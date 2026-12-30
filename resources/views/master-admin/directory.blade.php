@extends('layouts.master-admin')

@section('title', 'Users & Websites Directory')
@section('page_title', 'Users & Websites Directory')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h2 class="h4 fw-bold mb-1">Direktori Pengguna &amp; Website Lintas Perusahaan</h2>
            <p class="small text-muted mb-0">Pemantauan seluruh akun pengguna dan domain website yang terdaftar pada platform SEO TRACKER.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('master-admin.directory.index', ['tab' => 'users', 'q' => $search]) }}" class="btn-nb btn-nb-sm {{ $tab === 'users' ? 'btn-nb-primary' : '' }}">
                Users ({{ $users->total() }})
            </a>
            <a href="{{ route('master-admin.directory.index', ['tab' => 'websites', 'q' => $search]) }}" class="btn-nb btn-nb-sm {{ $tab === 'websites' ? 'btn-nb-primary' : '' }}">
                Websites ({{ $websites->total() }})
            </a>
        </div>
    </div>

    <x-nb.card class="mb-4">
        <form method="GET" action="{{ route('master-admin.directory.index') }}" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="col-12 col-md-8">
                <label for="q" class="nb-label">Cari {{ $tab === 'users' ? 'Nama atau Email User' : 'Nama atau Domain Website' }}</label>
                <input id="q" type="text" name="q" value="{{ $search }}" class="form-control nb-input" placeholder="Ketik kata kunci pencarian...">
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn-nb btn-nb-primary flex-grow-1">Cari</button>
                <a href="{{ route('master-admin.directory.index', ['tab' => $tab]) }}" class="btn-nb">Reset</a>
            </div>
        </form>
    </x-nb.card>

    @if ($tab === 'users')
        <x-nb.card title="Daftar Pengguna Platform ({{ $users->total() }})">
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Pengguna</th>
                        <th>Role Platform / Tenant</th>
                        <th>Perusahaan</th>
                        <th>Verifikasi Email</th>
                        <th>Status</th>
                    </tr>
                </x-slot:head>
                @foreach ($users as $u)
                    <tr>
                        <td>
                            <div class="fw-bold">{{ $u->name }}</div>
                            <div class="small text-muted">{{ $u->email }}</div>
                        </td>
                        <td class="small">
                            @if ($u->isMasterAdmin())
                                <x-nb.badge variant="warning">Master Admin</x-nb.badge>
                            @else
                                <x-nb.badge variant="neutral">{{ $u->role?->label() ?? 'User' }}</x-nb.badge>
                            @endif
                        </td>
                        <td class="small">
                            @if ($u->companyMemberships->isEmpty())
                                <span class="text-muted">Belum tergabung</span>
                            @else
                                {{ $u->companyMemberships->map(fn ($m) => $m->company?->name)->filter()->implode(', ') }}
                            @endif
                        </td>
                        <td>
                            <x-nb.badge :variant="$u->hasVerifiedEmail() ? 'pass' : 'warning'">
                                {{ $u->hasVerifiedEmail() ? 'Terverifikasi' : 'Belum' }}
                            </x-nb.badge>
                        </td>
                        <td>
                            <x-nb.badge :variant="$u->isActive() ? 'pass' : 'fail'">
                                {{ $u->isActive() ? 'Aktif' : 'Nonaktif' }}
                            </x-nb.badge>
                        </td>
                    </tr>
                @endforeach
            </x-nb.table>
            <div class="mt-3">{{ $users->links() }}</div>
        </x-nb.card>
    @else
        <x-nb.card title="Daftar Website Platform ({{ $websites->total() }})">
            @if ($websites->isEmpty())
                <x-nb.state variant="empty" title="Belum ada website" description="Website yang ditambahkan pelanggan akan tampil di sini." />
            @else
                <x-nb.table>
                    <x-slot:head>
                        <tr>
                            <th>Website</th>
                            <th>Perusahaan</th>
                            <th>Platform</th>
                            <th>Verifikasi</th>
                            <th>GSC</th>
                            <th>Artikel</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($websites as $w)
                        <tr>
                            <td>
                                <div class="fw-bold">{{ $w->name }}</div>
                                <div class="small text-muted">{{ $w->domain }}</div>
                            </td>
                            <td class="small">
                                @if ($w->company)
                                    <a href="{{ route('master-admin.companies.show', $w->company) }}" class="fw-semibold text-decoration-underline">{{ $w->company->name }}</a>
                                @else
                                    <span class="text-muted">Legacy (Unscoped)</span>
                                @endif
                            </td>
                            <td class="small">{{ $w->platform?->label() }}</td>
                            <td><x-nb.badge :variant="$w->isVerified() ? 'pass' : 'warning'">{{ $w->verification_status?->label() }}</x-nb.badge></td>
                            <td><x-nb.badge :variant="$w->isGscConnected() ? 'pass' : 'neutral'">{{ $w->isGscConnected() ? 'Connected' : 'Belum' }}</x-nb.badge></td>
                            <td class="small fw-semibold">{{ $w->active_articles_count }}</td>
                        </tr>
                    @endforeach
                </x-nb.table>
                <div class="mt-3">{{ $websites->links() }}</div>
            @endif
        </x-nb.card>
    @endif
@endsection
