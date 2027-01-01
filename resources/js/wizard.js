/**
 * Reusable Step-by-Step Progressive Disclosure Wizard Engine
 * - Step-level validation before Continue (never loses user input)
 * - Back navigation without resetting inputs or unnecessary requests
 * - Real backend Draft persistence (Saving / Saved / Save Failed)
 * - Cancel confirmation when dirty
 * - Dynamic review binding & jump-to-step editing
 * - Double-submit prevention on final submit
 */

const csrfToken = () => document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

function serializeFormData(form) {
    const payload = {};
    const elements = Array.from(form.elements);

    elements.forEach((el) => {
        if (!el.name || el.disabled) {
            return;
        }
        const name = el.name;
        if (name === '_token' || name === '_method' || name === '_wizard_draft_key') {
            return;
        }
        if (el.type === 'password') {
            return;
        }

        if (name.endsWith('[]')) {
            const cleanName = name.slice(0, -2);
            if (!Array.isArray(payload[cleanName])) {
                payload[cleanName] = [];
            }
            if ((el.type === 'checkbox' || el.type === 'radio')) {
                if (el.checked) {
                    payload[cleanName].push(el.value);
                }
            } else if (el.value !== '') {
                payload[cleanName].push(el.value);
            }
            return;
        }

        if (el.type === 'checkbox') {
            payload[name] = el.checked ? (el.value || '1') : '0';
        } else if (el.type === 'radio') {
            if (el.checked) {
                payload[name] = el.value;
            }
        } else {
            payload[name] = el.value;
        }
    });

    return payload;
}

function getFieldDisplayValue(form, fieldName) {
    const arrayInputs = form.querySelectorAll(`[name="${CSS.escape(fieldName)}[]"]`);
    if (arrayInputs.length > 0) {
        const labels = [];
        arrayInputs.forEach((input) => {
            if (input.checked) {
                const labelEl = input.id ? form.querySelector(`label[for="${CSS.escape(input.id)}"]`) : null;
                labels.push(labelEl ? labelEl.textContent.trim() : input.value);
            }
        });
        return labels.length > 0 ? labels.join(', ') : null;
    }

    const radios = form.querySelectorAll(`input[type="radio"][name="${CSS.escape(fieldName)}"]`);
    if (radios.length > 0) {
        const checked = Array.from(radios).find((r) => r.checked);
        if (!checked) {
            return null;
        }
        const labelEl = checked.id ? form.querySelector(`label[for="${CSS.escape(checked.id)}"]`) : null;
        return labelEl ? labelEl.textContent.trim() : checked.value;
    }

    const el = form.querySelector(`[name="${CSS.escape(fieldName)}"]`);
    if (!el) {
        return null;
    }
    if (el.tagName === 'SELECT') {
        return el.selectedOptions[0]?.textContent?.trim() || el.value || null;
    }
    if (el.type === 'checkbox') {
        return el.checked ? 'Aktif' : 'Tidak Aktif';
    }
    const raw = (el.value || '').trim();
    return raw !== '' ? raw : null;
}

function formatReviewValue(rawValue, formatType, fallback) {
    if (rawValue === null || rawValue === '') {
        return fallback;
    }
    if (formatType === 'idr') {
        const num = Number(rawValue);
        if (Number.isFinite(num)) {
            return `Rp ${num.toLocaleString('id-ID')}`;
        }
    }
    if (formatType === 'limit') {
        const num = Number(rawValue);
        if (Number.isFinite(num) && num >= 0) {
            return num.toLocaleString('id-ID');
        }
    }
    if (formatType === 'days') {
        return `${rawValue} hari`;
    }
    if (formatType === 'upper') {
        return String(rawValue).toUpperCase();
    }
    return rawValue;
}

function setFieldError(field, message) {
    field.classList.add('is-invalid');
    field.setAttribute('aria-invalid', 'true');
    const container = field.closest('.mb-3, .col-12, .col-6, .col-sm-6, .col-md-6, .saas-field-group') || field.parentElement;
    if (!container) {
        return;
    }
    let feedback = container.querySelector('.saas-wizard-field-error');
    if (!feedback) {
        feedback = document.createElement('div');
        feedback.className = 'invalid-feedback d-block saas-wizard-field-error';
        field.insertAdjacentElement('afterend', feedback);
    }
    feedback.textContent = message;
}

function clearStepErrors(stepEl) {
    stepEl.querySelectorAll('.is-invalid').forEach((field) => {
        field.classList.remove('is-invalid');
        field.removeAttribute('aria-invalid');
    });
    stepEl.querySelectorAll('.saas-wizard-field-error').forEach((el) => el.remove());
}

function isStepSilentlyValid(stepEl, form) {
    if (!stepEl) {
        return true;
    }
    if (stepEl.dataset.wizardOptional === '1') {
        return true;
    }

    const fields = Array.from(stepEl.querySelectorAll('input, select, textarea')).filter((el) => {
        if (el.disabled || el.type === 'hidden') {
            return false;
        }
        if (el.closest('.d-none, [hidden]')) {
            return false;
        }
        return true;
    });

    for (const field of fields) {
        if (!field.checkValidity()) {
            return false;
        }
        if (field.dataset.wizardRule === 'commercial-price') {
            const statusField = form.querySelector('[name="status"]');
            const isInternal = form.dataset.isInternalPlan === '1';
            const isTrial = form.dataset.isTrialPlan === '1';
            const statusValue = statusField ? statusField.value : 'draft';
            const numericPrice = Number(field.value || 0);
            if (!isInternal && !isTrial && statusValue === 'active' && numericPrice <= 0) {
                return false;
            }
        }
    }

    return true;
}

function validateStep(stepEl, form) {
    clearStepErrors(stepEl);

    const fields = Array.from(stepEl.querySelectorAll('input, select, textarea')).filter((el) => {
        if (el.disabled || el.type === 'hidden') {
            return false;
        }
        // Skip fields inside collapsed/hidden conditional sections
        if (el.closest('.d-none, [hidden]')) {
            return false;
        }
        return true;
    });

    let firstInvalid = null;

    for (const field of fields) {
        let errorMessage = '';

        if (!field.checkValidity()) {
            if (field.validity.valueMissing) {
                errorMessage = field.dataset.errorRequired || 'Kolom ini wajib diisi.';
            } else if (field.validity.typeMismatch) {
                errorMessage = field.dataset.errorType || 'Format input tidak sesuai.';
            } else if (field.validity.rangeUnderflow) {
                errorMessage = `Nilai minimal adalah ${field.min}.`;
            } else if (field.validity.rangeOverflow) {
                errorMessage = `Nilai maksimal adalah ${field.max}.`;
            } else if (field.validity.tooShort) {
                errorMessage = `Minimal ${field.minLength} karakter.`;
            } else if (field.validity.patternMismatch) {
                errorMessage = field.dataset.errorPattern || 'Format hanya boleh huruf, angka, garis bawah, atau tanda hubung.';
            } else {
                errorMessage = field.validationMessage || 'Input tidak valid.';
            }
        }

        // Custom domain rule: commercial active plan cannot have IDR 0 price
        if (!errorMessage && field.dataset.wizardRule === 'commercial-price') {
            const statusField = form.querySelector('[name="status"]');
            const isInternal = form.dataset.isInternalPlan === '1';
            const isTrial = form.dataset.isTrialPlan === '1';
            const statusValue = statusField ? statusField.value : 'draft';
            const numericPrice = Number(field.value || 0);
            if (!isInternal && !isTrial && statusValue === 'active' && numericPrice <= 0) {
                errorMessage = 'Paket komersial berstatus Active wajib memiliki harga lebih dari Rp 0 (atau ubah status ke Draft pada Step 1).';
            }
        }

        if (errorMessage) {
            setFieldError(field, errorMessage);
            if (!firstInvalid) {
                firstInvalid = field;
            }
        }
    }

    if (firstInvalid) {
        firstInvalid.focus({ preventScroll: false });
        return { valid: false, message: 'Lengkapi atau perbaiki kolom yang ditandai sebelum melanjutkan.' };
    }

    return { valid: true, message: '' };
}

export function initSaasWizards(root = document) {
    root.querySelectorAll('[data-wizard]').forEach((wizardEl) => {
        if (wizardEl.dataset.wizardBound === '1') {
            return;
        }
        wizardEl.dataset.wizardBound = '1';

        const form = wizardEl.querySelector('[data-wizard-form]');
        const steps = Array.from(wizardEl.querySelectorAll('[data-wizard-step]'));
        if (!form || steps.length === 0) {
            return;
        }

        const totalSteps = steps.length;
        const counterEl = wizardEl.querySelector('[data-wizard-counter]');
        const percentEl = wizardEl.querySelector('[data-wizard-percent]');
        const progressBar = wizardEl.querySelector('[data-wizard-progressbar]');
        const progressFill = wizardEl.querySelector('[data-wizard-progress-fill]');
        const errorBanner = wizardEl.querySelector('[data-wizard-error-banner]');
        const errorText = wizardEl.querySelector('[data-wizard-error-text]');
        const draftStatusEl = wizardEl.querySelector('[data-wizard-draft-status]');
        const draftBanner = wizardEl.querySelector('[data-wizard-draft-banner]');

        const cancelBtn = wizardEl.querySelector('[data-wizard-cancel]');
        const backBtn = wizardEl.querySelector('[data-wizard-back]');
        const nextBtn = wizardEl.querySelector('[data-wizard-next]');
        const skipBtn = wizardEl.querySelector('[data-wizard-skip]');
        const submitBtn = wizardEl.querySelector('[data-wizard-submit]');
        const saveDraftBtn = wizardEl.querySelector('[data-wizard-save-draft]');
        const discardDraftBtn = wizardEl.querySelector('[data-wizard-discard-draft]');
        const cancelModalEl = wizardEl.querySelector('[data-wizard-cancel-modal]');

        const draftUrl = wizardEl.dataset.wizardDraftUrl || '';
        const draftDeleteUrl = wizardEl.dataset.wizardDraftDeleteUrl || '';
        const cancelUrl = wizardEl.dataset.wizardCancelUrl || '/';

        let currentStep = Math.max(1, Math.min(Number(wizardEl.dataset.wizardInitialStep || 1), totalSteps));
        let highestUnlockedStep = currentStep;
        let isDirty = false;
        let isSubmitting = false;

        // If Laravel returned server-side validation errors, jump directly to the step containing the first .is-invalid
        const firstServerInvalid = form.querySelector('.is-invalid');
        if (firstServerInvalid) {
            const invalidStep = firstServerInvalid.closest('[data-wizard-step]');
            if (invalidStep) {
                const stepIdx = Number(invalidStep.dataset.wizardStep || 1);
                if (stepIdx >= 1 && stepIdx <= totalSteps) {
                    currentStep = stepIdx;
                    highestUnlockedStep = Math.max(highestUnlockedStep, stepIdx);
                }
            }
        }

        const setDraftStatus = (state, label) => {
            if (!draftStatusEl) {
                return;
            }
            const iconMap = {
                idle: 'bi-cloud',
                saving: 'bi-arrow-repeat saas-spin',
                saved: 'bi-cloud-check',
                failed: 'bi-cloud-slash',
            };
            const clsMap = {
                idle: '',
                saving: 'is-saving',
                saved: 'is-saved',
                failed: 'is-failed',
            };
            draftStatusEl.innerHTML = `<span class="saas-draft-pill ${clsMap[state] || ''}"><i class="bi ${iconMap[state] || 'bi-cloud'}" aria-hidden="true"></i><span>${label}</span></span>`;
        };

        const saveDraft = async ({ silent = false, previousStep = null } = {}) => {
            if (!draftUrl) {
                return true;
            }
            setDraftStatus('saving', 'Menyimpan draft...');
            if (saveDraftBtn) {
                saveDraftBtn.disabled = true;
            }

            try {
                const bodyPayload = {
                    current_step: currentStep,
                    payload: serializeFormData(form),
                };
                if (previousStep !== null) {
                    bodyPayload.previous_step = previousStep;
                }

                const response = await fetch(draftUrl, {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(bodyPayload),
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const data = await response.json();
                if (!data.saved) {
                    throw new Error('Server did not confirm save');
                }

                isDirty = false;
                setDraftStatus('saved', `Tersimpan (${data.updated_at_human || 'baru saja'})`);
                return true;
            } catch {
                setDraftStatus('failed', 'Gagal menyimpan draft');
                if (!silent && errorBanner && errorText) {
                    errorText.textContent = 'Gagal menyimpan draft ke server. Input Anda tetap aman di halaman ini; coba tekan Simpan Draft lagi.';
                    errorBanner.classList.remove('d-none');
                }
                return false;
            } finally {
                if (saveDraftBtn) {
                    saveDraftBtn.disabled = false;
                }
            }
        };

        const updateReviewBindings = () => {
            wizardEl.querySelectorAll('[data-review-field]').forEach((target) => {
                const fieldName = target.dataset.reviewField;
                const formatType = target.dataset.reviewFormat || 'text';
                const fallback = target.dataset.reviewFallback || '—';
                const rawVal = getFieldDisplayValue(form, fieldName);
                target.textContent = formatReviewValue(rawVal, formatType, fallback);
            });
        };

        const renderStep = (stepNumber, { scrollTop = false } = {}) => {
            currentStep = Math.max(1, Math.min(stepNumber, totalSteps));
            highestUnlockedStep = Math.max(highestUnlockedStep, currentStep);

            if (errorBanner) {
                errorBanner.classList.add('d-none');
            }

            let activeStepEl = null;
            steps.forEach((stepEl) => {
                const num = Number(stepEl.dataset.wizardStep);
                const isActive = num === currentStep;
                stepEl.classList.toggle('d-none', !isActive);
                stepEl.setAttribute('aria-hidden', isActive ? 'false' : 'true');
                if (isActive) {
                    activeStepEl = stepEl;
                }
            });

            const activeTitle = activeStepEl?.dataset.wizardStepTitle || '';
            const isOptional = activeStepEl?.dataset.wizardOptional === '1';
            const isFirst = currentStep === 1;
            const isLast = currentStep === totalSteps;
            const pct = Math.round((currentStep / totalSteps) * 100);

            if (counterEl) {
                counterEl.textContent = `Step ${currentStep} of ${totalSteps} — ${activeTitle}`;
            }
            if (percentEl) {
                percentEl.textContent = `${pct}%`;
            }
            if (progressBar) {
                progressBar.setAttribute('aria-valuenow', String(currentStep));
            }
            if (progressFill) {
                progressFill.style.width = `${pct}%`;
            }

            // Update non-clickable step indicators strictly for visual progress
            wizardEl.querySelectorAll('[data-wizard-indicator]').forEach((item) => {
                const idx = Number(item.dataset.wizardIndicator);
                item.classList.toggle('is-active', idx === currentStep);
                item.classList.toggle('is-done', idx < currentStep);
                if (idx === currentStep) {
                    item.setAttribute('aria-current', 'step');
                } else {
                    item.removeAttribute('aria-current');
                }
            });

            // Footer buttons state (Navigation strictly via Back and Next)
            cancelBtn?.classList.toggle('d-none', !isFirst);
            backBtn?.classList.toggle('d-none', isFirst);
            skipBtn?.classList.toggle('d-none', !isOptional || isLast);
            nextBtn?.classList.toggle('d-none', isLast);
            submitBtn?.classList.toggle('d-none', !isLast);

            syncNextButtonState();

            if (isLast) {
                updateReviewBindings();
            }

            wizardEl.dispatchEvent(new CustomEvent('wizard:step-changed', {
                detail: { step: currentStep, total: totalSteps, stepEl: activeStepEl, form },
            }));

            if (scrollTop) {
                wizardEl.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        const syncNextButtonState = () => {
            if (!nextBtn) {
                return;
            }
            const activeStepEl = steps.find((s) => Number(s.dataset.wizardStep) === currentStep);
            const valid = isStepSilentlyValid(activeStepEl, form);
            nextBtn.disabled = !valid;
            nextBtn.setAttribute('aria-disabled', valid ? 'false' : 'true');
        };

        // Mark dirty on input change, clear field error live & update Next button enabled state
        form.addEventListener('input', (event) => {
            isDirty = true;
            const target = event.target;
            if (target instanceof HTMLElement && target.classList.contains('is-invalid')) {
                target.classList.remove('is-invalid');
                target.removeAttribute('aria-invalid');
                const err = target.nextElementSibling;
                if (err && err.classList.contains('saas-wizard-field-error')) {
                    err.remove();
                }
            }
            syncNextButtonState();
        });
        form.addEventListener('change', () => {
            isDirty = true;
            syncNextButtonState();
        });

        // Next button: validate active step -> advance strictly by +1 -> persist draft with sequence check
        nextBtn?.addEventListener('click', async () => {
            const activeStepEl = steps.find((s) => Number(s.dataset.wizardStep) === currentStep);
            if (!activeStepEl) {
                return;
            }
            const result = validateStep(activeStepEl, form);
            if (!result.valid) {
                syncNextButtonState();
                if (errorBanner && errorText) {
                    errorText.textContent = result.message;
                    errorBanner.classList.remove('d-none');
                }
                return;
            }

            const prevStep = currentStep;
            const nextStep = Math.min(totalSteps, currentStep + 1);
            renderStep(nextStep, { scrollTop: true });
            if (draftUrl) {
                await saveDraft({ silent: true, previousStep: prevStep });
            }
        });

        // Optional step Skip button
        skipBtn?.addEventListener('click', async () => {
            const prevStep = currentStep;
            const nextStep = Math.min(totalSteps, currentStep + 1);
            renderStep(nextStep, { scrollTop: true });
            if (draftUrl) {
                await saveDraft({ silent: true, previousStep: prevStep });
            }
        });

        // Back button: preserves all inputs intact, never resets form
        backBtn?.addEventListener('click', () => {
            if (currentStep > 1) {
                const prevStep = currentStep;
                renderStep(currentStep - 1, { scrollTop: true });
                if (draftUrl) {
                    saveDraft({ silent: true, previousStep: prevStep });
                }
            }
        });

        // Save Draft button
        saveDraftBtn?.addEventListener('click', () => {
            saveDraft({ silent: false });
        });

        // Discard restored draft
        discardDraftBtn?.addEventListener('click', async () => {
            if (!draftDeleteUrl) {
                return;
            }
            discardDraftBtn.disabled = true;
            try {
                await fetch(draftDeleteUrl, {
                    method: 'DELETE',
                    headers: {
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken(),
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                window.location.reload();
            } catch {
                discardDraftBtn.disabled = false;
            }
        });

        // Cancel with unsaved changes confirmation
        cancelBtn?.addEventListener('click', () => {
            if (!isDirty) {
                window.location.href = cancelUrl;
                return;
            }
            if (cancelModalEl && window.bootstrap?.Modal) {
                const modal = window.bootstrap.Modal.getOrCreateInstance(cancelModalEl);
                modal.show();
            } else if (window.confirm('Anda memiliki perubahan yang belum disimpan. Batalkan proses ini?')) {
                window.location.href = cancelUrl;
            }
        });

        // Final Submit: validate all steps, prevent double submit, show loading
        form.addEventListener('submit', (event) => {
            if (isSubmitting) {
                event.preventDefault();
                return;
            }

            // Validate every non-optional step before final submission
            for (const stepEl of steps) {
                if (stepEl.dataset.wizardOptional === '1') {
                    continue;
                }
                const check = validateStep(stepEl, form);
                if (!check.valid) {
                    event.preventDefault();
                    renderStep(Number(stepEl.dataset.wizardStep), { scrollTop: true });
                    if (errorBanner && errorText) {
                        errorText.textContent = check.message;
                        errorBanner.classList.remove('d-none');
                    }
                    return;
                }
            }

            isSubmitting = true;
            isDirty = false;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.classList.add('is-loading');
                const loadingText = submitBtn.getAttribute('data-loading-text') || 'Menyimpan...';
                submitBtn.innerHTML = `<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span><span>${loadingText}</span>`;
            }
        });

        // Conditional provider visibility inside wizards (e.g. Email Provider Wizard)
        const syncConditionalGroups = () => {
            const providerSelect = form.querySelector('[data-wizard-provider-select]');
            if (!providerSelect) {
                return;
            }
            const chosen = providerSelect.value;
            form.querySelectorAll('[data-provider-only]').forEach((block) => {
                const allowed = (block.getAttribute('data-provider-only') || '').split(',').map((s) => s.trim());
                block.classList.toggle('d-none', !allowed.includes(chosen));
            });
        };
        form.querySelector('[data-wizard-provider-select]')?.addEventListener('change', syncConditionalGroups);
        syncConditionalGroups();

        // Initial render
        renderStep(currentStep, { scrollTop: false });
        if (draftBanner && !draftUrl) {
            draftBanner.classList.add('d-none');
        }
    });
}
