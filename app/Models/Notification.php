<?php

namespace App\Models;

use App\Enums\EventStatus;
use App\Enums\ScheduleType;
use App\Schedules\Schedule;
use App\Services\NotificationEventService;
use Database\Factories\NotificationFactory;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property string|null $description
 * @property ScheduleType $schedule_type
 * @property array<array{day: int, times: array<int, string>}>|null $week_days
 * @property array<array{date: string, times: array<int, string>}>|null $specific_dates
 * @property int|null $every_n_days
 * @property int|null $cyclical_value
 * @property string|null $cyclical_unit
 * @property array<int>|null $cyclical_week_days
 * @property string|null $cyclical_month_type
 * @property array<int>|null $cyclical_month_days
 * @property string|null $cyclical_month_position
 * @property int|null $cyclical_month_weekday
 * @property array<int>|null $cyclical_year_months
 * @property int|null $cyclical_year_day
 * @property bool $cyclical_year_use_weekday
 * @property int|null $cyclical_use_for
 * @property int|null $cyclical_pause_for
 * @property array<int, string>|null $times
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 * @property int|null $reminder_interval
 */
#[Fillable([
    'user_id',
    'name',
    'description',
    'schedule_type',
    'week_days',
    'specific_dates',
    'every_n_days',
    'cyclical_value',
    'cyclical_unit',
    'cyclical_week_days',
    'cyclical_month_type',
    'cyclical_month_days',
    'cyclical_month_position',
    'cyclical_month_weekday',
    'cyclical_year_months',
    'cyclical_year_day',
    'cyclical_year_use_weekday',
    'cyclical_use_for',
    'cyclical_pause_for',
    'times',
    'starts_at',
    'ends_at',
    'is_active',
    'reminder_interval',
])]
class Notification extends Model
{
    /** @use HasFactory<NotificationFactory> */
    use HasFactory, MassPrunable, SoftDeletes;

    /** @var array<int, string> */
    public const array REMINDER_INTERVALS = [
        15 => 'Every 15 minutes',
        30 => 'Every 30 minutes',
        60 => 'Every hour',
        120 => 'Every 2 hours',
        240 => 'Every 4 hours',
        480 => 'Every 8 hours',
        1440 => 'Every 24 hours',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'schedule_type' => ScheduleType::class,
            'week_days' => 'array',
            'specific_dates' => 'array',
            'cyclical_week_days' => 'array',
            'cyclical_month_days' => 'array',
            'cyclical_month_weekday' => 'integer',
            'cyclical_year_months' => 'array',
            'cyclical_year_day' => 'integer',
            'cyclical_year_use_weekday' => 'boolean',
            'cyclical_use_for' => 'integer',
            'cyclical_pause_for' => 'integer',
            'times' => 'array',
            'starts_at' => 'date',
            'ends_at' => 'date',
            'is_active' => 'boolean',
            'every_n_days' => 'integer',
            'cyclical_value' => 'integer',
            'reminder_interval' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Notification $notification) {
            $userTimezone = $notification->user?->timezone
                ?? auth()->user()?->timezone
                ?? 'UTC';

            if ($notification->isDirty('starts_at') && $notification->starts_at) {
                $notification->starts_at = Carbon::parse($notification->starts_at, $userTimezone)
                    ->startOfDay()
                    ->utc();
            }

            if ($notification->isDirty('ends_at') && $notification->ends_at) {
                $notification->ends_at = Carbon::parse($notification->ends_at, $userTimezone)
                    ->endOfDay()
                    ->utc();
            }
        });

        static::saved(function (Notification $notification) {
            $scheduleFields = ['starts_at', 'ends_at', 'times', 'schedule_type', 'week_days', 'specific_dates', 'is_active', 'every_n_days', 'cyclical_value', 'cyclical_unit', 'cyclical_week_days', 'cyclical_month_type', 'cyclical_month_days', 'cyclical_month_position', 'cyclical_month_weekday', 'cyclical_year_months', 'cyclical_year_day', 'cyclical_year_use_weekday', 'cyclical_use_for', 'cyclical_pause_for'];

            if ($notification->wasChanged($scheduleFields) || $notification->wasRecentlyCreated) {
                app(NotificationEventService::class)->regenerateEvents($notification);
            }
        });

        static::deleting(function (Notification $notification) {
            if (method_exists($notification, 'isForceDeleting') && ! $notification->isForceDeleting()) {
                $notification->events()->update(['notification_id' => null]);
            }
        });
    }

    /**
     * Determine if the notification's schedule has ended.
     */
    public function isEnded(): bool
    {
        return $this->is_active && $this->lastOccurrence()?->isPast() === true;
    }

    /**
     * The day the schedule runs out, in the user's timezone, or null when it has no end.
     */
    public function lastScheduledDay(): ?Carbon
    {
        return $this->lastOccurrence()?->startOfDay();
    }

    /**
     * The last moment the schedule notifies, in the user's timezone.
     */
    public function lastOccurrence(): ?Carbon
    {
        return $this->schedule()->lastOccurrence($this, Auth::user()?->timezone ?? 'UTC');
    }

    public function schedule(): Schedule
    {
        return $this->schedule_type->schedule();
    }

    public function prunable(): Builder
    {
        return self::onlyTrashed()->where('deleted_at', '<=', now()->subMonth());
    }

    /**
     * Get the user that owns the notification.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the events for this notification.
     *
     * @return HasMany<NotificationEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(NotificationEvent::class);
    }

    /**
     * Get the next pending event for this notification.
     */
    public function getNextEventAttribute(): ?NotificationEvent
    {
        return $this->events()
            ->where('status', EventStatus::Pending)
            ->where('scheduled_at', '>', now())
            ->orderBy('scheduled_at')
            ->first();
    }

    /**
     * Get a human-readable description of the schedule including times.
     */
    public function getFrequencyLabelAttribute(): string
    {
        return $this->schedule()->frequencyLabel($this);
    }
}
