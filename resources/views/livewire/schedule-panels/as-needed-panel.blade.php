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
                @else
                    <button type="button" wire:click="markNow" wire:loading.attr="disabled" wire:target="markNow"
                            class="mt-2 w-full h-11 rounded-field bg-brand text-[14px] font-semibold text-white disabled:opacity-50">
                        {{ __('Mark now') }}
                    </button>
                @endif
            </div>
        </div>
    @endif

    <x-undo-bar on-undo="$wire.undo()" bottom="bottom-[calc(22px+env(safe-area-inset-bottom))]" />
</div>
