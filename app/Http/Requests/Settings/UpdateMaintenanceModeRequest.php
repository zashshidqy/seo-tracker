<?php

namespace App\Http\Requests\Settings;

use App\Models\ApplicationSetting;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMaintenanceModeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', ApplicationSetting::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'maintenance_enabled' => ['required', 'boolean'],
            'maintenance_title' => ['required', 'string', 'max:140'],
            'maintenance_description' => ['required', 'string', 'max:1000'],
            'maintenance_eta' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'maintenance_enabled' => $this->boolean('maintenance_enabled'),
            'maintenance_eta' => filled($this->input('maintenance_eta'))
                ? trim((string) $this->input('maintenance_eta'))
                : null,
        ]);
    }
}
