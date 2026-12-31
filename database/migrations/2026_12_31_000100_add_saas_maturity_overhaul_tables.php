<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'phone_e164')) {
                $table->string('phone_e164', 32)->nullable()->index()->after('email');
            }
            if (! Schema::hasColumn('users', 'phone_country_code')) {
                $table->string('phone_country_code', 8)->nullable()->after('phone_e164');
            }
            if (! Schema::hasColumn('users', 'phone_verified_at')) {
                $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            }
            if (! Schema::hasColumn('users', 'marketing_consent')) {
                $table->boolean('marketing_consent')->default(false)->after('is_master_admin');
            }
            if (! Schema::hasColumn('users', 'marketing_consent_at')) {
                $table->timestamp('marketing_consent_at')->nullable()->after('marketing_consent');
            }
            if (! Schema::hasColumn('users', 'marketing_consent_version')) {
                $table->string('marketing_consent_version', 32)->nullable()->after('marketing_consent_at');
            }
            if (! Schema::hasColumn('users', 'marketing_consent_revoked_at')) {
                $table->timestamp('marketing_consent_revoked_at')->nullable()->after('marketing_consent_version');
            }
            if (! Schema::hasColumn('users', 'platform_role')) {
                $table->string('platform_role', 32)->nullable()->after('is_master_admin');
            }
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            if (! Schema::hasColumn('subscriptions', 'deletion_scheduled_at')) {
                $table->timestamp('deletion_scheduled_at')->nullable()->after('grace_ends_at');
            }
            if (! Schema::hasColumn('subscriptions', 'deleted_data_at')) {
                $table->timestamp('deleted_data_at')->nullable()->after('deletion_scheduled_at');
            }
            if (! Schema::hasColumn('subscriptions', 'last_reminder_key')) {
                $table->string('last_reminder_key', 64)->nullable()->after('deleted_data_at');
            }
            if (! Schema::hasColumn('subscriptions', 'last_reminder_sent_at')) {
                $table->timestamp('last_reminder_sent_at')->nullable()->after('last_reminder_key');
            }
        });

        if (Schema::hasTable('keyword_serp_results')) {
            Schema::table('keyword_serp_results', function (Blueprint $table): void {
                if (! Schema::hasColumn('keyword_serp_results', 'domain_group')) {
                    $table->string('domain_group', 32)->default('competitor')->index()->after('category');
                }
                if (! Schema::hasColumn('keyword_serp_results', 'is_sponsored')) {
                    $table->boolean('is_sponsored')->default(false)->after('result_type');
                }
            });
        }

        if (! Schema::hasTable('trial_abuse_events')) {
            Schema::create('trial_abuse_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $table->char('ip_hmac', 64)->index();
                $table->string('ip_prefix', 45)->nullable();
                $table->string('email_domain', 160)->nullable()->index();
                $table->char('phone_hash', 64)->nullable()->index();
                $table->string('website_domain', 255)->nullable()->index();
                $table->unsignedSmallInteger('risk_score')->default(0);
                $table->string('decision', 32)->default('normal')->index();
                $table->json('signals')->nullable();
                $table->string('review_status', 32)->default('pending')->index();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_notes')->nullable();
                $table->timestamp('retention_expires_at')->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ip_abuse_policies')) {
            Schema::create('ip_abuse_policies', function (Blueprint $table): void {
                $table->id();
                $table->char('ip_hmac', 64)->unique();
                $table->string('ip_prefix', 45)->nullable();
                $table->string('policy_type', 24)->index();
                $table->text('reason')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_leads')) {
            Schema::create('customer_leads', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
                $table->string('name', 160);
                $table->string('company_name', 160)->nullable();
                $table->string('email', 255)->index();
                $table->string('phone_e164', 32)->nullable()->index();
                $table->string('registration_source', 64)->default('organic_web');
                $table->string('plan_interest', 64)->default('free_trial');
                $table->string('trial_status', 32)->default('pending')->index();
                $table->boolean('marketing_consent')->default(false)->index();
                $table->timestamp('marketing_consent_at')->nullable();
                $table->string('marketing_consent_version', 32)->nullable();
                $table->string('lead_status', 32)->default('new')->index();
                $table->text('follow_up_notes')->nullable();
                $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('last_contacted_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_tickets')) {
            Schema::create('support_tickets', function (Blueprint $table): void {
                $table->id();
                $table->string('ticket_number', 32)->unique();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('category', 48)->default('general')->index();
                $table->string('priority', 24)->default('medium')->index();
                $table->string('status', 32)->default('open')->index();
                $table->string('subject', 200);
                $table->foreignId('assigned_agent_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('sla_due_at')->nullable()->index();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->text('resolution_summary')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('support_ticket_messages')) {
            Schema::create('support_ticket_messages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
                $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
                $table->string('sender_type', 24)->default('customer');
                $table->boolean('is_internal_note')->default(false)->index();
                $table->text('body');
                $table->string('attachment_path', 255)->nullable();
                $table->string('attachment_name', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
        Schema::dropIfExists('customer_leads');
        Schema::dropIfExists('ip_abuse_policies');
        Schema::dropIfExists('trial_abuse_events');

        if (Schema::hasTable('keyword_serp_results')) {
            Schema::table('keyword_serp_results', function (Blueprint $table): void {
                foreach (['is_sponsored', 'domain_group'] as $col) {
                    if (Schema::hasColumn('keyword_serp_results', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        Schema::table('subscriptions', function (Blueprint $table): void {
            foreach (['last_reminder_sent_at', 'last_reminder_key', 'deleted_data_at', 'deletion_scheduled_at'] as $col) {
                if (Schema::hasColumn('subscriptions', $col)) {
                    $table->dropColumn($col);
                }
            }
        });

        Schema::table('users', function (Blueprint $table): void {
            foreach ([
                'platform_role',
                'marketing_consent_revoked_at',
                'marketing_consent_version',
                'marketing_consent_at',
                'marketing_consent',
                'phone_verified_at',
                'phone_country_code',
                'phone_e164',
            ] as $col) {
                if (Schema::hasColumn('users', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
