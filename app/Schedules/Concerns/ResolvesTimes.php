<?php

namespace App\Schedules\Concerns;

use App\Models\Notification;
use Illuminate\Support\Carbon;

trait ResolvesTimes
{
    /**
     * The reminder's own times, earliest first; 09:00 when it has none.
     *
     * @return array<int, string>
     */
    protected function effectiveTimes(Notification $notification): array
    {
        $times = $notification->times ?? ['09:00'];
        sort($times);

        return $times;
    }

    protected function applyTime(Carbon $date, string $time): Carbon
    {
        [$h, $m] = explode(':', $time);

        return $date->setTime((int) $h, (int) $m, 0);
    }

    /**
     * The day the schedule counts from: its start date, or the day it was
     * created when it has none. Intervals are counted from this day, so it
     * must not move when the events are rebuilt.
     */
    protected function startDay(Notification $notification, string $timezone): Carbon
    {
        $anchor = $notification->starts_at ?? $notification->created_at ?? now();

        return Carbon::instance($anchor)->setTimezone($timezone)->startOfDay();
    }
}
