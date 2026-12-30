<?php

namespace App\Http\Controllers;

use App\Enums\ClaimStatus;
use App\Enums\ClaimType;
use App\Models\Company;
use App\Models\CompanyVerificationClaim;
use App\Services\Identity\CompanyIdentityProtectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MasterAdminDisputeController extends Controller
{
    public function __construct(
        private readonly CompanyIdentityProtectionService $identityService,
    ) {}

    public function index(Request $request): View
    {
        $status = trim((string) $request->query('status', ''));
        $type = trim((string) $request->query('type', ''));

        $claims = CompanyVerificationClaim::query()
            ->with([
                'requester:id,name,email,email_verified_at',
                'requesterCompany:id,name,slug,verification_status,status',
                'targetCompany:id,name,slug,verification_status,status',
                'targetWebsite:id,name,domain,verification_status,company_id',
                'reviewer:id,name',
            ])
            ->when(in_array($status, ClaimStatus::values(), true), fn ($q) => $q->where('status', $status))
            ->when(in_array($type, ClaimType::values(), true), fn ($q) => $q->where('claim_type', $type))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('master-admin.disputes.index', [
            'claims' => $claims,
            'statuses' => ClaimStatus::cases(),
            'types' => ClaimType::cases(),
            'filters' => ['status' => $status, 'type' => $type],
            'pendingCount' => CompanyVerificationClaim::query()->whereIn('status', [ClaimStatus::Pending->value, ClaimStatus::NeedsMoreEvidence->value])->count(),
        ]);
    }

    public function show(CompanyVerificationClaim $claim): View
    {
        $claim->load([
            'requester:id,name,email,email_verified_at',
            'requesterCompany.websites',
            'targetCompany.websites',
            'targetWebsite',
            'reviewer:id,name,email',
            'auditLogs.actor:id,name,email',
        ]);

        return view('master-admin.disputes.show', [
            'claim' => $claim,
        ]);
    }

    public function downloadDocument(Request $request, CompanyVerificationClaim $claim): StreamedResponse
    {
        abort_if(blank($claim->evidence_document_path), 404, 'Dokumen bukti tidak tersedia.');
        abort_unless(Storage::disk('local')->exists((string) $claim->evidence_document_path), 404, 'File dokumen bukti tidak ditemukan di penyimpanan privat.');

        $this->identityService->recordDocumentAccess($claim, $request->user(), $request->ip());

        return Storage::disk('local')->download(
            (string) $claim->evidence_document_path,
            'claim-'.$claim->id.'-evidence.'.pathinfo((string) $claim->evidence_document_path, PATHINFO_EXTENSION)
        );
    }

    public function requestEvidence(Request $request, CompanyVerificationClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:1000'],
        ]);

        $this->identityService->requestAdditionalEvidence($claim, $request->user(), (string) $validated['reason'], $request->ip());

        return back()->with('status', 'Permintaan bukti tambahan telah dikirim dan dicatat pada audit trail.');
    }

    public function approve(Request $request, CompanyVerificationClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->identityService->approveClaim($claim, $request->user(), (string) $validated['reason'], $request->ip());

        return back()->with('status', 'Klaim disetujui. Status perusahaan pemohon diperbarui menjadi Company Verified dan tercatat di audit log.');
    }

    public function reject(Request $request, CompanyVerificationClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $this->identityService->rejectClaim($claim, $request->user(), (string) $validated['reason'], $request->ip());

        return back()->with('status', 'Klaim ditolak dengan alasan tercatat pada audit log.');
    }

    public function suspendWorkspace(Request $request, CompanyVerificationClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $company = Company::query()->findOrFail((int) $validated['company_id']);
        $this->identityService->suspendViolatingWorkspace($claim, $company, $request->user(), (string) $validated['reason'], $request->ip());

        return back()->with('status', "Workspace {$company->name} berhasil ditangguhkan dan dicatat pada audit log.");
    }

    public function transferOwnership(Request $request, CompanyVerificationClaim $claim): RedirectResponse
    {
        $validated = $request->validate([
            'recipient_company_id' => ['required', 'integer', 'exists:companies,id'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'confirm_transfer' => ['accepted'],
        ], [
            'confirm_transfer.accepted' => 'Centang konfirmasi pemindahan kepemilikan website sebelum melanjutkan.',
        ]);

        $recipient = Company::query()->findOrFail((int) $validated['recipient_company_id']);

        try {
            $website = $this->identityService->transferWebsiteOwnership(
                claim: $claim,
                recipientCompany: $recipient,
                masterAdmin: $request->user(),
                reason: (string) $validated['reason'],
                ipAddress: $request->ip(),
            );
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', "Kepemilikan website {$website->domain} berhasil dipindahkan secara transaksional ke {$recipient->name} tanpa mencampurkan user, subscription, maupun data historis tenant lain.");
    }
}
