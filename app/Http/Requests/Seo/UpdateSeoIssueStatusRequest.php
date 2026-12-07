<?php

namespace App\Http\Requests\Seo;

use App\Enums\IssueStatus;
use App\Models\SeoIssue;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSeoIssueStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var SeoIssue|null $issue */
        $issue = $this->route('issue');

        return $issue !== null && ($this->user()?->can('update', $issue) ?? false);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(IssueStatus::values())],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Status issue wajib dipilih.',
            'status.in' => 'Status issue tidak valid.',
            'note.max' => 'Catatan maksimal 1000 karakter.',
        ];
    }
}
