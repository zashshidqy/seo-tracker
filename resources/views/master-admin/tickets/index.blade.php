@extends('layouts.master-admin')

@section('title', 'Support Tickets')
@section('page_title', 'Customer Support Tickets')

@section('content')
    <x-nb.page-header title="Customer Support Ticketing" description="Kelola tiket pelanggan lintas perusahaan, penugasan agen, SLA, serta catatan internal." :accent="true" />

    <x-nb.card title="Filter & Antrean Tiket">
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-6 col-md-3">
                <label for="status" class="nb-label mb-1">Status</label>
                <select id="status" name="status" class="form-select nb-input">
                    <option value="">Semua Status</option>
                    @foreach ($statuses as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ strtoupper($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="priority" class="nb-label mb-1">Prioritas</label>
                <select id="priority" name="priority" class="form-select nb-input">
                    <option value="">Semua Prioritas</option>
                    @foreach ($priorities as $pr)
                        <option value="{{ $pr }}" @selected($filters['priority'] === $pr)>{{ strtoupper($pr) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3">
                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-funnel-fill">Filter</x-nb.button>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-sm table-bordered border-dark mb-0 small">
                <thead>
                    <tr>
                        <th>Tiket</th>
                        <th>Perusahaan &amp; Customer</th>
                        <th>Kategori / Prioritas</th>
                        <th>Status / Agen</th>
                        <th>SLA</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $ticket)
                        <tr>
                            <td class="fw-bold">{{ $ticket->ticket_number }}<div class="fw-normal text-muted">{{ $ticket->subject }}</div></td>
                            <td>{{ $ticket->company?->name }}<div class="text-muted">{{ $ticket->user?->email }}</div></td>
                            <td><x-nb.badge variant="neutral">{{ $ticket->category }}</x-nb.badge> <x-nb.badge variant="warning">{{ strtoupper($ticket->priority) }}</x-nb.badge></td>
                            <td><x-nb.badge variant="info">{{ strtoupper($ticket->status) }}</x-nb.badge><div class="text-muted">{{ $ticket->assignedAgent?->name ?? 'Unassigned' }}</div></td>
                            <td>{{ $ticket->sla_due_at?->timezone(config('app.timezone'))->format('d M H:i') ?? '—' }}</td>
                            <td class="text-end">
                                <x-nb.button :href="route('master-admin.tickets.show', $ticket)" size="sm" variant="primary">Buka</x-nb.button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center p-4 text-muted">Belum ada tiket dukungan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-nb.card>
@endsection
