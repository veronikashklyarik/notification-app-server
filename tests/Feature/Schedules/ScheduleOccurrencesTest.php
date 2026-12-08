<?php

namespace Tests\Feature\Schedules;

use App\Enums\ScheduleType;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ScheduleOccurrencesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Wednesday.
        Carbon::setTestNow('2039-07-13 12:00:00');
    }

    /**
     * The first $count occurrences after now, as 'Y-m-d H:i' in UTC.
     *
     * @return array<int, string>
     */
    private function firstOccurrences(Notification $notification, int $count): array
    {
        $occurrences = [];

        foreach ($notification->schedule()->occurrencesAfter($notification, now('UTC'), 'UTC') as $occurrence) {
            $occurrences[] = $occurrence->format('Y-m-d H:i');

            if (count($occurrences) >= $count) {
                break;
            }
        }

        return $occurrences;
    }

    private function reminder(array $attributes): Notification
    {
        return Notification::factory()
            ->for(User::factory()->create(['timezone' => 'UTC']))
            ->create(['is_active' => false, 'starts_at' => '2039-07-01', ...$attributes]);
    }

    public function test_every_day_starts_later_today_and_runs_on(): void
    {
        $notification = $this->reminder(['schedule_type' => ScheduleType::EveryDay, 'times' => ['18:00', '08:00']]);

        $this->assertSame(
            ['2039-07-13 18:00', '2039-07-14 08:00', '2039-07-14 18:00'],
            $this->firstOccurrences($notification, 3),
        );
    }

    public function test_every_few_days_steps_by_its_interval(): void
    {
        $notification = $this->reminder(['schedule_type' => ScheduleType::EveryNDays, 'every_n_days' => 3, 'times' => ['09:00']]);

        $this->assertSame(['2039-07-16 09:00', '2039-07-19 09:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_every_few_days_counts_from_the_start_not_from_today(): void
    {
        $notification = $this->reminder(['schedule_type' => ScheduleType::EveryNDays, 'every_n_days' => 7, 'times' => ['18:00']]);

        // 1, 8, 15 July: today (the 13th) is not on the cycle.
        $this->assertSame(['2039-07-15 18:00', '2039-07-22 18:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_every_few_days_without_a_start_counts_from_the_day_it_was_created(): void
    {
        Carbon::setTestNow('2039-07-01 10:00:00');
        $notification = $this->reminder(['schedule_type' => ScheduleType::EveryNDays, 'every_n_days' => 7, 'times' => ['18:00'], 'starts_at' => null]);
        Carbon::setTestNow('2039-07-13 12:00:00');

        $this->assertSame(['2039-07-15 18:00', '2039-07-22 18:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_cyclical_days_count_from_the_start_not_from_today(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 5,
            'cyclical_unit' => 'days',
            'times' => ['18:00'],
        ]);

        // 1, 6, 11, 16 July.
        $this->assertSame(['2039-07-16 18:00', '2039-07-21 18:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_cyclical_weeks_without_a_day_repeat_on_the_starts_week_day(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 2,
            'cyclical_unit' => 'weeks',
            'cyclical_week_days' => [],
            'times' => ['18:00'],
            'starts_at' => '2039-07-04',
        ]);

        // Mondays, every other week from 4 July.
        $this->assertSame(['2039-07-18 18:00', '2039-08-01 18:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_cyclical_months_without_a_day_repeat_on_the_starts_day(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 1,
            'cyclical_unit' => 'months',
            'cyclical_month_type' => null,
            'times' => ['08:00'],
            'starts_at' => '2039-05-04',
        ]);

        $this->assertSame(['2039-08-04 08:00', '2039-09-04 08:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_cyclical_months_skip_the_months_in_between_counted_from_the_start(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 2,
            'cyclical_unit' => 'months',
            'cyclical_month_type' => 'each',
            'cyclical_month_days' => [4],
            'times' => ['08:00'],
            'starts_at' => '2039-06-04',
        ]);

        // June, August, October — July is skipped even though it is now.
        $this->assertSame(['2039-08-04 08:00', '2039-10-04 08:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_cyclical_months_on_the_31st_fall_on_the_last_day_of_shorter_months(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 1,
            'cyclical_unit' => 'months',
            'cyclical_month_type' => 'each',
            'cyclical_month_days' => [31],
            'times' => ['08:00'],
            'starts_at' => '2039-08-01',
        ]);

        $this->assertSame(
            ['2039-08-31 08:00', '2039-09-30 08:00', '2039-10-31 08:00', '2039-11-30 08:00'],
            $this->firstOccurrences($notification, 4),
        );
    }

    public function test_cyclical_months_on_a_weekday_skip_the_months_in_between(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 2,
            'cyclical_unit' => 'months',
            'cyclical_month_type' => 'on_the',
            'cyclical_month_position' => 'last',
            'cyclical_month_weekday' => 5,
            'times' => ['08:00'],
            'starts_at' => '2039-06-01',
        ]);

        // Last Friday of August and of October.
        $this->assertSame(['2039-08-26 08:00', '2039-10-28 08:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_cyclical_years_skip_the_years_in_between_counted_from_the_start(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 2,
            'cyclical_unit' => 'years',
            'cyclical_year_months' => [3],
            'cyclical_year_day' => 10,
            'times' => ['08:00'],
            'starts_at' => '2038-01-01',
        ]);

        $this->assertSame(['2040-03-10 08:00', '2042-03-10 08:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_week_days_use_each_days_own_times(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::WeekDays,
            'times' => null,
            'week_days' => [['day' => 5, 'times' => ['07:30']], ['day' => 1, 'times' => ['20:00']]],
        ]);

        $this->assertSame(['2039-07-15 07:30', '2039-07-18 20:00', '2039-07-22 07:30'], $this->firstOccurrences($notification, 3));
    }

    public function test_cyclical_weeks_skip_the_weeks_in_between(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 2,
            'cyclical_unit' => 'weeks',
            'cyclical_week_days' => [4],
            'times' => ['09:00'],
            'starts_at' => '2039-07-11',
        ]);

        $this->assertSame(['2039-07-14 09:00', '2039-07-28 09:00'], $this->firstOccurrences($notification, 2));
    }

    public function test_on_off_cycles_leave_the_off_days_out(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_value' => 1,
            'cyclical_unit' => 'days',
            'cyclical_use_for' => 2,
            'cyclical_pause_for' => 3,
            'times' => ['09:00'],
            'starts_at' => '2039-07-13',
        ]);

        $this->assertSame(
            ['2039-07-14 09:00', '2039-07-18 09:00', '2039-07-19 09:00'],
            $this->firstOccurrences($notification, 3),
        );
    }

    public function test_exact_dates_come_in_date_order_and_skip_the_past(): void
    {
        $notification = $this->reminder([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [
                ['date' => '2039-08-01', 'times' => ['15:00', '09:00']],
                ['date' => '2039-07-10', 'times' => ['09:00']],
                ['date' => '2039-07-13', 'times' => ['10:00', '14:00']],
            ],
        ]);

        $this->assertSame(
            ['2039-07-13 14:00', '2039-08-01 09:00', '2039-08-01 15:00'],
            $this->firstOccurrences($notification, 10),
        );
    }

    public function test_as_needed_never_comes_up_on_its_own(): void
    {
        $notification = $this->reminder(['schedule_type' => ScheduleType::AsNeeded, 'times' => null]);

        $this->assertSame([], $this->firstOccurrences($notification, 5));
    }

    public function test_occurrences_follow_the_given_timezone(): void
    {
        $notification = $this->reminder(['schedule_type' => ScheduleType::EveryDay, 'times' => ['09:00']]);

        $first = $notification->schedule()->occurrencesAfter($notification, now('Asia/Tokyo'), 'Asia/Tokyo');

        foreach ($first as $occurrence) {
            $this->assertSame('2039-07-14 09:00 Asia/Tokyo', $occurrence->format('Y-m-d H:i e'));

            break;
        }
    }
}
