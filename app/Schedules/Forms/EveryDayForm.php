<?php

namespace App\Schedules\Forms;

use App\Models\Notification;

class EveryDayForm extends ScheduleForm
{
    public function label(): ?string
    {
        return __('Every day');
    }

    public function hint(): string
    {
        return __('One or more times, every single day');
    }

    public function title(): ?string
    {
        return __('At what times');
    }

    public function preview(Notification $draft): string
    {
        $sentence = __('Every day at :times, from :from', [
            'times' => $this->andJoin($draft->times ?? []),
            'from' => $this->startsTodayOrOn($draft),
        ]);

        return $sentence.'.'.$this->trailingClause($draft);
    }
}
