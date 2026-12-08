<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAiSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() && $this->user()?->isAdmin();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'ai_feature_enabled' => ['nullable', 'boolean'],
            'ai_data_sharing_approved' => ['nullable', 'boolean'],
            'ai_default_daily_credits' => ['required', 'integer', 'min:1', 'max:500'],
            'ai_gemini_model' => ['nullable', 'string', 'max:100', 'regex:/^[a-zA-Z0-9._\-]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ai_default_daily_credits.min' => 'Kuota kredit harian minimal 1.',
            'ai_gemini_model.regex' => 'Format nama model Gemini hanya boleh berisi huruf, angka, titik, underscore, atau tanda hubung.',
        ];
    }
}
