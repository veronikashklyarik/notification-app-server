<div class="space-y-3.5">
    @if($ended)
        @include('livewire.schedule-panels.partials.course-ended')
    @else
        <div class="rounded-card bg-white border border-border p-4">
            @include('livewire.schedule-panels.partials.schedule-summary')

            <div class="mt-3.5 pt-3.5 border-t border-border-light">
                <p class="text-[12px] font-semibold uppercase tracking-label text-text-tertiary">{{ __('Next up') }}</p>
                @if(! $notification->is_active)
                    <p class="mt-2 text-[14px] text-text-tertiary">{{ __('Paused — turn notifications on to schedule the next ones.') }}</p>
                @elseif($upcomingGroups->isNotEmpty())
                    <div class="mt-2 space-y-1.5">
                        @foreach($upcomingGroups as $group)
                            <div class="flex items-center justify-between">
                                <span class="text-[14px] font-semibold text-ink">{{ $group['label'] }}</span>
                                <span class="text-[14px] tabular-nums text-text-secondary">{{ $group['times'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="mt-2 text-[14px] text-text-tertiary">{{ __('Nothing scheduled — this one is marked by hand.') }}</p>
                @endif
            </div>
        </div>
    @endif
</div>
