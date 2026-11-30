<?php

namespace App\Schedules\Forms;

use App\Models\Notification;
use App\Schedules\Concerns\FormatsOrdinals;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * How one kind of schedule is set up in the create and edit sheet: what it
 * is called there, which fields it shows, how they are validated, and the
 * sentence that sums it up. Each Schedule names its form (Schedule::form()).
 */
abstract class ScheduleForm
{
    use FormatsOrdinals;

    /**
     * The name in the "How often" list, or null when it is not offered there.
     */
    abstract public function label(): ?string;

    public function hint(): string
    {
        return '';
    }

    /**
     * The title of the card with the type's own fields, or null when there is
     * nothing to set up (no card and no "More options").
     */
    abstract public function title(): ?string;

    /**
     * The partial with the type's own fields, if it has any beyond times.
     */
    public function partial(): ?string
    {
        return null;
    }

    /**
     * Whether it goes off at the reminder's own list of times; types that
     * keep times per day or per date say no, and the list is not saved.
     */
    public function usesSharedTimes(): bool
    {
        return true;
    }

    /**
     * Whether "Starts" and "Ends" apply to it.
     */
    public function hasDateRange(): bool
    {
        return true;
    }

    /**
     * Validation for the type's own fields, on top of the sheet's shared rules.
     *
     * @param  array<string, mixed>  $input  the sheet's current values
     * @return array<string, array<int, mixed>>
     */
    public function rules(array $input): array
    {
        return [];
    }

    /**
     * Times that repeat an earlier time in the same list, keyed by the field
     * that shows the repeat ("times.1" => "08:00").
     *
     * @param  array<string, mixed>  $input  the sheet's current values
     * @return array<string, string>
     */
    public function repeatedTimes(array $input): array
    {
        return $this->usesSharedTimes() ? $this->repeatsIn($input['times'] ?? [], 'times') : [];
    }

    /**
     * @param  array<int, mixed>  $times
     * @return array<string, string>
     */
    protected function repeatsIn(array $times, string $field): array
    {
        $seen = [];
        $repeats = [];

        foreach ($times as $index => $time) {
            if (in_array($time, $seen, true)) {
                $repeats["$field.$index"] = (string) $time;
            } else {
                $seen[] = $time;
            }
        }

        return $repeats;
    }

    /**
     * The sentence under the sheet that sums up the reminder as set up so far.
     */
    abstract public function preview(Notification $draft): string;

    /**
     * The shared ending for the preview: off beats the repeat interval.
     */
    protected function trailingClause(Notification $draft): string
    {
        if (! $draft->is_active) {
            return ' '.__('Notifications are off — it stays in the list, silent.');
        }

        if ($draft->reminder_interval) {
            $interval = Str::lower(__(Notification::REMINDER_INTERVALS[$draft->reminder_interval] ?? ''));

            return ' '.__('If you don’t mark it, it repeats :interval.', ['interval' => $interval]);
        }

        return '';
    }

    /**
     * "today" when it starts today (or has no start), otherwise the date.
     */
    protected function startsTodayOrOn(Notification $draft): string
    {
        $start = $draft->starts_at ?? now();

        return $start->isToday() ? __('today') : $start->translatedFormat('j M');
    }

    /**
     * @param  array<int, string>  $items
     */
    protected function andJoin(array $items): string
    {
        if (count($items) <= 1) {
            return implode('', $items);
        }
        $last = array_pop($items);

        return implode(', ', $items).' '.__('and').' '.$last;
    }

    /**
     * @param  array<int, string>|null  $times
     */
    protected function atTimes(?array $times): string
    {
        return ! empty($times) ? ' '.__('at :times', ['times' => $this->andJoin($times)]) : '';
    }

    /** @return array<int, string> */
    protected function dayNameMap(): array
    {
        return [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
    }

    protected function parseDate(string $date): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $date);
    }
}
