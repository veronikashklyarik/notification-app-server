<div class="space-y-3.5">
    {{-- Exact dates that have all passed: one tap adds the next date and puts the reminder back to work --}}
    @if($ended)
        @php
            $nextDateOptions = $this->nextDateOptions();
            $nextDateStep = $this->selectedNextDateStep();
            $nextDateTimes = $this->lastDateTimes();
            $listedDates = collect($notification->specific_dates ?? [])->pluck('date')->filter()->unique()->sort()->values();
            $datesRangeLine = trans_choice(':count date · :start – :end|:count dates · :start – :end', $listedDates->count(), [
                'count' => $listedDates->count(),
                'start' => \Illuminate\Support\Carbon::parse($listedDates->first())->translatedFormat('j M'),
                'end' => \Illuminate\Support\Carbon::parse($listedDates->last())->translatedFormat('j M Y'),
            ]);
        @endphp
        @include('livewire.schedule-panels.partials.completion-summary', ['rangeLine' => $datesRangeLine])

        <div class="rounded-card bg-white border border-border p-4">
            <p class="text-[17px] font-bold text-ink">{{ __('All dates have passed') }}</p>
            <p class="mt-1 text-[14px] leading-normal text-text-secondary">{{ __('Add the next date and Notifyr starts reminding again.') }}</p>
            <p class="mt-4 mb-1.5 px-1 text-[12px] font-semibold uppercase tracking-label text-text-tertiary">
                {{ __('After the last date (:date)', ['date' => $notification->lastScheduledDay()?->translatedFormat('j M') ?? '']) }}
            </p>
            <div class="flex flex-wrap gap-2">
                @foreach($nextDateOptions as $step => $optionDate)
                    <button type="button" wire:click="selectNextDateStep('{{ $step }}')"
                            class="h-9 px-3 rounded-chip border text-[14px] font-semibold {{ $nextDateStep === $step ? 'bg-ink border-ink text-white' : 'bg-white border-border text-text-secondary' }}">
                        {{ __($this::NEXT_DATE_STEPS[$step]) }}
                    </button>
                @endforeach
                <button type="button" wire:click="openAddDateFromNextDate" wire:loading.attr="disabled" wire:target="openAddDateFromNextDate"
                        class="h-9 px-3 rounded-chip border bg-white border-border text-[14px] font-semibold text-text-secondary disabled:opacity-50">
                    {{ __('Other date') }}
                </button>
            </div>
            @if($nextDateStep !== null)
                <button type="button" wire:click="addNextDate" wire:loading.attr="disabled" wire:target="addNextDate"
                        class="mt-3.5 w-full h-[50px] rounded-field bg-brand text-[15px] font-semibold text-white disabled:opacity-50">
                    {{ __('Add :date at :times', ['date' => $nextDateOptions[$nextDateStep]->translatedFormat('D, j M'), 'times' => implode(', ', $nextDateTimes)]) }}
                </button>
            @endif
        </div>
    @else
        {{-- The dates themselves, with a quick way to add one --}}
        @php
            $tz = auth()->user()->timezone ?? 'UTC';
            $todayInTz = now($tz)->startOfDay();
        @endphp
        <div class="rounded-card bg-white border border-border overflow-hidden">
            <div class="flex items-baseline justify-between px-4 pt-4 pb-1.5">
                <p class="text-[12px] font-semibold uppercase tracking-label text-text-tertiary">{{ __('Upcoming dates') }}</p>
                <p class="text-[13px] text-text-tertiary tabular-nums">{{ count($this->upcomingDates) }}</p>
            </div>
            @forelse($this->upcomingDates as $entry)
                @php
                    $daysAway = (int) $todayInTz->diffInDays($entry['date']->copy()->shiftTimezone($tz));
                    $justAdded = $entry['date']->format('Y-m-d') === $justAddedDate;
                @endphp
                @php $dateKey = $entry['date']->format('Y-m-d'); @endphp
                {{-- Swiped left (mobile layout) it shows Remove, like the cards in Reminders; the desktop layout gets a × button.
                     A just-added row is keyed by the add, so it's a fresh element that runs its highlight again. --}}
                <div class="relative overflow-hidden select-none md:select-auto {{ $loop->first ? '' : 'border-t border-border-light' }}"
                     wire:key="upcoming-date-{{ $dateKey }}{{ $justAdded ? '-added-'.$justAddedSerial : '' }}"
                     x-data="{
                         tx: 0,
                         open: false,
                         dragging: false,
                         startX: 0,
                         startY: 0,
                         snapWidth: 96,
                         isSwipeEnabled() {
                             return ! window.matchMedia('(min-width: 768px)').matches;
                         },
                         onStart(x, y) {
                             if (! this.isSwipeEnabled()) return;
                             this.startX = x;
                             this.startY = y;
                             this.dragging = true;
                             $dispatch('swipe-reset', { except: 'date-{{ $dateKey }}' });
                         },
                         onMove(x, y, e) {
                             if (! this.dragging) return;
                             let dx = x - this.startX;
                             let dy = y - this.startY;
                             if (Math.abs(dy) > Math.abs(dx) + 5) { this.dragging = false; return; }
                             if (e.cancelable) e.preventDefault();
                             let base = this.open ? -this.snapWidth : 0;
                             this.tx = Math.min(0, Math.max(-this.snapWidth, base + dx));
                         },
                         onEnd() {
                             if (! this.dragging) return;
                             this.dragging = false;
                             this.open = this.tx < -40;
                             this.tx = this.open ? -this.snapWidth : 0;
                         },
                         close() {
                             this.tx = 0;
                             this.open = false;
                         },
                     }"
                     x-init="$el.addEventListener('touchmove', (e) => onMove(e.touches[0].clientX, e.touches[0].clientY, e), { passive: false })"
                     @touchstart="onStart($event.touches[0].clientX, $event.touches[0].clientY)"
                     @touchend="onEnd()"
                     @mousedown="onStart($event.clientX, $event.clientY)"
                     @mousemove.window="onMove($event.clientX, $event.clientY, $event)"
                     @mouseup.window="onEnd()"
                     @resize.window="if (! isSwipeEnabled()) close()"
                     @swipe-reset.window="if ($event.detail.except !== 'date-{{ $dateKey }}') close()">
                    <button type="button" wire:click="removeUpcomingDate('{{ $dateKey }}')" wire:loading.attr="disabled" wire:target="removeUpcomingDate('{{ $dateKey }}')"
                            class="md:hidden absolute right-0 top-0 bottom-0 w-[96px] flex items-center justify-center bg-danger-tint text-[14px] font-semibold text-danger"
                            x-show="tx < 0" @click.stop>
                        {{ __('Remove') }}
                    </button>
                    <div class="relative flex items-center gap-2.5 min-h-[52px] px-4 py-2 transition-colors duration-700 {{ $justAdded ? '' : 'bg-white' }}"
                         :style="`transform: translateX(${tx}px); transition: ${dragging ? 'none' : 'transform .25s ease, background-color .7s'}`"
                         @if($justAdded) x-data="{ fresh: true }" x-init="setTimeout(() => fresh = false, 2500)" :class="fresh ? 'bg-indigo-tint' : 'bg-white'" @endif>
                        <p class="flex-1 min-w-0 text-[15px] font-semibold text-ink">
                            {{ $entry['date']->translatedFormat('D, j M') }}
                            @if($justAdded)
                                <span x-show="fresh" class="block text-[13px] font-normal text-brand">{{ __('Just added') }}</span>
                            @endif
                            @if($loop->first)
                                <span @if($justAdded) x-show="! fresh" @endif class="block text-[13px] font-normal text-text-tertiary">
                                    @if($daysAway === 0)
                                        {{ __('Today') }}
                                    @elseif($daysAway === 1)
                                        {{ __('Tomorrow') }}
                                    @else
                                        {{ trans_choice('in :count day|in :count days', $daysAway, ['count' => $daysAway]) }}
                                    @endif
                                </span>
                            @endif
                        </p>
                        <div class="flex flex-wrap justify-end gap-1.5">
                            @foreach($entry['times'] as $time)
                                <span class="h-[30px] px-2.5 rounded-pill flex items-center text-[14px] font-semibold tabular-nums text-ink transition-colors duration-700 {{ $justAdded ? '' : 'bg-fill' }}" @if($justAdded) :class="fresh ? 'bg-white' : 'bg-fill'" @endif>{{ $time }}</span>
                            @endforeach
                        </div>
                        <button type="button" wire:click="removeUpcomingDate('{{ $dateKey }}')" wire:loading.attr="disabled" wire:target="removeUpcomingDate('{{ $dateKey }}')"
                                class="hidden md:flex w-8 h-8 shrink-0 rounded-full items-center justify-center text-text-tertiary hover:text-danger"
                                aria-label="{{ __('Remove :date', ['date' => $entry['date']->translatedFormat('j M')]) }}">
                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" stroke-linecap="round">
                                <path d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
            @empty
                <p class="px-4 pb-3 text-[14px] text-text-tertiary">{{ __('No upcoming dates.') }}</p>
            @endforelse
            <button type="button" wire:click="openAddDate" wire:loading.attr="disabled" wire:target="openAddDate"
                    class="w-full flex items-center gap-2.5 min-h-[52px] px-4 border-t border-border-light text-left text-[15px] font-semibold text-brand disabled:opacity-50">
                <span class="w-[26px] h-[26px] rounded-full bg-indigo-tint flex items-center justify-center text-[18px] leading-none" aria-hidden="true">+</span>
                {{ __('Add date') }}
            </button>
        </div>
        @if(count($this->upcomingDates) > 0 && count($this->upcomingDates) <= 3)
            <p class="md:hidden -mt-1.5 px-1 text-[13px] text-text-tertiary">{{ __('Swipe a date left to remove it.') }}</p>
        @endif
    @endif

    @if($addingDate)
        @include('livewire.partials.add-date-sheet')
    @endif

    <x-undo-bar on-undo="$wire.undo()" bottom="bottom-[calc(22px+env(safe-area-inset-bottom))]" />
</div>
