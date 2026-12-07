<?php

namespace App\Http\Requests\Articles;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class ImportSitemapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('import', Article::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'sitemap_url' => ['nullable', 'string', 'max:2048'],
            'run_mode' => ['nullable', 'in:sync,queue'],
        ];
    }
}
