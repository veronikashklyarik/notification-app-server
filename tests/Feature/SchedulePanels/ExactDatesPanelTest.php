<?php

namespace Tests\Feature\SchedulePanels;

use App\Enums\EventStatus;
use App\Enums\ScheduleType;
use App\Livewire\SchedulePanels\ExactDatesPanel;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ExactDatesPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_dates_lists_today_and_later_dates_with_their_times(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [
                ['date' => '2039-08-15', 'times' => ['18:00', '09:00']],
                ['date' => '2039-07-01', 'times' => ['10:00']],
                ['date' => '2039-07-10', 'times' => ['08:00']],
            ],
        ]);

        $component = Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->assertSee('Upcoming dates')
            ->assertSeeInOrder(['Sun, 10 Jul', 'Today', '08:00', 'Mon, 15 Aug', '09:00', '18:00', 'Add date'])
            ->assertDontSee('Fri, 1 Jul')
            ->assertDontSee('Next up');

        $this->assertSame(['2039-07-10', '2039-08-15'], array_map(
            fn (array $entry) => $entry['date']->format('Y-m-d'),
            $component->instance()->upcomingDates(),
        ));
    }

    public function test_exact_dates_shows_days_until_the_next_date(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-18'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->assertSee('in 8 days');
    }

    public function test_exact_dates_stay_listed_while_paused(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create(['is_active' => false]);

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->assertSee('Wed, 20 Jul');
    }

    public function test_paused_exact_dates_without_upcoming_dates_say_so(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-01'])->create(['is_active' => false]);

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->assertSee('No upcoming dates.')
            ->assertDontSee('Nothing scheduled');
    }

    public function test_add_date_sheet_defaults_to_a_month_after_the_last_date_with_its_times(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [
                ['date' => '2039-08-15', 'times' => ['18:00', '09:00']],
                ['date' => '2039-07-20', 'times' => ['10:00']],
            ],
        ]);

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->assertSet('addingDate', true)
            ->assertSet('newDate', '2039-09-15')
            ->assertSet('newDateStep', '1m')
            ->assertSet('newDateTimes', ['09:00', '18:00'])
            ->assertSee('After the last date (15 Aug)')
            ->call('applyDateStep', '1w')
            ->assertSet('newDate', '2039-08-22')
            ->call('applyDateStep', '3m')
            ->assertSet('newDate', '2039-11-15');
    }

    public function test_add_date_steps_count_from_today_when_every_date_has_passed(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-06-01'], '07:30')->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->assertSet('newDate', '2039-08-10')
            ->assertSet('newDateTimes', ['07:30'])
            ->assertSee('From today');
    }

    public function test_picking_a_custom_date_clears_the_quick_step(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-09-01')
            ->assertSet('newDateStep', null)
            ->set('newDate', '2039-08-03')
            ->assertSet('newDateStep', '2w');
    }

    public function test_saving_a_new_date_adds_it_in_order_and_schedules_it(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20', '2039-09-01'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-08-05')
            ->set('newDateTimes', ['18:00', '08:00'])
            ->call('saveNewDate')
            ->assertHasNoErrors()
            ->assertSet('addingDate', false)
            ->assertSee('Fri, 5 Aug');

        $this->assertSame([
            ['date' => '2039-07-20', 'times' => ['09:00']],
            ['date' => '2039-08-05', 'times' => ['08:00', '18:00']],
            ['date' => '2039-09-01', 'times' => ['09:00']],
        ], $notification->fresh()->specific_dates);

        $this->assertDatabaseHas('notification_events', [
            'notification_id' => $notification->id,
            'scheduled_at' => '2039-08-05 08:00:00',
            'status' => EventStatus::Pending,
        ]);
    }

    public function test_saving_a_date_that_is_already_listed_merges_its_times(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-07-20')
            ->set('newDateTimes', ['15:00', '07:00'])
            ->call('saveNewDate')
            ->assertHasNoErrors();

        $this->assertSame([['date' => '2039-07-20', 'times' => ['07:00', '09:00', '15:00']]], $notification->fresh()->specific_dates);
    }

    public function test_adding_a_date_highlights_it_and_offers_undo_with_the_reminder_count(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-08-15')
            ->set('newDateTimes', ['09:00', '18:00'])
            ->call('saveNewDate')
            ->assertSet('justAddedDate', '2039-08-15')
            ->assertSet('undoState.label', '15 Aug added · 2 reminders')
            ->assertSee('Just added');
    }

    public function test_undo_takes_a_new_date_off_the_schedule(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        $component = Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-08-15')
            ->call('saveNewDate')
            ->call('undoAddedDate')
            ->assertSet('undoState', null)
            ->assertSet('justAddedDate', null)
            ->assertDontSee('Just added');

        $this->assertCount(1, $component->instance()->upcomingDates());

        $this->assertSame([['date' => '2039-07-20', 'times' => ['09:00']]], $notification->fresh()->specific_dates);
        $this->assertDatabaseMissing('notification_events', [
            'notification_id' => $notification->id,
            'scheduled_at' => '2039-08-15 09:00:00',
        ]);
    }

    public function test_undo_after_merging_times_keeps_the_dates_own_times(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-07-20')
            ->set('newDateTimes', ['15:00'])
            ->call('saveNewDate')
            ->assertSet('undoState.label', '20 Jul added · 1 reminder')
            ->call('undoAddedDate');

        $this->assertSame([['date' => '2039-07-20', 'times' => ['09:00']]], $notification->fresh()->specific_dates);
    }

    public function test_adding_today_with_only_past_times_says_no_reminder_will_come(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-07-10')
            ->set('newDateTimes', ['08:00'])
            ->call('saveNewDate')
            ->assertSet('undoState.label', '10 Jul added');
    }

    public function test_undo_with_no_date_change_pending_leaves_the_dates_alone(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20', '2039-08-15'])->create();
        $eventCount = $notification->events()->count();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->set('undoState', ['eventId' => $notification->events()->first()->id, 'label' => 'x'])
            ->call('undo')
            ->assertNotDispatched('schedule-changed');

        $this->assertCount(2, $notification->fresh()->specific_dates);
        $this->assertSame($eventCount, $notification->events()->count());
    }

    public function test_removing_an_upcoming_date_drops_it_and_its_pending_events(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20', '2039-08-15'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('removeUpcomingDate', '2039-07-20')
            ->assertSet('undoState.label', '20 Jul removed');

        $this->assertSame([['date' => '2039-08-15', 'times' => ['09:00']]], $notification->fresh()->specific_dates);
        $this->assertDatabaseMissing('notification_events', [
            'notification_id' => $notification->id,
            'scheduled_at' => '2039-07-20 09:00:00',
        ]);
    }

    public function test_undo_puts_a_removed_date_and_its_events_back(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [
                ['date' => '2039-07-20', 'times' => ['09:00', '18:00']],
                ['date' => '2039-08-15', 'times' => ['09:00']],
            ],
        ]);

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('removeUpcomingDate', '2039-07-20')
            ->call('undo')
            ->assertSet('undoState', null);

        $this->assertSame([
            ['date' => '2039-07-20', 'times' => ['09:00', '18:00']],
            ['date' => '2039-08-15', 'times' => ['09:00']],
        ], $notification->fresh()->specific_dates);
        $this->assertDatabaseHas('notification_events', [
            'notification_id' => $notification->id,
            'scheduled_at' => '2039-07-20 18:00:00',
            'status' => EventStatus::Pending,
        ]);
    }

    public function test_a_mark_on_a_removed_date_stays_in_the_history(): void
    {
        Carbon::setTestNow('2039-07-20 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [['date' => '2039-07-20', 'times' => ['09:00', '18:00']]],
        ]);
        $done = $notification->events()->create([
            'user_id' => $user->id,
            'scheduled_at' => '2039-07-20 09:00:00',
            'status' => EventStatus::Done,
            'completed_at' => now(),
        ]);

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('removeUpcomingDate', '2039-07-20');

        $this->assertSame([], $notification->fresh()->specific_dates);
        $this->assertDatabaseHas('notification_events', ['id' => $done->id, 'status' => EventStatus::Done]);
    }

    public function test_past_or_unknown_dates_cannot_be_removed(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-01', '2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('removeUpcomingDate', '2039-07-01')
            ->call('removeUpcomingDate', '2039-09-09')
            ->assertSet('undoState', null);

        $this->assertCount(2, $notification->fresh()->specific_dates);
    }

    public function test_undo_bar_takes_back_the_latest_change_only(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-08-15')
            ->call('saveNewDate')
            ->call('undo');

        $this->assertSame([['date' => '2039-07-20', 'times' => ['09:00']]], $notification->fresh()->specific_dates);
    }

    public function test_swipe_hint_shows_only_while_there_are_few_dates(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $few = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();
        $many = Notification::factory()->for($user)->specificDates(['2039-07-20', '2039-07-21', '2039-07-22', '2039-07-23'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $few])
            ->assertSee('Swipe a date left to remove it.');

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $many])
            ->assertDontSee('Swipe a date left to remove it.');
    }

    public function test_exact_dates_that_have_all_passed_offer_the_next_date(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-08-20', '2039-11-20'], '08:00')->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->assertSee('All dates have passed')
            ->assertSee('2 dates · 20 Aug – 20 Nov 2039')
            ->assertSee('After the last date (20 Nov)')
            ->assertSeeInOrder(['+1 month', '+3 months', '+6 months', 'Other date'])
            ->assertSee('Add Mon, 20 Feb at 08:00')
            ->assertDontSee('Repeat Course')
            ->assertDontSee('Upcoming dates')
            ->call('selectNextDateStep', '6m')
            ->assertSee('Add Sun, 20 May at 08:00');
    }

    public function test_other_date_opens_the_sheet_on_the_date_the_card_offers(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-08-01'], '08:00')->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('selectNextDateStep', '6m')
            ->call('openAddDateFromNextDate')
            ->assertSet('addingDate', true)
            ->assertSet('newDate', '2040-02-01')
            ->assertSet('newDateStep', null)
            ->assertSet('newDateTimes', ['08:00']);
    }

    public function test_the_ended_card_counts_the_marks_the_page_passes_in(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-11-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification, 'doneCount' => 2, 'totalCount' => 3])
            ->assertSee('2 of 3 marks done · 67%');
    }

    public function test_adding_the_next_date_puts_an_ended_reminder_back_to_work(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [['date' => '2039-11-20', 'times' => ['18:00', '08:00']]],
        ]);

        $component = Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('addNextDate')
            ->assertSet('undoState.label', '20 Feb added · 2 reminders')
            ->assertSee('Upcoming dates')
            ->assertDontSee('All dates have passed');

        $this->assertSame([
            ['date' => '2039-11-20', 'times' => ['18:00', '08:00']],
            ['date' => '2040-02-20', 'times' => ['08:00', '18:00']],
        ], $notification->fresh()->specific_dates);
        $this->assertFalse($notification->fresh()->isEnded());

        $component->call('undo')->assertSee('All dates have passed');
    }

    public function test_next_date_steps_that_would_still_be_past_are_left_out(): void
    {
        Carbon::setTestNow('2039-11-30 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $recent = Notification::factory()->for($user)->specificDates(['2039-09-10'])->create();
        $long = Notification::factory()->for($user)->specificDates(['2039-01-10'])->create();

        $component = Livewire::actingAs($user)->test(ExactDatesPanel::class, ['notification' => $recent]);
        $this->assertSame(['3m', '6m'], array_keys($component->instance()->nextDateOptions()));
        $component->assertDontSeeHtml("selectNextDateStep('1m')")->assertSee('Add Sat, 10 Dec at 09:00');

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $long])
            ->assertSee('Other date')
            ->assertDontSeeHtml("selectNextDateStep('3m')")
            ->assertDontSeeHtml('wire:click="addNextDate"')
            ->call('addNextDate');

        $this->assertCount(1, $long->fresh()->specific_dates);
    }

    public function test_saving_a_past_or_malformed_date_is_rejected(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        $component = Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate');

        foreach (['2039-07-09', '0002-04-12', 'not-a-date', ''] as $badDate) {
            $component->set('newDate', $badDate)->call('saveNewDate')->assertHasErrors('newDate')->assertSet('addingDate', true);
        }

        $this->assertSame([['date' => '2039-07-20', 'times' => ['09:00']]], $notification->fresh()->specific_dates);
    }

    public function test_a_date_and_time_already_on_the_list_is_flagged_and_not_saved(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::SpecificDates,
            'times' => null,
            'specific_dates' => [['date' => '2039-07-20', 'times' => ['10:30']]],
        ]);

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-07-20')
            ->set('newDateTimes', ['09:00', '10:30'])
            ->assertSee('20 Jul at 10:30 is already on the list.')
            ->assertSeeHtml('aria-invalid="true"')
            ->call('saveNewDate')
            ->assertHasErrors('newDateTimes.1')
            ->assertSet('addingDate', true)
            ->set('newDateTimes', ['09:00'])
            ->assertDontSee('is already on the list')
            ->call('saveNewDate')
            ->assertHasNoErrors();

        $this->assertSame([['date' => '2039-07-20', 'times' => ['09:00', '10:30']]], $notification->fresh()->specific_dates);
    }

    public function test_the_same_time_on_another_date_is_not_a_clash(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'], '10:30')->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDate', '2039-07-21')
            ->set('newDateTimes', ['10:30'])
            ->assertDontSee('is already on the list')
            ->call('saveNewDate')
            ->assertHasNoErrors();

        $this->assertCount(2, $notification->fresh()->specific_dates);
    }

    public function test_saving_with_repeated_or_missing_times_is_rejected(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->set('newDateTimes', ['10:00', '10:00'])
            ->call('saveNewDate')
            ->assertHasErrors('newDateTimes.1')
            ->set('newDateTimes', [])
            ->call('saveNewDate')
            ->assertHasErrors('newDateTimes');

        $this->assertCount(1, $notification->fresh()->specific_dates);
    }

    public function test_add_date_sheet_times_can_be_added_but_never_all_removed(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->call('openAddDate')
            ->call('addNewDateTime')
            ->assertSet('newDateTimes', ['09:00', '10:00'])
            ->call('removeNewDateTime', 0)
            ->assertSet('newDateTimes', ['10:00'])
            ->call('removeNewDateTime', 0)
            ->assertSet('newDateTimes', ['10:00'])
            ->call('closeAddDate')
            ->assertSet('addingDate', false);
    }

    public function test_add_date_sheet_renders_only_while_open_using_the_shared_sheet(): void
    {
        Carbon::setTestNow('2039-07-10 12:00:00');
        $user = User::factory()->create(['timezone' => 'UTC']);
        $notification = Notification::factory()->for($user)->specificDates(['2039-07-20'])->create();

        Livewire::actingAs($user)
            ->test(ExactDatesPanel::class, ['notification' => $notification])
            ->assertDontSee('Add a date')
            ->call('openAddDate')
            ->assertSeeHtml('aria-label="Add a date"')
            ->assertSeeHtml('wire:click="saveNewDate"')
            ->assertSeeHtml('window.scrollLock.acquire()')
            ->assertSeeHtml('onGrabStart($event)')
            ->assertSeeHtml('max-h-[calc(100%-max(28px,env(safe-area-inset-top)))]')
            ->assertDontSee('Discard this reminder?')
            ->call('closeAddDate')
            ->assertDontSee('Add a date');
    }
}
