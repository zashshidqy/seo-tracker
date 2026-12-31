@extends('layouts.app')

@section('title', 'Support Tickets')
@section('breadcrumb', 'SEO TRACKER / Support Tickets')
@section('page_title', 'Support Tickets')

@section('content')
    <x-nb.page-header
        title="Bantuan & Tiket Dukungan"
        description="Ajukan pertanyaan teknis, kendala penagihan, verifikasi perusahaan, atau permohonan peninjauan akun kepada tim platform."
        :accent="true"
    />

    <div class="row g-4">
        <div class="col-12 col-lg-5">
            <x-nb.card title="Buat Tiket Baru" :accent="true">
                <form method="POST" action="{{ route('support-tickets.store') }}" data-submit-lock>
                    @csrf
                    <x-nb.input name="subject" label="Subjek" placeholder="Ringkasan kendala Anda" :required="true" />
                    <div class="row g-2">
                        <div class="col-6">
                            <x-nb.select
                                name="category"
                                label="Kategori"
                                :options="[
                                    'technical' => 'Teknis',
                                    'billing' => 'Penagihan',
                                    'subscription' => 'Langganan & Trial',
                                    'verification' => 'Verifikasi',
                                    'abuse_appeal' => 'Banding Keamanan',
                                    'general' => 'Umum',
                                ]"
                                selected="technical"
                                :required="true"
                            />
                        </div>
                        <div class="col-6">
                            <x-nb.select
                                name="priority"
                                label="Prioritas"
                                :options="['low' => 'Rendah', 'medium' => 'Sedang', 'high' => 'Tinggi', 'urgent' => 'Mendesak']"
                                selected="medium"
                                :required="true"
                            />
                        </div>
                    </div>
                    <x-nb.textarea name="message" label="Detail Permasalahan" :rows="4" :required="true" placeholder="Jelaskan kronologi atau halaman yang bermasalah..." />
                    <x-nb.button type="submit" variant="primary" size="sm" icon="bi-send-fill" loading-text="Mengirim...">
                        Kirim Tiket
                    </x-nb.button>
                </form>
            </x-nb.card>
        </div>

        <div class="col-12 col-lg-7">
            <x-nb.card title="Riwayat Tiket Perusahaan">
                @forelse ($tickets as $ticket)
                    <div class="nb-mobile-card-item mb-2">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <a href="{{ route('support-tickets.show', $ticket) }}" class="fw-bold text-dark text-decoration-underline">
                                {{ $ticket->ticket_number }} — {{ $ticket->subject }}
                            </a>
                            <div class="d-flex gap-1">
                                <x-nb.badge variant="info">{{ strtoupper($ticket->status) }}</x-nb.badge>
                                <x-nb.badge variant="neutral">{{ strtoupper($ticket->priority) }}</x-nb.badge>
                            </div>
                        </div>
                        <div class="small text-muted mt-1">
                            Dibuat oleh {{ $ticket->user?->name }} &middot; {{ $ticket->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i') }}
                        </div>
                    </div>
                @empty
                    <x-nb.state variant="empty" icon="bi-life-preserver" title="Belum ada tiket dukungan" description="Buat tiket di samping apabila Anda memerlukan bantuan tim kami." />
                @endforelse
            </x-nb.card>
        </div>
    </div>
@endsection
