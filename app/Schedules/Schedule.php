<?php

namespace App\Schedules;

use App\Livewire\SchedulePanels\SchedulePanel;
use App\Models\Notification;
use App\Schedules\Forms\ScheduleForm;
use Illuminate\Support\Carbon;

/**
 * How one kind of schedule behaves. Each ScheduleType maps to one
 * implementation (see ScheduleType::schedule()), so code that works with
 * reminders asks the schedule instead of checking the type.
 */
interface Schedule
{
    /**
     * The last moment the schedule notifies, in the given timezone, or null
     * when it runs on with no end.
     */
    public function lastOccurrence(Notification $notification, string $timezone): ?Carbon;

    /**
     * The moments the schedule notifies after $from, earliest first, in the
     * given timezone. Open-ended schedules go on for as long as they are read;
     * the end date and the number wanted are the caller's to apply.
     *
     * @return iterable<int, Carbon>
     */
    public function occurrencesAfter(Notification $notification, Carbon $from, string $timezone): iterable;

    /**
     * A short description of the schedule, as shown on cards and the detail page.
     */
    public function frequencyLabel(Notification $notification): string;

    /**
     * The tag shown on the reminder's page once the schedule has run out.
     */
    public function endedLabel(Notification $notification, string $timezone): string;

    /**
     * How it is set up in the create and edit sheet.
     */
    public function form(): ScheduleForm;

    /**
     * The Livewire component that shows the schedule on the reminder's page
     * and runs its quick actions.
     *
     * @return class-string<SchedulePanel>
     */
    public function detailPanel(): string;
}
