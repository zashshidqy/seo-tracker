<?php

namespace App\Http\Controllers;

use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\ActivityLogger;
use App\Services\Tenancy\TenantContextService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    public function __construct(
        private readonly TenantContextService $tenantContext,
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function index(Request $request): View
    {
        $company = $this->tenantContext->resolveActiveCompany($request->user(), $request);

        $tickets = $company
            ? SupportTicket::query()
                ->with(['user:id,name', 'assignedAgent:id,name'])
                ->where('company_id', $company->id)
                ->latest('updated_at')
                ->paginate(15)
            : collect();

        return view('support-tickets.index', [
            'company' => $company,
            'tickets' => $tickets,
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        $company = $this->tenantContext->resolveActiveCompany($user, $request);
        abort_if($company === null, 403, 'Workspace perusahaan aktif tidak ditemukan.');

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:200'],
            'category' => ['required', Rule::in(SupportTicket::CATEGORIES)],
            'priority' => ['required', Rule::in(SupportTicket::PRIORITIES)],
            'message' => ['required', 'string', 'max:4000'],
        ]);

        $slaHours = match ($validated['priority']) {
            'urgent' => 4,
            'high' => 12,
            'medium' => 24,
            default => 48,
        };

        $ticket = SupportTicket::query()->create([
            'ticket_number' => 'TKT-'.now()->format('Ymd').'-'.strtoupper(Str::random(5)),
            'company_id' => $company->id,
            'user_id' => $user->id,
            'category' => (string) $validated['category'],
            'priority' => (string) $validated['priority'],
            'status' => 'open',
            'subject' => trim((string) $validated['subject']),
            'sla_due_at' => now()->addHours($slaHours),
        ]);

        SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'sender_id' => $user->id,
            'sender_type' => 'customer',
            'is_internal_note' => false,
            'body' => trim((string) $validated['message']),
        ]);

        $this->activityLogger->log(
            action: 'support_ticket.created',
            actor: $user,
            subject: $ticket,
            metadata: ['ticket_number' => $ticket->ticket_number, 'category' => $ticket->category, 'priority' => $ticket->priority],
            ipAddress: $request->ip(),
            companyId: $company->id,
        );

        return redirect()
            ->route('support-tickets.show', $ticket)
            ->with('status', "Tiket dukungan {$ticket->ticket_number} berhasil dibuat. Tim kami akan segera menindaklanjuti.");
    }

    public function show(Request $request, SupportTicket $ticket): View
    {
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $ticket->company_id, $request);

        // Security: strictly load ONLY publicMessages (never internal staff notes)
        $ticket->load(['company:id,name', 'user:id,name', 'assignedAgent:id,name', 'publicMessages.sender:id,name']);

        return view('support-tickets.show', [
            'ticket' => $ticket,
        ]);
    }

    public function reply(Request $request, SupportTicket $ticket): RedirectResponse
    {
        $this->tenantContext->assertBelongsToActiveCompany($request->user(), $ticket->company_id, $request);

        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
        ]);

        SupportTicketMessage::query()->create([
            'support_ticket_id' => $ticket->id,
            'sender_id' => $request->user()->id,
            'sender_type' => 'customer',
            'is_internal_note' => false,
            'body' => trim((string) $validated['message']),
        ]);

        if (in_array($ticket->status, ['waiting_customer', 'resolved'], true)) {
            $ticket->update(['status' => 'in_progress']);
        }

        return redirect()
            ->route('support-tickets.show', $ticket)
            ->with('status', 'Balasan Anda telah dikirim ke tim dukungan.');
    }
}
