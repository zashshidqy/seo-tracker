<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'normalized_name')) {
                $table->string('normalized_name', 160)->nullable()->after('name')->index();
            }
            if (! Schema::hasColumn('companies', 'legal_name')) {
                $table->string('legal_name', 200)->nullable()->after('normalized_name');
            }
            if (! Schema::hasColumn('companies', 'legal_identifier_hash')) {
                $table->string('legal_identifier_hash', 64)->nullable()->after('legal_name')->index();
            }
            if (! Schema::hasColumn('companies', 'verification_status')) {
                $table->string('verification_status', 40)->default('unverified')->after('status')->index();
            }
            if (! Schema::hasColumn('companies', 'verified_at')) {
                $table->timestamp('verified_at')->nullable()->after('verification_status');
            }
            if (! Schema::hasColumn('companies', 'verified_by')) {
                $table->foreignId('verified_by')->nullable()->after('verified_at')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('companies', 'is_initial_owner_verified_rep')) {
                $table->boolean('is_initial_owner_verified_rep')->default(false)->after('verified_by');
            }
        });

        Schema::table('company_memberships', function (Blueprint $table): void {
            if (! Schema::hasColumn('company_memberships', 'is_initial_workspace_owner')) {
                $table->boolean('is_initial_workspace_owner')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('company_memberships', 'is_verified_representative')) {
                $table->boolean('is_verified_representative')->default(false)->after('is_initial_workspace_owner');
            }
        });

        Schema::create('company_verification_claims', function (Blueprint $table): void {
            $table->id();
            $table->string('claim_type', 40)->index();
            $table->string('status', 40)->default('pending')->index();
            $table->foreignId('requester_user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('requester_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('target_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('target_website_id')->nullable()->constrained('websites')->nullOnDelete();
            $table->string('claimed_company_name', 160);
            $table->string('claimed_domain', 255)->nullable()->index();
            $table->string('legal_entity_name', 200)->nullable();
            $table->string('legal_identifier_type', 40)->nullable();
            $table->string('legal_identifier_masked', 64)->nullable();
            $table->text('evidence_summary');
            $table->string('evidence_document_path', 255)->nullable();
            $table->boolean('requester_email_domain_matches')->default(false);
            $table->boolean('website_technical_verified')->default(false);
            $table->boolean('duplicate_detected')->default(false);
            $table->text('review_notes')->nullable();
            $table->text('additional_evidence_requested_note')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'claim_type']);
            $table->index(['requester_user_id', 'status']);
        });

        Schema::create('company_claim_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('claim_id')->constrained('company_verification_claims')->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('previous_status', 40)->nullable();
            $table->string('new_status', 40)->nullable();
            $table->text('reason');
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_claim_audit_logs');
        Schema::dropIfExists('company_verification_claims');

        Schema::table('company_memberships', function (Blueprint $table): void {
            $cols = array_values(array_filter(
                ['is_initial_workspace_owner', 'is_verified_representative'],
                static fn (string $c): bool => Schema::hasColumn('company_memberships', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('companies', function (Blueprint $table): void {
            if (Schema::hasColumn('companies', 'verified_by')) {
                $table->dropConstrainedForeignId('verified_by');
            }
            $cols = array_values(array_filter(
                ['normalized_name', 'legal_name', 'legal_identifier_hash', 'verification_status', 'verified_at', 'is_initial_owner_verified_rep'],
                static fn (string $c): bool => Schema::hasColumn('companies', $c)
            ));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
