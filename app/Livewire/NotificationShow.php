<?php

namespace App\Livewire;

use App\Enums\EventStatus;
use App\Livewire\Concerns\FormatsDuration;
use App\Models\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

#[Layout('components.layouts.app')]
class NotificationShow extends Component
{
    use AuthorizesRequests, FormatsDuration;

    public Notification $notification;

    public Collection $recentEvents;

    public int $doneCount = 0;

    public int $skippedCount = 0;

    public int $missedCount = 0;

    public int $totalCount = 0;

    /** How many done marks it takes before "usually marked within" is shown. */
    public const int MIN_MARKS_FOR_TYPICAL_DELAY = 3;

    /** The median time from a reminder to its done mark, in minutes; null with too few marks. */
    public ?int $typicalMarkMinutes = null;

    public int $recentEventsLimit = 5;

    public string $backUrl = '';

    public bool $confirmingDelete = false;

    public function mount(Notification $notification): void
    {
        $this->authorize('view', $notification);

        $this->notification = $notification;
        $back = request()->query('back', '');
        $this->backUrl = ($back && str_starts_with($back, url('/'))) ? $back : route('notifications.index');
        $this->loadEvents();
    }

    public function toggleActive(): void
    {
        $this->authorize('update', $this->notification);

        $this->notification->update([
            'is_active' => ! $this->notification->is_active,
        ]);

        $this->loadEvents();
    }

    public function markDone(string $eventId): void
    {
        $event = $this->notification->events()->findOrFail($eventId);
        $this->authorize('update', $event);

        $event->update([
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        $this->loadEvents();
    }

    public function markCancelled(string $eventId): void
    {
        $event = $this->notification->events()->findOrFail($eventId);
        $this->authorize('update', $event);

        $event->update([
            'status' => EventStatus::Cancelled,
            'completed_at' => now(),
        ]);

        $this->loadEvents();
    }

    public function clearStatus(string $eventId): void
    {
        $event = $this->notification->events()->findOrFail($eventId);
        $this->authorize('update', $event);

        $event->update([
            'status' => EventStatus::Pending,
            'completed_at' => null,
        ]);

        $this->loadEvents();
    }

    /**
     * A schedule panel changed the reminder: its marks and stats move with it.
     */
    #[On('schedule-changed')]
    public function refreshAfterScheduleChange(): void
    {
        $this->notification->refresh();
        $this->loadEvents();
    }

    public function loadMoreRecent(): void
    {
        $this->recentEventsLimit += 10;
        $this->loadEvents();
    }

    public function confirmDelete(): void
    {
        $this->confirmingDelete = true;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDelete = false;
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->notification);

        $this->notification->delete();

        session()->flash('success', __('Reminder deleted.'));

        $this->redirect(route('notifications.index'));
    }

    /**
     * The "usually marked within" duration: minutes and hours as on Home,
     * days and hours past a day, and "<1 min" for marks made right away.
     */
    public function formatMarkDelay(int $minutes): string
    {
        if ($minutes < 1) {
            return __('<1 min');
        }

        if ($minutes < 24 * 60) {
            return $this->formatMinutes($minutes);
        }

        $days = intdiv($minutes, 24 * 60);
        $hours = intdiv($minutes % (24 * 60), 60);

        return $hours > 0
            ? __(':days d :hours h', ['days' => $days, 'hours' => $hours])
            : __(':count d', ['count' => $days]);
    }

    public function render(): View
    {
        return view('livewire.notification-show');
    }

    private function loadEvents(): void
    {
        $now = now();

        $this->recentEvents = $this->notification->events()
            ->where(fn ($q) => $q
                ->whereIn('status', [EventStatus::Done, EventStatus::Cancelled])
                ->orWhere(fn ($q) => $q->where('status', EventStatus::Pending)->where('scheduled_at', '<=', $now))
            )
            ->orderByDesc('scheduled_at')
            ->limit($this->recentEventsLimit)
            ->get();

        $this->totalCount = $this->notification->events()->count();
        $this->doneCount = $this->notification->events()->where('status', EventStatus::Done)->count();
        $this->skippedCount = $this->notification->events()->where('status', EventStatus::Cancelled)->count();
        $this->missedCount = $this->notification->events()
            ->where('status', EventStatus::Pending)
            ->where('scheduled_at', '<=', $now)
            ->count();

        $doneEvents = $this->notification->events()
            ->where('status', EventStatus::Done)
            ->whereNotNull('completed_at')
            ->get(['scheduled_at', 'completed_at']);

        // Early marks count as on time; the median keeps a few marks made long after from skewing it.
        $markDelays = $doneEvents->map(fn ($event) => max(0, (int) $event->scheduled_at->diffInMinutes($event->completed_at)));

        $this->typicalMarkMinutes = $markDelays->count() >= self::MIN_MARKS_FOR_TYPICAL_DELAY
            ? (int) round($markDelays->median())
            : null;
    }
}
