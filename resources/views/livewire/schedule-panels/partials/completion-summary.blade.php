{{-- How an ended schedule went: marks done, with a bar, over the line that describes its run --}}
@php
    $completionPercent = $totalCount > 0 ? (int) round($doneCount / $totalCount * 100) : 0;
@endphp
<div class="rounded-card bg-white border border-border p-4">
    <p class="text-[15px] font-semibold text-ink">
        @if($totalCount > 0)
            {{ __(':count of :total marks done · :percent%', ['count' => $doneCount, 'total' => $totalCount, 'percent' => $completionPercent]) }}
        @else
            {{ __('No marks were recorded.') }}
        @endif
    </p>
    @if($totalCount > 0)
        <div class="mt-2.5 h-1.5 rounded-full bg-fill overflow-hidden">
            <div class="h-full rounded-full bg-success" style="width: {{ $completionPercent }}%"></div>
        </div>
    @endif
    <p class="mt-2.5 text-[14px] text-text-secondary">{{ $rangeLine }}</p>
</div>
