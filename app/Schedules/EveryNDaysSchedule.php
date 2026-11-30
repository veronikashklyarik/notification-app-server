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

    protected function isScheduleDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        return true;
    }

    protected function nextScheduleDay(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        return $date->copy()->addDays($notification->every_n_days ?? 1)->startOfDay();
    }

    public function form(): ScheduleForm
    {
        return new EveryNDaysForm;
    }
}
