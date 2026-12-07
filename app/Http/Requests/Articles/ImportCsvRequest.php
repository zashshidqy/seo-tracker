<?php

namespace App\Http\Requests\Articles;

use App\Models\Article;
use Illuminate\Foundation\Http\FormRequest;

class ImportCsvRequest extends FormRequest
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
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'csv_file.required' => 'Pilih file CSV untuk diimpor.',
            'csv_file.mimes' => 'Format file harus berupa CSV (.csv atau .txt).',
            'csv_file.max' => 'Ukuran file CSV maksimal 2 MB.',
        ];
    }
}
