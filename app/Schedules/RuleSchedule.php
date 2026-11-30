<?php

namespace App\Schedules;

use App\Livewire\SchedulePanels\RuleSchedulePanel;
use App\Models\Notification;
use App\Schedules\Concerns\EndsOnEndDate;
use App\Schedules\Concerns\ResolvesTimes;
use Illuminate\Support\Carbon;

/**
 * A schedule that repeats by a rule (every day, on weekdays, in cycles):
 * it runs until its end date, if it has one.
 */
abstract class RuleSchedule implements Schedule
{
    use EndsOnEndDate, ResolvesTimes;

    /**
     * The rule itself, without the times.
     */
    abstract protected function ruleLabel(Notification $notification): string;

    /**
     * Whether the rule notifies on the given day.
     */
    abstract protected function isScheduleDay(Notification $notification, Carbon $date, string $timezone): bool;

    /**
     * The next day after $date the rule notifies on, or null when there is none.
     */
    abstract protected function nextScheduleDay(Notification $notification, Carbon $date, string $timezone): ?Carbon;

    /**
     * The times the reminder goes off on the given day.
     *
     * @return array<int, string>
     */
    protected function timesOn(Notification $notification, Carbon $date): array
    {
        return $this->effectiveTimes($notification);
    }

    public function occurrencesAfter(Notification $notification, Carbon $from, string $timezone): iterable
    {
        $start = $this->startDay($notification, $timezone);
        $day = $from->gt($start) ? $from->copy() : $start;

        if ($this->isScheduleDay($notification, $day, $timezone)) {
            foreach ($this->timesOn($notification, $day) as $time) {
                $candidate = $this->applyTime($day->copy(), $time);

                if ($candidate->gt($from)) {
                    yield $candidate;
                }
            }
        }

        while (($day = $this->nextScheduleDay($notification, $day, $timezone)) !== null) {
            $times = $this->timesOn($notification, $day);

            if ($times === []) {
                return;
            }

            foreach ($times as $time) {
                yield $this->applyTime($day->copy(), $time);
            }
        }
    }

    public function lastOccurrence(Notification $notification, string $timezone): ?Carbon
    {
        return $this->endOfEndDate($notification, $timezone);
    }

    public function frequencyLabel(Notification $notification): string
    {
        $label = $this->ruleLabel($notification);

        if (! empty($notification->times)) {
            $label .= ' '.__('at :times', ['times' => implode(', ', $notification->times)]);
        }

        return $label;
    }

    public function endedLabel(Notification $notification, string $timezone): string
    {
        return __('Ended :date', ['date' => $notification->ends_at?->translatedFormat('j M') ?? '']);
    }

    public function detailPanel(): string
    {
        return RuleSchedulePanel::class;
    }
}
