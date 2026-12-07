<?php

namespace Database\Factories;

use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Models\Audit;
use App\Models\SeoIssue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SeoIssue>
 */
class SeoIssueFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'audit_id' => Audit::factory(),
            'issue_key' => 'META_DESCRIPTION',
            'severity' => IssueSeverity::Medium,
            'status' => IssueStatus::Open,
            'title' => 'Meta description belum tersedia',
            'description' => 'Halaman tidak memiliki tag meta description.',
            'recommendation' => 'Tambahkan meta description ringkas yang merangkum isi artikel.',
            'resolved_at' => null,
        ];
    }
}
