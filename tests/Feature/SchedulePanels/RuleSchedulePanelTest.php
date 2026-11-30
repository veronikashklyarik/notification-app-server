<?php

namespace Tests\Feature\SchedulePanels;

use App\Enums\ScheduleType;
use App\Livewire\SchedulePanels\RuleSchedulePanel;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RuleSchedulePanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeat_course_creates_a_new_notification_preserving_schedule(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'name' => 'Antibiotic course',
            'schedule_type' => ScheduleType::EveryDay,
            'times' => ['08:00', '20:00'],
            'starts_at' => now()->subDays(14),
            'ends_at' => now()->subDay(),
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(RuleSchedulePanel::class, ['notification' => $notification])
            ->call('repeatCourse');

        $this->assertDatabaseHas('notifications', [
            'name' => 'Antibiotic course',
            'user_id' => $user->id,
            'is_active' => true,
        ]);

        $clone = Notification::where('name', 'Antibiotic course')
            ->where('id', '!=', $notification->id)
            ->first();

        $this->assertNotNull($clone);
        $this->assertEquals(['08:00', '20:00'], $clone->times);
        $this->assertEquals(now()->startOfDay()->toDateString(), $clone->starts_at->toDateString());
        $this->assertEquals(now()->startOfDay()->addDays(13)->toDateString(), $clone->ends_at->toDateString());

        // The original reminder and its history are untouched.
        $this->assertDatabaseHas('notifications', ['id' => $notification->id]);
    }

    public function test_repeat_course_leaves_the_clone_open_ended_when_the_original_had_no_end_date(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'name' => 'Open course',
            'schedule_type' => ScheduleType::EveryDay,
            'times' => ['08:00'],
            'starts_at' => now()->subDays(14),
            'ends_at' => null,
            'is_active' => false,
        ]);

        Livewire::actingAs($user)
            ->test(RuleSchedulePanel::class, ['notification' => $notification])
            ->call('repeatCourse');

        $clone = Notification::where('name', 'Open course')
            ->where('id', '!=', $notification->id)
            ->first();

        $this->assertNotNull($clone);
        $this->assertNull($clone->ends_at);
    }

    public function test_rule_based_reminders_keep_the_schedule_card(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->daily()->create();

        Livewire::actingAs($user)
            ->test(RuleSchedulePanel::class, ['notification' => $notification])
            ->assertSee('Next up')
            ->assertDontSee('Upcoming dates');
    }
}
