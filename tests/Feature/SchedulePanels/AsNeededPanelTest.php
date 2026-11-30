<?php

namespace Tests\Feature\SchedulePanels;

use App\Enums\EventStatus;
use App\Enums\ScheduleType;
use App\Livewire\SchedulePanels\AsNeededPanel;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AsNeededPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_mark_now_logs_an_immediate_done_event_for_an_as_needed_reminder(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::AsNeeded,
            'times' => null,
        ]);

        Livewire::actingAs($user)
            ->test(AsNeededPanel::class, ['notification' => $notification])
            ->call('markNow')
            ->assertDispatched('schedule-changed');

        $this->assertDatabaseHas('notification_events', [
            'notification_id' => $notification->id,
            'user_id' => $user->id,
            'status' => EventStatus::Done,
        ]);
    }

    public function test_mark_now_offers_undo_that_removes_the_new_mark(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'name' => 'Vitamins',
            'schedule_type' => ScheduleType::AsNeeded,
            'times' => null,
        ]);

        $component = Livewire::actingAs($user)
            ->test(AsNeededPanel::class, ['notification' => $notification])
            ->call('markNow')
            ->assertSet('undoState.label', 'Vitamins marked done');

        $this->assertSame(1, $notification->events()->count());

        $component->call('undo')
            ->assertSet('undoState', null)
            ->assertDispatched('schedule-changed');

        $this->assertSame(0, $notification->events()->count());
    }

    public function test_undo_without_a_pending_mark_changes_nothing(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::AsNeeded,
            'times' => null,
        ]);
        $notification->events()->create([
            'user_id' => $user->id,
            'scheduled_at' => now(),
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(AsNeededPanel::class, ['notification' => $notification])
            ->call('undo')
            ->assertNotDispatched('schedule-changed');

        $this->assertSame(1, $notification->events()->count());
    }

    public function test_undo_ignores_events_of_other_reminders(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::AsNeeded,
            'times' => null,
        ]);
        $otherEvent = Notification::factory()->for($user)->create()->events()->create([
            'user_id' => $user->id,
            'scheduled_at' => now(),
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(AsNeededPanel::class, ['notification' => $notification])
            ->set('undoState', ['eventId' => $otherEvent->id, 'label' => 'x'])
            ->call('undo');

        $this->assertDatabaseHas('notification_events', ['id' => $otherEvent->id]);
    }
}
