{{-- Included with $active (this page's route name; Livewire updates run on another URL) and $subtitle. --}}
@php
    use App\Enums\Permission;

    $tabs = collect([
        ['route' => 'management.people', 'icon' => 'ph-users', 'label' => __('People'), 'permission' => Permission::EditTeam],
        ['route' => 'management.teams', 'icon' => 'ph-folders', 'label' => __('Project teams'), 'permission' => Permission::EditTeam],
        ['route' => 'management.leads', 'icon' => 'ph-user-switch', 'label' => __('Leads & PMs'), 'permission' => Permission::EditTeam],
        ['route' => 'management.timesheets', 'icon' => 'ph-clock', 'label' => __('Timesheets'), 'permission' => Permission::ViewAllTimesheets],
        ['route' => 'management.time-off', 'icon' => 'ph-airplane-tilt', 'label' => __('Time off'), 'permission' => Permission::ViewAllTimesheets],
    ])->filter(fn (array $tab) => auth()->user()->can($tab['permission']->value));
@endphp

<div>
    <h1 class="page-title">{{ __('Management') }}</h1>
    @if(filled($subtitle ?? null))
        <p class="page-subtitle">{{ $subtitle }}</p>
    @endif

    <nav class="management-tabs mt-6" aria-label="{{ __('Management') }}">
        @foreach($tabs as $tab)
            <a
                href="{{ route($tab['route']) }}"
                @class(['is-active' => $active === $tab['route']])
                @if($active === $tab['route']) aria-current="page" @endif
                wire:navigate
            >
                <i class="ph {{ $tab['icon'] }}"></i>{{ $tab['label'] }}
            </a>
        @endforeach
    </nav>
</div>
