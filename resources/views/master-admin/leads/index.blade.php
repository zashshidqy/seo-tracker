@extends('layouts.master-admin')

@section('title', 'Customer Leads')
@section('page_title', 'Customer Leads & Marketing Consent')

@section('content')
    <x-nb.page-header title="Customer Leads CRM" description="Kelola data pendaftaran pelanggan, nomor telepon E.164, status trial, serta persetujuan pemasaran (khusus tim platform — tidak terlihat oleh tenant)." :accent="true" />

    <x-nb.card title="Daftar Customer Leads">
        <div class="table-responsive">
            <table class="table table-sm table-bordered border-dark mb-0 small">
                <thead>
                    <tr>
                        <th>Nama &amp; Perusahaan</th>
                        <th>Email &amp; Telepon</th>
                        <th>Minat / Trial</th>
                        <th>Marketing Consent</th>
                        <th>Status Lead &amp; Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($leads as $lead)
                        <tr>
                            <td class="fw-bold">{{ $lead->name }}<div class="fw-normal text-muted">{{ $lead->company_name ?: 'Belum diisi' }}</div></td>
                            <td>{{ $lead->email }}<div class="font-monospace text-muted">{{ $lead->phone_e164 ?: '—' }}</div></td>
                            <td>{{ $lead->plan_interest }}<div class="text-muted">Trial: {{ $lead->trial_status }}</div></td>
                            <td>
                                @if ($lead->marketing_consent)
                                    <x-nb.badge variant="pass">Opt-In ({{ $lead->marketing_consent_version }})</x-nb.badge>
                                @else
                                    <x-nb.badge variant="neutral">Tidak Opt-In</x-nb.badge>
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('master-admin.leads.update', $lead) }}" class="d-flex flex-column gap-1">
                                    @csrf
                                    @method('PATCH')
                                    <div class="d-flex gap-1">
                                        <select name="lead_status" class="form-select form-select-sm nb-input">
                                            @foreach (['new', 'contacted', 'qualified', 'converted', 'unsubscribed', 'lost'] as $st)
                                                <option value="{{ $st }}" @selected($lead->lead_status === $st)>{{ strtoupper($st) }}</option>
                                            @endforeach
                                        </select>
                                        <x-nb.button type="submit" size="sm" variant="primary">Simpan</x-nb.button>
                                    </div>
                                    <input type="text" name="follow_up_notes" value="{{ $lead->follow_up_notes }}" class="form-control form-control-sm nb-input" placeholder="Catatan follow-up...">
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center p-4 text-muted">Belum ada data customer lead.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-nb.card>
@endsection
