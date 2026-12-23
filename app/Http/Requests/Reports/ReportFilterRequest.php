<?php

namespace App\Http\Requests\Reports;

use App\Enums\GscDimensionPreset;
use App\Enums\GscReportType;
use App\Enums\IssueSeverity;
use App\Enums\IssueStatus;
use App\Enums\ReportPeriodType;
use App\Services\Reports\ReportDataService;
use Carbon\CarbonImmutable;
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
        $timezone = (string) config('app.timezone', 'Asia/Jakarta');
        $today = CarbonImmutable::now($timezone)->toDateString();
        $currentYear = (int) CarbonImmutable::now($timezone)->year;
        $isCustom = $this->input('period_type') === ReportPeriodType::Custom->value;

        $startDateRules = [$isCustom ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today];
        $endDateRules = [$isCustom ? 'required' : 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today];

        if (filled($this->input('start_date'))) {
            $endDateRules[] = 'after_or_equal:start_date';
        }

        return [
            'period_type' => ['nullable', Rule::in(ReportPeriodType::values())],
            'week' => ['nullable', 'regex:/^\d{4}-W(0[1-9]|[1-4]\d|5[0-3])$/'],
            'month' => ['nullable', 'date_format:Y-m'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:'.$currentYear],
            'scope' => ['nullable', Rule::in(ReportDataService::VALID_SCOPES)],
            'start_date' => $startDateRules,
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
     *     period_type: ?string,
     *     week: ?string,
     *     month: ?string,
     *     year: ?int,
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
            'period_type' => filled($validated['period_type'] ?? null) ? (string) $validated['period_type'] : null,
            'week' => filled($validated['week'] ?? null) ? (string) $validated['week'] : null,
            'month' => filled($validated['month'] ?? null) ? (string) $validated['month'] : null,
            'year' => isset($validated['year']) && $validated['year'] !== '' ? (int) $validated['year'] : null,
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
            'period_type.in' => 'Jenis periode laporan tidak valid.',
            'week.regex' => 'Format minggu kalender tidak valid (gunakan format YYYY-Www).',
            'month.date_format' => 'Format bulan tidak valid (gunakan format YYYY-MM).',
            'year.integer' => 'Tahun laporan harus berupa angka.',
            'scope.in' => 'Cakupan laporan tidak valid.',
            'start_date.required' => 'Tanggal mulai wajib diisi untuk periode kustom.',
            'end_date.required' => 'Tanggal akhir wajib diisi untuk periode kustom.',
            'start_date.before_or_equal' => 'Tanggal mulai tidak boleh di masa depan.',
            'end_date.before_or_equal' => 'Tanggal akhir tidak boleh di masa depan.',
            'end_date.after_or_equal' => 'Tanggal mulai tidak boleh melebihi tanggal akhir.',
        ];
    }
}
