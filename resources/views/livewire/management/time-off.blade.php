@php
    use App\Enums\TimeCategory;

    $rows = $this->rows;
    $days = fn (?float $value) => $value === null ? '' : rtrim(rtrim(number_format($value, 2), '0'), '.');
    $left = fn (?float $allowance, float $taken) => $allowance === null ? null : round($allowance - $taken, 2);
@endphp

<div class="space-y-8">
    @include('livewire.management.tabs', ['active' => 'management.time-off', 'subtitle' => __('Vacation and sick days for each person, and what their timesheets show they’ve taken. A day is 7.5 hours.')])

    @error('allowance') <p class="error-note">{{ $message }}</p> @enderror
    @error('person') <p class="error-note">{{ $message }}</p> @enderror

    <div class="card p-0">
        <div class="toolbar px-6 pt-5 pb-4">
            <div>
                <h2 class="section-title">{{ __('Time off in :year', ['year' => $year]) }}</h2>
                <p class="section-note">
                    {{ $canEdit ? __('Type each person’s days for the year and click away to save. Leave blank if it doesn’t apply.') : __('Only admins and managers who manage timesheets can change the days.') }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                @if($canEdit && $hasLastYear)
                    <button type="button" class="btn-secondary" wire:click="copyLastYear"><i class="ph ph-copy"></i>{{ __('Copy days from :year', ['year' => $year - 1]) }}</button>
                @endif
                <div class="seg">
                    <button type="button" wire:click="$set('year', {{ $year - 1 }})" aria-label="{{ __('Previous year') }}"><i class="ph ph-caret-left"></i></button>
                    <button type="button" wire:click="$set('year', {{ now()->year }})" @class(['is-active' => $year === now()->year])>{{ now()->year }}</button>
                    <button type="button" wire:click="$set('year', {{ $year + 1 }})" aria-label="{{ __('Next year') }}"><i class="ph ph-caret-right"></i></button>
                </div>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th rowspan="2">{{ __('Person') }}</th>
                        <th colspan="3" class="border-l border-line text-center">{{ __('Vacation (days)') }}</th>
                        <th colspan="3" class="border-l border-line text-center">{{ __('Sick (days)') }}</th>
                        <th colspan="2" class="border-l border-line text-center">{{ __('Other (days taken)') }}</th>
                    </tr>
                    <tr>
                        <th class="is-num border-l border-line">{{ __('Allowed') }}</th>
                        <th class="is-num">{{ __('Taken') }}</th>
                        <th class="is-num">{{ __('Left') }}</th>
                        <th class="is-num border-l border-line">{{ __('Allowed') }}</th>
                        <th class="is-num">{{ __('Taken') }}</th>
                        <th class="is-num">{{ __('Left') }}</th>
                        <th class="is-num border-l border-line">{{ TimeCategory::BankedTime->label() }}</th>
                        <th class="is-num">{{ TimeCategory::UnpaidTimeOff->label() }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        @php($member = $row['member'])
                        <tr wire:key="to-{{ $member->id }}-{{ $year }}">
                            <td class="font-medium text-ink">{{ $member->displayName() }}</td>
                            @foreach(['vacation_days' => [$row['vacationDays'], TimeCategory::Vacation], 'sick_days' => [$row['sickDays'], TimeCategory::Sick]] as $field => [$allowed, $category])
                                @php($taken = $row['taken'][$category->value])
                                @php($remaining = $left($allowed, $taken))
                                <td class="is-num border-l border-line py-1.5">
                                    @if($canEdit && $member->email)
                                        <input
                                            type="number" inputmode="decimal" min="0" max="365" step="0.5"
                                            class="hours-input ml-auto w-16"
                                            value="{{ $days($allowed) }}"
                                            wire:change="saveAllowance({{ $member->id }}, '{{ $field }}', $event.target.value)"
                                            x-on:keydown="['e', 'E', '+', '-'].includes($event.key) && $event.preventDefault()"
                                            x-on:keydown.enter="$event.target.blur()"
                                            aria-label="{{ __(':kind days for :name', ['kind' => $category->label(), 'name' => $member->displayName()]) }}"
                                        >
                                    @else
                                        {{ $days($allowed) ?: '—' }}
                                    @endif
                                </td>
                                <td class="is-num">{{ $days($taken) ?: '0' }}</td>
                                <td @class(['is-num font-medium', 'text-danger' => $remaining !== null && $remaining < 0])>{{ $remaining === null ? '—' : ($days($remaining) ?: '0') }}</td>
                            @endforeach
                            <td class="is-num border-l border-line text-muted">{{ $days($row['taken'][TimeCategory::BankedTime->value]) ?: '0' }}</td>
                            <td class="is-num text-muted">{{ $days($row['taken'][TimeCategory::UnpaidTimeOff->value]) ?: '0' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
