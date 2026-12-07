<?php

namespace App\Http\Requests\Articles;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class StoreArticleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Article::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:500'],
            'url' => ['required', 'string', 'max:2048'],
            'focus_keyword' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'url.required' => 'URL artikel wajib diisi.',
            'url.max' => 'URL artikel maksimal 2048 karakter.',
            'title.max' => 'Judul artikel maksimal 500 karakter.',
            'focus_keyword.max' => 'Focus keyword maksimal 255 karakter.',
        ];
    }
}
