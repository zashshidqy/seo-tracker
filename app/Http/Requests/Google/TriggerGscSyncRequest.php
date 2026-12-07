<?php

namespace App\Http\Requests\Google;

use App\Enums\GscDataState;
use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Models\GscConnection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TriggerGscSyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sync', GscConnection::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'report_type' => ['required', Rule::in(GscReportType::values())],
            'dimension_preset' => ['required', Rule::in(GscDimensionPreset::values())],
            'data_state' => ['nullable', Rule::in(GscDataState::values())],
            'run_mode' => ['nullable', 'in:queue,sync'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start_date.required' => 'Tanggal mulai periode GSC wajib diisi.',
            'end_date.required' => 'Tanggal akhir periode GSC wajib diisi.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
            'dimension_preset.in' => 'Preset dimensi tidak valid.',
        ];
    }
}
