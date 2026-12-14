@php
    use App\Models\TimesheetEntry;

    $days = $this->days;
    $rows = $this->rows;
    $totals = $this->totals;
    $timeOff = $this->timeOffThisYear;
    $isOwn = $this->isOwn;
    $canEdit = $this->canEdit;
    $weekStart = $this->weekStart;
    $hours = fn (mixed $value) => (float) $value == 0 ? '' : rtrim(rtrim(number_format((float) $value, 2), '0'), '.');
@endphp

<div class="space-y-8">
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="page-title">{{ __('Timesheets') }}</h1>
            <p class="page-subtitle">
                @if($isOwn)
                    {{ __('Log your hours by project and day: one row for each project, office time or kind of time off.') }}
                @else
                    {{ $canEdit ? __(':name’s week. Changes you make here are saved to their timesheet.', ['name' => $this->person->name]) : __(':name’s week, read-only.', ['name' => $this->person->name]) }}
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            @if($people->isNotEmpty())
                <select class="select" wire:model.live="personId" aria-label="{{ __('Whose timesheet') }}">
                    @foreach($people as $option)
                        <option value="{{ $option->id }}" @selected($option->id === $this->person->id)>{{ $option->name }}{{ $option->id === auth()->id() ? ' ('.__('you').')' : '' }}</option>
                    @endforeach
                </select>
            @endif

            <div class="seg">
                <button type="button" wire:click="previousWeek" aria-label="{{ __('Previous week') }}"><i class="ph ph-caret-left"></i></button>
                <button type="button" wire:click="goToWeek(null)" @class(['is-active' => $weekStart->isSameDay(now()->startOfWeek())])>{{ __('This week') }}</button>
                <button type="button" wire:click="nextWeek" aria-label="{{ __('Next week') }}"><i class="ph ph-caret-right"></i></button>
            </div>
            <input type="date" class="field-input w-auto py-1" value="{{ $weekStart->toDateString() }}" aria-label="{{ __('Go to week') }}" wire:change="goToWeek($event.target.value)">
        </div>
    </div>


    @if($canEdit)
        <x-modal wire:model="confirmingRemove" :title="__('Remove this row?')" max-width="460px">
            @php($removingRow = $rows->firstWhere('key', $removing))
            <div class="grid gap-4">
                <p class="text-sm text-ink-2">
                    @if($removingRow)
                        {{ __('This takes :row off this week and deletes its :hours h.', [
                            'row' => $removingRow['jobName'] ?? $removingRow['phase'] ?? $removingRow['category']->label(),
                            'hours' => $hours($removingRow['total']),
                        ]) }}
                    @endif
                </p>
                <div class="flex justify-end gap-2 border-t border-line pt-4">
                    <button type="button" class="btn-secondary" x-on:click="$wire.confirmingRemove = false">{{ __('Cancel') }}</button>
                    <button type="button" class="btn" wire:click="removeRow(@js($removing))" wire:loading.attr="disabled" wire:target="removeRow">{{ __('Remove row') }}</button>
                </div>
            </div>
        </x-modal>

    @endif

    <div class="card p-0">
        <div class="toolbar px-6 pt-5 pb-4">
            <div>
                <h2 class="section-title">{{ $weekStart->format('j M') }} – {{ $weekStart->addDays(6)->format('j M Y') }}</h2>
                <p class="section-note">
                    @if($canEdit)
                        {{ __('Add a project above the days, then type hours in quarter hours (1.5, 0.75) and press Enter or click away to save. Clear a cell to remove it. Click a day to add a description of what you worked on.') }}
                    @else
                        {{ __('Only :name can change these hours.', ['name' => $this->person->name]) }}
                    @endif
                </p>
            </div>
            @if($canEdit)
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" class="btn-secondary" wire:click="copyPreviousRows">
                        <i class="ph ph-copy"></i>{{ __('Copy last week’s rows') }}
                    </button>
                </div>
            @endif
        </div>

        @error('timesheet') <p class="error-note mx-6 mb-3">{{ $message }}</p> @enderror

        <div>
            <table class="data-table timesheet-grid table-fixed">
                <colgroup>
                    <col class="w-[28%]">
                    @foreach($days as $day)
                        <col>
                    @endforeach
                    <col class="w-[3.75rem]">
                    @if($canEdit)
                        <col class="w-8">
                    @endif
                </colgroup>
                <thead>
                    <tr>
                        <th>{{ __('Project') }}</th>
                        @foreach($days as $day)
                            <th @class(['text-center', 'text-navy' => $day['isToday'], 'opacity-60' => $day['isWeekend']])>
                                {{ $day['label'] }}
                                <span class="block font-normal normal-case tracking-normal">{{ $day['day'] }}</span>
                            </th>
                        @endforeach
                        <th class="is-num">{{ __('Total') }}</th>
                        @if($canEdit)
                            <th><span class="sr-only">{{ __('Remove') }}</span></th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @if($canEdit)
                        <tr class="timesheet-add" wire:key="ts-add-row">
                            <td colspan="10" class="whitespace-normal">
                                <div
                                    class="relative"
                                    x-data="rowPicker(@js($picker))"
                                    x-on:click.outside="close()"
                                >
                                    <label class="flex cursor-text items-center gap-3 text-ink-2">
                                        <span class="grid size-7 shrink-0 place-items-center rounded-[2px] bg-navy text-base text-white shadow-sm transition-colors hover:bg-[#003a5c]">
                                            <i class="ph ph-plus" x-show="! busy"></i>
                                            <i class="ph ph-circle-notch animate-spin" x-show="busy" x-cloak></i>
                                        </span>
                                        <template x-if="project">
                                            <span class="chip shrink-0 bg-gold-soft text-ink-2">
                                                <span class="max-w-48 truncate" x-text="project.name"></span>
                                                <button type="button" class="hover:text-navy" x-on:click.prevent="back()" aria-label="{{ __('Choose another project') }}"><i class="ph ph-x"></i></button>
                                            </span>
                                        </template>
                                        <input
                                            x-ref="search"
                                            x-model="query"
                                            x-on:focus="open = true"
                                            x-on:input="open = true; cursor = 0"
                                            x-on:keydown.arrow-down.prevent="move(1)"
                                            x-on:keydown.arrow-up.prevent="move(-1)"
                                            x-on:keydown.enter.prevent="options[cursor] && choose(options[cursor])"
                                            x-on:keydown.escape.prevent.stop="project ? back() : close(true)"
                                            x-on:keydown.backspace="! query && project && back()"
                                            x-on:keydown.tab="close()"
                                            :placeholder="project ? @js(__('Which phase? Type to filter, or press Enter for none')) : @js(__('Add a project, office time or time off…'))"
                                            class="min-w-0 flex-1 bg-transparent py-1.5 text-[0.85rem] font-medium text-ink placeholder:font-medium placeholder:text-ink-2 focus:outline-none"
                                            role="combobox"
                                            aria-label="{{ __('Add a row') }}"
                                            :aria-expanded="open"
                                            autocomplete="off"
                                        >
                                    </label>

                                    <div
                                        x-show="open"
                                        x-cloak
                                        x-transition:enter="transition duration-150 ease-out"
                                        x-transition:enter-start="-translate-y-1 opacity-0"
                                        x-transition:enter-end="translate-y-0 opacity-100"
                                        class="absolute top-full left-0 z-30 mt-2 w-[30rem] max-w-[calc(100vw-3rem)] border border-line bg-white shadow-[0_16px_32px_-12px_rgba(0,38,62,0.25)]"
                                    >
                                        <div x-show="! project && ! query" class="flex flex-wrap items-center gap-1.5 border-b border-line px-3 py-2.5">
                                            <template x-for="category in categories" :key="category.value">
                                                <button type="button" class="chip transition-colors hover:bg-navy hover:text-white" x-on:click="add({ category: category.value })" x-text="category.label"></button>
                                            </template>
                                        </div>

                                        <ul x-ref="list" class="max-h-72 overflow-y-auto py-1 text-[0.8rem]" role="listbox">
                                            <template x-for="section in sections" :key="section.label || 'phases'">
                                                <li>
                                                    <p x-show="section.label" class="sticky top-0 bg-white px-3 pt-2.5 pb-1 text-[0.66rem] font-medium tracking-[0.09em] text-muted uppercase" x-text="section.label"></p>
                                                    <ul>
                                                        <template x-for="option in section.items" :key="option.key">
                                                            <li>
                                                                <button
                                                                    type="button"
                                                                    class="flex w-full items-baseline gap-3 px-3 py-1.5 text-left"
                                                                    :class="options[cursor]?.key === option.key && 'bg-gold-soft'"
                                                                    :data-active="options[cursor]?.key === option.key"
                                                                    role="option"
                                                                    x-on:mousemove="cursor = options.findIndex((candidate) => candidate.key === option.key)"
                                                                    x-on:click="choose(option)"
                                                                >
                                                                    <span class="truncate text-ink" x-text="option.name"></span>
                                                                    <span class="ml-auto shrink-0 text-xs text-muted tabular-nums" x-text="option.meta"></span>
                                                                </button>
                                                            </li>
                                                        </template>
                                                    </ul>
                                                </li>
                                            </template>
                                            <li x-show="! options.length" class="px-3 py-4 text-muted">{{ __('Nothing matches.') }}</li>
                                        </ul>

                                        <p class="flex gap-4 border-t border-line bg-[#fafafa] px-3 py-1.5 text-[0.68rem] text-muted">
                                            <span><kbd>↑</kbd> <kbd>↓</kbd> {{ __('move') }}</span>
                                            <span><kbd>Enter</kbd> <span x-text="project ? @js(__('add row')) : @js(__('choose'))"></span></span>
                                            <span><kbd>Esc</kbd> <span x-text="project ? @js(__('back')) : @js(__('close'))"></span></span>
                                            <span x-show="! project && ! query" class="ml-auto">{{ __('Inactive projects show when you search') }}</span>
                                        </p>
                                    </div>
                                </div>
                                @error('newRow.job_number') <p class="error-note mt-2">{{ $message }}</p> @enderror
                                @error('newRow.category') <p class="error-note mt-2">{{ $message }}</p> @enderror
                            </td>
                        </tr>
                    @endif
                    @forelse($rows as $row)
                        <tr wire:key="ts-{{ md5($row['key'].$weekStart) }}">
                            <td class="whitespace-normal">
                                @if($row['jobNumber'])
                                    <span class="block truncate font-medium text-ink" title="{{ $row['jobName'] }}">{{ $row['jobName'] }}</span>
                                    <span class="block truncate text-xs text-muted">
                                        @if($row['isExtra'])<span class="chip is-info mr-1 py-0! text-[0.65rem]">{{ __('Extra') }}</span>@endif{{ collect([$row['jobNumber'], $row['phase']])->filter()->join(' · ') }}
                                    </span>
                                @else
                                    <span class="block truncate font-medium text-ink">{{ $row['phase'] ?? $row['category']->label() }}</span>
                                    @if($row['phase'])
                                        <span class="block truncate text-xs text-muted">{{ $row['category']->label() }}</span>
                                    @endif
                                    @if($row['category']->isTimeOff())
                                        <span class="chip is-info">{{ __('time off') }}</span>
                                    @endif
                                @endif
                            </td>
                            @foreach($days as $day)
                                @php($entry = $row['cells'][$day['date']] ?? null)
                                <td @class(['timesheet-cell', 'bg-gold-soft/40' => $day['isToday'], 'bg-[#fafafa]' => $day['isWeekend'] && ! $day['isToday']])>
                                    <span class="relative block">
                                        <input
                                            type="number"
                                            inputmode="decimal"
                                            min="0"
                                            max="24"
                                            step="0.25"
                                            @class(['hours-input', 'is-selected' => $canEdit && $cell['row'] === $row['key'] && $cell['date'] === $day['date']])
                                            aria-label="{{ __('Hours on :day', ['day' => $day['label'].' '.$day['day']]) }}"
                                            value="{{ $hours($entry?->hours) }}"
                                            @disabled(! $canEdit)
                                            x-on:keydown="['e', 'E', '+', '-'].includes($event.key) && $event.preventDefault()"
                                            x-on:keydown.enter="$event.target.blur()"
                                            x-on:wheel="$event.target.blur()"
                                            @if($canEdit) x-on:focus="$wire.selectCell(@js($row['key']), '{{ $day['date'] }}')" @endif
                                            wire:change="saveHours(@js($row['key']), '{{ $day['date'] }}', $event.target.value)"
                                        >
                                        @if($entry?->note)
                                            <span class="note-dot" title="{{ $entry->note }}"></span>
                                        @endif
                                    </span>
                                </td>
                            @endforeach
                            <td class="is-num font-medium">{{ $hours($row['total']) ?: '—' }}</td>
                            @if($canEdit)
                                <td>
                                    <button
                                        type="button"
                                        class="text-muted transition-colors hover:text-danger"
                                        title="{{ __('Remove row') }}"
                                        aria-label="{{ __('Remove :row', ['row' => $row['jobName'] ?? $row['phase'] ?? $row['category']->label()]) }}"
                                        wire:click="askToRemoveRow(@js($row['key']))"
                                    ><i class="ph ph-x"></i></button>
                                </td>
                            @endif
                        </tr>
                        @if($canEdit && $cell['row'] === $row['key'])
                            @php($selectedEntry = $row['cells'][$cell['date']] ?? null)
                            <tr class="timesheet-description" wire:key="ts-description-{{ md5($row['key'].$cell['date']) }}">
                                <td colspan="10" class="whitespace-normal">
                                    <label class="flex items-start gap-3">
                                        <span class="shrink-0 pt-2 text-xs font-medium tracking-[0.08em] text-ink-2 uppercase">
                                            {{ __('Description') }}
                                            <span class="block font-normal normal-case tracking-normal text-muted">{{ \Carbon\CarbonImmutable::parse($cell['date'])->format('D j M') }}</span>
                                        </span>
                                        <textarea
                                            wire:model="cell.note"
                                            x-on:change="$wire.saveNote()"
                                            x-on:keydown.enter.prevent="$event.target.blur()"
                                            rows="1"
                                            class="field-input min-h-9 resize-y py-1.5 text-[0.82rem]"
                                            placeholder="{{ __('What you worked on, e.g. permit drawings, client revisions') }}"
                                            aria-label="{{ __('Description for :day', ['day' => \Carbon\CarbonImmutable::parse($cell['date'])->format('l j M')]) }}"
                                        ></textarea>
                                    </label>
                                    @if(! $selectedEntry && filled($cell['note']))
                                        <p class="mt-1 text-xs text-muted">{{ __('Saved with the hours once you enter them for this day.') }}</p>
                                    @endif
                                    @error('cell.note') <p class="error-note mt-1">{{ $message }}</p> @enderror
                                </td>
                            </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="{{ $canEdit ? 10 : 9 }}" class="py-10 text-center text-muted">
                                @if($canEdit)
                                    {{ __('No time logged this week. Add a project above, or copy last week’s rows.') }}
                                @else
                                    {{ __('No time logged this week.') }}
                                @endif
                            </td>
                        </tr>
                    @endforelse

                </tbody>
                <tfoot>
                    <tr>
                        <td>{{ __('Total') }}</td>
                        @foreach($days as $day)
                            @php($dayTotal = $totals['byDay'][$day['date']] ?? 0)
                            <td class="text-center tabular-nums">
                                <span @class(['text-muted' => $dayTotal == 0])>{{ $hours($dayTotal) ?: '0' }}</span>
                            </td>
                        @endforeach
                        <td class="is-num">{{ $hours($totals['total']) ?: '0' }}</td>
                        @if($canEdit)
                            <td></td>
                        @endif
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <div class="card p-0">
        <div class="toolbar px-6 pt-5 pb-3">
            <div>
                <h2 class="section-title">{{ __('Time off in :year', ['year' => $weekStart->addDays(6)->year]) }}</h2>
                <p class="section-note">{{ $isOwn ? __('What you have taken so far this year, from your timesheets. A day is 7.5 hours.') : __('What :name has taken so far this year, from their timesheets. A day is 7.5 hours.', ['name' => $this->person->name]) }}</p>
            </div>
        </div>
        <dl class="grid grid-cols-2 border-t border-line sm:grid-cols-4">
            @foreach($timeOff as $kind)
                <div @class(['px-6 py-4', 'border-l border-line' => ! $loop->first, 'max-sm:border-l-0 max-sm:border-t' => $loop->index === 2])>
                    <dt class="text-xs font-medium tracking-[0.08em] text-ink-2 uppercase">{{ $kind['category']->label() }}</dt>
                    <dd class="mt-1 flex items-baseline gap-2">
                        <span class="font-heading text-2xl text-navy tabular-nums">{{ rtrim(rtrim(number_format($kind['days'], 1), '0'), '.') }}</span>
                        <span class="text-sm text-ink-2">{{ trans_choice('day|days', $kind['days'] == 1 ? 1 : 2) }}</span>
                        <span class="ml-auto text-xs text-muted tabular-nums">{{ $hours($kind['hours']) ?: '0' }} h</span>
                    </dd>
                    @if($kind['allowed'] !== null)
                        <dd @class(['mt-1 text-xs tabular-nums', 'text-danger' => $kind['left'] < 0, 'text-muted' => $kind['left'] >= 0])>
                            {{ __(':left of :allowed days left', ['left' => rtrim(rtrim(number_format($kind['left'], 1), '0'), '.'), 'allowed' => rtrim(rtrim(number_format($kind['allowed'], 1), '0'), '.')]) }}
                        </dd>
                    @endif
                </div>
            @endforeach
        </dl>
    </div>
</div>
