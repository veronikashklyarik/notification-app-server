<?php

namespace App\Schedules;

use App\Models\Notification;
use App\Schedules\Forms\ScheduleForm;
use App\Schedules\Forms\WeekDaysForm;
use Illuminate\Support\Carbon;

class WeekDaysSchedule extends RuleSchedule
{
    /**
     * Each day carries its own times, so they are part of the rule label.
     */
    public function frequencyLabel(Notification $notification): string
    {
        return $this->ruleLabel($notification);
    }

    protected function ruleLabel(Notification $notification): string
    {
        $days = $notification->week_days ?? [];

        if (empty($days)) {
            return __('Specific days');
        }

        $names = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
        usort($days, fn ($a, $b) => (int) $a['day'] <=> (int) $b['day']);

        return implode(', ', array_map(function ($e) use ($names) {
            $label = $names[(int) $e['day']] ?? (int) $e['day'];
            $times = $e['times'];
            if (! empty($times)) {
                $label .= ' '.implode('/', $times);
            }

            return $label;
        }, $days));
    }

    protected function isScheduleDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        return in_array(
            $date->isoWeekday(),
            array_map(fn ($e) => (int) $e['day'], $notification->week_days ?? []),
        );
    }

    protected function nextScheduleDay(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        return $this->nextWeekDay($notification, $date->copy()->addDay()->startOfDay());
    }

    /**
     * Each day carries its own times; a day without any falls back to the reminder's.
     *
     * @return array<int, string>
     */
    protected function timesOn(Notification $notification, Carbon $date): array
    {
        $isoDay = $date->isoWeekday();

        foreach ($notification->week_days ?? [] as $entry) {
            if ((int) $entry['day'] === $isoDay) {
                $times = $entry['times'];

                return ! empty($times) ? $times : $this->effectiveTimes($notification);
            }
        }

        return $this->effectiveTimes($notification);
    }

    private function nextWeekDay(Notification $notification, Carbon $from): ?Carbon
    {
        $weekDays = $notification->week_days ?? [];

        if (empty($weekDays)) {
            return null;
        }

        $days = array_map(fn ($e) => (int) $e['day'], $weekDays);

        for ($i = 0; $i < 8; $i++) {
            $candidate = $from->copy()->addDays($i)->startOfDay();

            if (in_array($candidate->isoWeekday(), $days)) {
                return $candidate;
            }
        }

        return null;
    }

    public function form(): ScheduleForm
    {
        return new WeekDaysForm;
    }
}
