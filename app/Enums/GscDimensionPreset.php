<?php

namespace App\Enums;

enum GscDimensionPreset: string
{
    case DailyOverview = 'daily_overview';
    case PagePerformance = 'page_performance';
    case QueryPerformance = 'query_performance';
    case QueryPagePerformance = 'query_page_performance';
    case DevicePerformance = 'device_performance';
    case CountryPerformance = 'country_performance';
    case PageByDevice = 'page_by_device';

    public function label(): string
    {
        return match ($this) {
            self::DailyOverview => 'Daily Overview (Date)',
            self::PagePerformance => 'Page Performance',
            self::QueryPerformance => 'Query Performance',
            self::QueryPagePerformance => 'Query + Page Mapping',
            self::DevicePerformance => 'Device Performance',
            self::CountryPerformance => 'Country Performance',
            self::PageByDevice => 'Page by Device',
        };
    }

    /**
     * Exact GSC API dimensions order for this preset.
     *
     * @return list<string>
     */
    public function dimensions(): array
    {
        return match ($this) {
            self::DailyOverview => ['date'],
            self::PagePerformance => ['page'],
            self::QueryPerformance => ['query'],
            self::QueryPagePerformance => ['query', 'page'],
            self::DevicePerformance => ['device'],
            self::CountryPerformance => ['country'],
            self::PageByDevice => ['page', 'device'],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
