<?php

namespace App\Livewire\SchedulePanels;

use App\Enums\EventStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * A reminder that repeats by a rule, on its detail page: the schedule and
 * what comes next, or, once the course is over, a way to start it again.
 */
class RuleSchedulePanel extends SchedulePanel
{
    public function repeatCourse(): void
    {
        $this->authorize('update', $this->notification);

        $clone = $this->notification->replicate();
        $clone->starts_at = now()->startOfDay();
        $clone->ends_at = $this->repeatCourseEndDate();
        $clone->is_active = true;
        $clone->save();

        $this->redirect(route('notifications.show', $clone));
    }

    public function repeatCourseEndDate(): ?Carbon
    {
        if (! $this->notification->starts_at || ! $this->notification->ends_at) {
            return null;
        }

        $durationDays = $this->notification->starts_at->diffInDays($this->notification->ends_at);

        return now()->startOfDay()->addDays($durationDays);
    }

    public function render(): View
    {
        return view('livewire.schedule-panels.rule-schedule-panel', $this->panelData());
    }

    /**
     * What both the schedule card and the ended summary show.
     *
     * @return array{ended: bool, upcomingGroups: Collection}
     */
    protected function panelData(): array
    {
        $ended = $this->notification->isEnded();

        return [
            'ended' => $ended,
            'upcomingGroups' => $ended ? collect() : $this->upcomingGroups(),
        ];
    }

    /**
     * The next few days with pending events, each with its times.
     */
    private function upcomingGroups(): Collection
    {
        $tz = Auth::user()->timezone ?? 'UTC';

        return $this->notification->events()
            ->where('scheduled_at', '>=', Carbon::now($tz)->startOfDay()->utc())
            ->where('status', EventStatus::Pending)
            ->orderBy('scheduled_at')
            ->limit(20)
            ->get()
            ->groupBy(fn ($event) => $event->scheduled_at->copy()->setTimezone($tz)->format('Y-m-d'))
            ->take(4)
            ->map(function ($events, $dateKey) use ($tz) {
                $date = Carbon::createFromFormat('Y-m-d', $dateKey, $tz)->startOfDay();
                $dayDiff = now($tz)->startOfDay()->diffInDays($date);
                $dayLabel = match (true) {
                    $dayDiff == 0 => __('Today'),
                    $dayDiff == 1 => __('Tomorrow'),
                    default => $date->translatedFormat('D j M'),
                };

                return [
                    'label' => $dayLabel,
                    'times' => $events->map(fn ($e) => $e->scheduled_at->copy()->setTimezone($tz)->format('H:i'))->sort()->implode(', '),
                ];
            });
    }
}
