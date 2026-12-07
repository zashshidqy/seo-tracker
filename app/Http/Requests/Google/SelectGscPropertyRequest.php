<?php

namespace App\Http\Requests\Google;

use App\Models\GscConnection;
use Illuminate\Foundation\Http\FormRequest;

class SelectGscPropertyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('connect', GscConnection::class) ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'property_url' => ['required', 'string', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'property_url.required' => 'Pilih salah satu properti Google Search Console terlebih dahulu.',
        ];
    }
}
