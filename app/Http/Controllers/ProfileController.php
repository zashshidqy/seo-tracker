<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Requests\UpdatePasswordRequest;
use App\Models\CustomerLead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('profile.show', [
            'user' => $request->user(),
        ]);
    }

    public function updatePassword(UpdatePasswordRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->validated('password'),
        ]);

        return redirect()
            ->route('profile.show')
            ->with('status', 'Password berhasil diperbarui.');
    }

    public function updateMarketingConsent(Request $request): RedirectResponse
    {
        $user = $request->user();
        $optIn = $request->boolean('marketing_consent', false);

        $user->update([
            'marketing_consent' => $optIn,
            'marketing_consent_at' => $optIn ? now() : $user->marketing_consent_at,
            'marketing_consent_version' => $optIn ? RegisteredUserController::MARKETING_CONSENT_VERSION : $user->marketing_consent_version,
            'marketing_consent_revoked_at' => $optIn ? null : now(),
        ]);

        CustomerLead::query()
            ->where('user_id', $user->id)
            ->update([
                'marketing_consent' => $optIn,
                'marketing_consent_at' => $optIn ? now() : null,
                'lead_status' => $optIn ? 'new' : 'unsubscribed',
            ]);

        return redirect()
            ->route('profile.show')
            ->with('status', $optIn
                ? 'Preferensi komunikasi penawaran & update produk diaktifkan.'
                : 'Persetujuan komunikasi pemasaran berhasil dicabut.');
    }
}
