<?php

namespace App\Schedules\Concerns;

use App\Models\Notification;
use Illuminate\Support\Carbon;

trait EndsOnEndDate
{
    /**
     * The end of the reminder's end date in the given timezone, or null when it has none.
     */
    protected function endOfEndDate(Notification $notification, string $timezone): ?Carbon
    {
        if ($notification->ends_at === null) {
            return null;
        }

        return Carbon::parse($notification->ends_at->format('Y-m-d'), $timezone)->endOfDay();
    }
}
