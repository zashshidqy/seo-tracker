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
        return [
            'scope' => ['nullable', Rule::in(ReportDataService::VALID_SCOPES)],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'issue_status' => ['nullable', Rule::in(IssueStatus::values())],
            'issue_severity' => ['nullable', Rule::in(IssueSeverity::values())],
            'gsc_preset' => ['nullable', Rule::in(GscDimensionPreset::values())],
            'gsc_report_type' => ['nullable', Rule::in(GscReportType::values())],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'end_date.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ];
    }
}
