@php
    $people = $this->people;
    $notOnList = $this->notOnList;
    $tiers = ['partner' => __('Partner'), 'pm' => __('PM'), 'staff' => __('Staff')];
    $roleHelp = [
        'admin' => __('Everything, including roles and workbook uploads.'),
        'manager' => __('Financials, projects, Management and everyone’s timesheets.'),
        'staff' => __('Their own timesheet, their week and their projects.'),
    ];
@endphp

<div class="space-y-8">
    @include('livewire.management.tabs', ['active' => 'management.people', 'subtitle' => __('Who works here and what they can do in the Dashboard. Adding someone sets up their sign-in, so they can log time straight away.')])

    @if(session('status'))
        <p class="note">{{ session('status') }}</p>
    @endif
    @error('role') <p class="error-note">{{ $message }}</p> @enderror
    @error('person') <p class="error-note">{{ $message }}</p> @enderror

    <div class="card p-0">
        <div class="toolbar px-6 pt-5 pb-4">
            <div>
                <h2 class="section-title">{{ __('Staff list') }}</h2>
                <p class="section-note">{{ __('When someone leaves, edit them and untick Active. Their past timesheets stay.') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <label class="flex items-center gap-2 text-xs text-muted">
                    <input type="checkbox" wire:model.live="showLeft" class="accent-navy"> {{ __('Show people who have left') }}
                </label>
                <button type="button" class="btn" wire:click="addPerson"><i class="ph ph-user-plus"></i>{{ __('Add person') }}</button>
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>{{ __('Name') }}</th>
                        <th>{{ __('Email') }}</th>
                        <th>{{ __('Position') }}</th>
                        <th>{{ __('Access') }}</th>
                        <th>{{ __('Last sign-in') }}</th>
                        <th><span class="sr-only">{{ __('Edit') }}</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($people as ['member' => $member, 'user' => $user])
                        <tr wire:key="person-{{ $member->id }}" @class(['is-muted' => ! $member->active])>
                            <td>
                                <span class="font-medium text-ink">{{ $member->displayName() }}</span>
                                @unless($member->active)
                                    <span class="chip ml-1">{{ __('Left') }}</span>
                                @endunless
                            </td>
                            <td class="text-ink-2">{{ $member->email ?? '—' }}</td>
                            <td>{{ $tiers[$member->tier] ?? $member->tier }}</td>
                            <td>
                                @if(! $member->email)
                                    <span class="text-xs text-muted">{{ __('Needs an email') }}</span>
                                @elseif($canSetRoles)
                                    <select class="select" wire:change="setMemberRole({{ $member->id }}, $event.target.value)" aria-label="{{ __('Access for :name', ['name' => $member->displayName()]) }}">
                                        @foreach($roles as $role)
                                            <option value="{{ $role->value }}" @selected(($user?->primaryRole() ?? \App\Enums\Role::Staff) === $role)>{{ $role->label() }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    {{ ($user?->primaryRole() ?? \App\Enums\Role::Staff)->label() }}
                                @endif
                            </td>
                            <td class="text-muted">{{ $user?->last_login_at?->timezone(config('app.display_timezone'))->format('M j, Y') ?? __('Not signed in yet') }}</td>
                            <td class="text-right">
                                <button type="button" class="btn-secondary" wire:click="editPerson({{ $member->id }})"><i class="ph ph-pencil-simple"></i>{{ __('Edit') }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($notOnList->isNotEmpty())
        <div class="card p-0">
            <div class="px-6 pt-5 pb-4">
                <h2 class="section-title">{{ __('Signed in, not on the staff list') }}</h2>
                <p class="section-note">{{ __('Add them so they show on Project teams, Timesheets and the Team Lineup.') }}</p>
            </div>
            <table class="data-table">
                <tbody>
                    @foreach($notOnList as $user)
                        <tr wire:key="signed-in-{{ $user->id }}">
                            <td class="font-medium">{{ $user->name }}</td>
                            <td class="text-ink-2">{{ $user->email }}</td>
                            <td>{{ $user->primaryRole()->label() }}</td>
                            <td class="text-right">
                                <button type="button" class="btn-secondary" wire:click="addPerson({{ $user->id }})"><i class="ph ph-plus"></i>{{ __('Add to staff list') }}</button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="grid gap-px border border-line bg-line text-xs sm:grid-cols-3">
        @foreach($roles as $role)
            <div class="bg-white p-4"><b class="font-medium text-navy">{{ $role->label() }}</b><p class="mt-1 text-muted">{{ $roleHelp[$role->value] }}</p></div>
        @endforeach
    </div>

    <x-modal wire:model="editorOpen" :title="$editingId ? ($form['full_name'] ?: $form['name'] ?? '') : __('Add person')">
        <form wire:submit="savePerson" class="grid gap-4">
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label class="field-label" for="p-full">{{ __('Full name') }}</label>
                    <input id="p-full" wire:model="form.full_name" class="field-input" placeholder="{{ __('Jane Smith') }}">
                </div>
                <div>
                    <label class="field-label" for="p-name">{{ __('Short name') }}</label>
                    @if($editingId)
                        <input id="p-name" value="{{ $form['name'] ?? '' }}" class="field-input bg-hover" disabled>
                    @else
                        <input id="p-name" wire:model="form.name" class="field-input" placeholder="{{ __('Jane') }}">
                    @endif
                    <p class="mt-1 text-xs text-muted">{{ __('Used on the Team Lineup and project teams. It can’t change later.') }}</p>
                    @error('form.name') <p class="error-note mt-1">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label class="field-label" for="p-email">{{ __('Work email') }}</label>
                    <input id="p-email" type="email" wire:model="form.email" class="field-input" placeholder="name@formwerks.ca">
                    <p class="mt-1 text-xs text-muted">{{ __('The Microsoft account they sign in with.') }}</p>
                    @error('form.email') <p class="error-note mt-1">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="field-label" for="p-tier">{{ __('Position') }}</label>
                    <select id="p-tier" wire:model.live="form.tier" class="field-input">
                        @foreach($tiers as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </select>
                    @error('form.tier') <p class="error-note mt-1">{{ $message }}</p> @enderror
                </div>
                @if(($form['tier'] ?? '') === 'staff')
                    <div>
                        <label class="field-label" for="p-grp">{{ __('Group') }}</label>
                        <select id="p-grp" wire:model="form.grp" class="field-input">
                            <option value="tech">{{ __('Technologist') }}</option>
                            <option value="other">{{ __('Other') }}</option>
                        </select>
                    </div>
                @elseif(($form['tier'] ?? '') === 'pm')
                    <div>
                        <label class="field-label" for="p-boss">{{ __('Reports to') }}</label>
                        <select id="p-boss" wire:model="form.default_boss" class="field-input">
                            <option value="">{{ __('Not set') }}</option>
                            @foreach($partners as $partner)
                                <option value="{{ $partner->name }}">{{ $partner->displayName() }}</option>
                            @endforeach
                        </select>
                        @error('form.default_boss') <p class="error-note mt-1">{{ $message }}</p> @enderror
                    </div>
                @endif
                <div class="sm:col-span-2">
                    <label class="field-label" for="p-role">{{ __('Dashboard access') }}</label>
                    <select id="p-role" wire:model.live="form.role" class="field-input" @disabled(! $canSetRoles)>
                        @foreach($roles as $role)
                            <option value="{{ $role->value }}">{{ $role->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-muted">{{ $canSetRoles ? ($roleHelp[$form['role'] ?? 'staff'] ?? '') : __('Only admins can change access. New people start as Staff.') }}</p>
                </div>
            </div>

            <label class="flex items-center gap-2 text-sm text-ink-2">
                <input type="checkbox" wire:model="form.active" class="accent-navy"> {{ __('Active. Untick when someone leaves.') }}
            </label>

            <div class="flex justify-end gap-2 border-t border-line pt-4">
                <button type="button" class="btn-secondary" x-on:click="$wire.editorOpen = false">{{ __('Cancel') }}</button>
                <button type="submit" class="btn" wire:loading.attr="disabled" wire:target="savePerson">{{ $editingId ? __('Save changes') : __('Add person') }}</button>
            </div>
        </form>
    </x-modal>
</div>
