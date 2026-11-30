<?php

namespace App\Livewire\SchedulePanels;

use App\Livewire\NotificationShow;
use App\Models\Notification;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * The part of a reminder's detail page that depends on its kind of schedule.
 * Each Schedule names its panel (Schedule::detailPanel()), so the page shows
 * whichever one it is given without knowing the type.
 */
abstract class SchedulePanel extends Component
{
    use AuthorizesRequests;

    public Notification $notification;

    /** Marks done so far, kept in step with the page as marks change there. */
    #[Reactive]
    public int $doneCount = 0;

    /** All marks so far, kept in step with the page as marks change there. */
    #[Reactive]
    public int $totalCount = 0;

    /** Where the page's back link leads, kept on links that leave the page. */
    public string $backUrl = '';

    public function mount(Notification $notification, string $backUrl = ''): void
    {
        $this->authorize('view', $notification);

        $this->notification = $notification;
        $this->backUrl = $backUrl;
    }

    /**
     * Lets the page refresh its marks and stats after the panel changed the reminder.
     */
    protected function scheduleChanged(): void
    {
        $this->dispatch('schedule-changed')->to(NotificationShow::class);
    }
}
