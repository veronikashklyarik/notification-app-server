<?php

namespace App\Livewire\SchedulePanels;

use App\Enums\EventStatus;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A reminder with no schedule, on its detail page: nothing comes up on its
 * own, so the card offers to mark it right now.
 */
class AsNeededPanel extends RuleSchedulePanel
{
    /**
     * What the undo bar takes back: the mark made with markNow().
     *
     * @var array{eventId: string, label: string}|null
     */
    public ?array $undoState = null;

    public function markNow(): void
    {
        $this->authorize('update', $this->notification);

        $event = $this->notification->events()->create([
            'user_id' => Auth::id(),
            'scheduled_at' => now(),
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        $this->undoState = [
            'eventId' => $event->id,
            'label' => __(':name marked done', ['name' => $this->notification->name]),
        ];
        $this->scheduleChanged();
    }

    /**
     * Removes the mark that markNow() just created.
     */
    public function undo(): void
    {
        if (! isset($this->undoState['eventId'])) {
            return;
        }

        $event = $this->notification->events()->find($this->undoState['eventId']);

        if ($event) {
            $this->authorize('update', $event);
            $event->delete();
        }

        $this->undoState = null;
        $this->scheduleChanged();
    }

    public function render(): View
    {
        return view('livewire.schedule-panels.as-needed-panel', $this->panelData());
    }
}
