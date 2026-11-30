<?php

namespace App\Schedules;

use App\Livewire\SchedulePanels\ExactDatesPanel;
use App\Models\Notification;
use App\Schedules\Concerns\EndsOnEndDate;
use App\Schedules\Concerns\ResolvesTimes;
use App\Schedules\Forms\ScheduleForm;
use App\Schedules\Forms\SpecificDatesForm;
use Illuminate\Support\Carbon;

/**
 * Exact dates, each with its own times: it runs out after the last one.
 */
class SpecificDatesSchedule implements Schedule
{
    use EndsOnEndDate, ResolvesTimes;

    public function occurrencesAfter(Notification $notification, Carbon $from, string $timezone): iterable
    {
        $specificDates = $notification->specific_dates ?? [];
        usort($specificDates, fn ($a, $b) => strcmp($a['date'], $b['date']));

        foreach ($specificDates as $entry) {
            if (! $entry['date']) {
                continue;
            }

            $times = ! empty($entry['times']) ? $entry['times'] : $this->effectiveTimes($notification);
            sort($times);
            $date = Carbon::createFromFormat('Y-m-d', $entry['date'], $timezone)->startOfDay();

            foreach ($times as $time) {
                $candidate = $this->applyTime($date->copy(), $time);

                if ($candidate->gt($from)) {
                    yield $candidate;
                }
            }
        }
    }

    /**
     * The latest listed date and time; an end date set before it cuts the schedule short.
     */
    public function lastOccurrence(Notification $notification, string $timezone): ?Carbon
    {
        $lastDateTime = collect($notification->specific_dates ?? [])
            ->filter(fn (array $entry) => ! empty($entry['date']))
            ->map(function (array $entry) use ($timezone) {
                $times = $entry['times'];

                return Carbon::createFromFormat('Y-m-d H:i', $entry['date'].' '.($times ? max($times) : '00:00'), $timezone);
            })
            ->sort()
            ->last();

        $endOfEndDate = $this->endOfEndDate($notification, $timezone);

        if ($lastDateTime === null || $endOfEndDate === null) {
            return $lastDateTime ?? $endOfEndDate;
        }

        return $lastDateTime->min($endOfEndDate);
    }

    public function frequencyLabel(Notification $notification): string
    {
        $dates = $notification->specific_dates ?? [];

        if (empty($dates)) {
            return __('On specific dates');
        }

        $dateParts = array_map(fn ($e) => $e['date'], $dates);
        $dateParts = array_filter($dateParts);
        sort($dateParts);

        $count = count($dateParts);
        $preview = array_slice($dateParts, 0, 3);
        $previewLabels = array_map(fn ($d) => Carbon::parse($d)->translatedFormat('M j'), $preview);
        $label = implode(', ', $previewLabels);

        if ($count > 3) {
            $label .= '…';
        }

        return $label;
    }

    public function endedLabel(Notification $notification, string $timezone): string
    {
        return __('Ended · last date :date', ['date' => $this->lastOccurrence($notification, $timezone)?->translatedFormat('j M') ?? '']);
    }

    public function detailPanel(): string
    {
        return ExactDatesPanel::class;
    }

    public function form(): ScheduleForm
    {
        return new SpecificDatesForm;
    }
}
