<?php

namespace App\Services\Security;

use App\Models\IpAbusePolicy;
use App\Models\TrialAbuseEvent;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Support\Facades\DB;

/**
 * Privacy-preserving, multi-signal IP & Trial Abuse Risk Scoring engine.
 * - Uses keyed HMAC-SHA256 pseudonymization (never stores raw IP long-term; UU PDP No. 27/2022 aligned).
 * - Never permanently blocks a user solely from a single IP signal (protects shared office/mobile/campus NAT).
 */
class TrialAbuseService
{
    public const RETENTION_DAYS = 90;

    /** @var list<string> */
    private const DISPOSABLE_EMAIL_DOMAINS = [
        'mailinator.com',
        'guerrillamail.com',
        'tempmail.com',
        '10minutemail.com',
        'yopmail.com',
        'trashmail.com',
        'sharklasers.com',
        'throwawaymail.com',
    ];

    public function __construct(
        private readonly ActivityLogger $activityLogger,
    ) {}

    public function hashIp(?string $ip): string
    {
        $normalized = strtolower(trim((string) ($ip ?: '0.0.0.0')));
        $key = (string) config('app.key', 'seo-tracker-fallback-key');

        return hash_hmac('sha256', $normalized, $key);
    }

    public function hashPhone(?string $phoneE164): ?string
    {
        $clean = trim((string) $phoneE164);
        if ($clean === '') {
            return null;
        }

        $key = (string) config('app.key', 'seo-tracker-fallback-key');

        return hash_hmac('sha256', $clean, $key);
    }

    /**
     * Store only a masked network prefix (/24 for IPv4, /48 for IPv6) for operational triage.
     */
    public function maskIpPrefix(?string $ip): ?string
    {
        $raw = trim((string) $ip);
        if ($raw === '') {
            return null;
        }

        if (filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $parts = explode('.', $raw);

            return "{$parts[0]}.{$parts[1]}.{$parts[2]}.0/24";
        }

        if (filter_var($raw, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $parts = explode(':', $raw);

            return implode(':', array_slice($parts, 0, 3)).'::/48';
        }

        return null;
    }

    /**
     * Evaluate multi-signal risk score for registration or trial activation.
     *
     * @return array{
     *     allowed: bool,
     *     risk_score: int,
     *     decision: string,
     *     signals: list<array{code: string, points: int, detail: string}>,
     *     event: TrialAbuseEvent,
     *     message: ?string
     * }
     */
    public function evaluateSignup(
        ?string $ipAddress,
        string $email,
        ?string $phoneE164 = null,
        ?string $companyName = null,
        ?string $websiteDomain = null,
        ?User $user = null,
        ?int $companyId = null,
    ): array {
        $ipHmac = $this->hashIp($ipAddress);
        $ipPrefix = $this->maskIpPrefix($ipAddress);
        $phoneHash = $this->hashPhone($phoneE164);
        $emailDomain = strtolower(trim((string) (explode('@', $email)[1] ?? '')));
        $cleanWebsite = $websiteDomain !== null ? strtolower(trim($websiteDomain)) : null;

        // 1. Check explicit Master Admin IP policy (allowlist / blocklist / temporary cooldown)
        $policy = IpAbusePolicy::query()
            ->where('ip_hmac', $ipHmac)
            ->first();

        if ($policy !== null && $policy->isActive()) {
            if ($policy->policy_type === IpAbusePolicy::TYPE_ALLOWLIST) {
                $event = $this->recordEvent($user, $companyId, $ipHmac, $ipPrefix, $emailDomain, $phoneHash, $cleanWebsite, 0, TrialAbuseEvent::DECISION_NORMAL, [
                    ['code' => 'ip_allowlisted', 'points' => 0, 'detail' => 'Jaringan berada pada daftar pengecualian Master Admin.'],
                ], 'exempted');

                return ['allowed' => true, 'risk_score' => 0, 'decision' => TrialAbuseEvent::DECISION_NORMAL, 'signals' => $event->signals ?? [], 'event' => $event, 'message' => null];
            }

            if ($policy->policy_type === IpAbusePolicy::TYPE_BLOCKLIST) {
                $event = $this->recordEvent($user, $companyId, $ipHmac, $ipPrefix, $emailDomain, $phoneHash, $cleanWebsite, 100, TrialAbuseEvent::DECISION_CONFIRMED_ABUSE, [
                    ['code' => 'ip_blocklisted', 'points' => 100, 'detail' => 'Jaringan masuk daftar blokir penyalahgunaan oleh Master Admin.'],
                ], 'confirmed_abuse');

                return [
                    'allowed' => false,
                    'risk_score' => 100,
                    'decision' => TrialAbuseEvent::DECISION_CONFIRMED_ABUSE,
                    'signals' => $event->signals ?? [],
                    'event' => $event,
                    'message' => 'Pendaftaran sementara ditolak karena terdeteksi kebijakan pembatasan keamanan. Jika ini merupakan kesalahan, silakan hubungi tim dukungan untuk peninjauan manual.',
                ];
            }

            if ($policy->policy_type === IpAbusePolicy::TYPE_COOLDOWN) {
                $event = $this->recordEvent($user, $companyId, $ipHmac, $ipPrefix, $emailDomain, $phoneHash, $cleanWebsite, 70, TrialAbuseEvent::DECISION_TEMPORARY_RESTRICTED, [
                    ['code' => 'ip_cooldown', 'points' => 70, 'detail' => 'Jaringan sedang dalam masa jeda sementara (cooldown).'],
                ], 'pending');

                return [
                    'allowed' => false,
                    'risk_score' => 70,
                    'decision' => TrialAbuseEvent::DECISION_TEMPORARY_RESTRICTED,
                    'signals' => $event->signals ?? [],
                    'event' => $event,
                    'message' => 'Terlalu banyak percobaan pendaftaran dalam waktu singkat dari jaringan ini. Silakan coba lagi beberapa saat lagi atau ajukan banding melalui dukungan.',
                ];
            }
        }

        // 2. Multi-signal risk scoring (NEVER permanent block from a single IP burst alone)
        $score = 0;
        $signals = [];

        $recentIpCount = TrialAbuseEvent::query()
            ->where('ip_hmac', $ipHmac)
            ->where('created_at', '>=', now()->subDay())
            ->count();

        if ($recentIpCount >= 6) {
            $score += 45;
            $signals[] = ['code' => 'ip_burst_high', 'points' => 45, 'detail' => "{$recentIpCount} pendaftaran dari sinyal IP yang sama dalam 24 jam terakhir."];
        } elseif ($recentIpCount >= 3) {
            $score += 25;
            $signals[] = ['code' => 'ip_burst_moderate', 'points' => 25, 'detail' => "{$recentIpCount} pendaftaran dari sinyal IP yang sama dalam 24 jam terakhir (bisa berupa jaringan kantor/NAT)."];
        }

        if ($phoneHash !== null) {
            $phoneReuseCount = TrialAbuseEvent::query()->where('phone_hash', $phoneHash)->count();
            $existingPhoneUsers = User::query()->where('phone_e164', $phoneE164)->count();
            if ($phoneReuseCount > 0 || $existingPhoneUsers > 0) {
                $score += 45;
                $signals[] = ['code' => 'phone_reused', 'points' => 45, 'detail' => 'Nomor telepon yang sama sudah pernah digunakan pada pendaftaran sebelumnya.'];
            }
        }

        if ($cleanWebsite !== null && $cleanWebsite !== '') {
            $domainReuse = TrialAbuseEvent::query()->where('website_domain', $cleanWebsite)->count();
            if ($domainReuse > 0) {
                $score += 35;
                $signals[] = ['code' => 'website_domain_reused', 'points' => 35, 'detail' => "Domain website {$cleanWebsite} sudah pernah diajukan pada riwayat trial."];
            }
        }

        if (in_array($emailDomain, self::DISPOSABLE_EMAIL_DOMAINS, true)) {
            $score += 35;
            $signals[] = ['code' => 'disposable_email', 'points' => 35, 'detail' => "Domain email sementara ({$emailDomain}) terdeteksi."];
        }

        if ($companyName !== null && trim($companyName) !== '') {
            $normalizedCompany = mb_strtolower(trim($companyName), 'UTF-8');
            $duplicateCompany = DB::table('companies')
                ->whereRaw('LOWER(name) = ?', [$normalizedCompany])
                ->exists();
            if ($duplicateCompany) {
                $score += 20;
                $signals[] = ['code' => 'company_name_duplicate', 'points' => 20, 'detail' => 'Nama perusahaan serupa sudah terdaftar pada workspace lain.'];
            }
        }

        // Single IP signal alone caps at review_required (55) so shared office/campus/carrier IP is never hard-blocked alone
        if (count($signals) === 1 && str_starts_with($signals[0]['code'], 'ip_burst')) {
            $score = min($score, 55);
        }

        $decision = match (true) {
            $score >= 85 => TrialAbuseEvent::DECISION_CONFIRMED_ABUSE,
            $score >= 60 => TrialAbuseEvent::DECISION_TEMPORARY_RESTRICTED,
            $score >= 30 => TrialAbuseEvent::DECISION_REVIEW_REQUIRED,
            default => TrialAbuseEvent::DECISION_NORMAL,
        };

        $allowed = in_array($decision, [TrialAbuseEvent::DECISION_NORMAL, TrialAbuseEvent::DECISION_REVIEW_REQUIRED], true);

        $event = $this->recordEvent(
            user: $user,
            companyId: $companyId,
            ipHmac: $ipHmac,
            ipPrefix: $ipPrefix,
            emailDomain: $emailDomain,
            phoneHash: $phoneHash,
            websiteDomain: $cleanWebsite,
            score: $score,
            decision: $decision,
            signals: $signals,
            reviewStatus: $decision === TrialAbuseEvent::DECISION_NORMAL ? 'exempted' : 'pending',
        );

        $message = null;
        if (! $allowed) {
            $message = $decision === TrialAbuseEvent::DECISION_TEMPORARY_RESTRICTED
                ? 'Aktivitas pendaftaran memicu pembatasan sementara (cooldown) karena kombinasi sinyal risiko tinggi. Silakan coba kembali nanti atau hubungi tim dukungan.'
                : 'Pendaftaran ditahan untuk verifikasi keamanan karena terdeteksi indikasi penyalahgunaan trial berulang. Hubungi tim dukungan jika Anda membutuhkan pengecualian.';
        }

        return [
            'allowed' => $allowed,
            'risk_score' => $score,
            'decision' => $decision,
            'signals' => $signals,
            'event' => $event,
            'message' => $message,
        ];
    }

    public function reviewEvent(TrialAbuseEvent $event, string $action, User $actor, ?string $notes = null, ?string $ipAddress = null): TrialAbuseEvent
    {
        $status = match ($action) {
            'confirm_abuse' => 'confirmed_abuse',
            'exempt' => 'exempted',
            'restore' => 'restored',
            default => 'pending',
        };

        $decision = match ($action) {
            'confirm_abuse' => TrialAbuseEvent::DECISION_CONFIRMED_ABUSE,
            'exempt', 'restore' => TrialAbuseEvent::DECISION_NORMAL,
            default => $event->decision,
        };

        $event->update([
            'decision' => $decision,
            'review_status' => $status,
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        if ($action === 'exempt') {
            IpAbusePolicy::query()->updateOrCreate(
                ['ip_hmac' => $event->ip_hmac],
                [
                    'ip_prefix' => $event->ip_prefix,
                    'policy_type' => IpAbusePolicy::TYPE_ALLOWLIST,
                    'reason' => $notes ?: 'Pengecualian disetujui oleh Master Admin',
                    'expires_at' => now()->addDays(90),
                    'created_by' => $actor->id,
                ]
            );
        } elseif ($action === 'confirm_abuse') {
            IpAbusePolicy::query()->updateOrCreate(
                ['ip_hmac' => $event->ip_hmac],
                [
                    'ip_prefix' => $event->ip_prefix,
                    'policy_type' => IpAbusePolicy::TYPE_COOLDOWN,
                    'reason' => $notes ?: 'Penyalahgunaan trial dikonfirmasi oleh Master Admin',
                    'expires_at' => now()->addDays(14),
                    'created_by' => $actor->id,
                ]
            );
        } elseif ($action === 'restore') {
            IpAbusePolicy::query()
                ->where('ip_hmac', $event->ip_hmac)
                ->whereIn('policy_type', [IpAbusePolicy::TYPE_BLOCKLIST, IpAbusePolicy::TYPE_COOLDOWN])
                ->delete();
        }

        $this->activityLogger->log(
            action: 'master_admin.abuse_event_reviewed',
            actor: $actor,
            subject: $event,
            metadata: ['review_action' => $action, 'new_decision' => $decision, 'risk_score' => $event->risk_score],
            ipAddress: $ipAddress,
            isPlatformEvent: true,
        );

        return $event->fresh();
    }

    public function pruneExpiredRecords(): int
    {
        $deletedEvents = TrialAbuseEvent::query()
            ->whereNotNull('retention_expires_at')
            ->where('retention_expires_at', '<', now())
            ->delete();

        IpAbusePolicy::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->delete();

        return $deletedEvents;
    }

    /**
     * @param  list<array{code: string, points: int, detail: string}>  $signals
     */
    private function recordEvent(
        ?User $user,
        ?int $companyId,
        string $ipHmac,
        ?string $ipPrefix,
        string $emailDomain,
        ?string $phoneHash,
        ?string $websiteDomain,
        int $score,
        string $decision,
        array $signals,
        string $reviewStatus,
    ): TrialAbuseEvent {
        return TrialAbuseEvent::query()->create([
            'user_id' => $user?->id,
            'company_id' => $companyId,
            'ip_hmac' => $ipHmac,
            'ip_prefix' => $ipPrefix,
            'email_domain' => $emailDomain !== '' ? $emailDomain : null,
            'phone_hash' => $phoneHash,
            'website_domain' => $websiteDomain,
            'risk_score' => $score,
            'decision' => $decision,
            'signals' => $signals,
            'review_status' => $reviewStatus,
            'retention_expires_at' => now()->addDays(self::RETENTION_DAYS),
        ]);
    }
}
