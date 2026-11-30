<?php

namespace App\Schedules;

use App\Models\Notification;
use App\Schedules\Forms\EveryDayForm;
use App\Schedules\Forms\ScheduleForm;
use Illuminate\Support\Carbon;

class EveryDaySchedule extends RuleSchedule
{
    protected function ruleLabel(Notification $notification): string
    {
        return __('Every day');
    }

    protected function isScheduleDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        return true;
    }

    protected function nextScheduleDay(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        return $date->copy()->addDay()->startOfDay();
    }

    public function form(): ScheduleForm
    {
        return new EveryDayForm;
    }
}
