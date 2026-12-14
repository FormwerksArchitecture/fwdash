@php
    $members = $this->members;
    $projects = $this->projects;
    $names = $members->mapWithKeys(fn ($member) => [$member->name => $member->displayName()]);
    $chosen = $members->firstWhere('name', $person);
    $mine = $projects->filter(fn ($row) => in_array($person, $row['people'], true));
@endphp

<div class="space-y-8">
    @include('livewire.management.tabs', ['active' => 'management.teams', 'subtitle' => __('Who works on each project. Each person’s timesheet lists their projects first, along with the ones they lead or manage.')])

    @if(session('status'))
        <p class="note">{{ session('status') }}</p>
    @endif
    @error('assignment') <p class="error-note">{{ $message }}</p> @enderror

    @if($canCopyFromMosaic)
        <div class="notice flex flex-wrap items-center justify-between gap-3">
            <span>{{ __('Bring over who Mosaic has on each project to start from there. People already on a project here are left as they are. This can only be done once.') }}</span>
            <button type="button" class="btn-secondary" wire:click="copyFromMosaic" wire:loading.attr="disabled" wire:target="copyFromMosaic">
                <i class="ph ph-download-simple"></i>{{ __('Copy from Mosaic') }}
            </button>
        </div>
    @endif

    <div class="card p-0">
        <div class="toolbar px-6 pt-5 pb-4">
            <div class="flex flex-wrap items-center gap-3">
                <div class="seg">
                    <button type="button" wire:click="$set('view', 'person')" @class(['is-active' => $view === 'person'])><i class="ph ph-user mr-1"></i>{{ __('By person') }}</button>
                    <button type="button" wire:click="$set('view', 'project')" @class(['is-active' => $view === 'project'])><i class="ph ph-folder mr-1"></i>{{ __('By project') }}</button>
                </div>
                @if($view === 'person')
                    <select class="select min-w-48" wire:model.live="person" aria-label="{{ __('Person') }}">
                        @foreach($members as $member)
                            <option value="{{ $member->name }}">{{ $member->displayName() }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <div class="relative w-64">
                    <i class="ph ph-magnifying-glass absolute top-1/2 left-3 -translate-y-1/2 text-muted"></i>
                    <input type="search" wire:model.live.debounce.250ms="search" placeholder="{{ __('Search projects') }}" class="search-input">
                </div>
                <label class="flex items-center gap-2 text-xs text-muted">
                    <input type="checkbox" wire:model.live="all" class="accent-navy"> {{ __('Include closed projects') }}
                </label>
            </div>
        </div>

        @if($view === 'person')
            <p class="px-6 pb-3 text-xs text-muted">
                {{ trans_choice(':name is on :count project. Tick a project to add them, untick to take them off.|:name is on :count projects. Tick a project to add them, untick to take them off.', $mine->count(), ['name' => $chosen?->displayName() ?? $person, 'count' => $mine->count()]) }}
            </p>
            <div class="max-h-[65vh] overflow-y-auto border-t border-line">
                <table class="data-table">
                    <tbody>
                        @forelse($projects as $row)
                            @php($isOn = in_array($person, $row['people'], true))
                            <tr wire:key="pt-person-{{ $row['jobNumber'] }}" @class(['is-muted' => ! $row['active']])>
                                <td class="w-10">
                                    <input
                                        type="checkbox"
                                        class="size-4 accent-navy"
                                        @checked($isOn)
                                        wire:click="toggle(@js($row['jobNumber']))"
                                        aria-label="{{ __(':name on :project', ['name' => $chosen?->displayName() ?? $person, 'project' => $row['jobName']]) }}"
                                    >
                                </td>
                                <td>
                                    <span @class(['font-medium' => $isOn, 'text-ink'])>{{ $row['jobName'] }}</span>
                                    <span class="ml-1 text-xs text-muted">{{ $row['jobNumber'] }}</span>
                                    @unless($row['active'])
                                        <span class="chip ml-1">{{ __('Closed') }}</span>
                                    @endunless
                                </td>
                                <td class="text-right">
                                    @if(isset($row['leads'][$person]))
                                        <span class="chip is-info">{{ $row['leads'][$person] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td class="py-10 text-center text-muted">{{ __('No projects match.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            <div class="overflow-x-auto border-t border-line">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="w-[28%]">{{ __('Project') }}</th>
                            <th>{{ __('Team') }}</th>
                            <th class="w-44">{{ __('Add someone') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($projects as $row)
                            <tr wire:key="pt-project-{{ $row['jobNumber'] }}" @class(['is-muted' => ! $row['active']])>
                                <td>
                                    <a href="{{ route('projects.show', $row['jobNumber']) }}" class="font-medium text-ink hover:text-navy" wire:navigate>{{ $row['jobName'] }}</a>
                                    <span class="ml-1 text-xs text-muted">{{ $row['jobNumber'] }}</span>
                                </td>
                                <td class="whitespace-normal">
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($row['leads'] as $name => $label)
                                            <span class="chip is-info whitespace-nowrap" title="{{ __('Set on Leads & PMs') }}">{{ $names[$name] ?? $name }} · {{ $label }}</span>
                                        @endforeach
                                        @foreach($row['people'] as $name)
                                            <span class="chip whitespace-nowrap">
                                                {{ $names[$name] ?? $name }}
                                                <button type="button" class="ml-0.5 hover:text-danger" wire:click="removeFromProject(@js($row['jobNumber']), @js($name))" aria-label="{{ __('Take :name off :project', ['name' => $names[$name] ?? $name, 'project' => $row['jobName']]) }}"><i class="ph ph-x"></i></button>
                                            </span>
                                        @endforeach
                                        @if(! $row['leads'] && ! $row['people'])
                                            <span class="text-xs text-muted">{{ __('Nobody yet') }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <select class="select w-full" wire:change="addToProject(@js($row['jobNumber']), $event.target.value)" aria-label="{{ __('Add someone to :project', ['project' => $row['jobName']]) }}">
                                        <option value="">{{ __('Add…') }}</option>
                                        @foreach($members as $member)
                                            @unless(in_array($member->name, $row['people'], true))
                                                <option value="{{ $member->name }}">{{ $member->displayName() }}</option>
                                            @endunless
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-10 text-center text-muted">{{ __('No projects match.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
