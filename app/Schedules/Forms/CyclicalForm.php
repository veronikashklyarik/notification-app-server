<?php

namespace App\Schedules\Forms;

use App\Models\Notification;
use Illuminate\Validation\Rule;

class CyclicalForm extends ScheduleForm
{
    private const array POSITIONS = ['first', 'second', 'third', 'fourth', 'fifth', 'last'];

    public function label(): ?string
    {
        return __('Custom cycle');
    }

    public function hint(): string
    {
        return __('Every N days, weeks, months or years — plus on/off cycles');
    }

    public function title(): ?string
    {
        return __('How the cycle works');
    }

    public function partial(): ?string
    {
        return 'livewire.partials.schedule-type-cyclical';
    }

    /**
     * What is required depends on the unit and, within it, on the mode picked.
     */
    public function rules(array $input): array
    {
        $unit = $input['cyclical_unit'] ?? null;
        $rules = [
            'cyclical_value' => ['required', 'integer', 'min:1'],
            'cyclical_unit' => ['required', 'string', Rule::in(['days', 'weeks', 'months', 'years'])],
        ];

        if ($unit === 'weeks') {
            $rules['cyclical_week_days'] = ['nullable', 'array'];
        }

        if ($unit === 'months') {
            $rules['cyclical_month_type'] = ['required', 'string', Rule::in(['each', 'on_the'])];
            if (($input['cyclical_month_type'] ?? null) === 'each') {
                $rules['cyclical_month_days'] = ['required', 'array', 'min:1'];
            } elseif (($input['cyclical_month_type'] ?? null) === 'on_the') {
                $rules['cyclical_month_position'] = ['required', 'string', Rule::in(self::POSITIONS)];
                $rules['cyclical_month_weekday'] = ['required', 'integer', 'between:1,7'];
            }
        }

        if ($unit === 'years') {
            $rules['cyclical_year_months'] = ['required', 'array', 'min:1'];
            $rules['cyclical_year_day'] = ['nullable', 'integer', 'between:1,31'];
            if (! empty($input['cyclical_year_use_weekday'])) {
                $rules['cyclical_month_position'] = ['required', 'string', Rule::in(self::POSITIONS)];
                $rules['cyclical_month_weekday'] = ['required', 'integer', 'between:1,7'];
            }
        }

        if ($unit === 'days' && ! empty($input['cyclical_on_off'])) {
            $rules['cyclical_use_for'] = ['required', 'integer', 'min:1'];
            $rules['cyclical_pause_for'] = ['required', 'integer', 'min:0'];
        }

        return $rules;
    }

    public function preview(Notification $draft): string
    {
        $n = $draft->cyclical_value ?? 1;
        $unit = $draft->cyclical_unit;
        $dayNames = $this->dayNameMap();
        $allTimes = $this->atTimes($draft->times);

        if ($unit === 'days' && $draft->cyclical_use_for) {
            $useFor = trans_choice(':count day|:count days', (int) $draft->cyclical_use_for, ['count' => $draft->cyclical_use_for]);
            $pauseFor = trans_choice(':count day|:count days', (int) ($draft->cyclical_pause_for ?? 0), ['count' => $draft->cyclical_pause_for ?? 0]);
            $sentence = __('Every day at :times for :use, then :pause off, and again — starting :start', [
                'times' => $this->andJoin($draft->times ?? []),
                'use' => $useFor,
                'pause' => $pauseFor,
                'start' => $this->startsTodayOrOn($draft),
            ]);

            return $sentence.'.'.$this->trailingClause($draft);
        }

        if ($unit === 'weeks') {
            $base = trans_choice('Every :count week|Every :count weeks', $n, ['count' => $n]);
            // With no day picked it repeats on the start's week day.
            $sorted = ! empty($draft->cyclical_week_days)
                ? $draft->cyclical_week_days
                : [($draft->starts_at ?? now())->isoWeekday()];
            sort($sorted);
            $base .= ' '.__('on').' '.implode(', ', array_map(fn ($d) => $dayNames[(int) $d] ?? $d, $sorted));

            return $base.$allTimes.'.'.$this->trailingClause($draft);
        }

        if ($unit === 'months') {
            if ($draft->cyclical_month_type === 'each' && ! empty($draft->cyclical_month_days)) {
                $sorted = $draft->cyclical_month_days;
                sort($sorted);
                $dayStr = $this->andJoin(array_map(fn ($d) => $this->ordinal((int) $d), $sorted));
                $period = $n > 1
                    ? trans_choice('of every :count month|of every :count months', $n, ['count' => $n])
                    : __('of every month');
                $sentence = __('On the :days :period at :times', ['days' => $dayStr, 'period' => $period, 'times' => $this->andJoin($draft->times ?? [])]);

                return $sentence.'.'.$this->trailingClause($draft);
            }

            $base = trans_choice('Every :count month|Every :count months', $n, ['count' => $n]);
            if ($draft->cyclical_month_type === 'on_the' && $draft->cyclical_month_position && $draft->cyclical_month_weekday) {
                return $base.' '.$this->onThe($draft).$allTimes.'.'.$this->trailingClause($draft);
            }

            return $base.$allTimes.'.'.$this->trailingClause($draft);
        }

        if ($unit === 'years') {
            $monthAbbr = [1 => __('Jan'), 2 => __('Feb'), 3 => __('Mar'), 4 => __('Apr'), 5 => __('May'), 6 => __('Jun'), 7 => __('Jul'), 8 => __('Aug'), 9 => __('Sep'), 10 => __('Oct'), 11 => __('Nov'), 12 => __('Dec')];
            $base = trans_choice('Every :count year|Every :count years', $n, ['count' => $n]);
            if (! empty($draft->cyclical_year_months)) {
                $sorted = $draft->cyclical_year_months;
                sort($sorted);
                $base .= ' '.__('in').' '.implode(', ', array_map(fn ($m) => $monthAbbr[(int) $m] ?? $m, $sorted));
            }
            if ($draft->cyclical_year_use_weekday && $draft->cyclical_month_position && $draft->cyclical_month_weekday) {
                $base .= ' '.$this->onThe($draft);
            } elseif (! $draft->cyclical_year_use_weekday && $draft->cyclical_year_day) {
                $base .= ' '.__('on the :day', ['day' => $this->ordinal((int) $draft->cyclical_year_day)]);
            }

            return $base.$allTimes.'.'.$this->trailingClause($draft);
        }

        return trans_choice('Every :count day|Every :count days', $n, ['count' => $n]).$allTimes.'.'.$this->trailingClause($draft);
    }

    /**
     * "on the 2nd Tue", for month and year cycles set by weekday.
     */
    private function onThe(Notification $draft): string
    {
        $positions = ['first' => __('1st'), 'second' => __('2nd'), 'third' => __('3rd'), 'fourth' => __('4th'), 'fifth' => __('5th'), 'last' => __('last')];

        return __('on the :pos :day', [
            'pos' => $positions[$draft->cyclical_month_position] ?? $draft->cyclical_month_position,
            'day' => $this->dayNameMap()[(int) $draft->cyclical_month_weekday] ?? $draft->cyclical_month_weekday,
        ]);
    }
}
