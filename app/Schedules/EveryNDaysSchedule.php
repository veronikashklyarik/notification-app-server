<?php

namespace App\Schedules;

use App\Models\Notification;
use App\Schedules\Forms\EveryNDaysForm;
use App\Schedules\Forms\ScheduleForm;
use Illuminate\Support\Carbon;

class EveryNDaysSchedule extends RuleSchedule
{
    protected function ruleLabel(Notification $notification): string
    {
        $n = $notification->every_n_days ?? 1;

        return trans_choice('Every :count day|Every :count days', $n, ['count' => $n]);
    }

    /**
     * Every Nth day counted from the start, so the days stay put however
     * often the events are rebuilt.
     */
    protected function isScheduleDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        $daysSinceStart = (int) $this->startDay($notification, $timezone)->diffInDays($date->copy()->startOfDay());

        return $daysSinceStart >= 0 && $daysSinceStart % $this->interval($notification) === 0;
    }

    protected function nextScheduleDay(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        $start = $this->startDay($notification, $timezone);
        $daysSinceStart = (int) $start->diffInDays($date->copy()->startOfDay());

        if ($daysSinceStart < 0) {
            return $start;
        }

        $interval = $this->interval($notification);

        return $start->copy()->addDays((intdiv($daysSinceStart, $interval) + 1) * $interval);
    }

    private function interval(Notification $notification): int
    {
        return max(1, $notification->every_n_days ?? 1);
    }

    public function form(): ScheduleForm
    {
        return new EveryNDaysForm;
    }
}
