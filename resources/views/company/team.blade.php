@extends('layouts.app')

@section('title', 'Tim Perusahaan')
@section('breadcrumb', 'SEO TRACKER / Team Members')
@section('page_title', 'Team Members')

@section('content')
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
        <div>
            <h1 class="h4 fw-bold mb-1">Team Members — {{ $company->name }}</h1>
            <p class="small text-muted mb-0">
                Kelola anggota tim dan role akses perusahaan Anda. Penggunaan kursi aktif: <strong>{{ $seatCheck['current'] }} / {{ $seatCheck['limit'] ?? '∞' }}</strong>.
            </p>
        </div>
        <a href="{{ route('company.subscription.index') }}" class="btn-nb btn-nb-sm">Lihat Kuota Paket</a>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Undang Anggota Tim Baru">
                @if (! $seatCheck['allowed'])
                    <x-nb.alert variant="warning" title="Batas Anggota Tim Tercapai" class="mb-3">
                        {{ $seatCheck['reason'] }} Hubungi Master Admin atau ajukan upgrade di halaman My Subscription.
                    </x-nb.alert>
                @endif

                <form method="POST" action="{{ route('company.team.invite') }}" data-submit-lock>
                    @csrf
                    <div class="mb-3">
                        <label for="email" class="nb-label">Email Anggota</label>
                        <input id="email" type="email" name="email" value="{{ old('email') }}" class="form-control nb-input @error('email') is-invalid @enderror" required placeholder="staf@perusahaan.com">
                        @error('email')
                            <div class="nb-error-text">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="role" class="nb-label">Role di Perusahaan</label>
                        <select id="role" name="role" class="form-select nb-input" required>
                            @foreach ($roles as $role)
                                <option value="{{ $role->value }}">{{ $role->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="btn-nb btn-nb-primary w-100" @disabled(! $seatCheck['allowed']) data-loading-text="Mengirim undangan...">
                        <i class="bi bi-envelope-plus" aria-hidden="true"></i> Kirim Undangan Email
                    </button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Anggota Aktif ({{ $memberships->count() }})">
                <x-nb.table>
                    <x-slot:head>
                        <tr>
                            <th>Anggota</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </x-slot:head>
                    @foreach ($memberships as $membership)
                        <tr>
                            <td>
                                <div class="fw-bold">{{ $membership->user?->name }}</div>
                                <div class="small text-muted">{{ $membership->user?->email }}</div>
                            </td>
                            <td>
                                <form method="POST" action="{{ route('company.team.role', $membership) }}" class="d-flex gap-1 align-items-center">
                                    @csrf
                                    @method('PATCH')
                                    <select name="role" class="form-select form-select-sm nb-input" style="min-width:130px;">
                                        @foreach ($roles as $role)
                                            <option value="{{ $role->value }}" @selected($membership->role === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn-nb btn-nb-sm">Simpan</button>
                                </form>
                            </td>
                            <td>
                                <x-nb.badge :variant="$membership->is_active ? 'pass' : 'fail'">
                                    {{ $membership->is_active ? 'Aktif' : 'Nonaktif' }}
                                </x-nb.badge>
                            </td>
                            <td class="text-end">
                                @if ((int) $membership->user_id !== (int) auth()->id())
                                    <form method="POST" action="{{ route('company.team.toggle', $membership) }}" class="d-inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="btn-nb btn-nb-sm">
                                            {{ $membership->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                @else
                                    <span class="small text-muted">Anda</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-nb.table>
            </x-nb.card>
        </div>
    </div>

    @if ($pendingInvitations->isNotEmpty())
        <x-nb.card title="Undangan Tertunda ({{ $pendingInvitations->count() }})">
            <x-nb.table>
                <x-slot:head>
                    <tr><th>Email</th><th>Role</th><th>Berlaku Sampai</th></tr>
                </x-slot:head>
                @foreach ($pendingInvitations as $inv)
                    <tr>
                        <td class="fw-semibold">{{ $inv->email }}</td>
                        <td><x-nb.badge variant="info">{{ $inv->role->label() }}</x-nb.badge></td>
                        <td class="small text-muted">{{ $inv->expires_at?->format('d M Y H:i') }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
        </x-nb.card>
    @endif
@endsection
