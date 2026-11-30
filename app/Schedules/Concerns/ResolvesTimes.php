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
     * The day the schedule counts from: its start date, or today when it has none.
     */
    protected function startDay(Notification $notification, string $timezone): Carbon
    {
        return $notification->starts_at
            ? $notification->starts_at->copy()->setTimezone($timezone)->startOfDay()
            : now($timezone)->startOfDay();
    }
}
