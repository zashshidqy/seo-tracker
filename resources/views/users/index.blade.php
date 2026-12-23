@extends('layouts.app')

@section('title', 'User Management')
@section('breadcrumb', 'SEO TRACKER / Configuration / User Management')
@section('page_title', 'User Management')

@section('content')
    <x-nb.page-header
        title="User Management"
        description="Kelola akun pengguna internal, hak akses role (Administrator, SEO Staff, Management), dan status keaktifan akun."
        :accent="true"
    >
        <x-slot:actions>
            <x-nb.button :href="route('users.create')" size="sm" variant="primary" icon="bi-person-plus-fill">
                Tambah Pengguna
            </x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <x-nb.table caption="Daftar pengguna internal SEO TRACKER">
        <x-slot:toolbar>
            <form method="GET" action="{{ route('users.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label for="q" class="nb-label mb-1">Cari Nama / Email</label>
                    <input id="q" type="search" name="q" value="{{ $filters['q'] }}" class="form-control nb-input" placeholder="Cari pengguna...">
                </div>
                <div class="col-12 col-md-4">
                    <label for="role" class="nb-label mb-1">Role</label>
                    <select id="role" name="role" class="form-select nb-input">
                        <option value="">Semua Role</option>
                        @foreach ($roles as $roleOption)
                            <option value="{{ $roleOption->value }}" @selected($filters['role'] === $roleOption->value)>
                                {{ $roleOption->label() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2">
                    <x-nb.button type="submit" variant="primary" class="w-100" icon="bi-funnel-fill">Filter</x-nb.button>
                </div>
            </form>
        </x-slot:toolbar>

        <x-slot:mobileCards>
            @forelse ($users as $managedUser)
                <div class="nb-mobile-card-item">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <div>
                            <div class="nb-mobile-card-title">{{ $managedUser->name }}</div>
                            <div class="nb-mobile-card-url">{{ $managedUser->email }}</div>
                        </div>
                        @if ($managedUser->isActive())
                            <x-nb.badge variant="pass">Aktif</x-nb.badge>
                        @else
                            <x-nb.badge variant="fail">Nonaktif</x-nb.badge>
                        @endif
                    </div>
                    <div class="nb-mobile-card-meta">
                        <x-nb.badge variant="primary" icon="bi-shield-check">
                            {{ $managedUser->role?->label() }}
                        </x-nb.badge>
                    </div>
                    <div class="nb-mobile-card-actions">
                        <x-nb.button :href="route('users.edit', $managedUser)" size="sm" icon="bi-pencil-square">
                            Edit
                        </x-nb.button>
                        @can('deactivate', $managedUser)
                            <form method="POST" action="{{ route('users.toggle-active', $managedUser) }}">
                                @csrf
                                @method('PATCH')
                                <x-nb.button
                                    type="submit"
                                    :variant="$managedUser->isActive() ? 'danger' : 'secondary'"
                                    size="sm"
                                >
                                    {{ $managedUser->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}
                                </x-nb.button>
                            </form>
                        @endcan
                    </div>
                </div>
            @empty
                <x-nb.state variant="empty" title="Tidak ada pengguna ditemukan" />
            @endforelse
        </x-slot:mobileCards>

        <x-slot:head>
            <tr>
                <th>Nama &amp; Email</th>
                <th>Role</th>
                <th>Status</th>
                <th class="text-end">Aksi</th>
            </tr>
        </x-slot:head>

        @forelse ($users as $managedUser)
            <tr>
                <td>
                    <div class="fw-bold">{{ $managedUser->name }}</div>
                    <div class="small text-muted">{{ $managedUser->email }}</div>
                </td>
                <td>
                    <x-nb.badge variant="primary" icon="bi-shield-check">
                        {{ $managedUser->role?->label() }}
                    </x-nb.badge>
                </td>
                <td>
                    @if ($managedUser->isActive())
                        <x-nb.badge variant="pass">Aktif</x-nb.badge>
                    @else
                        <x-nb.badge variant="fail">Nonaktif</x-nb.badge>
                    @endif
                </td>
                <td class="text-end">
                    <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                        <x-nb.button :href="route('users.edit', $managedUser)" size="sm" icon="bi-pencil-square">
                            Edit
                        </x-nb.button>
                        @can('deactivate', $managedUser)
                            <form method="POST" action="{{ route('users.toggle-active', $managedUser) }}">
                                @csrf
                                @method('PATCH')
                                <x-nb.button
                                    type="submit"
                                    :variant="$managedUser->isActive() ? 'danger' : 'secondary'"
                                    size="sm"
                                >
                                    {{ $managedUser->isActive() ? 'Nonaktifkan' : 'Aktifkan' }}
                                </x-nb.button>
                            </form>
                        @endcan
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="4" class="p-4">
                    <x-nb.state variant="empty" title="Tidak ada pengguna ditemukan" />
                </td>
            </tr>
        @endforelse

        @if ($users->hasPages())
            <x-slot:pagination>
                {{ $users->links('pagination::bootstrap-5') }}
            </x-slot:pagination>
        @endif
    </x-nb.table>
@endsection
