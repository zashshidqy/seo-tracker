<?php

namespace App\Http\Controllers;

use App\Enums\ClaimType;
use App\Models\CompanyVerificationClaim;
use App\Services\Identity\CompanyIdentityProtectionService;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

class CompanyVerificationController extends Controller
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
        private readonly CompanyIdentityProtectionService $identityService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $company = $this->tenantContext->resolveActiveCompany($user, $request);
        abort_if($company === null, 404);

        $membership = $company->memberships()->where('user_id', $user->id)->first();
        $possibleDuplicate = $this->identityService->hasPossibleDuplicateCompanyName($company->name, $company->id);

        // Strictly scoped to THIS requester / THIS company — NEVER exposes target_company or target_website details!
        $claims = CompanyVerificationClaim::query()
            ->where(function ($q) use ($user, $company): void {
                $q->where('requester_company_id', $company->id)
                    ->orWhere('requester_user_id', $user->id);
            })
            ->latest('id')
            ->get([
                'id',
                'claim_type',
                'status',
                'claimed_company_name',
                'claimed_domain',
                'legal_entity_name',
                'legal_identifier_type',
                'legal_identifier_masked',
                'duplicate_detected',
                'additional_evidence_requested_note',
                'review_notes',
                'created_at',
                'resolved_at',
            ]);

        return view('company.verification', [
            'company' => $company,
            'membership' => $membership,
            'possibleDuplicate' => $possibleDuplicate,
            'claims' => $claims,
            'claimTypes' => ClaimType::cases(),
            'prefillDomain' => trim((string) $request->query('claim_domain', '')),
            'prefillType' => (string) $request->query('claim_type', ''),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $this->tenantContext->resolveActiveCompany($user, $request);
        abort_if($company === null, 403);

        $validated = $request->validate([
            'claim_type' => ['required', Rule::in(ClaimType::values())],
            'claimed_company_name' => ['required', 'string', 'max:160'],
            'claimed_domain' => ['nullable', 'string', 'max:255'],
            'legal_entity_name' => ['nullable', 'string', 'max:200'],
            'legal_identifier_type' => ['nullable', Rule::in(['nib', 'akta', 'surat_kuasa', 'domain_email', 'other'])],
            'legal_identifier' => ['nullable', 'string', 'max:80'],
            'evidence_summary' => ['required', 'string', 'min:15', 'max:2000'],
            'evidence_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ], [
            'evidence_summary.min' => 'Ringkasan bukti kewenangan minimal 15 karakter agar Master Admin dapat meninjau pengajuan Anda.',
        ]);

        try {
            $claim = $this->identityService->submitClaim(
                requester: $user,
                requesterCompany: $company,
                claimType: ClaimType::from((string) $validated['claim_type']),
                data: $validated,
                evidenceDocument: $request->file('evidence_document'),
                ipAddress: $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()
            ->route('company.verification.index')
            ->with('status', "Pengajuan {$claim->claim_type->label()} (#{$claim->id}) berhasil dikirim untuk pemeriksaan Master Admin. Tidak ada perpindahan kepemilikan otomatis sebelum review selesai.");
    }
}
