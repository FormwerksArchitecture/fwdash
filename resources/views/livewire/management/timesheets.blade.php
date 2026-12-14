@php
    $days = $this->days;
    $rows = $this->rows;
    $expected = $this->expected;
    $weekStart = $this->weekStart;
    $isFuture = $weekStart->isFuture();
    $hours = fn (float $value) => $value == 0 ? '' : rtrim(rtrim(number_format($value, 2), '0'), '.');
    $shortCount = $rows->where('short', '>', 0)->count();
@endphp

<div class="space-y-8">
    @include('livewire.management.tabs', ['active' => 'management.timesheets', 'subtitle' => __('Everyone’s hours for the week. Anyone short of 7.5 hours for each weekday so far is flagged.')])

    @error('person') <p class="error-note">{{ $message }}</p> @enderror

    <div class="card p-0">
        <div class="toolbar px-6 pt-5 pb-4">
            <div>
                <h2 class="section-title">{{ $weekStart->format('j M') }} – {{ $weekStart->addDays(6)->format('j M Y') }}</h2>
                <p class="section-note">
                    @if($isFuture)
                        {{ __('This week hasn’t started yet.') }}
                    @elseif($expected == 0)
                        {{ __('Nothing is due yet: the week’s first weekday isn’t over.') }}
                    @else
                        {{ trans_choice(':count person is short of :hours h so far.|:count people are short of :hours h so far.', $shortCount, ['count' => $shortCount, 'hours' => $hours($expected)]) }}
                    @endif
                    {{ $canFix ? __('Open someone’s week to read or fix it.') : __('Open someone’s week to read it.') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="seg">
                    <button type="button" wire:click="previousWeek" aria-label="{{ __('Previous week') }}"><i class="ph ph-caret-left"></i></button>
                    <button type="button" wire:click="goToWeek(null)" @class(['is-active' => $weekStart->isSameDay(now()->startOfWeek())])>{{ __('This week') }}</button>
                    <button type="button" wire:click="nextWeek" aria-label="{{ __('Next week') }}"><i class="ph ph-caret-right"></i></button>
                </div>
                <input type="date" class="field-input w-auto py-1" value="{{ $weekStart->toDateString() }}" aria-label="{{ __('Go to week') }}" wire:change="goToWeek($event.target.value)">
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ __('Person') }}</th>
                        @foreach($days as $date)
                            @php($day = \Carbon\CarbonImmutable::parse($date))
                            <th @class(['is-num', 'opacity-60' => $day->isWeekend()])>{{ $day->format('D') }}<span class="block font-normal normal-case tracking-normal">{{ $day->format('j') }}</span></th>
                        @endforeach
                        <th class="is-num">{{ __('Projects') }}</th>
                        <th class="is-num">{{ __('Office') }}</th>
                        <th class="is-num">{{ __('Time off') }}</th>
                        <th class="is-num">{{ __('Total') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th><span class="sr-only">{{ __('Open') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr wire:key="mt-{{ $row['member']->id }}">
                            <td class="font-medium text-ink">{{ $row['member']->displayName() }}</td>
                            @foreach($days as $date)
                                <td class="is-num">{{ $hours($row['byDay'][$date]) }}</td>
                            @endforeach
                            <td class="is-num text-muted">{{ $hours($row['project']) }}</td>
                            <td class="is-num text-muted">{{ $hours($row['office']) }}</td>
                            <td class="is-num text-muted">{{ $hours($row['timeOff']) }}</td>
                            <td class="is-num font-medium">{{ $hours($row['total']) ?: '0' }}</td>
                            <td>
                                @if($isFuture || $expected == 0)
                                    <span class="text-xs text-muted">—</span>
                                @elseif($row['short'] > 0)
                                    <span class="chip is-warn">{{ __(':hours h short', ['hours' => $hours($row['short'])]) }}</span>
                                @else
                                    <span class="chip is-on"><i class="ph ph-check"></i>{{ __('Up to date') }}</span>
                                @endif
                            </td>
                            <td class="text-right">
                                @if($row['member']->email)
                                    <button type="button" class="btn-secondary" wire:click="openWeek({{ $row['member']->id }})">{{ $canFix ? __('Open / fix') : __('Open') }}</button>
                                @else
                                    <span class="text-xs text-muted">{{ __('No email') }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
