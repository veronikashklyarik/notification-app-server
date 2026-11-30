<?php

namespace App\Schedules;

use App\Models\Notification;
use App\Schedules\Concerns\FormatsOrdinals;
use App\Schedules\Forms\CyclicalForm;
use App\Schedules\Forms\ScheduleForm;
use Illuminate\Support\Carbon;

class CyclicalSchedule extends RuleSchedule
{
    use FormatsOrdinals;

    protected function ruleLabel(Notification $notification): string
    {
        $value = $notification->cyclical_value ?? 1;
        $unit = $notification->cyclical_unit ?? 'weeks';
        $dayNames = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];

        if ($unit === 'days' && $notification->cyclical_use_for) {
            return __('Active for :use days, off for :pause days', [
                'use' => $notification->cyclical_use_for,
                'pause' => $notification->cyclical_pause_for ?? 0,
            ]);
        }

        if ($unit === 'weeks' && ! empty($notification->cyclical_week_days)) {
            $sorted = $notification->cyclical_week_days ?? [];
            sort($sorted);
            $names = implode(', ', array_map(fn ($d) => $dayNames[(int) $d] ?? $d, $sorted));

            return trans_choice('Every :count week on :days|Every :count weeks on :days', $value, ['count' => $value, 'days' => $names]);
        }

        if ($unit === 'months' && $notification->cyclical_month_type === 'each' && ! empty($notification->cyclical_month_days)) {
            $sorted = $notification->cyclical_month_days ?? [];
            sort($sorted);
            $ordinals = array_map(fn ($d) => $this->ordinal((int) $d), $sorted);
            $last = array_pop($ordinals);
            $dayList = empty($ordinals)
                ? $last
                : implode(', ', $ordinals).' '.__('and').' '.$last;

            return trans_choice('Every :count month on the :days|Every :count months on the :days', $value, ['count' => $value, 'days' => $dayList]);
        }

        if ($unit === 'months' && $notification->cyclical_month_type === 'on_the' && $notification->cyclical_month_position && $notification->cyclical_month_weekday) {
            $positions = ['first' => __('1st'), 'second' => __('2nd'), 'third' => __('3rd'), 'fourth' => __('4th'), 'fifth' => __('5th'), 'last' => __('last')];
            $pos = $positions[$notification->cyclical_month_position] ?? $notification->cyclical_month_position;
            $day = $dayNames[(int) $notification->cyclical_month_weekday] ?? $notification->cyclical_month_weekday;

            return trans_choice('Every :count month on the :pos :day|Every :count months on the :pos :day', $value, ['count' => $value, 'pos' => $pos, 'day' => $day]);
        }

        if ($unit === 'years' && ! empty($notification->cyclical_year_months)) {
            $monthNames = [1 => __('Jan'), 2 => __('Feb'), 3 => __('Mar'), 4 => __('Apr'), 5 => __('May'), 6 => __('Jun'), 7 => __('Jul'), 8 => __('Aug'), 9 => __('Sep'), 10 => __('Oct'), 11 => __('Nov'), 12 => __('Dec')];
            $sorted = $notification->cyclical_year_months ?? [];
            sort($sorted);
            $months = implode(', ', array_map(fn ($m) => $monthNames[(int) $m] ?? $m, $sorted));
            $base = trans_choice('Every :count year in :months|Every :count years in :months', $value, ['count' => $value, 'months' => $months]);

            $yearPosition = $notification->cyclical_month_position;
            $yearWeekday = $notification->cyclical_month_weekday;
            if ($notification->cyclical_year_use_weekday && $yearPosition !== null && $yearWeekday !== null) {
                $positions = ['first' => __('1st'), 'second' => __('2nd'), 'third' => __('3rd'), 'fourth' => __('4th'), 'fifth' => __('5th'), 'last' => __('last')];
                $pos = $positions[$yearPosition] ?? $yearPosition;
                $day = $dayNames[$yearWeekday] ?? $yearWeekday;
                $base .= ' '.__('on the :pos :day', ['pos' => $pos, 'day' => $day]);
            } elseif ($notification->cyclical_year_day && ! $notification->cyclical_year_use_weekday) {
                $base .= ' '.__('on the :day', ['day' => $this->ordinal((int) $notification->cyclical_year_day)]);
            }

            return $base;
        }

        return match ($unit) {
            'weeks' => trans_choice('Every :count week|Every :count weeks', $value, ['count' => $value]),
            'months' => trans_choice('Every :count month|Every :count months', $value, ['count' => $value]),
            'years' => trans_choice('Every :count year|Every :count years', $value, ['count' => $value]),
            default => trans_choice('Every :count day|Every :count days', $value, ['count' => $value]),
        };
    }

    /**
     * "Active for N days, off for M days" counts days from the start instead
     * of following a calendar rule.
     */
    public function occurrencesAfter(Notification $notification, Carbon $from, string $timezone): iterable
    {
        if ($notification->cyclical_unit === 'days' && $notification->cyclical_use_for) {
            return $this->onOffOccurrencesAfter($notification, $from, $timezone);
        }

        return parent::occurrencesAfter($notification, $from, $timezone);
    }

    protected function isScheduleDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        return $this->isValidCyclicalDay($notification, $date, $timezone);
    }

    protected function nextScheduleDay(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        return $this->nextCyclicalDate($notification, $date, $timezone);
    }

    /**
     * @return iterable<int, Carbon>
     */
    private function onOffOccurrencesAfter(Notification $notification, Carbon $from, string $timezone): iterable
    {
        $useFor = max(1, $notification->cyclical_use_for ?? 1);
        $pauseFor = max(0, $notification->cyclical_pause_for ?? 0);
        $cycleLength = $useFor + $pauseFor;
        $start = $this->startDay($notification, $timezone);
        $times = $this->effectiveTimes($notification);

        if ($times === []) {
            return;
        }

        $current = ($from->gt($start) ? $from->copy() : $start->copy())->startOfDay();

        while (true) {
            $posInCycle = (int) $start->diffInDays($current) % $cycleLength;

            if ($posInCycle < $useFor) {
                foreach ($times as $time) {
                    $candidate = $this->applyTime($current->copy(), $time);

                    if ($candidate->gt($from)) {
                        yield $candidate;
                    }
                }
            }

            $current->addDay();
        }
    }

    private function isValidCyclicalDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        $unit = $notification->cyclical_unit ?? 'days';

        if ($unit === 'weeks' && ! empty($notification->cyclical_week_days)) {
            if (! in_array($date->isoWeekday(), array_map('intval', $notification->cyclical_week_days))) {
                return false;
            }

            return $this->isActiveCyclicalWeek($notification, $date, $timezone);
        }

        if ($unit === 'months') {
            if ($notification->cyclical_month_type === 'each' && ! empty($notification->cyclical_month_days)) {
                return in_array($date->day, array_map('intval', $notification->cyclical_month_days));
            }

            if ($notification->cyclical_month_type === 'on_the'
                && $notification->cyclical_month_position
                && $notification->cyclical_month_weekday) {
                $target = $this->getNthWeekdayOfMonth(
                    $date->copy(),
                    $notification->cyclical_month_position,
                    (int) $notification->cyclical_month_weekday,
                );

                return $date->isSameDay($target);
            }
        }

        if ($unit === 'years' && ! empty($notification->cyclical_year_months)) {
            if (! in_array($date->month, array_map('intval', $notification->cyclical_year_months))) {
                return false;
            }

            if ($notification->cyclical_year_use_weekday
                && $notification->cyclical_month_position
                && $notification->cyclical_month_weekday) {
                $target = $this->getNthWeekdayOfMonth(
                    $date->copy(),
                    $notification->cyclical_month_position,
                    (int) $notification->cyclical_month_weekday,
                );

                return $date->isSameDay($target);
            }

            $anchor = $notification->starts_at
                ? $notification->starts_at->copy()->setTimezone($timezone)
                : $date;
            $targetDay = $notification->cyclical_year_day
                ? min((int) $notification->cyclical_year_day, $date->daysInMonth)
                : min($anchor->day, $date->daysInMonth);

            return $date->day === $targetDay;
        }

        return true;
    }

    private function isActiveCyclicalWeek(Notification $notification, Carbon $date, string $timezone): bool
    {
        $cyclicalValue = max(1, $notification->cyclical_value ?? 1);
        $anchor = $notification->starts_at
            ? $notification->starts_at->copy()->setTimezone($timezone)->startOfWeek(Carbon::MONDAY)
            : $date->copy()->startOfWeek(Carbon::MONDAY);

        $weeksSinceAnchor = (int) $anchor->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY));

        return $weeksSinceAnchor % $cyclicalValue === 0;
    }

    private function nextCyclicalDate(Notification $notification, Carbon $base, string $timezone): ?Carbon
    {
        $value = max(1, $notification->cyclical_value ?? 1);
        $unit = $notification->cyclical_unit ?? 'weeks';

        if ($unit === 'weeks' && ! empty($notification->cyclical_week_days)) {
            return $this->nextCyclicalWeeklyDate($notification, $base, $timezone);
        }

        if ($unit === 'months') {
            return $this->nextCyclicalMonthlyDate($notification, $base, $value);
        }

        if ($unit === 'years') {
            return $this->nextCyclicalYearlyDate($notification, $base, $value, $timezone);
        }

        return match ($unit) {
            'days' => $base->copy()->addDays($value)->startOfDay(),
            'weeks' => $base->copy()->addWeeks($value)->startOfDay(),
            default => $base->copy()->addWeeks($value)->startOfDay(),
        };
    }

    private function nextCyclicalWeeklyDate(Notification $notification, Carbon $base, string $timezone): ?Carbon
    {
        $days = array_map('intval', $notification->cyclical_week_days ?? []);
        $cyclicalValue = max(1, $notification->cyclical_value ?? 1);
        $anchor = $notification->starts_at
            ? $notification->starts_at->copy()->setTimezone($timezone)->startOfWeek(Carbon::MONDAY)
            : $base->copy()->startOfWeek(Carbon::MONDAY);

        $maxSearch = ($cyclicalValue * 7) + 7;
        $candidate = $base->copy()->addDay()->startOfDay();

        for ($i = 0; $i < $maxSearch; $i++, $candidate->addDay()) {
            if (in_array($candidate->isoWeekday(), $days)) {
                $weeksSinceAnchor = (int) $anchor->diffInWeeks($candidate->copy()->startOfWeek(Carbon::MONDAY));

                if ($weeksSinceAnchor % $cyclicalValue === 0) {
                    return $candidate->copy()->startOfDay();
                }
            }
        }

        return null;
    }

    private function nextCyclicalMonthlyDate(Notification $notification, Carbon $base, int $value): Carbon
    {
        if ($notification->cyclical_month_type === 'each' && ! empty($notification->cyclical_month_days)) {
            $targetDays = array_map('intval', $notification->cyclical_month_days);
            sort($targetDays);

            foreach ($targetDays as $day) {
                $candidate = $base->copy()->day(min($day, $base->daysInMonth))->startOfDay();

                if ($candidate->gt($base->copy()->startOfDay())) {
                    return $candidate;
                }
            }

            $next = $base->copy()->addMonths($value)->startOfMonth();

            return $next->day(min($targetDays[0], $next->daysInMonth))->startOfDay();
        }

        if ($notification->cyclical_month_type === 'on_the'
            && $notification->cyclical_month_position
            && $notification->cyclical_month_weekday) {
            $candidateThisMonth = $this->getNthWeekdayOfMonth(
                $base->copy(),
                $notification->cyclical_month_position,
                (int) $notification->cyclical_month_weekday,
            );

            if ($candidateThisMonth->gt($base->copy()->startOfDay())) {
                return $candidateThisMonth;
            }

            $next = $base->copy()->addMonths($value);

            return $this->getNthWeekdayOfMonth(
                $next,
                $notification->cyclical_month_position,
                (int) $notification->cyclical_month_weekday,
            );
        }

        return $base->copy()->addMonths($value)->startOfDay();
    }

    private function nextCyclicalYearlyDate(Notification $notification, Carbon $base, int $value, string $timezone): Carbon
    {
        $months = array_map('intval', $notification->cyclical_year_months ?? []);
        sort($months);

        if (empty($months)) {
            return $base->copy()->addYears($value)->startOfDay();
        }

        $anchor = $notification->starts_at
            ? $notification->starts_at->copy()->setTimezone($timezone)
            : $base;

        foreach ($months as $month) {
            $candidate = $this->getYearlyMonthTarget($notification, $base->year, $month, $anchor, $timezone);

            if ($candidate->gt($base->copy()->startOfDay())) {
                return $candidate;
            }
        }

        $nextYear = $base->year + $value;

        return $this->getYearlyMonthTarget($notification, $nextYear, $months[0], $anchor, $timezone);
    }

    private function getYearlyMonthTarget(Notification $notification, int $year, int $month, Carbon $anchor, string $timezone = 'UTC'): Carbon
    {
        $baseMonth = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfDay();

        if ($notification->cyclical_year_use_weekday
            && $notification->cyclical_month_position
            && $notification->cyclical_month_weekday) {
            return $this->getNthWeekdayOfMonth(
                $baseMonth,
                $notification->cyclical_month_position,
                (int) $notification->cyclical_month_weekday,
            );
        }

        $day = $notification->cyclical_year_day
            ? min((int) $notification->cyclical_year_day, $baseMonth->daysInMonth)
            : min($anchor->day, $baseMonth->daysInMonth);

        return $baseMonth->copy()->day($day)->startOfDay();
    }

    private function getNthWeekdayOfMonth(Carbon $base, string $position, int $weekday): Carbon
    {
        if ($position === 'last') {
            $candidate = $base->copy()->endOfMonth()->startOfDay();

            while ($candidate->isoWeekday() !== $weekday) {
                $candidate->subDay();
            }

            return $candidate;
        }

        $positions = ['first' => 0, 'second' => 1, 'third' => 2, 'fourth' => 3, 'fifth' => 4];
        $n = $positions[$position] ?? 0;

        $candidate = $base->copy()->startOfMonth()->startOfDay();

        while ($candidate->isoWeekday() !== $weekday) {
            $candidate->addDay();
        }

        $candidate->addWeeks($n);

        if ($candidate->month !== $base->month) {
            $candidate->subWeek();
        }

        return $candidate;
    }

    public function form(): ScheduleForm
    {
        return new CyclicalForm;
    }
}
