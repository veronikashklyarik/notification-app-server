<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\ScheduleType;
use App\Livewire\NotificationShow;
use App\Livewire\SchedulePanels\AsNeededPanel;
use App\Livewire\SchedulePanels\ExactDatesPanel;
use App\Livewire\SchedulePanels\RuleSchedulePanel;
use App\Models\Notification;
use App\Models\NotificationEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class NotificationShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $notification = Notification::factory()->create();

        $this->get(route('notifications.show', $notification))->assertRedirect(route('login'));
    }

    public function test_viewing_another_users_reminder_is_forbidden(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $notification = Notification::factory()->for($other)->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertForbidden();
    }

    public function test_the_delete_dialog_locks_the_page_scroll_while_shown(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSee('Delete')
            ->assertSeeHtml('window.scrollLock.acquire()')
            ->assertSeeHtml('window.scrollLock.release()');
    }

    public function test_computes_done_skipped_and_missed_counts(): void
    {
        $user = User::factory()->create();
        // Ended (past starts_at/ends_at) so NotificationEventService doesn't
        // regenerate a rolling window of future pending events on save,
        // which would otherwise inflate totalCount for this assertion.
        $notification = Notification::factory()->for($user)->create([
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
        ]);

        NotificationEvent::factory()->for($user)->for($notification)->done()->create();
        NotificationEvent::factory()->for($user)->for($notification)->done()->create(['reminded_at' => now()]);
        NotificationEvent::factory()->for($user)->for($notification)->cancelled()->create();
        NotificationEvent::factory()->for($user)->for($notification)->create(['scheduled_at' => now()->subDay(), 'status' => EventStatus::Pending]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSet('doneCount', 2)
            ->assertSet('skippedCount', 1)
            ->assertSet('missedCount', 1)
            ->assertSet('totalCount', 4);
    }

    public function test_toggle_active_pauses_the_reminder(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create(['is_active' => true]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('toggleActive');

        $this->assertDatabaseHas('notifications', ['id' => $notification->id, 'is_active' => false]);
    }

    public function test_pausing_keeps_missed_events_in_the_history(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->daily()->create(['is_active' => true]);
        $missed = NotificationEvent::factory()->for($user)->for($notification)->create(['scheduled_at' => now()->subDay(), 'status' => EventStatus::Pending]);
        NotificationEvent::factory()->for($user)->for($notification)->done()->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('toggleActive')
            ->assertSet('missedCount', 1)
            ->assertSet('doneCount', 1)
            ->assertSet('totalCount', 2)
            ->assertSet('recentEvents', fn ($events): bool => $events->count() === 2)
            ->assertSee('Recent marks');

        $this->assertModelExists($missed);
    }

    public function test_pausing_removes_future_events_and_shows_the_paused_message(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->daily()->create(['is_active' => true]);
        $this->assertTrue($notification->events()->where('scheduled_at', '>', now())->exists());

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('toggleActive')
            ->assertSee('Paused — turn notifications on to schedule the next ones.')
            ->assertDontSee('Nothing scheduled — this one is marked by hand.');

        $this->assertFalse($notification->events()->where('scheduled_at', '>', now())->exists());
    }

    public function test_resuming_shows_next_up_without_a_page_reload(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->daily()->create(['is_active' => false]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSee('Paused — turn notifications on to schedule the next ones.')
            ->call('toggleActive')
            ->assertDontSee('Paused — turn notifications on to schedule the next ones.');
    }

    public function test_mark_done_updates_the_event(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create();
        $event = NotificationEvent::factory()->for($user)->for($notification)->cancelled()->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('markDone', $event->id);

        $this->assertDatabaseHas('notification_events', ['id' => $event->id, 'status' => EventStatus::Done]);
    }

    public function test_mark_cancelled_updates_the_event(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create();
        $event = NotificationEvent::factory()->for($user)->for($notification)->done()->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('markCancelled', $event->id);

        $this->assertDatabaseHas('notification_events', ['id' => $event->id, 'status' => EventStatus::Cancelled]);
    }

    public function test_clear_status_reverts_event_to_pending(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create();
        $event = NotificationEvent::factory()->for($user)->for($notification)->done()->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('clearStatus', $event->id);

        $this->assertDatabaseHas('notification_events', [
            'id' => $event->id,
            'status' => EventStatus::Pending,
            'completed_at' => null,
        ]);
    }

    public function test_mark_done_is_forbidden_for_an_event_belonging_to_another_notification(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create();
        $otherNotification = Notification::factory()->for($user)->create();
        $event = NotificationEvent::factory()->for($user)->for($otherNotification)->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('markDone', $event->id)
            ->assertStatus(404);
    }

    public function test_the_page_shows_the_panel_for_its_kind_of_schedule(): void
    {
        $user = User::factory()->create();

        $panels = [
            RuleSchedulePanel::class => Notification::factory()->for($user)->daily()->create(),
            AsNeededPanel::class => Notification::factory()->for($user)->create(['schedule_type' => ScheduleType::AsNeeded, 'times' => null]),
            ExactDatesPanel::class => Notification::factory()->for($user)->specificDates([now()->addWeek()->format('Y-m-d')])->create(),
        ];

        foreach ($panels as $panel => $notification) {
            Livewire::actingAs($user)
                ->test(NotificationShow::class, ['notification' => $notification])
                ->assertSeeLivewire($panel);
        }
    }

    public function test_the_ended_tag_names_the_day_the_schedule_ran_out(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $exactDates = Notification::factory()->for($user)->specificDates(['2039-08-20', '2039-11-20'])->create();
        $course = Notification::factory()->for($user)->daily()->create(['starts_at' => '2039-11-01', 'ends_at' => '2039-11-25']);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $exactDates])
            ->assertSee('Ended · last date 20 Nov')
            ->assertSee('All dates have passed');

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $course])
            ->assertSee('Ended 25 Nov')
            ->assertSee('Repeat Course');
    }

    public function test_a_change_made_in_the_schedule_panel_refreshes_the_marks(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create(['schedule_type' => ScheduleType::AsNeeded, 'times' => null]);

        $component = Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSet('doneCount', 0);

        $notification->events()->create([
            'user_id' => $user->id,
            'scheduled_at' => now(),
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        $component->dispatch('schedule-changed')
            ->assertSet('doneCount', 1)
            ->assertSet('recentEvents', fn ($events): bool => $events->count() === 1);
    }

    public function test_the_ended_summary_counts_the_marks_of_the_page(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-11-20'])->create();
        $event = $notification->events()->create([
            'user_id' => $user->id,
            'scheduled_at' => '2039-11-20 09:00:00',
            'status' => EventStatus::Done,
            'completed_at' => '2039-11-20 09:05:00',
        ]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSee('1 of 1 marks done · 100%')
            ->call('markCancelled', $event->id)
            ->assertSet('doneCount', 0)
            ->assertSet('totalCount', 1);
    }

    /**
     * @param  array<int, int>  $delays  minutes from each reminder to its done mark
     */
    private function reminderMarkedAfter(User $user, array $delays): Notification
    {
        $notification = Notification::factory()->for($user)->create(['schedule_type' => ScheduleType::AsNeeded, 'times' => null]);

        foreach ($delays as $index => $minutes) {
            $scheduledAt = now()->subDays(30 - $index)->setTime(9, 0);
            $notification->events()->create([
                'user_id' => $user->id,
                'scheduled_at' => $scheduledAt,
                'status' => EventStatus::Done,
                'completed_at' => $scheduledAt->copy()->addMinutes($minutes),
            ]);
        }

        return $notification;
    }

    public function test_usually_marked_within_is_the_median_of_all_marks(): void
    {
        $user = User::factory()->create();
        $notification = $this->reminderMarkedAfter($user, [10, 25, 40, 60 * 24 * 60]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSet('typicalMarkMinutes', 33)
            ->assertSee('usually marked within 33 min');
    }

    public function test_marks_made_days_later_still_count(): void
    {
        $user = User::factory()->create();
        $notification = $this->reminderMarkedAfter($user, [2 * 24 * 60 + 180, 2 * 24 * 60 + 180, 3 * 24 * 60]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSee('usually marked within 2 d 3 h');
    }

    public function test_marks_made_before_the_reminder_count_as_right_away(): void
    {
        $user = User::factory()->create();
        $notification = $this->reminderMarkedAfter($user, [-15, -5, 0]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSet('typicalMarkMinutes', 0)
            ->assertSee('usually marked within <1 min');
    }

    public function test_usually_marked_within_needs_three_done_marks(): void
    {
        $user = User::factory()->create();
        $notification = $this->reminderMarkedAfter($user, [10, 20]);

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->assertSet('typicalMarkMinutes', null)
            ->assertDontSee('usually marked within');
    }

    public function test_mark_delays_read_in_minutes_hours_and_days(): void
    {
        $user = User::factory()->create();
        $component = Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => Notification::factory()->for($user)->daily()->create()])
            ->instance();

        $this->assertSame('<1 min', $component->formatMarkDelay(0));
        $this->assertSame('25 min', $component->formatMarkDelay(25));
        $this->assertSame('1 h 40 min', $component->formatMarkDelay(100));
        $this->assertSame('1 d', $component->formatMarkDelay(24 * 60));
        $this->assertSame('61 d 4 h', $component->formatMarkDelay(61 * 24 * 60 + 4 * 60 + 30));
    }

    public function test_delete_removes_the_reminder(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(NotificationShow::class, ['notification' => $notification])
            ->call('confirmDelete')
            ->call('delete');

        $this->assertSoftDeleted('notifications', ['id' => $notification->id]);
    }
}
