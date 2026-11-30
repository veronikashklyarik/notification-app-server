<?php

namespace Tests\Feature;

use App\Enums\ScheduleType;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class NotificationIsEndedTest extends TestCase
{
    use RefreshDatabase;

    private function exactDates(User $user, array $specificDates, array $attributes = []): Notification
    {
        return Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => $specificDates,
            ...$attributes,
        ]);
    }

    public function test_exact_dates_end_once_the_last_date_and_time_have_passed(): void
    {
        Carbon::setTestNow('2039-07-20 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $this->actingAs($user);

        $passed = $this->exactDates($user, [['date' => '2039-07-01', 'times' => ['09:00']], ['date' => '2039-07-20', 'times' => ['08:00', '11:00']]]);
        $laterToday = $this->exactDates($user, [['date' => '2039-07-20', 'times' => ['08:00', '18:00']]]);
        $upcoming = $this->exactDates($user, [['date' => '2039-07-01', 'times' => ['09:00']], ['date' => '2039-08-01', 'times' => ['09:00']]]);

        $this->assertTrue($passed->isEnded());
        $this->assertFalse($laterToday->isEnded());
        $this->assertFalse($upcoming->isEnded());
    }

    public function test_paused_exact_dates_are_not_ended(): void
    {
        Carbon::setTestNow('2039-07-20 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $this->actingAs($user);

        $notification = $this->exactDates($user, [['date' => '2039-07-01', 'times' => ['09:00']]], ['is_active' => false]);

        $this->assertFalse($notification->isEnded());
    }

    public function test_exact_dates_end_in_the_users_timezone(): void
    {
        Carbon::setTestNow('2039-07-20 06:30:00');
        $user = User::factory()->create(['timezone' => 'Europe/Warsaw']);
        $this->actingAs($user);

        // 09:00 in Warsaw is 07:00 UTC, still ahead at 06:30 UTC.
        $notification = $this->exactDates($user, [['date' => '2039-07-20', 'times' => ['09:00']]]);

        $this->assertFalse($notification->isEnded());

        Carbon::setTestNow('2039-07-20 07:30:00');

        $this->assertTrue($notification->isEnded());
    }

    public function test_last_scheduled_day_is_the_last_listed_date_for_exact_dates(): void
    {
        Carbon::setTestNow('2039-07-20 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $this->actingAs($user);

        $exact = $this->exactDates($user, [['date' => '2039-08-15', 'times' => ['09:00']], ['date' => '2039-07-01', 'times' => ['09:00']]]);
        $course = Notification::factory()->for($user)->daily()->create(['ends_at' => '2039-09-30']);

        $this->assertSame('2039-08-15', $exact->lastScheduledDay()->format('Y-m-d'));
        $this->assertSame('2039-09-30', $course->lastScheduledDay()->format('Y-m-d'));
    }
}
