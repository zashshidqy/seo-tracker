<?php

namespace App\Http\Requests\Admin;

use App\Enums\AdminResetFeature;
use App\Services\Admin\AdminDataResetService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminDataResetRequest extends FormRequest
{
    /** @var list<string> */
    protected $dontFlash = ['confirm_password', 'password'];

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
            'confirm_password' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $hashedPassword = (string) ($this->user()?->password ?? '');
                    $submitted = (string) $value;

                    if ($hashedPassword === '' || ! Hash::check($submitted, $hashedPassword)) {
                        $fail('Password konfirmasi tidak sesuai dengan akun Admin yang sedang login.');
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
            'confirm_password.required' => 'Password akun Admin wajib diisi untuk mengonfirmasi reset.',
        ];
    }
}
