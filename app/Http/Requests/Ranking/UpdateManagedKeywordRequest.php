<?php

namespace App\Http\Requests\Ranking;

use App\Models\ManagedKeyword;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateManagedKeywordRequest extends FormRequest
{
    public function authorize(): bool
    {
        $keyword = $this->route('managedKeyword');

        return $keyword instanceof ManagedKeyword
            && ($this->user()?->can('update', $keyword) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'keyword' => ['required', 'string', 'min:2', 'max:255'],
            'article_id' => [
                'nullable',
                'integer',
                Rule::exists('articles', 'id')
                    ->where('is_active', true)
                    ->where('wp_post_type', 'post')
                    ->where('wp_post_status', 'publish'),
            ],
            'target_url' => ['nullable', 'url', 'max:2048'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }
}
