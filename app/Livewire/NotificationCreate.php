<?php

namespace App\Livewire;

use App\Enums\ScheduleType;
use App\Livewire\Concerns\HasScheduleFields;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app')]
class NotificationCreate extends Component
{
    use HasScheduleFields;

    public string $name = '';

    public string $description = '';

    public string $backUrl = '';

    public ?int $reminderInterval = null;

    public bool $embedded = false;

    /** @var array<string, array<string, mixed>> */
    private const TEMPLATES = [
        'vitamins' => [
            'name' => 'Vitamins',
            'schedule_type' => ScheduleType::EveryDay,
            'times' => ['08:00'],
        ],
        'water' => [
            'name' => 'Water the plants',
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_unit' => 'days',
            'cyclical_value' => 3,
            'times' => ['19:00'],
        ],
        'rent' => [
            'name' => 'Pay rent',
            'schedule_type' => ScheduleType::Cyclical,
            'cyclical_unit' => 'months',
            'cyclical_month_type' => 'each',
            'cyclical_month_days' => [1],
            'times' => ['10:00'],
        ],
    ];

    public function mount(?string $template = null): void
    {
        $back = request()->query('back', '');
        $this->backUrl = ($back && str_starts_with($back, url('/'))) ? $back : route('notifications.index');

        $template = self::TEMPLATES[$template ?? request()->query('template', '')] ?? null;
        if ($template) {
            $this->name = __($template['name']);
            $this->schedule_type = $template['schedule_type']->value;
            $this->times = $template['times'];
            $this->cyclical_unit = $template['cyclical_unit'] ?? $this->cyclical_unit;
            $this->cyclical_value = $template['cyclical_value'] ?? $this->cyclical_value;
            $this->cyclical_month_type = $template['cyclical_month_type'] ?? $this->cyclical_month_type;
            $this->cyclical_month_days = $template['cyclical_month_days'] ?? $this->cyclical_month_days;
        }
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
        $this->starts_at = $this->starts_at ?: null;
        $this->ends_at = $this->ends_at ?: null;

        $validated = $this->validateScheduleForm();

        $validated = $this->scheduleAttributes($validated);

        $notification = Auth::user()->reminders()->create($validated);

        if ($this->embedded) {
            $this->dispatch('reminder-created', id: $notification->id, name: $notification->name);

            return;
        }

        session()->flash('success', __('Reminder created.'));
        session()->flash('createdReminder', ['id' => $notification->id, 'name' => $notification->name]);

        $this->redirect(route('notifications.index'));
    }

    public function render(): View
    {
        return view('livewire.notification-create');
    }
}
