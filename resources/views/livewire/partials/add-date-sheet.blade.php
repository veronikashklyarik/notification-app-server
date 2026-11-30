@php
    $stepBase = $this->dateStepBase();
    $newDateLabel = preg_match('/^[1-9]\d{3}-\d{2}-\d{2}$/', $newDate)
        ? \Illuminate\Support\Carbon::createFromFormat('!Y-m-d', $newDate)->translatedFormat('D, j M Y')
        : __('Pick a date');
    $listedTimes = $this->listedNewDateTimes();
    $timeCounts = array_count_values($newDateTimes);
    $hasClash = $listedTimes !== [] || max($timeCounts ?: [0]) > 1;
@endphp
{{-- "Add a date" on an Exact dates reminder: a small sheet over the detail page, saved straight away --}}
<div x-data="{ open: $wire.entangle('addingDate') }" x-show="open" x-cloak
     @keydown.escape.window="if (open) { $wire.closeAddDate() }"
     class="fixed inset-0 z-[55]">
    <div x-show="open"
         x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="absolute inset-0" style="background: rgba(16,20,40,0.45)" wire:click="closeAddDate"></div>

    <div x-show="open"
         x-transition:enter="transition ease-out duration-300" x-transition:enter-start="translate-y-full md:translate-y-0 md:opacity-0" x-transition:enter-end="translate-y-0 md:opacity-100"
         x-transition:leave="transition ease-in duration-200" x-transition:leave-start="translate-y-0 md:opacity-100" x-transition:leave-end="translate-y-full md:translate-y-0 md:opacity-0"
         role="dialog" aria-modal="true" aria-label="{{ __('Add a date') }}"
         class="absolute left-0 right-0 bottom-0 bg-canvas rounded-t-sheet shadow-sheet
                md:inset-0 md:m-auto md:w-full md:max-w-[440px] md:h-fit md:rounded-sheet">
        <div class="md:hidden pt-2.5 pb-1 flex justify-center">
            <div class="w-[38px] h-[5px] rounded-full bg-border-dashed"></div>
        </div>

        <div class="flex items-center justify-between px-5 py-2">
            <button type="button" wire:click="closeAddDate" class="w-11 h-11 rounded-full bg-avatar-bg flex items-center justify-center" aria-label="{{ __('Cancel') }}">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" stroke-linecap="round">
                    <path d="M6 18L18 6M6 6l12 12" />
                </svg>
            </button>
            <span class="text-[16px] font-semibold text-ink">{{ __('Add a date') }}</span>
            <button type="button" wire:click="saveNewDate" wire:loading.attr="disabled" wire:target="saveNewDate" @disabled($hasClash)
                    class="w-11 h-11 rounded-full bg-brand flex items-center justify-center disabled:opacity-40" aria-label="{{ __('Add') }}">
                <svg class="w-[18px] h-[18px]" fill="none" viewBox="0 0 24 24" stroke-width="2.4" stroke="white" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4.5 12.75l6 6 9-13.5" />
                </svg>
            </button>
        </div>

        <div class="px-5 pt-4 pb-[calc(34px+env(safe-area-inset-bottom))] flex flex-col gap-4">
            <div>
                <p class="mb-1.5 px-1 text-[12px] font-semibold uppercase tracking-label text-text-tertiary">
                    {{ $this->dateStepBaseIsLastDate() ? __('After the last date (:date)', ['date' => $stepBase->translatedFormat('j M')]) : __('From today') }}
                </p>
                <div class="grid grid-cols-4 gap-1.5">
                    @foreach($this::DATE_STEPS as $step => $stepLabel)
                        <button type="button" wire:click="applyDateStep('{{ $step }}')"
                                class="h-9 px-1 rounded-chip border text-[14px] font-semibold whitespace-nowrap {{ $newDateStep === $step ? 'bg-ink border-ink text-white' : 'bg-white border-border text-text-secondary' }}">
                            {{ __($stepLabel) }}
                        </button>
                    @endforeach
                </div>
            </div>

            <div>
                <p class="mb-1.5 px-1 text-[12px] font-semibold uppercase tracking-label text-text-tertiary">{{ __('Date') }}</p>
                <div class="relative h-12 px-3.5 rounded-control bg-white border flex items-center justify-between {{ $errors->has('newDate') ? 'border-danger bg-danger-tint' : 'border-border' }}">
                    <span class="text-[15px] font-semibold text-ink">{{ $newDateLabel }}</span>
                    <span class="text-[18px] text-text-quaternary" aria-hidden="true">›</span>
                    <input type="date" wire:model.live.change="newDate" min="{{ $this->todayInUserTimezone()->format('Y-m-d') }}" lang="{{ app()->getLocale() }}"
                           class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" aria-label="{{ __('Date') }}">
                </div>
                @error('newDate')
                    <p class="mt-1.5 px-1 text-[13px] text-danger">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <p class="mb-1.5 px-1 text-[12px] font-semibold uppercase tracking-label text-text-tertiary">{{ __('Time') }}</p>
                <div class="flex flex-wrap items-center gap-2">
                    @foreach($newDateTimes as $timeIndex => $time)
                        @php $clashes = isset($listedTimes["newDateTimes.$timeIndex"]) || ($timeCounts[$time] ?? 0) > 1 || $errors->has("newDateTimes.$timeIndex"); @endphp
                        <div class="flex items-center gap-1 h-11 pl-3 pr-1.5 rounded-chip border {{ $clashes ? 'border-[1.5px] border-danger bg-danger-tint' : 'bg-white border-border' }}" wire:key="new-date-time-{{ $timeIndex }}">
                            <input type="time" wire:model.live.change="newDateTimes.{{ $timeIndex }}" class="w-[86px] text-[15px] font-semibold tabular-nums bg-transparent outline-none {{ $clashes ? 'text-danger' : 'text-ink' }}" aria-label="{{ __('Time') }}" @if($clashes) aria-invalid="true" @endif>
                            @if(count($newDateTimes) > 1)
                                <button type="button" wire:click="removeNewDateTime({{ $timeIndex }})" class="w-8 h-8 rounded-full flex items-center justify-center text-text-tertiary" aria-label="{{ __('Remove :time', ['time' => $time]) }}">
                                    <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" stroke-linecap="round">
                                        <path d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            @endif
                        </div>
                    @endforeach
                    <button type="button" wire:click="addNewDateTime"
                            class="h-11 px-3 rounded-chip border border-dashed border-border-dashed text-[14px] font-semibold text-brand">
                        {{ __('+ Add time') }}
                    </button>
                </div>
                @foreach($newDateTimes as $timeIndex => $time)
                    @if(isset($listedTimes["newDateTimes.$timeIndex"]))
                        <p class="mt-1.5 px-1 text-[13px] text-danger">{{ $this->listedTimeMessage($time) }}</p>
                    @elseif(($timeCounts[$time] ?? 0) > 1 && array_search($time, $newDateTimes, true) !== $timeIndex)
                        <p class="mt-1.5 px-1 text-[13px] text-danger">{{ __(':time is already in the list — pick another time.', ['time' => $time]) }}</p>
                    @else
                        @error("newDateTimes.$timeIndex")
                            <p class="mt-1.5 px-1 text-[13px] text-danger">{{ $message }}</p>
                        @enderror
                    @endif
                @endforeach
                @if(! empty($notification->specific_dates))
                    <p class="mt-2 px-1 text-[13px] text-text-tertiary">{{ __('Times copied from the last date — change them if needed.') }}</p>
                @endif
            </div>
        </div>
    </div>
</div>
