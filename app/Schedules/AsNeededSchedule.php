<?php

namespace App\Schedules;

use App\Livewire\SchedulePanels\AsNeededPanel;
use App\Models\Notification;
use App\Schedules\Concerns\EndsOnEndDate;
use App\Schedules\Forms\AsNeededForm;
use App\Schedules\Forms\ScheduleForm;
use Illuminate\Support\Carbon;

/**
 * Nothing is sent on its own: each time is marked by hand.
 */
class AsNeededSchedule implements Schedule
{
    use EndsOnEndDate;

    /**
     * Nothing is ever sent on its own.
     */
    public function occurrencesAfter(Notification $notification, Carbon $from, string $timezone): iterable
    {
        return [];
    }

    public function lastOccurrence(Notification $notification, string $timezone): ?Carbon
    {
        return $this->endOfEndDate($notification, $timezone);
    }

    public function frequencyLabel(Notification $notification): string
    {
        return __('As needed');
    }

    public function endedLabel(Notification $notification, string $timezone): string
    {
        return __('Ended :date', ['date' => $notification->ends_at?->translatedFormat('j M') ?? '']);
    }

    public function detailPanel(): string
    {
        return AsNeededPanel::class;
    }

    public function form(): ScheduleForm
    {
        return new AsNeededForm;
    }
}
