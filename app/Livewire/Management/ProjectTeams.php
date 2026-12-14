<?php

namespace App\Livewire\Management;

use App\Actions\Management\CopyMosaicAssignmentsAction;
use App\Actions\Team\AssignProjectAction;
use App\Billing\ProjectBurn;
use App\Enums\Permission;
use App\Models\MosaicProjectRole;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\ProjectRole;
use App\Models\TeamMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Who is on each project, either by person (tick their projects) or by project
 * (add people). The timesheet lists a person's projects first from this, with
 * the ones they lead or manage.
 *
 * @property-read Collection<int, TeamMember> $members
 * @property-read Collection<int, array{jobNumber: string, jobName: string, active: bool, people: array<int, string>, leads: array<string, string>}> $projects
 */
#[Title('Project teams · Management')]
class ProjectTeams extends Component
{
    #[Url]
    public string $view = 'person';

    #[Url]
    public string $person = '';

    #[Url]
    public string $search = '';

    #[Url]
    public bool $all = false;

    public function mount(): void
    {
        $this->authorize(Permission::EditTeam->value);

        if ($this->person === '' || ! $this->members->contains('name', $this->person)) {
            $this->person = $this->members->first()->name ?? '';
        }
    }

    /** @return Collection<int, TeamMember> */
    #[Computed]
    public function members(): Collection
    {
        return TeamMember::active()->orderBy('name')->get();
    }

    /** @return Collection<int, array{jobNumber: string, jobName: string, active: bool, people: array<int, string>, leads: array<string, string>}> */
    #[Computed]
    public function projects(): Collection
    {
        $burn = app(ProjectBurn::class);
        $assigned = ProjectAssignment::orderBy('member_name')->get(['job_number', 'member_name'])->groupBy('job_number');
        $roles = ProjectRole::byJob();
        $search = Str::lower(trim($this->search));

        return Project::orderBy('job_name')
            ->get(['job_number', 'job_name'])
            ->map(fn (Project $project) => [
                'jobNumber' => $project->job_number,
                'jobName' => $project->job_name,
                'active' => $burn->effectiveStatus($project->job_number) === 'active',
                'people' => $assigned->get($project->job_number, collect())->pluck('member_name')->all(),
                'leads' => collect([
                    ...array_map(fn (string $name) => [$name, __('Lead')], $roles[$project->job_number][ProjectRole::Lead] ?? []),
                    ...array_map(fn (string $name) => [$name, __('PM')], $roles[$project->job_number][ProjectRole::ProjectManager] ?? []),
                ])->mapWithKeys(fn (array $pair) => [$pair[0] => $pair[1]])->all(),
            ])
            ->filter(fn (array $row) => $this->all || $row['active'] || in_array($this->person, $row['people'], true))
            ->when($search !== '', fn (Collection $rows) => $rows->filter(
                fn (array $row) => Str::contains(Str::lower(implode(' ', [$row['jobNumber'], $row['jobName'], ...$row['people']])), $search),
            ))
            ->values();
    }

    /** Ticks or unticks one of the chosen person's projects. */
    public function toggle(string $jobNumber, AssignProjectAction $assign): void
    {
        $this->authorize(Permission::EditTeam->value);

        $isOn = ProjectAssignment::where(['job_number' => $jobNumber, 'member_name' => $this->person])->exists();

        $isOn ? $assign->release($jobNumber, $this->person) : $assign->execute($jobNumber, $this->person, 'member');

        unset($this->projects);
    }

    public function addToProject(string $jobNumber, string $memberName, AssignProjectAction $assign): void
    {
        $this->authorize(Permission::EditTeam->value);

        if ($memberName === '') {
            return;
        }

        $assign->execute($jobNumber, $memberName, 'member');

        unset($this->projects);
    }

    public function removeFromProject(string $jobNumber, string $memberName, AssignProjectAction $assign): void
    {
        $this->authorize(Permission::EditTeam->value);

        $assign->release($jobNumber, $memberName);

        unset($this->projects);
    }

    public function copyFromMosaic(CopyMosaicAssignmentsAction $copy): void
    {
        $this->authorize(Permission::EditTeam->value);

        abort_if(CopyMosaicAssignmentsAction::hasRun(), 409);

        $count = $copy->execute();

        unset($this->projects);

        session()->flash('status', trans_choice('Copied :count project place from Mosaic.|Copied :count project places from Mosaic.', $count, ['count' => $count]));
    }

    public function render(): View
    {
        return view('livewire.management.project-teams', [
            'canCopyFromMosaic' => ! CopyMosaicAssignmentsAction::hasRun() && MosaicProjectRole::query()->exists(),
        ]);
    }
}
