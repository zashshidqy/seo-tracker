<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminResetFeature;
use App\Services\Admin\AdminDataResetService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminDataResetRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && $user->isActive() && $user->isAdmin();
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'feature' => ['required', Rule::in(AdminResetFeature::values())],
            'scope' => ['nullable', Rule::in([
                AdminDataResetService::SCOPE_DEFAULT,
                AdminDataResetService::SCOPE_OLDER_SNAPSHOTS,
                AdminDataResetService::SCOPE_ALL_SNAPSHOTS,
            ])],
            'confirm_email' => [
                'required',
                'string',
                'email',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $adminEmail = trim((string) ($this->user()?->email ?? ''));
                    $submitted = trim((string) $value);

                    if ($adminEmail === '' || ! hash_equals($adminEmail, $submitted)) {
                        $fail('Email konfirmasi tidak sesuai dengan akun Admin yang sedang login.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'feature.required' => 'Fitur target reset wajib dipilih.',
            'feature.in' => 'Fitur target reset tidak valid.',
            'scope.in' => 'Cakupan reset tidak valid.',
            'confirm_email.required' => 'Email konfirmasi wajib diisi.',
            'confirm_email.email' => 'Format email konfirmasi tidak valid.',
        ];
    }
}
