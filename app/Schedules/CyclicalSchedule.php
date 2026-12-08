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

        $start = $this->startDay($notification, $notification->user->timezone ?? 'UTC');

        if ($unit === 'weeks') {
            $sorted = $this->cyclicalWeekDays($notification, $start);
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

        if ($unit === 'months') {
            return trans_choice('Every :count month on the :days|Every :count months on the :days', $value, ['count' => $value, 'days' => $this->ordinal($start->day)]);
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

        if ($unit === 'weeks') {
            return $this->isCyclicalWeekDay($notification, $date, $timezone);
        }

        if ($unit === 'months' || $unit === 'years') {
            foreach ($this->scheduleDaysInMonth($notification, $date, $timezone) as $day) {
                if ($date->isSameDay($day)) {
                    return true;
                }
            }

            return false;
        }

        $daysSinceStart = (int) $this->startDay($notification, $timezone)->diffInDays($date->copy()->startOfDay());

        return $daysSinceStart >= 0 && $daysSinceStart % $this->cycleLength($notification) === 0;
    }

    /**
     * On the picked week days, or on the start's week day when none is
     * picked, in every Nth week counted from the start's week.
     */
    private function isCyclicalWeekDay(Notification $notification, Carbon $date, string $timezone): bool
    {
        $start = $this->startDay($notification, $timezone);

        if (! in_array($date->isoWeekday(), $this->cyclicalWeekDays($notification, $start))) {
            return false;
        }

        $weeksSinceStart = (int) $start->copy()->startOfWeek(Carbon::MONDAY)
            ->diffInWeeks($date->copy()->startOfWeek(Carbon::MONDAY));

        return $weeksSinceStart >= 0 && $weeksSinceStart % $this->cycleLength($notification) === 0;
    }

    /**
     * @return array<int, int>
     */
    private function cyclicalWeekDays(Notification $notification, Carbon $start): array
    {
        return empty($notification->cyclical_week_days)
            ? [$start->isoWeekday()]
            : array_map('intval', $notification->cyclical_week_days);
    }

    /**
     * Day and week cycles are looked up day by day; the window always holds
     * at least one whole cycle.
     */
    private function nextCyclicalDate(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        $unit = $notification->cyclical_unit ?? 'days';

        if ($unit === 'months' || $unit === 'years') {
            return $this->nextCyclicalMonthDay($notification, $date, $timezone);
        }

        $start = $this->startDay($notification, $timezone);
        $candidate = $date->copy()->addDay()->startOfDay();

        if ($candidate->lt($start)) {
            $candidate = $start->copy();
        }

        $cycle = $this->cycleLength($notification);
        $daysToSearch = $unit === 'weeks' ? ($cycle + 1) * 7 : $cycle;

        for ($i = 0; $i < $daysToSearch; $i++, $candidate->addDay()) {
            if ($this->isValidCyclicalDay($notification, $candidate, $timezone)) {
                return $candidate->copy();
            }
        }

        return null;
    }

    /**
     * Month and year cycles are looked up month by month.
     */
    private function nextCyclicalMonthDay(Notification $notification, Carbon $date, string $timezone): ?Carbon
    {
        $after = $date->copy()->startOfDay();
        $month = $after->copy()->startOfMonth();
        $monthsToSearch = ($notification->cyclical_unit === 'years' ? 12 : 1) * ($this->cycleLength($notification) + 1);

        for ($i = 0; $i <= $monthsToSearch; $i++, $month->addMonthNoOverflow()) {
            foreach ($this->scheduleDaysInMonth($notification, $month, $timezone) as $day) {
                if ($day->gt($after)) {
                    return $day;
                }
            }
        }

        return null;
    }

    /**
     * The days a month or year cycle notifies on in the month of $date,
     * earliest first. Months and years are counted from the start, so the
     * months the cycle skips have none.
     *
     * @return array<int, Carbon>
     */
    private function scheduleDaysInMonth(Notification $notification, Carbon $date, string $timezone): array
    {
        $start = $this->startDay($notification, $timezone);
        $month = $date->copy()->startOfMonth();
        $cycle = $this->cycleLength($notification);

        if ($notification->cyclical_unit === 'years') {
            $yearsSinceStart = $month->year - $start->year;
            $months = empty($notification->cyclical_year_months)
                ? [$start->month]
                : array_map('intval', $notification->cyclical_year_months);

            if ($yearsSinceStart < 0 || $yearsSinceStart % $cycle !== 0 || ! in_array($month->month, $months)) {
                return [];
            }

            $days = [$this->yearlyDayInMonth($notification, $month, $start)];
        } else {
            $monthsSinceStart = ($month->year - $start->year) * 12 + $month->month - $start->month;

            if ($monthsSinceStart < 0 || $monthsSinceStart % $cycle !== 0) {
                return [];
            }

            $days = $this->monthlyDaysInMonth($notification, $month, $start);
        }

        return array_values(array_filter($days, fn (Carbon $day) => $day->gte($start)));
    }

    /**
     * The picked days of the month (the 31st falls on the last day of a
     * shorter month), the Nth weekday, or the start's day when neither is set.
     *
     * @return array<int, Carbon>
     */
    private function monthlyDaysInMonth(Notification $notification, Carbon $month, Carbon $start): array
    {
        if ($notification->cyclical_month_type === 'on_the'
            && $notification->cyclical_month_position
            && $notification->cyclical_month_weekday) {
            return [$this->getNthWeekdayOfMonth(
                $month,
                $notification->cyclical_month_position,
                (int) $notification->cyclical_month_weekday,
            )];
        }

        $dayNumbers = $notification->cyclical_month_type === 'each' && ! empty($notification->cyclical_month_days)
            ? array_map('intval', $notification->cyclical_month_days)
            : [$start->day];

        $days = array_unique(array_map(fn (int $day) => min($day, $month->daysInMonth), $dayNumbers));
        sort($days);

        return array_map(fn (int $day) => $month->copy()->day($day), $days);
    }

    private function yearlyDayInMonth(Notification $notification, Carbon $month, Carbon $start): Carbon
    {
        if ($notification->cyclical_year_use_weekday
            && $notification->cyclical_month_position
            && $notification->cyclical_month_weekday) {
            return $this->getNthWeekdayOfMonth(
                $month,
                $notification->cyclical_month_position,
                (int) $notification->cyclical_month_weekday,
            );
        }

        $day = $notification->cyclical_year_day ? (int) $notification->cyclical_year_day : $start->day;

        return $month->copy()->day(min($day, $month->daysInMonth));
    }

    private function cycleLength(Notification $notification): int
    {
        return max(1, $notification->cyclical_value ?? 1);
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
