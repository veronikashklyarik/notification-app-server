<?php

namespace App\Schedules\Forms;

use App\Models\Notification;

/**
 * Not offered in the sheet any more (Custom cycle covers it), but reminders
 * made with it can still be opened and saved there.
 */
class EveryNDaysForm extends ScheduleForm
{
    public function label(): ?string
    {
        return null;
    }

    public function title(): ?string
    {
        return __('At what times');
    }

    public function rules(array $input): array
    {
        return [
            'every_n_days' => ['required', 'integer', 'min:1', 'max:365'],
        ];
    }

    public function preview(Notification $draft): string
    {
        $n = $draft->every_n_days ?? 1;

        return trans_choice('Every :count day|Every :count days', $n, ['count' => $n]).$this->atTimes($draft->times).'.'.$this->trailingClause($draft);
    }
}
