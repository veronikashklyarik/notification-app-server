<?php

namespace App\Schedules\Forms;

use App\Models\Notification;

class SpecificDatesForm extends ScheduleForm
{
    public function label(): ?string
    {
        return __('Exact dates');
    }

    public function hint(): string
    {
        return __('A fixed list of dates, each with its own times');
    }

    public function title(): ?string
    {
        return __('Which dates');
    }

    public function partial(): ?string
    {
        return 'livewire.partials.schedule-type-dates';
    }

    public function usesSharedTimes(): bool
    {
        return false;
    }

    /**
     * The dates themselves say when it starts and ends.
     */
    public function hasDateRange(): bool
    {
        return false;
    }

    public function rules(array $input): array
    {
        return [
            'specific_dates' => ['required', 'array', 'min:1'],
            'specific_dates.*.date' => ['required', 'date_format:Y-m-d'],
            'specific_dates.*.times' => ['required', 'array', 'min:1'],
        ];
    }

    public function repeatedTimes(array $input): array
    {
        $repeats = [];
        foreach ($input['specific_dates'] ?? [] as $index => $entry) {
            $repeats += $this->repeatsIn($entry['times'] ?? [], "specific_dates.$index.times");
        }

        return $repeats;
    }

    /**
     * Lists the dates, and says it ends after them unless it is off anyway.
     */
    public function preview(Notification $draft): string
    {
        $sorted = $draft->specific_dates ?? [];
        usort($sorted, fn ($a, $b) => strcmp($a['date'], $b['date']));

        $parts = array_filter(array_map(function ($entry) {
            if (! $entry['date']) {
                return null;
            }

            return $this->parseDate($entry['date'])->translatedFormat('D j M').$this->atTimes($entry['times']);
        }, $sorted));

        if (empty($parts)) {
            return __('No dates added yet');
        }

        $list = __('On :list', ['list' => $this->andJoin($parts)]);

        if (! $draft->is_active) {
            return $list.'.'.$this->trailingClause($draft);
        }

        return $list.'. '.__('After that it ends.');
    }
}
