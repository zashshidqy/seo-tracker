@extends('layouts.master-admin')

@section('title', 'Platform Audit Logs')
@section('page_title', 'Master Admin — Platform Audit Logs')

@section('content')
    <div class="mb-4">
        <h1 class="h4 fw-bold mb-1">Platform Audit Logs</h1>
        <p class="small text-muted mb-0">Catatan aktivitas sistem, perubahan langganan, akses Master Admin, dan perubahan konfigurasi keamanan.</p>
    </div>

    <x-nb.card title="Riwayat Aktivitas ({{ $logs->total() }})">
        @if ($logs->isEmpty())
            <x-nb.state variant="empty" title="Belum ada audit log" description="Aktivitas penting pada platform akan muncul di sini." />
        @else
            <x-nb.table>
                <x-slot:head>
                    <tr>
                        <th>Waktu</th>
                        <th>Aksi</th>
                        <th>Aktor</th>
                        <th>Perusahaan</th>
                        <th>IP</th>
                    </tr>
                </x-slot:head>
                @foreach ($logs as $log)
                    <tr>
                        <td class="small text-nowrap">{{ $log->created_at?->format('d M Y H:i:s') }}</td>
                        <td class="small fw-semibold">{{ $log->action }}</td>
                        <td class="small">{{ $log->user?->name ?? 'System' }}</td>
                        <td class="small">{{ $log->company?->name ?? 'Platform' }}</td>
                        <td class="small text-muted">{{ $log->ip_address ?: '-' }}</td>
                    </tr>
                @endforeach
            </x-nb.table>
            <div class="mt-3">{{ $logs->links() }}</div>
        @endif
    </x-nb.card>
@endsection
