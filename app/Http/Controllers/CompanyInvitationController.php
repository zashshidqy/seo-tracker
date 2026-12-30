<?php

namespace App\Http\Controllers;

use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class CompanyInvitationController extends Controller
{
    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function show(string $token): View
    {
        $invitation = CompanyInvitation::query()
            ->with('company')
            ->where('token_hash', hash('sha256', $token))
            ->first();

        $invalidReason = null;
        if ($invitation === null || $invitation->company === null) {
            $invalidReason = 'Undangan tidak ditemukan.';
        } elseif ($invitation->accepted_at !== null) {
            $invalidReason = 'Undangan ini sudah digunakan sebelumnya.';
        } elseif ($invitation->isExpired()) {
            $invalidReason = 'Undangan ini telah kedaluwarsa. Minta Company Admin mengirim undangan baru.';
        }

        return view('auth.invitation', [
            'token' => $token,
            'invitation' => $invitation,
            'invalidReason' => $invalidReason,
            'existingUser' => $invitation ? User::query()->where('email', $invitation->email)->first() : null,
        ]);
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = CompanyInvitation::query()
            ->with('company')
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if ($invitation === null || $invitation->company === null || ! $invitation->isPending()) {
            return redirect()->route('login')->with('error', 'Undangan tidak valid atau telah kedaluwarsa.');
        }

        $user = User::query()->where('email', $invitation->email)->first();

        if ($user === null) {
            $validated = $request->validate([
                'name' => ['required', 'string', 'max:120'],
                'password' => ['required', 'confirmed', Password::min(8)],
            ]);

            $user = User::query()->create([
                'name' => trim($validated['name']),
                'email' => $invitation->email,
                'email_verified_at' => now(),
                'password' => $validated['password'],
                'role' => $invitation->role->toUserRole(),
                'is_active' => true,
                'is_master_admin' => false,
                'active_company_id' => $invitation->company_id,
            ]);
        } else {
            if (! $user->hasVerifiedEmail()) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }
            $user->forceFill(['active_company_id' => $invitation->company_id])->save();
        }

        CompanyMembership::query()->updateOrCreate(
            ['company_id' => $invitation->company_id, 'user_id' => $user->id],
            [
                'role' => $invitation->role,
                'is_active' => true,
                'invited_by' => $invitation->invited_by,
                'joined_at' => now(),
            ]
        );

        $invitation->update(['accepted_at' => now()]);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put(TenantContextService::SESSION_KEY, $invitation->company_id);

        $this->activityLogger->log(
            action: 'company.invitation_accepted',
            actor: $user,
            subject: $invitation,
            metadata: ['company_id' => $invitation->company_id, 'role' => $invitation->role->value],
            ipAddress: $request->ip(),
            companyId: $invitation->company_id,
        );

        return redirect()->route('dashboard')
            ->with('status', "Selamat datang di workspace {$invitation->company->name}!");
    }
}
