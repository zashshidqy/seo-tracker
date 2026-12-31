@extends('layouts.master-admin')

@section('title', $ticket->ticket_number.' — Support Ticket')
@section('page_title', $ticket->ticket_number)

@section('content')
    <x-nb.page-header :title="$ticket->ticket_number.' — '.$ticket->subject" :description="($ticket->company?->name ?? 'Workspace').' · '.($ticket->user?->email ?? '')" :accent="true">
        <x-slot:actions>
            <x-nb.button :href="route('master-admin.tickets.index')" size="sm" icon="bi-arrow-left">Daftar Tiket</x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <div class="row g-4">
        <div class="col-12 col-lg-8">
            <x-nb.card title="Percakapan & Catatan Internal">
                <div class="d-flex flex-column gap-3 mb-4">
                    @foreach ($ticket->messages as $msg)
                        <div class="p-3 border border-2 border-dark rounded {{ $msg->is_internal_note ? 'bg-warning-subtle' : ($msg->sender_type === 'agent' ? 'bg-light' : 'bg-white') }}">
                            <div class="d-flex justify-content-between align-items-center mb-1 small">
                                <span class="fw-bold">
                                    {{ $msg->sender?->name ?? 'User' }}
                                    @if ($msg->is_internal_note)
                                        <x-nb.badge variant="warning">Internal Note (Tersembunyi dari Customer)</x-nb.badge>
                                    @endif
                                </span>
                                <span class="text-muted">{{ $msg->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                            </div>
                            <div class="small" style="white-space: pre-line;">{{ $msg->body }}</div>
                        </div>
                    @endforeach
                </div>

                <form method="POST" action="{{ route('master-admin.tickets.messages.store', $ticket) }}" data-submit-lock>
                    @csrf
                    <x-nb.textarea name="body" label="Balasan / Catatan Internal" :rows="3" :required="true" />
                    <div class="form-check mb-3">
                        <input id="is_internal_note" type="checkbox" name="is_internal_note" value="1" class="form-check-input nb-checkbox">
                        <label for="is_internal_note" class="form-check-label small fw-semibold">Simpan sebagai Catatan Internal (tidak ditampilkan kepada customer)</label>
                    </div>
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-send-fill" loading-text="Menyimpan...">
                        Kirim Pesan
                    </x-nb.button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-4">
            <x-nb.card title="Kelola Status & Penugasan">
                <form method="POST" action="{{ route('master-admin.tickets.update', $ticket) }}" data-submit-lock>
                    @csrf
                    @method('PATCH')
                    <x-nb.select name="status" label="Status" :options="collect($statuses)->mapWithKeys(fn ($s) => [$s => strtoupper($s)])->all()" :selected="$ticket->status" :required="true" />
                    <x-nb.select name="priority" label="Prioritas" :options="collect($priorities)->mapWithKeys(fn ($p) => [$p => strtoupper($p)])->all()" :selected="$ticket->priority" :required="true" />
                    <x-nb.select name="assigned_agent_id" label="Agen Ditugaskan" :options="$agents->mapWithKeys(fn ($a) => [$a->id => $a->name])->all()" :selected="$ticket->assigned_agent_id" placeholder="-- Belum ditugaskan --" />
                    <x-nb.textarea name="resolution_summary" label="Ringkasan Penyelesaian" :value="$ticket->resolution_summary" :rows="3" />
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-save">Simpan Status</x-nb.button>
                </form>
            </x-nb.card>
        </div>
    </div>
@endsection
