@php
    $tz = auth()->user()->timezone ?? 'UTC';
    $rangeStart = $notification->starts_at ?? $notification->created_at;
    $endedRangeLine = $notification->frequency_label;

    if ($notification->ends_at) {
        $endedRangeLine .= ' · '.__(':start – :end (:count days)', [
            'start' => $rangeStart->translatedFormat('j M'),
            'end' => $notification->ends_at->translatedFormat('j M Y'),
            'count' => $rangeStart->diffInDays($notification->ends_at) + 1,
        ]);
    }

    $repeatEndDate = $this->repeatCourseEndDate();
    $repeatPreview = $repeatEndDate
        ? __(':start – :end, same times', [
            'start' => now()->startOfDay()->translatedFormat('j M'),
            'end' => $repeatEndDate->translatedFormat('j M'),
        ])
        : __('Starts today, same times');
@endphp
{{-- A course that is over: how it went, and ways to start it again --}}
@include('livewire.schedule-panels.partials.completion-summary', ['rangeLine' => $endedRangeLine])

<div class="rounded-card bg-white border border-border p-4">
    <p class="mb-2.5 text-[12px] font-semibold uppercase tracking-label text-text-tertiary">{{ __('Start again') }}</p>
    <div class="space-y-2">
        <button type="button" wire:click="repeatCourse" wire:loading.attr="disabled" wire:target="repeatCourse"
                class="w-full p-3.5 rounded-field bg-brand text-left disabled:opacity-50">
            <span class="block text-[15px] font-semibold text-white">{{ __('Repeat Course') }}</span>
            <span class="block mt-0.5 text-[13px] text-white/75">{{ __('New copy · :preview', ['preview' => $repeatPreview]) }}</span>
        </button>
        <a href="{{ route('notifications.edit', $notification) }}?expand=more&back={{ urlencode(route('notifications.show', $notification).'?back='.urlencode($backUrl)) }}"
           class="block w-full p-3.5 rounded-field bg-white border border-border">
            <span class="block text-[15px] font-semibold text-ink">{{ __('Extend Dates') }}</span>
            <span class="block mt-0.5 text-[13px] text-text-tertiary">{{ __('Pick a new end date for this one') }}</span>
        </a>
    </div>
    <p class="mt-2.5 text-[12px] leading-normal text-text-quaternary">{{ __('Nothing is sent for an ended reminder. Its history stays.') }}</p>
</div>
