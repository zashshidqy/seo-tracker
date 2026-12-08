<?php

namespace App\Http\Requests\Ai;

use App\Enums\AiRequestType;
use App\Models\AiSeoAnalysis;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RunAiAnalysisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', AiSeoAnalysis::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'article_id' => ['required', 'integer', Rule::exists('articles', 'id')->where('is_active', true)],
            'request_type' => ['required', Rule::in(AiRequestType::values())],
            'include_gsc_queries' => ['nullable', 'boolean'],
            'manual_excerpt' => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'article_id.required' => 'Pilih artikel aktif terlebih dahulu.',
            'article_id.exists' => 'Artikel yang dipilih tidak ditemukan atau tidak aktif.',
            'request_type.in' => 'Jenis analisis AI tidak valid.',
        ];
    }
}
