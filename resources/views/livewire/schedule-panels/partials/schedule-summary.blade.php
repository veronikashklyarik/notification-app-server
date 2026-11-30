@php
    $rangeStart = $notification->starts_at ?? $notification->created_at;
@endphp
<p class="text-[12px] font-semibold uppercase tracking-label text-text-tertiary">{{ __('Schedule') }}</p>
<p class="mt-1.5 text-[16px] font-semibold text-ink">{{ $notification->frequency_label }}</p>
<p class="mt-1 text-[14px] text-text-secondary">
    @if($notification->ends_at)
        {{ __('Since :start to :end', ['start' => $rangeStart->translatedFormat('j M Y'), 'end' => $notification->ends_at->translatedFormat('j M Y')]) }}
    @else
        {{ __('Since :start · no end date', ['start' => $rangeStart->translatedFormat('j M Y')]) }}
    @endif
</p>
