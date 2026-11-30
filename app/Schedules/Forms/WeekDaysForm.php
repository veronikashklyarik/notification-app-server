<?php

namespace App\Schedules\Forms;

use App\Models\Notification;

class WeekDaysForm extends ScheduleForm
{
    public function label(): ?string
    {
        return __('On certain weekdays');
    }

    public function hint(): string
    {
        return __('Each day can carry its own times');
    }

    public function title(): ?string
    {
        return __('Which days, and when');
    }

    public function partial(): ?string
    {
        return 'livewire.partials.schedule-type-weekdays';
    }

    public function usesSharedTimes(): bool
    {
        return false;
    }

    public function rules(array $input): array
    {
        return [
            'week_days' => ['required', 'array', 'min:1'],
            'week_days.*.day' => ['required', 'integer', 'between:1,7'],
            'week_days.*.times' => ['required', 'array', 'min:1'],
            'week_days.*.times.*' => ['required', 'date_format:H:i'],
        ];
    }

    /**
     * The shared list when every day has the same times (the days copy it),
     * otherwise each day's own list.
     */
    public function repeatedTimes(array $input): array
    {
        if (empty($input['week_days_per_day'])) {
            $repeats = $this->repeatsIn($input['week_days_shared_times'] ?? [], 'week_days_shared_times');

            if ($repeats !== []) {
                return $repeats;
            }
        }

        $repeats = [];
        foreach ($input['week_days'] ?? [] as $dayIndex => $entry) {
            $repeats += $this->repeatsIn($entry['times'] ?? [], "week_days.$dayIndex.times");
        }

        return $repeats;
    }

    public function preview(Notification $draft): string
    {
        if (empty($draft->week_days)) {
            return __('Choose days of the week below');
        }

        $dayNames = [1 => __('Mondays'), 2 => __('Tuesdays'), 3 => __('Wednesdays'), 4 => __('Thursdays'), 5 => __('Fridays'), 6 => __('Saturdays'), 7 => __('Sundays')];
        $sorted = $draft->week_days;
        usort($sorted, fn ($a, $b) => (int) $a['day'] <=> (int) $b['day']);

        /** @var array<string, array{days: array<int, int>, times: array<int, string>}> $groups */
        $groups = [];
        foreach ($sorted as $entry) {
            $times = $entry['times'];
            sort($times);
            $key = implode(',', $times);
            $groups[$key]['times'] = $times;
            $groups[$key]['days'][] = (int) $entry['day'];
        }

        $parts = array_map(function ($group) use ($dayNames) {
            $dayLabel = $this->andJoin(array_map(fn ($d) => $dayNames[$d] ?? '', $group['days']));

            return $dayLabel.$this->atTimes($group['times']);
        }, $groups);

        return implode(', ', $parts).'.'.$this->trailingClause($draft);
    }
}
