<?php

namespace App\Services;

use App\Models\Holiday;
use App\Models\WorkSchedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;

/** Which dates are working days, after weekly days off and public holidays. */
class WorkCalendar
{
    /** @return list<string> */
    public function workingDays(string $from, string $to): array
    {
        if ($from > $to) {
            return [];
        }
        $weekdays = WorkSchedule::firstOrFail()->working_days;
        $holidays = Holiday::whereBetween('date', [$from, $to])->get()->map(fn ($h) => $h->date->toDateString())->all();

        $days = [];
        foreach (CarbonPeriodImmutable::create(CarbonImmutable::parse($from), CarbonImmutable::parse($to)) as $day) {
            if (in_array($day->dayOfWeek, $weekdays, true) && ! in_array($day->toDateString(), $holidays, true)) {
                $days[] = $day->toDateString();
            }
        }

        return $days;
    }
}
