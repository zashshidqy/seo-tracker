<?php

namespace App\Http\Controllers;

use App\Models\WizardDraft;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WizardDraftController extends Controller
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
    ) {}

    public function show(Request $request, string $wizardKey): JsonResponse
    {
        $key = $this->sanitizeKey($wizardKey);
        $draft = WizardDraft::forUser($request->user(), $key);

        if (! $draft) {
            return response()->json([
                'exists' => false,
                'current_step' => 1,
                'payload' => [],
                'updated_at' => null,
            ]);
        }

        return response()->json([
            'exists' => true,
            'current_step' => (int) $draft->current_step,
            'payload' => is_array($draft->payload) ? $draft->payload : [],
            'updated_at' => $draft->updated_at?->toIso8601String(),
            'updated_at_human' => $draft->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i'),
        ]);
    }

    public function upsert(Request $request, string $wizardKey): JsonResponse
    {
        $key = $this->sanitizeKey($wizardKey);

        $validated = $request->validate([
            'current_step' => ['required', 'integer', 'min:1', 'max:20'],
            'previous_step' => ['nullable', 'integer', 'min:1', 'max:20'],
            'payload' => ['required', 'array', 'max:80'],
        ]);

        $requestedStep = (int) $validated['current_step'];
        $existingDraft = WizardDraft::forUser($request->user(), $key);

        // Backend sequential step-order validation: forbid skipping more than +1 step forward
        if (isset($validated['previous_step'])) {
            $prevStep = (int) $validated['previous_step'];
            if ($requestedStep > $prevStep + 1) {
                return response()->json([
                    'saved' => false,
                    'message' => 'Urutan langkah tidak valid. Selesaikan langkah sebelumnya terlebih dahulu.',
                ], 422);
            }
        }

        if ($existingDraft !== null && $requestedStep > ((int) $existingDraft->current_step + 1)) {
            return response()->json([
                'saved' => false,
                'message' => 'Urutan langkah tidak valid. Tidak dapat melompati langkah sebelum menyelesaikan tahap sebelumnya.',
            ], 422);
        }

        // Strip any sensitive password/secret/token keys defensively so secrets are never persisted in draft JSON
        $sanitizedPayload = $this->stripSensitiveKeys($validated['payload']);
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);

        $draft = WizardDraft::query()->updateOrCreate(
            [
                'user_id' => $request->user()->id,
                'wizard_key' => $key,
            ],
            [
                'company_id' => $company?->id,
                'current_step' => (int) $validated['current_step'],
                'payload' => $sanitizedPayload,
            ],
        );

        return response()->json([
            'saved' => true,
            'wizard_key' => $draft->wizard_key,
            'current_step' => (int) $draft->current_step,
            'updated_at' => $draft->updated_at?->toIso8601String(),
            'updated_at_human' => $draft->updated_at?->timezone(config('app.timezone'))->format('d M Y H:i'),
        ]);
    }

    public function destroy(Request $request, string $wizardKey): JsonResponse
    {
        $key = $this->sanitizeKey($wizardKey);
        WizardDraft::clearFor($request->user(), $key);

        return response()->json([
            'deleted' => true,
            'wizard_key' => $key,
        ]);
    }

    private function sanitizeKey(string $wizardKey): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_:\-]/', '', trim($wizardKey)) ?? '';
        abort_if($clean === '' || strlen($clean) > 100, 422, 'Kunci draft wizard tidak valid.');

        return $clean;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function stripSensitiveKeys(array $payload): array
    {
        $blocked = ['password', 'confirm_password', 'secret', 'api_key', 'token', '_token', '_method'];
        $clean = [];

        foreach ($payload as $k => $v) {
            $lower = strtolower((string) $k);
            $isSensitive = false;
            foreach ($blocked as $needle) {
                if (str_contains($lower, $needle)) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive) {
                continue;
            }

            if (is_array($v)) {
                $clean[$k] = array_values(array_map(fn ($item) => is_scalar($item) ? (string) $item : '', array_slice($v, 0, 50)));
            } elseif (is_scalar($v) || $v === null) {
                $clean[$k] = is_string($v) ? mb_substr($v, 0, 2000) : $v;
            }
        }

        return $clean;
    }
}
