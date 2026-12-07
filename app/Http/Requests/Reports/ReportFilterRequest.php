<?php

namespace App\Http\Requests\Reports;

use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Services\Reports\ReportDataService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReportFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isActive() ?? false;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $endDateRules = ['nullable', 'date_format:Y-m-d'];
        if (filled($this->input('start_date'))) {
            $endDateRules[] = 'after_or_equal:start_date';
        }

        return [
            'scope' => ['nullable', Rule::in(ReportDataService::VALID_SCOPES)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => $endDateRules,
            'issue_status' => ['nullable', Rule::in(IssueStatus::values())],
            'issue_severity' => ['nullable', Rule::in(IssueSeverity::values())],
            'gsc_preset' => ['nullable', Rule::in(GscDimensionPreset::values())],
            'gsc_report_type' => ['nullable', Rule::in(GscReportType::values())],
        ];
    }

    /**
     * Return a consistent filter structure with canonical defaults for ReportDataService.
     *
     * @return array{
     *     scope: string,
     *     start_date: ?string,
     *     end_date: ?string,
     *     issue_status: ?string,
     *     issue_severity: ?string,
     *     gsc_preset: string,
     *     gsc_report_type: string
     * }
     */
    public function normalizedFilters(): array
    {
        $validated = $this->validated();

        return [
            'scope' => filled($validated['scope'] ?? null) ? (string) $validated['scope'] : ReportDataService::DEFAULT_SCOPE,
            'start_date' => filled($validated['start_date'] ?? null) ? (string) $validated['start_date'] : null,
            'end_date' => filled($validated['end_date'] ?? null) ? (string) $validated['end_date'] : null,
            'issue_status' => filled($validated['issue_status'] ?? null) ? (string) $validated['issue_status'] : null,
            'issue_severity' => filled($validated['issue_severity'] ?? null) ? (string) $validated['issue_severity'] : null,
            'gsc_preset' => filled($validated['gsc_preset'] ?? null) ? (string) $validated['gsc_preset'] : GscDimensionPreset::PagePerformance->value,
            'gsc_report_type' => filled($validated['gsc_report_type'] ?? null) ? (string) $validated['gsc_report_type'] : GscReportType::Web->value,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'scope.in' => 'Cakupan laporan tidak valid.',
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ];
    }
}
