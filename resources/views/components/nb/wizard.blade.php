@props([
    'id' => 'saasWizard',
    'title',
    'subtitle' => null,
    'action',
    'method' => 'POST',
    'cancelUrl',
    'draftKey' => null,
    'steps' => [],
    'submitLabel' => 'Simpan',
    'initialStep' => 1,
    'draftUpdatedAt' => null,
    'hasDraft' => false,
    'enctype' => null,
])

@php
    $totalSteps = count($steps);
    $normalizedMethod = strtoupper($method);
    $formMethod = in_array($normalizedMethod, ['GET', 'POST'], true) ? $normalizedMethod : 'POST';
    $startStep = max(1, min((int) $initialStep, max(1, $totalSteps)));
@endphp

<div
    id="{{ $id }}"
    class="saas-wizard-shell"
    data-wizard
    data-wizard-id="{{ $id }}"
    data-wizard-total="{{ $totalSteps }}"
    data-wizard-initial-step="{{ $startStep }}"
    data-wizard-cancel-url="{{ $cancelUrl }}"
    @if ($draftKey)
        data-wizard-draft-key="{{ $draftKey }}"
        data-wizard-draft-url="{{ route('wizard-drafts.upsert', ['wizardKey' => $draftKey]) }}"
        data-wizard-draft-delete-url="{{ route('wizard-drafts.destroy', ['wizardKey' => $draftKey]) }}"
    @endif
>
    {{-- Focused Wizard Top Header --}}
    <div class="saas-wizard-header">
        <div class="d-flex flex-wrap align-items-start justify-content-between gap-2 mb-3">
            <div class="min-w-0">
                <h2 class="h4 fw-bold mb-1">{{ $title }}</h2>
                @if ($subtitle)
                    <p class="small text-muted mb-0">{{ $subtitle }}</p>
                @endif
            </div>
            @if ($draftKey)
                <div class="saas-wizard-draft-status" data-wizard-draft-status aria-live="polite">
                    @if ($hasDraft && $draftUpdatedAt)
                        <span class="saas-draft-pill is-saved">
                            <i class="bi bi-cloud-check" aria-hidden="true"></i>
                            <span>Draft dimuat ({{ $draftUpdatedAt }})</span>
                        </span>
                    @else
                        <span class="saas-draft-pill">
                            <i class="bi bi-cloud" aria-hidden="true"></i>
                            <span>Draft siap disimpan</span>
                        </span>
                    @endif
                </div>
            @endif
        </div>

        {{-- Simple Progress Indicator: Step X of N — Step Title --}}
        <div class="saas-wizard-progress-meta">
            <span class="saas-wizard-step-counter" data-wizard-counter>
                Step {{ $startStep }} of {{ $totalSteps }} — {{ $steps[$startStep - 1]['title'] ?? '' }}
            </span>
            <span class="small text-muted" data-wizard-percent>
                {{ $totalSteps > 0 ? round(($startStep / $totalSteps) * 100) : 100 }}%
            </span>
        </div>

        <div class="saas-wizard-progress-track" role="progressbar" aria-valuemin="1" aria-valuemax="{{ max(1, $totalSteps) }}" aria-valuenow="{{ $startStep }}" data-wizard-progressbar>
            <div class="saas-wizard-progress-fill" data-wizard-progress-fill style="width: {{ $totalSteps > 0 ? round(($startStep / $totalSteps) * 100) : 100 }}%;"></div>
        </div>

        {{-- Compact Step Pills (Completed = clickable, Active = highlighted, Upcoming = subtle) --}}
        <ol class="saas-wizard-stepper" aria-label="Tahapan proses">
            @foreach ($steps as $idx => $step)
                @php $stepNum = $idx + 1; @endphp
                <li
                    class="saas-wizard-stepper-item {{ $stepNum === $startStep ? 'is-active' : ($stepNum < $startStep ? 'is-done' : '') }}"
                    data-wizard-indicator="{{ $stepNum }}"
                    data-step-title="{{ $step['title'] }}"
                >
                    <button
                        type="button"
                        class="saas-wizard-stepper-btn"
                        data-wizard-jump="{{ $stepNum }}"
                        @if ($stepNum > $startStep) disabled @endif
                    >
                        <span class="saas-wizard-stepper-num">
                            <span class="step-index">{{ $stepNum }}</span>
                            <i class="bi bi-check-lg step-check" aria-hidden="true"></i>
                        </span>
                        <span class="saas-wizard-stepper-label">{{ $step['title'] }}</span>
                    </button>
                </li>
            @endforeach
        </ol>
    </div>

    {{-- Optional Draft Restored Notice --}}
    @if ($draftKey && $hasDraft)
        <div class="saas-wizard-draft-banner mb-3" data-wizard-draft-banner>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="small">
                    <i class="bi bi-info-circle text-primary me-1" aria-hidden="true"></i>
                    Draft tersimpan sebelumnya telah dimuat otomatis agar pekerjaan Anda tidak hilang.
                </div>
                <button type="button" class="btn-nb btn-nb-ghost btn-nb-sm" data-wizard-discard-draft>
                    Mulai dari Awal
                </button>
            </div>
        </div>
    @endif

    {{-- Validation Summary Banner (shown only on step validation error) --}}
    <div class="alert alert-danger d-none mb-3 py-2 px-3 small" role="alert" data-wizard-error-banner>
        <i class="bi bi-exclamation-circle-fill me-1" aria-hidden="true"></i>
        <span data-wizard-error-text>Periksa kembali input pada tahap ini sebelum melanjutkan.</span>
    </div>

    {{-- Main Wizard Form --}}
    <form
        method="{{ $formMethod }}"
        action="{{ $action }}"
        @if ($enctype) enctype="{{ $enctype }}" @endif
        novalidate
        data-wizard-form
        class="saas-wizard-card"
    >
        @csrf
        @if (! in_array($normalizedMethod, ['GET', 'POST'], true))
            @method($normalizedMethod)
        @endif
        @if ($draftKey)
            <input type="hidden" name="_wizard_draft_key" value="{{ $draftKey }}">
        @endif

        <div class="saas-wizard-body">
            {{ $slot }}
        </div>

        {{-- Consistent Wizard Navigation Footer --}}
        <div class="saas-wizard-footer">
            <div class="saas-wizard-footer-left">
                <button type="button" class="btn-nb btn-nb-ghost" data-wizard-cancel>
                    Batal
                </button>
                <button type="button" class="btn-nb btn-nb-outline d-none" data-wizard-back>
                    <i class="bi bi-arrow-left" aria-hidden="true"></i>
                    <span>Back</span>
                </button>
            </div>

            <div class="saas-wizard-footer-right">
                @if ($draftKey)
                    <button type="button" class="btn-nb btn-nb-outline" data-wizard-save-draft>
                        <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                        <span>Simpan Draft</span>
                    </button>
                @endif

                <button type="button" class="btn-nb btn-nb-ghost d-none" data-wizard-skip>
                    <span>Lewati Tahap Ini</span>
                </button>

                <button type="button" class="btn-nb btn-nb-primary" data-wizard-next>
                    <span>Continue</span>
                    <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </button>

                <button
                    type="submit"
                    class="btn-nb btn-nb-primary d-none"
                    data-wizard-submit
                    data-loading-text="Menyimpan..."
                >
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    <span>{{ $submitLabel }}</span>
                </button>
            </div>
        </div>
    </form>

    {{-- Unsaved Changes Cancel Confirmation Modal --}}
    <div class="modal fade" id="{{ $id }}CancelModal" tabindex="-1" aria-hidden="true" data-wizard-cancel-modal>
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content nb-modal-content">
                <div class="modal-header nb-modal-header">
                    <h3 class="modal-title h6 fw-bold mb-0">Batalkan Proses?</h3>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body p-4">
                    <p class="small text-muted mb-0">
                        Anda memiliki perubahan yang belum disimpan. Jika Anda keluar sekarang, perubahan sejak penyimpanan terakhir akan hilang.
                    </p>
                </div>
                <div class="modal-footer border-top bg-light d-flex justify-content-end gap-2">
                    <button type="button" class="btn-nb btn-nb-outline btn-nb-sm" data-bs-dismiss="modal">
                        Lanjutkan Mengisi
                    </button>
                    <a href="{{ $cancelUrl }}" class="btn-nb btn-nb-danger btn-nb-sm" data-wizard-confirm-cancel>
                        Ya, Batalkan
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
