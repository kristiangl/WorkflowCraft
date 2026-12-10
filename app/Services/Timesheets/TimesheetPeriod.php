<?php

namespace App\Services\Timesheets;

use App\Models\Organisation;
use App\Models\TimesheetWeek;
use Carbon\CarbonImmutable;

/**
 * The run of days a person's timesheet covers: a Monday-to-Sunday week, or a fortnight counted from the organisation's
 * chosen start date. A timesheet keeps the length it was made with, so changing the setting never splits or overlaps
 * existing timesheets: a new one is shortened where it would run into one already there.
 */
final class TimesheetPeriod
{
    /** A Monday that fortnights are counted from when the organisation has not picked one. */
    public const DEFAULT_ANCHOR = '2024-01-01';

    private function __construct(public readonly CarbonImmutable $start, public readonly int $days, public readonly ?TimesheetWeek $sheet) {}

    public static function for(int $userId, string $date): self
    {
        return self::among(TimesheetWeek::where('user_id', $userId)->get(['id', 'user_id', 'week_start', 'days', 'status', 'review_note', 'organisation_id']), $date);
    }

    /**
     * The period for a date given all of one person's timesheets, for callers placing many entries at once.
     *
     * @param  iterable<TimesheetWeek>  $sheets
     */
    public static function among(iterable $sheets, string $date): self
    {
        $day = CarbonImmutable::parse($date, Organisation::timezone())->startOfDay();
        foreach ($sheets as $sheet) {
            $start = CarbonImmutable::parse($sheet->week_start->toDateString(), Organisation::timezone());
            if ($day->betweenIncluded($start, $start->addDays($sheet->days - 1))) {
                return new self($start, $sheet->days, $sheet);
            }
        }

        [$start, $end] = self::natural($day);
        foreach ($sheets as $sheet) {
            $sheetStart = CarbonImmutable::parse($sheet->week_start->toDateString(), Organisation::timezone());
            $sheetEnd = $sheetStart->addDays($sheet->days - 1);
            if ($sheetEnd->lt($day) && $sheetEnd->gte($start)) {
                $start = $sheetEnd->addDay();
            }
            if ($sheetStart->gt($day) && $sheetStart->lte($end)) {
                $end = $sheetStart->subDay();
            }
        }

        return new self($start, (int) $start->diffInDays($end) + 1, null);
    }

    public static function ofSheet(TimesheetWeek $sheet): self
    {
        return new self(CarbonImmutable::parse($sheet->week_start->toDateString(), Organisation::timezone()), $sheet->days, $sheet);
    }

    public static function fortnightly(): bool
    {
        return Organisation::option('timesheet_period') === 'fortnightly';
    }

    public function end(): CarbonImmutable
    {
        return $this->start->addDays($this->days - 1);
    }

    public function contains(string $date): bool
    {
        return $date >= $this->start->toDateString() && $date <= $this->end()->toDateString();
    }

    /** "week" or "fortnight", for headings and buttons. */
    public function noun(): string
    {
        return $this->days > 7 ? 'fortnight' : 'week';
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private static function natural(CarbonImmutable $day): array
    {
        $monday = $day->startOfWeek(CarbonImmutable::MONDAY);
        if (! self::fortnightly()) {
            return [$monday, $monday->addDays(6)];
        }
        $anchor = CarbonImmutable::parse(Organisation::option('timesheet_anchor') ?: self::DEFAULT_ANCHOR, Organisation::timezone())->startOfWeek(CarbonImmutable::MONDAY);
        $weeks = intdiv((int) round($anchor->diffInDays($monday, false)), 7);
        $start = $weeks % 2 === 0 ? $monday : $monday->subWeek();

        return [$start, $start->addDays(13)];
    }
}
