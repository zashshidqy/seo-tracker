<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'ticket_number',
    'company_id',
    'user_id',
    'category',
    'priority',
    'status',
    'subject',
    'assigned_agent_id',
    'sla_due_at',
    'resolved_at',
    'closed_at',
    'resolution_summary',
])]
class SupportTicket extends Model
{
    public const STATUSES = ['open', 'assigned', 'in_progress', 'waiting_customer', 'resolved', 'closed'];

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    public const CATEGORIES = ['technical', 'billing', 'subscription', 'verification', 'abuse_appeal', 'general'];

    protected function casts(): array
    {
        return [
            'sla_due_at' => 'datetime',
            'resolved_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function assignedAgent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_agent_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'support_ticket_id')->orderBy('id');
    }

    public function publicMessages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class, 'support_ticket_id')
            ->where('is_internal_note', false)
            ->orderBy('id');
    }
}
