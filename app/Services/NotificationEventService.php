<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Models\Notification;
use App\Models\NotificationEvent;
use Illuminate\Support\Carbon;

class NotificationEventService
{
    private const int MAX_PENDING_EVENTS = 30;

    private const int MAX_HISTORY_EVENTS = 90;

    public function regenerateEvents(Notification $notification): void
    {
        // Past pending events are missed occurrences — they belong to the history, so only future ones are rebuilt.
        $notification->events()
            ->where('status', EventStatus::Pending)
            ->where('scheduled_at', '>', now())
            ->delete();

        if (! $notification->is_active) {
            return;
        }

        $this->generatePendingEvents($notification);
    }

    public function topUpEvents(Notification $notification): void
    {
        if (! $notification->is_active) {
            return;
        }

        $existingCount = $notification->events()
            ->where('status', EventStatus::Pending)
            ->count();

        if ($existingCount >= self::MAX_PENDING_EVENTS) {
            return;
        }

        $remaining = self::MAX_PENDING_EVENTS - $existingCount;

        $lastPending = $notification->events()
            ->where('status', EventStatus::Pending)
            ->orderByDesc('scheduled_at')
            ->first();

        $timezone = $notification->user?->timezone ?? 'UTC';
        $startFrom = $lastPending
            ? $lastPending->scheduled_at->copy()->setTimezone($timezone)
            : now($timezone);

        $this->generatePendingEvents($notification, $remaining, $startFrom);
    }

    public function pruneHistory(Notification $notification): void
    {
        $nonPendingCount = $notification->events()
            ->where('status', '!=', EventStatus::Pending)
            ->count();

        if ($nonPendingCount <= self::MAX_HISTORY_EVENTS) {
            return;
        }

        $cutoffEvent = $notification->events()
            ->where('status', '!=', EventStatus::Pending)
            ->orderByDesc('completed_at')
            ->offset(self::MAX_HISTORY_EVENTS)
            ->limit(1)
            ->first();

        if ($cutoffEvent) {
            $notification->events()
                ->where('status', '!=', EventStatus::Pending)
                ->where('completed_at', '<', $cutoffEvent->completed_at)
                ->delete();
        }
    }

    /**
     * Stores the schedule's next occurrences as pending events, skipping
     * moments already marked and stopping at the end date.
     */
    private function generatePendingEvents(
        Notification $notification,
        int $limit = self::MAX_PENDING_EVENTS,
        ?Carbon $startFrom = null,
    ): void {
        $timezone = $notification->user?->timezone ?? 'UTC';
        $from = $startFrom ?? now($timezone);
        $completedScheduledAts = $this->getCompletedScheduledAts($notification);
        $events = [];

        foreach ($notification->schedule()->occurrencesAfter($notification, $from, $timezone) as $candidate) {
            if (count($events) >= $limit || ! $this->checkEndsAt($notification, $candidate, $timezone)) {
                break;
            }

            $utc = $candidate->copy()->utc();

            if (! isset($completedScheduledAts[$utc->toDateTimeString()])) {
                $events[] = $utc;
            }
        }

        foreach ($events as $scheduledAt) {
            NotificationEvent::query()->create([
                'notification_id' => $notification->id,
                'user_id' => $notification->user_id,
                'scheduled_at' => $scheduledAt,
                'status' => EventStatus::Pending,
            ]);
        }
    }

    private function checkEndsAt(Notification $notification, Carbon $date, string $timezone): bool
    {
        if ($notification->ends_at === null) {
            return true;
        }

        return $date->lte($notification->ends_at->copy()->endOfDay());
    }

    /**
     * @return array<string, int>
     */
    private function getCompletedScheduledAts(Notification $notification): array
    {
        return $notification->events()
            ->whereIn('status', [EventStatus::Done, EventStatus::Cancelled, EventStatus::Postponed])
            ->pluck('scheduled_at')
            ->map(fn ($dt) => $dt->utc()->toDateTimeString())
            ->flip()
            ->all();
    }
}
