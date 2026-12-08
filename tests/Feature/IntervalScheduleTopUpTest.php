<?php

namespace Tests\Feature;

use App\Enums\EventStatus;
use App\Enums\ScheduleType;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Once the last occurrence before the end date is marked, the nightly top-up
 * finds no pending events and counts from now. An interval rule must still
 * land on its own days then, not on every day until the end date.
 */
class IntervalScheduleTopUpTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function intervalRules(): array
    {
        return [
            'monthly without a day' => [[
                'schedule_type' => ScheduleType::Cyclical,
                'cyclical_value' => 1,
                'cyclical_unit' => 'months',
                'cyclical_month_type' => null,
            ], '2039-12-04 08:00:00'],
            'every 7 days' => [[
                'schedule_type' => ScheduleType::EveryNDays,
                'every_n_days' => 7,
            ], '2039-12-28 08:00:00'],
            'every 2 weeks without a day' => [[
                'schedule_type' => ScheduleType::Cyclical,
                'cyclical_value' => 2,
                'cyclical_unit' => 'weeks',
                'cyclical_week_days' => [],
            ], '2039-12-28 08:00:00'],
            'every 10 days' => [[
                'schedule_type' => ScheduleType::Cyclical,
                'cyclical_value' => 10,
                'cyclical_unit' => 'days',
            ], '2039-12-30 08:00:00'],
        ];
    }

    /**
     * @param  array<string, mixed>  $rule
     */
    #[DataProvider('intervalRules')]
    public function test_no_daily_events_after_the_last_occurrence_before_the_end_date(array $rule, string $lastOccurrence): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');

        $notification = Notification::factory()
            ->for(User::factory()->create(['timezone' => 'UTC']))
            ->create([
                ...$rule,
                'times' => ['08:00'],
                'starts_at' => '2039-05-04',
                'ends_at' => '2039-12-31',
                'is_active' => true,
            ]);

        $last = $notification->events()->where('status', EventStatus::Pending)->orderByDesc('scheduled_at')->firstOrFail();
        $this->assertSame($lastOccurrence, $last->scheduled_at->utc()->toDateTimeString());

        Carbon::setTestNow($last->scheduled_at->copy()->addHour());
        $notification->events()->where('status', EventStatus::Pending)->update([
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        for ($night = 1; $night <= 3; $night++) {
            Carbon::setTestNow($last->scheduled_at->copy()->addDays($night)->startOfDay());
            $this->artisan('app:maintain-notification-events')->assertSuccessful();
        }

        $this->assertSame(0, $notification->events()->where('status', EventStatus::Pending)->count());
    }

    public function test_rebuilding_the_events_on_another_day_keeps_every_few_days_on_its_days(): void
    {
        Carbon::setTestNow('2039-07-01 10:00:00');

        $notification = Notification::factory()
            ->for(User::factory()->create(['timezone' => 'UTC']))
            ->everyNDays(7, '11:00')
            ->create(['starts_at' => '2039-07-03']);

        // A Wednesday: changing the time rebuilds the events from now.
        Carbon::setTestNow('2039-07-13 12:00:00');
        $notification->update(['times' => ['10:00']]);

        $days = $notification->events()
            ->where('status', EventStatus::Pending)
            ->where('scheduled_at', '>', now())
            ->orderBy('scheduled_at')
            ->get()
            ->map(fn ($event) => $event->scheduled_at->utc()->format('Y-m-d D H:i'))
            ->take(2)
            ->all();

        $this->assertSame(['2039-07-17 Sun 10:00', '2039-07-24 Sun 10:00'], $days);
    }
}
