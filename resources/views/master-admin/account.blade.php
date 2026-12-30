@extends('layouts.master-admin')

@section('title', 'Master Account & Security')
@section('page_title', 'Master Account & Security')

@section('content')
    <div class="mb-4">
        <h2 class="h4 fw-bold mb-1">Akun Master Admin &amp; Keamanan</h2>
        <p class="small text-muted mb-0">Kelola informasi akun pemilik platform dan tinjau aktivitas platform terbaru Anda.</p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Profil Pemilik Platform">
                <dl class="nb-kv-list mb-3">
                    <div class="nb-kv-row"><dt>Nama</dt><dd class="fw-semibold">{{ $user->name }}</dd></div>
                    <div class="nb-kv-row"><dt>Email</dt><dd>{{ $user->email }}</dd></div>
                    <div class="nb-kv-row"><dt>Otorisasi</dt><dd><x-nb.badge variant="warning">Master Admin (Platform Owner)</x-nb.badge></dd></div>
                </dl>
                <a href="{{ route('profile.show') }}" class="btn-nb btn-nb-sm">Ubah Password Akun</a>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Aktivitas Platform Terbaru Anda">
                @if ($recentMasterLogs->isEmpty())
                    <p class="small text-muted mb-0">Belum ada catatan aktivitas platform.</p>
                @else
                    <x-nb.table>
                        <x-slot:head>
                            <tr><th>Waktu</th><th>Aksi</th><th>IP</th></tr>
                        </x-slot:head>
                        @foreach ($recentMasterLogs as $log)
                            <tr>
                                <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i') }}</td>
                                <td class="small fw-semibold">{{ $log->action }}</td>
                                <td class="small text-muted">{{ $log->ip_address ?: '-' }}</td>
                            </tr>
                        @endforeach
                    </x-nb.table>
                @endif
            </x-nb.card>
        </div>
    </div>
@endsection
