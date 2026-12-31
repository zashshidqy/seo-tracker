<?php

namespace App\Http\Controllers;

use App\Models\CustomerLead;
use App\Models\IpAbusePolicy;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\TrialAbuseEvent;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\Security\TrialAbuseService;
use App\Services\Subscriptions\SubscriptionSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MasterAdminOperationsController extends Controller
{
    public function __construct(
        private readonly TrialAbuseService $abuseService,
        private readonly SubscriptionSettingsService $subscriptionSettings,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function tickets(Request $request): View
    {
        abort_unless($request->user()->hasPlatformCapability('tickets'), 403);

        $status = trim((string) $request->query('status', ''));
        $priority = trim((string) $request->query('priority', ''));

        $tickets = SupportTicket::query()
            ->with(['company:id,name', 'user:id,name,email', 'assignedAgent:id,name'])
            ->when(in_array($status, SupportTicket::STATUSES, true), fn ($q) => $q->where('status', $status))
            ->when(in_array($priority, SupportTicket::PRIORITIES, true), fn ($q) => $q->where('priority', $priority))
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString();

        return view('master-admin.tickets.index', [
            'tickets' => $tickets,
            'statuses' => SupportTicket::STATUSES,
            'priorities' => SupportTicket::PRIORITIES,
            'filters' => ['status' => $status, 'priority' => $priority],
        ]);
    }

    public function showTicket(Request $request, SupportTicket $ticket): View
    {
        abort_unless($request->user()->hasPlatformCapability('tickets'), 403);

        $ticket->load(['company:id,name', 'user:id,name,email,phone_e164', 'assignedAgent:id,name', 'messages.sender:id,name']);
        $agents = User::query()->where('is_master_admin', true)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'platform_role']);

        return view('master-admin.tickets.show', [
            'ticket' => $ticket,
            'agents' => $agents,
            'statuses' => SupportTicket::STATUSES,
            'priorities' => SupportTicket::PRIORITIES,
        ]);
    }

    public function updateTicket(Request $request, SupportTicket $ticket): RedirectResponse
    {
        abort_unless($request->user()->hasPlatformCapability('tickets'), 403);

        $validated = $request->validate([
            'status' => ['required', Rule::in(SupportTicket::STATUSES)],
            'priority' => ['required', Rule::in(SupportTicket::PRIORITIES)],
            'assigned_agent_id' => ['nullable', 'integer', 'exists:users,id'],
            'resolution_summary' => ['nullable', 'string', 'max:2000'],
        ]);

        $newStatus = (string) $validated['status'];
        $ticket->update([
            'status' => $newStatus,
            'priority' => (string) $validated['priority'],
            'assigned_agent_id' => $validated['assigned_agent_id'] ?: null,
            'resolution_summary' => $validated['resolution_summary'] ?? $ticket->resolution_summary,
            'resolved_at' => $newStatus === 'resolved' ? ($ticket->resolved_at ?? now()) : $ticket->resolved_at,
            'closed_at' => $newStatus === 'closed' ? ($ticket->closed_at ?? now()) : $ticket->closed_at,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.support_ticket_updated',
            actor: $request->user(),
            subject: $ticket,
            metadata: ['ticket_number' => $ticket->ticket_number, 'status' => $newStatus, 'priority' => $ticket->priority],
            ipAddress: $request->ip(),
            companyId: $ticket->company_id,
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.tickets.show', $ticket)
            ->with('status', "Tiket {$ticket->ticket_number} berhasil diperbarui.");
    }

    public function addTicketMessage(Request $request, SupportTicket $ticket): RedirectResponse
    {
        abort_unless($request->user()->hasPlatformCapability('tickets'), 403);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:4000'],
            'is_internal_note' => ['nullable', 'boolean'],
        ]);

        $isInternal = $request->boolean('is_internal_note', false);

        SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'sender_id' => $request->user()->id,
            'sender_type' => 'agent',
            'is_internal_note' => $isInternal,
            'body' => trim((string) $validated['body']),
        ]);

        if (! $isInternal && $ticket->status === 'open') {
            $ticket->update([
                'status' => 'waiting_customer',
                'assigned_agent_id' => $ticket->assigned_agent_id ?? $request->user()->id,
            ]);
        }

        return redirect()
            ->route('master-admin.tickets.show', $ticket)
            ->with('status', $isInternal ? 'Catatan internal ditambahkan (tersembunyi dari customer).' : 'Balasan berhasil dikirim ke customer.');
    }

    public function leads(Request $request): View
    {
        abort_unless($request->user()->hasPlatformCapability('leads'), 403);

        $status = trim((string) $request->query('lead_status', ''));
        $consent = trim((string) $request->query('consent', ''));

        $leads = CustomerLead::query()
            ->with(['company:id,name,status', 'assignee:id,name'])
            ->when($status !== '', fn ($q) => $q->where('lead_status', $status))
            ->when($consent === 'yes', fn ($q) => $q->where('marketing_consent', true))
            ->when($consent === 'no', fn ($q) => $q->where('marketing_consent', false))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('master-admin.leads.index', [
            'leads' => $leads,
            'filters' => ['lead_status' => $status, 'consent' => $consent],
        ]);
    }

    public function updateLead(Request $request, CustomerLead $lead): RedirectResponse
    {
        abort_unless($request->user()->hasPlatformCapability('leads'), 403);

        $validated = $request->validate([
            'lead_status' => ['required', Rule::in(['new', 'contacted', 'qualified', 'converted', 'unsubscribed', 'lost'])],
            'follow_up_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $lead->update([
            'lead_status' => (string) $validated['lead_status'],
            'follow_up_notes' => $validated['follow_up_notes'] ?? null,
            'assigned_to' => $request->user()->id,
            'last_contacted_at' => $validated['lead_status'] === 'contacted' ? now() : $lead->last_contacted_at,
        ]);

        $this->activityLogger->log(
            action: 'master_admin.customer_lead_updated',
            actor: $request->user(),
            subject: $lead,
            metadata: ['lead_status' => $lead->lead_status],
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return redirect()
            ->route('master-admin.leads.index')
            ->with('status', "Lead {$lead->name} berhasil diperbarui.");
    }

    public function abuseEvents(Request $request): View
    {
        abort_unless($request->user()->hasPlatformCapability('abuse'), 403);

        $decision = trim((string) $request->query('decision', ''));
        $events = TrialAbuseEvent::query()
            ->with(['user:id,name,email', 'company:id,name', 'reviewer:id,name'])
            ->when($decision !== '', fn ($q) => $q->where('decision', $decision))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        $policies = IpAbusePolicy::query()->latest('id')->limit(30)->get();

        return view('master-admin.abuse.index', [
            'events' => $events,
            'policies' => $policies,
            'trialSettings' => $this->subscriptionSettings->allTrialSettings(),
            'filters' => ['decision' => $decision],
        ]);
    }

    public function reviewAbuseEvent(Request $request, TrialAbuseEvent $event): RedirectResponse
    {
        abort_unless($request->user()->hasPlatformCapability('abuse'), 403);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['confirm_abuse', 'exempt', 'restore'])],
            'review_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $this->abuseService->reviewEvent(
            event: $event,
            action: (string) $validated['action'],
            actor: $request->user(),
            notes: $validated['review_notes'] ?? null,
            ipAddress: $request->ip(),
        );

        return redirect()
            ->route('master-admin.abuse.index')
            ->with('status', 'Keputusan peninjauan risiko abuse berhasil disimpan dan dicatat di audit log.');
    }

    public function updateTrialSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPlatformCapability('billing') || $request->user()->platformRole() === 'platform_admin', 403);

        $validated = $request->validate([
            'trial_days' => ['required', 'integer', 'min:1', 'max:90'],
            'grace_period_days' => ['required', 'integer', 'min:0', 'max:60'],
            'retention_purge_days' => ['required', 'integer', 'min:7', 'max:365'],
            'trial_max_websites' => ['required', 'integer', 'min:1', 'max:20'],
            'trial_max_articles' => ['required', 'integer', 'min:1', 'max:1000'],
            'trial_ai_credits_monthly' => ['required', 'integer', 'min:0', 'max:500'],
            'trial_max_crawls_monthly' => ['required', 'integer', 'min:1', 'max:5000'],
            'allow_export_in_grace' => ['nullable', 'boolean'],
        ]);

        $this->subscriptionSettings->updateTrialLifecycleSettings([
            ...$validated,
            'allow_export_in_grace' => $request->boolean('allow_export_in_grace', true),
        ]);

        $this->activityLogger->log(
            action: 'master_admin.trial_lifecycle_settings_updated',
            actor: $request->user(),
            metadata: $validated,
            ipAddress: $request->ip(),
            isPlatformEvent: true,
        );

        return back()->with('status', 'Konfigurasi Trial, Masa Tenggang, dan Retensi Data berhasil diperbarui.');
    }
}
