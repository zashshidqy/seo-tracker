<?php

namespace App\Services\Reports;

class SpreadsheetCellSanitizer
{
    /**
     * Neutralize spreadsheet formula injection payloads (OWASP CSV/Excel Injection).
     * Any string starting with =, +, -, @, tab, or carriage return (even after leading spaces)
     * is prefixed with a single apostrophe so spreadsheet applications treat it strictly as text.
     */
    public static function sanitizeString(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        // Remove NUL bytes to keep XML spreadsheet output valid.
        $clean = str_replace("\0", '', $value);

        if (preg_match('/^[\x00-\x20]*[=+\-@\t\r]/', $clean) === 1) {
            return "'".$clean;
        }

        return $clean;
    }

    public static function isFormulaDangerous(?string $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        return preg_match('/^[\x00-\x20]*[=+\-@\t\r]/', $value) === 1;
    }
}
