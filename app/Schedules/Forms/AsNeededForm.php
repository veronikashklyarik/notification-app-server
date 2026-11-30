<?php

namespace App\Schedules\Forms;

use App\Models\Notification;

class AsNeededForm extends ScheduleForm
{
    public function label(): ?string
    {
        return __('No schedule');
    }

    public function hint(): string
    {
        return __('Kept in the list, never notifies');
    }

    /**
     * Nothing to set up: no card and no "More options".
     */
    public function title(): ?string
    {
        return null;
    }

    public function preview(Notification $draft): string
    {
        return __('No schedule — it never notifies. Mark it from its page whenever you take one, and History keeps count.');
    }
}
