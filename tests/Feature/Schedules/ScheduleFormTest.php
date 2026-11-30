<?php

namespace Tests\Feature\Schedules;

use App\Enums\ScheduleType;
use App\Livewire\NotificationCreate;
use App\Livewire\NotificationEdit;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ScheduleFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_how_often_lists_every_offered_type_but_not_every_few_days(): void
    {
        $component = Livewire::actingAs(User::factory()->create())->test(NotificationCreate::class);

        foreach ([ScheduleType::EveryDay, ScheduleType::WeekDays, ScheduleType::Cyclical, ScheduleType::SpecificDates, ScheduleType::AsNeeded] as $type) {
            $component->assertSeeHtml("\$set('schedule_type', '{$type->value}')");
        }

        $component->assertDontSeeHtml("\$set('schedule_type', '".ScheduleType::EveryNDays->value."')");
    }

    public function test_exact_dates_have_no_shared_times_and_no_start_or_end(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('schedule_type', ScheduleType::SpecificDates->value)
            ->assertSee(__('Which dates'))
            ->assertDontSee(__('It notifies at every time in the list.'))
            ->assertDontSee(__('Blank = forever'));
    }

    public function test_every_day_has_shared_times_and_a_start_and_end(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('schedule_type', ScheduleType::EveryDay->value)
            ->assertSee(__('At what times'))
            ->assertSee(__('It notifies at every time in the list.'))
            ->assertSee(__('Blank = forever'));
    }

    public function test_no_schedule_has_nothing_to_set_up(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('schedule_type', ScheduleType::AsNeeded->value)
            ->assertDontSee(__('More options'))
            ->assertDontSee(__('It notifies at every time in the list.'));
    }

    public function test_week_days_are_saved_without_the_shared_times(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(NotificationCreate::class)
            ->set('name', 'Gym')
            ->set('schedule_type', ScheduleType::WeekDays->value)
            ->set('week_days', [['day' => 1, 'times' => ['18:00']]])
            ->call('save')
            ->assertHasNoErrors();

        $notification = $user->reminders()->sole();
        $this->assertNull($notification->times);
        $this->assertSame([['day' => 1, 'times' => ['18:00']]], $notification->week_days);
    }

    public function test_exact_dates_need_at_least_one_date(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Dentist')
            ->set('schedule_type', ScheduleType::SpecificDates->value)
            ->call('save')
            ->assertHasErrors(['specific_dates' => 'required']);
    }

    public function test_an_every_few_days_reminder_still_saves_from_the_edit_sheet(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::EveryNDays,
            'every_n_days' => 3,
            'times' => ['09:00'],
        ]);

        $component = Livewire::actingAs($user)
            ->test(NotificationEdit::class, ['notification' => $notification])
            ->assertSee(__('At what times'));

        $this->assertContains('required', $component->instance()->rules()['every_n_days']);

        $component->set('every_n_days', 0)
            ->call('save')
            ->assertHasErrors(['every_n_days' => 'min']);

        $component->set('every_n_days', 4)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(4, $notification->fresh()->every_n_days);
    }

    public function test_every_few_days_preview_names_the_interval_and_times(): void
    {
        $user = User::factory()->create();
        $notification = Notification::factory()->for($user)->create([
            'schedule_type' => ScheduleType::EveryNDays,
            'every_n_days' => 3,
            'times' => ['09:00'],
            'reminder_interval' => null,
        ]);

        Livewire::actingAs($user)
            ->test(NotificationEdit::class, ['notification' => $notification])
            ->assertSet('scheduleDescription', 'Every 3 days at 09:00.');
    }

    public function test_a_monthly_cycle_without_days_says_so_at_the_day_grid(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Pay rent')
            ->set('schedule_type', ScheduleType::Cyclical->value)
            ->set('cyclical_unit', 'months')
            ->set('cyclical_month_type', 'each')
            ->set('cyclical_month_days', [])
            ->call('save')
            ->assertHasErrors(['cyclical_month_days' => 'required'])
            ->assertSee(__('Pick at least one day of the month.'))
            ->assertSeeHtml('border-danger-tint-border');
    }

    public function test_a_yearly_cycle_without_months_says_so(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Car insurance')
            ->set('schedule_type', ScheduleType::Cyclical->value)
            ->set('cyclical_unit', 'years')
            ->set('cyclical_year_months', [])
            ->call('save')
            ->assertHasErrors(['cyclical_year_months' => 'required'])
            ->assertSee(__('Pick at least one month.'));
    }

    public function test_an_on_off_cycle_without_off_days_says_so_under_the_field(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Pill course')
            ->set('schedule_type', ScheduleType::Cyclical->value)
            ->set('cyclical_unit', 'days')
            ->set('cyclical_use_for', 21)
            ->set('cyclical_pause_for', null)
            ->call('save')
            ->assertHasErrors(['cyclical_pause_for' => 'required'])
            ->assertSee(__('Enter how many days it’s off.'));
    }

    public function test_a_missing_name_leaves_the_type_card_unhighlighted(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('schedule_type', ScheduleType::EveryDay->value)
            ->call('save')
            ->assertHasErrors(['name'])
            ->assertDontSeeHtml('border-danger-tint-border');
    }

    public function test_picking_a_month_day_clears_its_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Pay rent')
            ->set('schedule_type', ScheduleType::Cyclical->value)
            ->set('cyclical_unit', 'months')
            ->set('cyclical_month_days', [])
            ->call('save')
            ->assertHasErrors(['cyclical_month_days'])
            ->set('cyclical_month_days', [5])
            ->assertHasNoErrors()
            ->assertDontSee(__('Pick at least one day of the month.'));
    }

    public function test_picking_a_month_clears_its_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Car insurance')
            ->set('schedule_type', ScheduleType::Cyclical->value)
            ->set('cyclical_unit', 'years')
            ->call('save')
            ->assertHasErrors(['cyclical_year_months'])
            ->set('cyclical_year_months', [3])
            ->assertHasNoErrors();
    }

    public function test_picking_a_week_day_clears_its_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Gym')
            ->set('schedule_type', ScheduleType::WeekDays->value)
            ->set('week_days', [])
            ->call('save')
            ->assertHasErrors(['week_days'])
            ->call('toggleWeekDay', 2)
            ->assertHasNoErrors();
    }

    public function test_adding_a_date_clears_its_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('name', 'Dentist')
            ->set('schedule_type', ScheduleType::SpecificDates->value)
            ->call('save')
            ->assertHasErrors(['specific_dates'])
            ->call('addSpecificDate', now()->addDays(3)->format('Y-m-d'))
            ->assertHasNoErrors();
    }

    public function test_switching_type_drops_the_other_types_errors_but_keeps_the_name_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(NotificationCreate::class)
            ->set('schedule_type', ScheduleType::SpecificDates->value)
            ->call('save')
            ->assertHasErrors(['name', 'specific_dates'])
            ->set('schedule_type', ScheduleType::EveryDay->value)
            ->assertHasErrors(['name'])
            ->assertHasNoErrors(['specific_dates']);
    }
}
