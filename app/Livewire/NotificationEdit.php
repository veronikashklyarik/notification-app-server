<?php

namespace App\Livewire;

use App\Livewire\Concerns\HasScheduleFields;
use App\Models\Notification;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class NotificationEdit extends Component
{
    use AuthorizesRequests;
    use HasScheduleFields;

    public Notification $notification;

    public string $name = '';

    public string $description = '';

    public string $backUrl = '';

    public ?int $reminderInterval = null;

    public bool $expandMore = false;

    public bool $embedded = false;

    public function mount(Notification $notification): void
    {
        $this->authorize('update', $notification);

        $this->notification = $notification;
        $back = request()->query('back', '');
        $this->backUrl = ($back && str_starts_with($back, url('/'))) ? $back : route('notifications.show', $notification);
        $this->expandMore = request()->query('expand') === 'more';
        $this->name = $notification->name;
        $this->description = $notification->description ?? '';
        $this->schedule_type = $notification->schedule_type->value;
        $this->week_days = $notification->week_days ?? [];
        $this->detectWeekDaysMode();
        $this->specific_dates = $notification->specific_dates ?? [];
        $this->every_n_days = $notification->every_n_days ?? 2;
        $this->cyclical_value = $notification->cyclical_value ?? 1;
        $this->cyclical_unit = $notification->cyclical_unit ?? 'days';
        $this->cyclical_week_days = $notification->cyclical_week_days ?? [];
        $this->cyclical_month_type = $notification->cyclical_month_type ?? 'each';
        $this->cyclical_month_days = $notification->cyclical_month_days ?? [];
        $this->cyclical_month_position = $notification->cyclical_month_position ?? 'first';
        $this->cyclical_month_weekday = $notification->cyclical_month_weekday ?? 1;
        $this->cyclical_year_months = $notification->cyclical_year_months ?? [];
        $this->cyclical_year_day = $notification->cyclical_year_day;
        $this->cyclical_year_use_weekday = $notification->cyclical_year_use_weekday ?? false;
        $this->cyclical_use_for = $notification->cyclical_use_for;
        $this->cyclical_on_off = $notification->cyclical_unit === 'days' && (bool) $notification->cyclical_use_for;
        $this->cyclical_pause_for = $notification->cyclical_pause_for;
        $this->times = $notification->times ?? ['08:00'];
        $this->starts_at = $notification->starts_at?->format('Y-m-d');
        $this->ends_at = $notification->ends_at?->format('Y-m-d');
        $this->is_active = $notification->is_active;
        $this->reminderInterval = $notification->reminder_interval;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->scheduleRules();
    }

    public function closeEmbedded(): void
    {
        $this->dispatch('sheet-closed');
    }

    public function save(): void
    {
        $this->authorize('update', $this->notification);

        $this->starts_at = $this->starts_at ?: null;
        $this->ends_at = $this->ends_at ?: null;

        $validated = $this->validateScheduleForm();

        $validated = $this->scheduleAttributes($validated);

        $this->notification->update($validated);

        if ($this->embedded) {
            $this->dispatch('reminder-updated', id: $this->notification->id, name: $this->notification->name);

            return;
        }

        session()->flash('success', __('Reminder updated.'));

        $this->redirect($this->backUrl);
    }

    public function render(): View
    {
        return view('livewire.notification-edit');
    }
}
