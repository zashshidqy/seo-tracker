@extends('layouts.app')

@section('title', $ticket->ticket_number.' — Support Ticket')
@section('breadcrumb', 'SEO TRACKER / Support Tickets / '.$ticket->ticket_number)
@section('page_title', $ticket->ticket_number)

@section('content')
    <x-nb.page-header :title="$ticket->ticket_number.' — '.$ticket->subject" :description="'Status: '.strtoupper($ticket->status).' · Prioritas: '.strtoupper($ticket->priority)" :accent="true">
        <x-slot:actions>
            <x-nb.button :href="route('support-tickets.index')" size="sm" icon="bi-arrow-left">Daftar Tiket</x-nb.button>
        </x-slot:actions>
    </x-nb.page-header>

    <x-nb.card title="Percakapan Tiket" class="mb-4">
        <div class="d-flex flex-column gap-3 mb-4">
            @foreach ($ticket->publicMessages as $msg)
                <div class="p-3 border border-2 border-dark rounded {{ $msg->sender_type === 'agent' ? 'bg-light' : 'bg-white' }}">
                    <div class="d-flex justify-content-between align-items-center mb-1 small">
                        <span class="fw-bold">{{ $msg->sender?->name ?? 'User' }} ({{ $msg->sender_type === 'agent' ? 'Tim Support' : 'Customer' }})</span>
                        <span class="text-muted">{{ $msg->created_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}</span>
                    </div>
                    <div class="small" style="white-space: pre-line;">{{ $msg->body }}</div>
                </div>
            @endforeach
        </div>

        @if ($ticket->status !== 'closed')
            <form method="POST" action="{{ route('support-tickets.reply', $ticket) }}" data-submit-lock>
                @csrf
                <x-nb.textarea name="message" label="Tulis Balasan" :rows="3" :required="true" />
                <x-nb.button type="submit" variant="primary" size="sm" icon="bi-reply-fill" loading-text="Mengirim...">
                    Kirim Balasan
                </x-nb.button>
            </form>
        @endif
    </x-nb.card>
@endsection
