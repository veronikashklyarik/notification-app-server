<?php

namespace App\Livewire\SchedulePanels;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Attributes\Computed;

/**
 * An Exact dates reminder on its detail page: the upcoming dates, the
 * "Add a date" sheet, swipe to remove, and the "All dates have passed" card,
 * all of which change the schedule without going through the Edit form.
 */
class ExactDatesPanel extends SchedulePanel
{
    /** @var array<string, string> */
    public const array DATE_STEPS = [
        '1w' => '+1 week',
        '2w' => '+2 weeks',
        '1m' => '+1 month',
        '3m' => '+3 months',
    ];

    /** @var array<string, string> */
    public const array NEXT_DATE_STEPS = [
        '1m' => '+1 month',
        '3m' => '+3 months',
        '6m' => '+6 months',
    ];

    /**
     * What the undo bar takes back: a date added from the sheet or the
     * "All dates have passed" card ({addedDate, addedTimes, label}), or one
     * swiped off the list ({removedEntry: {date, times}, label}). It comes
     * back from the browser, so undo checks its shape before using it.
     *
     * @var array<string, mixed>|null
     */
    public ?array $undoState = null;

    public bool $addingDate = false;

    /** The step picked on the "All dates have passed" card; null means the default. */
    public ?string $nextDateStep = null;

    public string $newDate = '';

    /** @var array<int, string> */
    public array $newDateTimes = [];

    public ?string $newDateStep = null;

    /** The date the sheet last added to, highlighted in the list for a moment. */
    public ?string $justAddedDate = null;

    /** Bumped on every add so the highlighted row is re-created and highlights again. */
    public int $justAddedSerial = 0;

    public function openAddDate(): void
    {
        $this->authorize('update', $this->notification);

        $this->newDateTimes = $this->lastDateTimes();
        $this->applyDateStep('1m');
        $this->resetErrorBag();
        $this->addingDate = true;
    }

    /**
     * "Other date" on the "All dates have passed" card: the sheet opens on the
     * date the card was offering, ready to be changed.
     */
    public function openAddDateFromNextDate(): void
    {
        $this->openAddDate();

        $step = $this->selectedNextDateStep();

        if ($step !== null) {
            $this->newDate = $this->nextDateOptions()[$step]->format('Y-m-d');
            $this->updatedNewDate();
        }
    }

    public function closeAddDate(): void
    {
        $this->addingDate = false;
        $this->resetErrorBag();
    }

    public function applyDateStep(string $step): void
    {
        if (! isset(self::DATE_STEPS[$step])) {
            return;
        }

        $this->newDate = $this->dateForStep($step);
        $this->newDateStep = $step;
        $this->resetErrorBag('newDate');
    }

    public function updatedNewDate(): void
    {
        $this->newDateStep = collect(array_keys(self::DATE_STEPS))
            ->first(fn (string $step) => $this->dateForStep($step) === $this->newDate);
        $this->resetErrorBag('newDate');
    }

    public function addNewDateTime(): void
    {
        foreach ([...range(9, 23), ...range(0, 8)] as $hour) {
            $time = sprintf('%02d:00', $hour);

            if (! in_array($time, $this->newDateTimes, true)) {
                $this->newDateTimes[] = $time;

                return;
            }
        }
    }

    public function removeNewDateTime(int $index): void
    {
        if (count($this->newDateTimes) > 1) {
            array_splice($this->newDateTimes, $index, 1);
        }

        $this->resetErrorBag('newDateTimes*');
    }

    /**
     * Adds the picked date to the schedule; a date that is already listed
     * gets the new times merged into its own row.
     */
    public function saveNewDate(): void
    {
        $this->authorize('update', $this->notification);

        $this->validate([
            'newDate' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$this->todayInUserTimezone()->format('Y-m-d')],
            'newDateTimes' => ['required', 'array', 'min:1'],
            'newDateTimes.*' => ['required', 'date_format:H:i'],
        ], [
            'newDate.*' => __('Pick today or a later date.'),
        ]);

        $repeated = collect($this->newDateTimes)->duplicates();
        if ($repeated->isNotEmpty()) {
            throw ValidationException::withMessages([
                'newDateTimes.'.$repeated->keys()->first() => __(':time is already in the list — pick another time.', ['time' => $repeated->first()]),
            ]);
        }

        $listedTimes = $this->listedNewDateTimes();
        if ($listedTimes !== []) {
            throw ValidationException::withMessages(array_map(
                fn (string $time) => $this->listedTimeMessage($time),
                $listedTimes,
            ));
        }

        $dates = $this->notification->specific_dates ?? [];
        $existingIndex = array_search($this->newDate, array_column($dates, 'date'), true);

        if ($existingIndex === false) {
            $dates[] = ['date' => $this->newDate, 'times' => $this->sortedTimes($this->newDateTimes)];
        } else {
            $dates[$existingIndex]['times'] = $this->sortedTimes([...($dates[$existingIndex]['times'] ?? []), ...$this->newDateTimes]);
        }

        usort($dates, fn (array $a, array $b) => strcmp($a['date'], $b['date']));

        $this->notification->update(['specific_dates' => $dates]);

        $reminderCount = $this->upcomingTimeCount($this->newDate, $this->newDateTimes);
        $dateLabel = Carbon::createFromFormat('!Y-m-d', $this->newDate)->translatedFormat('j M');
        $this->undoState = [
            'addedDate' => $this->newDate,
            'addedTimes' => array_values($this->newDateTimes),
            'label' => $reminderCount > 0
                ? trans_choice(':date added · :count reminder|:date added · :count reminders', $reminderCount, ['date' => $dateLabel, 'count' => $reminderCount])
                : __(':date added', ['date' => $dateLabel]),
        ];
        $this->justAddedDate = $this->newDate;
        $this->justAddedSerial++;

        $this->addingDate = false;
        $this->scheduleChanged();
    }

    /**
     * Takes back what saveNewDate() added: its times come off the date, and
     * the date goes when no times are left on it.
     */
    public function undoAddedDate(): void
    {
        $this->authorize('update', $this->notification);

        $addedDate = $this->undoState['addedDate'] ?? null;
        $addedTimes = $this->undoState['addedTimes'] ?? null;

        if (! is_string($addedDate) || ! is_array($addedTimes)) {
            return;
        }

        $dates = collect($this->notification->specific_dates ?? [])
            ->map(function (array $entry) use ($addedDate, $addedTimes) {
                if ($entry['date'] === $addedDate) {
                    $entry['times'] = array_values(array_diff($entry['times'], $addedTimes));
                }

                return $entry;
            })
            ->filter(fn (array $entry) => ! empty($entry['times']))
            ->values()
            ->all();

        $this->notification->update(['specific_dates' => $dates]);

        $this->undoState = null;
        $this->justAddedDate = null;
        $this->scheduleChanged();
    }

    /**
     * Dates the "All dates have passed" card offers, counted from the last
     * date; a step that would still land in the past is left out.
     *
     * @return array<string, Carbon>
     */
    public function nextDateOptions(): array
    {
        $lastDate = $this->lastSpecificDateEntry()['date'] ?? null;

        if ($lastDate === null) {
            return [];
        }

        $today = $this->todayInUserTimezone();
        $last = Carbon::createFromFormat('!Y-m-d', $lastDate, $today->timezone);

        $options = [];
        foreach (array_keys(self::NEXT_DATE_STEPS) as $step) {
            $date = match ($step) {
                '1m' => $last->copy()->addMonthNoOverflow(),
                '3m' => $last->copy()->addMonthsNoOverflow(3),
                '6m' => $last->copy()->addMonthsNoOverflow(6),
            };

            if ($date->greaterThanOrEqualTo($today)) {
                $options[$step] = $date;
            }
        }

        return $options;
    }

    public function selectedNextDateStep(): ?string
    {
        $options = $this->nextDateOptions();

        return match (true) {
            $this->nextDateStep !== null && isset($options[$this->nextDateStep]) => $this->nextDateStep,
            isset($options['3m']) => '3m',
            default => array_key_first($options),
        };
    }

    public function selectNextDateStep(string $step): void
    {
        if (isset(self::NEXT_DATE_STEPS[$step])) {
            $this->nextDateStep = $step;
        }
    }

    /**
     * The card's main button: adds the picked next date with the last
     * date's times, which puts the reminder back to work.
     */
    public function addNextDate(): void
    {
        $this->authorize('update', $this->notification);

        $step = $this->selectedNextDateStep();

        if ($step === null) {
            return;
        }

        $this->newDate = $this->nextDateOptions()[$step]->format('Y-m-d');
        $this->newDateTimes = $this->lastDateTimes();
        $this->nextDateStep = null;
        $this->saveNewDate();
    }

    /**
     * The last listed date's times, which new dates start from.
     *
     * @return array<int, string>
     */
    public function lastDateTimes(): array
    {
        $times = $this->lastSpecificDateEntry()['times'] ?? [];
        sort($times);

        return $times ?: ['09:00'];
    }

    /**
     * Takes an upcoming date off the schedule straight away; the undo bar
     * can put it back. Marks already made on it stay in the history.
     */
    public function removeUpcomingDate(string $date): void
    {
        $this->authorize('update', $this->notification);

        $dates = $this->notification->specific_dates ?? [];
        $index = array_search($date, array_column($dates, 'date'), true);

        if ($index === false || $date < $this->todayInUserTimezone()->format('Y-m-d')) {
            return;
        }

        $removedEntry = $dates[$index];
        array_splice($dates, $index, 1);
        $this->notification->update(['specific_dates' => $dates]);

        $this->undoState = [
            'removedEntry' => $removedEntry,
            'label' => __(':date removed', ['date' => Carbon::createFromFormat('!Y-m-d', $date)->translatedFormat('j M')]),
        ];
        $this->justAddedDate = null;
        $this->scheduleChanged();
    }

    /**
     * Puts back the date removeUpcomingDate() took off, merging with the
     * same date if it was added again in the meantime.
     */
    public function undoRemovedDate(): void
    {
        $this->authorize('update', $this->notification);

        $entry = $this->undoState['removedEntry'] ?? null;
        $isValidEntry = is_array($entry)
            && is_string($entry['date'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $entry['date'])
            && is_array($entry['times'] ?? null)
            && collect($entry['times'])->every(fn ($time) => is_string($time) && preg_match('/^\d{2}:\d{2}$/', $time));

        if (! $isValidEntry) {
            return;
        }

        $dates = $this->notification->specific_dates ?? [];
        $index = array_search($entry['date'], array_column($dates, 'date'), true);

        if ($index === false) {
            $dates[] = ['date' => $entry['date'], 'times' => $this->sortedTimes($entry['times'])];
        } else {
            $dates[$index]['times'] = $this->sortedTimes([...($dates[$index]['times'] ?? []), ...$entry['times']]);
        }

        usort($dates, fn (array $a, array $b) => strcmp($a['date'], $b['date']));
        $this->notification->update(['specific_dates' => $dates]);

        $this->undoState = null;
        $this->scheduleChanged();
    }

    /**
     * Picked times the schedule already has on the picked date, keyed by
     * their position in the sheet. Other times on that date are fine: they
     * are merged into its row.
     *
     * @return array<string, string>
     */
    public function listedNewDateTimes(): array
    {
        $entry = collect($this->notification->specific_dates ?? [])->firstWhere('date', $this->newDate);
        $listed = $entry['times'] ?? [];

        $result = [];
        foreach ($this->newDateTimes as $index => $time) {
            if (in_array($time, $listed, true)) {
                $result["newDateTimes.$index"] = $time;
            }
        }

        return $result;
    }

    public function listedTimeMessage(string $time): string
    {
        return __(':date at :time is already on the list.', [
            'date' => Carbon::createFromFormat('!Y-m-d', $this->newDate)->translatedFormat('j M'),
            'time' => $time,
        ]);
    }

    /**
     * The date the quick steps count from: the last listed date, or today
     * when every date is already behind.
     */
    public function dateStepBase(): Carbon
    {
        $today = $this->todayInUserTimezone();
        $lastDate = $this->lastSpecificDateEntry()['date'] ?? null;

        if ($lastDate === null) {
            return $today;
        }

        $last = Carbon::createFromFormat('!Y-m-d', $lastDate, $today->timezone);

        return $last->greaterThan($today) ? $last : $today;
    }

    public function dateStepBaseIsLastDate(): bool
    {
        return $this->dateStepBase()->greaterThan($this->todayInUserTimezone());
    }

    public function todayInUserTimezone(): Carbon
    {
        return now(Auth::user()->timezone ?? 'UTC')->startOfDay();
    }

    private function dateForStep(string $step): string
    {
        $base = $this->dateStepBase();

        $date = match ($step) {
            '1w' => $base->addWeek(),
            '2w' => $base->addWeeks(2),
            '1m' => $base->addMonthNoOverflow(),
            '3m' => $base->addMonthsNoOverflow(3),
            default => throw new InvalidArgumentException("Unknown date step [{$step}]."),
        };

        return $date->format('Y-m-d');
    }

    /**
     * @return array{date: string, times?: array<int, string>}|null
     */
    private function lastSpecificDateEntry(): ?array
    {
        return collect($this->notification->specific_dates ?? [])
            ->filter(fn (array $entry) => ! empty($entry['date']))
            ->sortBy('date')
            ->last();
    }

    /**
     * How many of these times on this date are still ahead, i.e. will notify.
     *
     * @param  array<int, string>  $times
     */
    private function upcomingTimeCount(string $date, array $times): int
    {
        $timezone = Auth::user()->timezone ?? 'UTC';

        return collect($times)
            ->filter(fn (string $time) => Carbon::createFromFormat('Y-m-d H:i', "$date $time", $timezone)->isFuture())
            ->count();
    }

    /**
     * @param  array<int, string>  $times
     * @return array<int, string>
     */
    private function sortedTimes(array $times): array
    {
        $times = array_values(array_unique($times));
        sort($times);

        return $times;
    }

    /**
     * Today's and later entries, read from the schedule itself so the list
     * stays visible while notifications are off.
     *
     * @return array<int, array{date: Carbon, times: array<int, string>}>
     */
    #[Computed]
    public function upcomingDates(): array
    {
        $today = $this->todayInUserTimezone()->format('Y-m-d');

        return collect($this->notification->specific_dates ?? [])
            ->filter(fn (array $entry) => $entry['date'] >= $today)
            ->sortBy('date')
            ->map(fn (array $entry) => [
                'date' => Carbon::createFromFormat('!Y-m-d', $entry['date']),
                'times' => $this->sortedTimes($entry['times']),
            ])
            ->values()
            ->all();
    }

    /**
     * The undo bar's one action: takes back whichever change it is showing.
     */
    public function undo(): void
    {
        match (true) {
            isset($this->undoState['removedEntry']) => $this->undoRemovedDate(),
            isset($this->undoState['addedDate']) => $this->undoAddedDate(),
            default => null,
        };
    }

    public function render(): View
    {
        return view('livewire.schedule-panels.exact-dates-panel', [
            'ended' => $this->notification->isEnded(),
        ]);
    }

    /**
     * Drops the cached dates as well as refreshing the page.
     */
    protected function scheduleChanged(): void
    {
        unset($this->upcomingDates);

        parent::scheduleChanged();
    }
}
