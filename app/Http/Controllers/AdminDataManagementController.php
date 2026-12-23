<?php

namespace App\Http\Controllers;

use App\Enums\AdminResetFeature;
use App\Http\Requests\Admin\AdminDataResetRequest;
use App\Services\Admin\AdminDataResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AdminDataManagementController extends Controller
{
    public function __construct(
        private readonly AdminDataResetService $resetService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->isAdmin(), 403);

        return view('admin.data-management', [
            'summary' => $this->resetService->summary(),
            'adminEmail' => (string) $request->user()->email,
        ]);
    }

    public function reset(AdminDataResetRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $feature = AdminResetFeature::from((string) $validated['feature']);
        $scope = (string) ($validated['scope'] ?? AdminDataResetService::SCOPE_DEFAULT);

        try {
            $result = $this->resetService->execute(
                feature: $feature,
                admin: $request->user(),
                scope: $scope,
                ipAddress: $request->ip(),
            );

            $details = [];
            if ($result['affected_audits'] > 0) {
                $details[] = number_format($result['affected_audits']).' audit';
            }
            if ($result['affected_issues'] > 0) {
                $details[] = number_format($result['affected_issues']).' SEO issue';
            }

            $detailText = $details !== []
                ? implode(' dan ', $details).' berhasil direset (arsip soft delete).'
                : 'Tidak ada record aktif yang perlu direset pada cakupan tersebut.';

            return redirect()
                ->route('admin.data-management.index')
                ->with('status', 'Reset data '.$feature->label().' selesai: '.$detailText);
        } catch (RuntimeException $e) {
            return redirect()
                ->route('admin.data-management.index')
                ->with('error', $e->getMessage());
        } catch (Throwable $e) {
            Log::error('Admin data reset failed safely', [
                'feature' => $feature->value,
                'admin_id' => $request->user()?->id,
                'exception' => class_basename($e),
            ]);

            return redirect()
                ->route('admin.data-management.index')
                ->with('error', 'Terjadi kendala saat menjalankan reset data. Tidak ada data yang diubah karena transaksi dibatalkan secara aman.');
        }
    }
}
