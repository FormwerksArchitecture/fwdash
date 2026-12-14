<?php

namespace App\Livewire\Timesheets;

use App\Actions\Timesheets\SaveTimesheetEntryAction;
use App\Enums\OfficeActivity;
use App\Enums\Permission;
use App\Enums\Phase;
use App\Enums\TimeCategory;
use App\Models\Extra;
use App\Models\Project;
use App\Models\ProjectWorkPlan;
use App\Models\TimeOffAllowance;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Support\ProjectTemplates;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/*
 * A person's week, laid out as Mosaic did: a row per project (and phase) or
 * kind of non-project time, a column per day, with day and week totals.
 * Everyone edits their own week; admins and managers can open anyone's and
 * fix it from Management.
 */
/**
 * @property-read CarbonImmutable $weekStart
 * @property-read User $person
 * @property-read bool $isOwn
 * @property-read bool $canEdit
 * @property-read Collection<int, array{date: string, label: string, day: string, isToday: bool, isWeekend: bool}> $days
 * @property-read Collection<int, TimesheetEntry> $entries
 * @property-read Collection<int, array<string, mixed>> $rows
 * @property-read array{byDay: array<string, float>, total: float} $totals
 * @property-read Collection<int, array{category: TimeCategory, hours: float, days: float, allowed: ?float, left: ?float}> $timeOffThisYear
 */
#[Title('Timesheets')]
class Timesheet extends Component
{
    /** How the add-row picker names each division, in the order its groups appear. */
    protected const ProjectTypes = [
        'MF' => 'Multi-family',
        'MPX' => 'Multiplex',
        'CHC' => 'CHC',
        'REN' => 'Renovation',
        'SF' => 'Single family',
        'INT' => 'Interior',
        'INT-MF' => 'Interior',
        'LAN' => 'Landscape',
        'RLA' => 'RLA',
    ];

    #[Url]
    public ?string $week = null;

    #[Url(as: 'person')]
    public ?int $personId = null;

    /** @var array<int, string> Rows added this week that have no hours yet. */
    public array $extraRows = [];

    /** @var array{category: string, job_number: string, phase_code: string, extra_id: string|int} */
    public array $newRow = ['category' => 'project', 'job_number' => '', 'phase_code' => '', 'extra_id' => ''];

    public bool $confirmingRemove = false;

    /** The row the remove dialog is asking about. */
    public string $removing = '';

    /** @var array<string, string> Descriptions typed for rows that have no hours yet, saved with their first hours. */
    public array $rowNotes = [];

    public function mount(): void
    {
        $this->week = $this->normalizedWeek($this->week);
    }

    #[Computed]
    public function weekStart(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->week);
    }

    #[Computed]
    public function person(): User
    {
        $user = auth()->user();

        if ($this->personId === null || $this->personId === $user->id) {
            return $user;
        }

        abort_unless($user->can(Permission::ViewAllTimesheets->value), 403);

        return User::findOrFail($this->personId);
    }

    #[Computed]
    public function isOwn(): bool
    {
        return $this->person->is(auth()->user());
    }

    /** Your own week, or anyone's for those who manage timesheets. */
    #[Computed]
    public function canEdit(): bool
    {
        return $this->isOwn || auth()->user()->can(Permission::ManageTimesheets->value);
    }

    /** @return Collection<int, array{date: string, label: string, day: string, isToday: bool, isWeekend: bool}> */
    #[Computed]
    public function days(): Collection
    {
        return collect(range(0, 6))->map(function (int $offset) {
            $day = $this->weekStart->addDays($offset);

            return [
                'date' => $day->toDateString(),
                'label' => $day->format('D'),
                'day' => $day->format('j M'),
                'isToday' => $day->isToday(),
                'isWeekend' => $day->isWeekend(),
            ];
        });
    }

    /** @return Collection<int, TimesheetEntry> */
    #[Computed]
    public function entries(): Collection
    {
        return TimesheetEntry::query()
            ->where('user_id', $this->person->id)
            ->forWeek($this->weekStart)
            ->orderBy('work_date')
            ->get();
    }

    /** @return Collection<int, array<string, mixed>> */
    #[Computed]
    public function rows(): Collection
    {
        $keys = $this->entries
            ->toBase()
            ->map(fn (TimesheetEntry $entry) => $entry->rowKey())
            ->merge($this->canEdit ? $this->extraRows : [])
            ->unique()
            ->values();

        $projects = Project::whereIn('job_number', $keys->map(fn (string $key) => TimesheetEntry::parseRowKey($key)['job_number'])->filter())
            ->pluck('job_name', 'job_number');
        $extras = Extra::whereKey($keys->map(fn (string $key) => TimesheetEntry::parseRowKey($key)['extra_id'])->filter())->get()->keyBy('id');

        return $keys
            ->map(function (string $key) use ($projects, $extras) {
                $row = TimesheetEntry::parseRowKey($key);
                $cells = $this->entries
                    ->filter(fn (TimesheetEntry $entry) => $entry->rowKey() === $key)
                    ->keyBy(fn (TimesheetEntry $entry) => $entry->work_date->toDateString());

                return [
                    'key' => $key,
                    'category' => $row['category'],
                    'jobNumber' => $row['job_number'],
                    'jobName' => $row['job_number'] ? ($projects[$row['job_number']] ?? __('Unknown project')) : null,
                    'phase' => match (true) {
                        $row['extra_id'] !== null => $extras[$row['extra_id']]?->label() ?? __('Unknown extra'),
                        $row['category'] === TimeCategory::Office => OfficeActivity::tryFrom((string) $row['phase_code'])?->label(),
                        default => $row['phase_code'],
                    },
                    'isExtra' => $row['extra_id'] !== null,
                    'workValue' => match (true) {
                        $row['extra_id'] !== null => 'extra:'.$row['extra_id'],
                        $row['category']->isTimeOff() => $row['category']->value,
                        default => (string) $row['phase_code'],
                    },
                    'workOptions' => $this->canEdit ? $this->workOptions($row['category'], $row['job_number']) : collect(),
                    'notes' => $notes = $cells->pluck('note')->filter()->unique()->values(),
                    'description' => $notes->first() ?? ($this->rowNotes[$key] ?? ''),
                    'notesDiffer' => $notes->count() > 1,
                    'cells' => $cells,
                    'total' => (float) $cells->sum('hours'),
                ];
            })
            ->sortBy(fn (array $row) => [
                array_search($row['category'], TimeCategory::cases(), true),
                mb_strtolower((string) $row['jobName']),
                $row['category'] === TimeCategory::Office
                    ? array_search(OfficeActivity::tryFrom((string) TimesheetEntry::parseRowKey($row['key'])['phase_code']), OfficeActivity::cases(), true)
                    : Phase::seqOf((string) $row['phase']),
            ])
            ->values();
    }

    /** @return array{byDay: array<string, float>, total: float} */
    #[Computed]
    public function totals(): array
    {
        $byDay = $this->entries
            ->groupBy(fn (TimesheetEntry $entry) => $entry->work_date->toDateString())
            ->map(fn (Collection $entries) => (float) $entries->sum('hours'));

        return [
            'byDay' => $byDay->all(),
            'total' => (float) $byDay->sum(),
        ];
    }

    /**
     * Time off taken in the calendar year of the week shown, per kind, in
     * hours and in days of a full 7.5 h day.
     *
     * @return Collection<int, array{category: TimeCategory, hours: float, days: float, allowed: ?float, left: ?float}>
     */
    #[Computed]
    public function timeOffThisYear(): Collection
    {
        $year = $this->weekStart->addDays(6)->year;

        $hoursByCategory = TimesheetEntry::query()
            ->where('user_id', $this->person->id)
            ->whereBetween('work_date', ["{$year}-01-01", "{$year}-12-31"])
            ->whereIn('category', collect(TimeCategory::cases())->filter->isTimeOff()->map->value)
            ->get(['category', 'hours'])
            ->groupBy(fn (TimesheetEntry $entry) => $entry->category->value)
            ->map(fn (Collection $entries) => (float) $entries->sum('hours'));

        $allowance = TimeOffAllowance::where(['user_id' => $this->person->id, 'year' => $year])->first();
        $allowed = [
            TimeCategory::Vacation->value => $allowance?->vacation_days,
            TimeCategory::Sick->value => $allowance?->sick_days,
        ];

        return collect(TimeCategory::cases())
            ->filter->isTimeOff()
            ->map(fn (TimeCategory $category) => [
                'category' => $category,
                'hours' => $hours = $hoursByCategory[$category->value] ?? 0.0,
                'days' => $days = $hours / ProjectWorkPlan::FullDay,
                'allowed' => $isSet = ($allowed[$category->value] ?? null) !== null ? (float) $allowed[$category->value] : null,
                'left' => $isSet === null ? null : round($isSet - $days, 2),
            ])
            ->values();
    }

    public function previousWeek(): void
    {
        $this->goToWeek($this->weekStart->subWeek()->toDateString());
    }

    public function nextWeek(): void
    {
        $this->goToWeek($this->weekStart->addWeek()->toDateString());
    }

    public function goToWeek(?string $date): void
    {
        $this->week = $this->normalizedWeek($date);
        $this->extraRows = [];
        $this->rowNotes = [];
        $this->resetErrorBag();
        $this->refreshWeek();
    }

    public function updatedPersonId(): void
    {
        $this->extraRows = [];
        $this->rowNotes = [];
        $this->resetErrorBag();
        $this->refreshWeek();
    }

    public function saveHours(string $rowKey, string $date, ?string $hours, SaveTimesheetEntryAction $save): void
    {
        $this->ensureOwnWeek($date);
        $this->resetErrorBag();

        $current = $this->entryFor($rowKey, $date);

        if (SaveTimesheetEntryAction::parseHours($hours) === $current?->hours) {
            return;
        }

        $note = $current ? $current->note : $this->rowNote($rowKey);

        $this->keepRow($rowKey);
        $save->execute($this->person, $rowKey, $date, $hours, $note);

        $this->refreshWeek();
    }

    /** One description per row, as Mosaic has it: it goes on each day's hours in that row this week. */
    public function saveRowNote(string $rowKey, ?string $note, SaveTimesheetEntryAction $save): void
    {
        abort_unless($this->canEdit, 403);
        $this->resetErrorBag();

        $note = trim((string) $note);

        if (mb_strlen($note) > 2000) {
            $this->addError('timesheet', __('Keep a description under 2,000 characters.'));

            return;
        }

        $entries = $this->entries->filter(fn (TimesheetEntry $entry) => $entry->rowKey() === $rowKey);

        if ($entries->isEmpty()) {
            $this->rowNotes[$rowKey] = $note;

            return;
        }

        $entries->each(fn (TimesheetEntry $entry) => $save->setNote($entry, $note));
        unset($this->rowNotes[$rowKey]);

        $this->refreshWeek();
    }

    /**
     * The Work category column: a project's phase or extra, what office time
     * was for, or the kind of time off. Moves the row's hours this week.
     */
    public function changeWorkCategory(string $rowKey, string $value, SaveTimesheetEntryAction $save): void
    {
        abort_unless($this->canEdit, 403);
        $this->resetErrorBag();

        $row = TimesheetEntry::parseRowKey($rowKey);
        $newKey = match (true) {
            $row['category'] === TimeCategory::Project && str_starts_with($value, 'extra:') => TimesheetEntry::makeRowKey(TimeCategory::Project, $row['job_number'], Phase::Hours, (int) substr($value, 6)),
            $row['category'] === TimeCategory::Project => TimesheetEntry::makeRowKey(TimeCategory::Project, $row['job_number'], $value ?: null),
            $row['category'] === TimeCategory::Office => TimesheetEntry::makeRowKey(TimeCategory::Office, null, $value ?: null),
            default => TimesheetEntry::makeRowKey(TimeCategory::tryFrom($value) ?? $row['category'], null, null),
        };

        if ($newKey === $rowKey) {
            return;
        }

        if (TimeCategory::tryFrom(explode('|', $newKey)[0])?->isTimeOff() !== $row['category']->isTimeOff()) {
            abort(422);
        }

        if ($this->rows->contains('key', $newKey)) {
            $this->addError('timesheet', __('That row is already on this week. Put the hours there instead.'));

            return;
        }

        $save->moveRow(
            $this->person,
            $this->entries->filter(fn (TimesheetEntry $entry) => $entry->rowKey() === $rowKey),
            $newKey,
        );

        $this->extraRows = array_values(array_map(fn (string $key) => $key === $rowKey ? $newKey : $key, $this->extraRows));

        if (array_key_exists($rowKey, $this->rowNotes)) {
            $this->rowNotes[$newKey] = $this->rowNotes[$rowKey];
            unset($this->rowNotes[$rowKey]);
        }

        $this->refreshWeek();
    }

    public function addRow(): void
    {
        abort_unless($this->canEdit, 403);

        $validated = $this->validate([
            'newRow.category' => ['required', Rule::enum(TimeCategory::class)],
            'newRow.job_number' => [Rule::requiredIf($this->newRow['category'] === TimeCategory::Project->value), 'nullable', 'string', Rule::exists('projects', 'job_number')],
            'newRow.phase_code' => ['nullable', 'string', Rule::in($this->newRow['category'] === TimeCategory::Office->value ? OfficeActivity::values() : [...Phase::codes(), Phase::Hours])],
            'newRow.extra_id' => ['nullable', 'integer', Rule::exists('extras', 'id')->where('job_number', $this->newRow['job_number'])->where('status', 'active')],
        ], attributes: [
            'newRow.job_number' => __('project'),
            'newRow.phase_code' => __('phase'),
        ])['newRow'];

        $category = TimeCategory::from($validated['category']);
        $extraId = filled($validated['extra_id'] ?? null) ? (int) $validated['extra_id'] : null;
        $key = $category->needsProject()
            ? TimesheetEntry::makeRowKey(
                $category,
                $validated['job_number'],
                $extraId ? Phase::Hours : ($validated['phase_code'] ?: null),
                $extraId,
            )
            : TimesheetEntry::makeRowKey($category, null, $category === TimeCategory::Office ? ($validated['phase_code'] ?: null) : null);

        $this->keepRow($key);

        $this->newRow = ['category' => TimeCategory::Project->value, 'job_number' => '', 'phase_code' => '', 'extra_id' => ''];
        unset($this->rows);
    }

    /** A row with hours asks first, in the page rather than a browser confirm() some browsers block. */
    public function askToRemoveRow(string $rowKey, SaveTimesheetEntryAction $save): void
    {
        abort_unless($this->canEdit, 403);

        if ((float) ($this->rows->firstWhere('key', $rowKey)['total'] ?? 0) == 0) {
            $this->removeRow($rowKey, $save);

            return;
        }

        $this->removing = $rowKey;
        $this->confirmingRemove = true;
    }

    public function removeRow(string $rowKey, SaveTimesheetEntryAction $save): void
    {
        abort_unless($this->canEdit, 403);

        $this->confirmingRemove = false;
        $this->removing = '';

        $this->entries
            ->filter(fn (TimesheetEntry $entry) => $entry->rowKey() === $rowKey)
            ->each(fn (TimesheetEntry $entry) => $save->delete($entry));

        $this->extraRows = array_values(array_diff($this->extraRows, [$rowKey]));
        $this->refreshWeek();
    }

    /** Mosaic's "copy rows from last week": the rows, not the hours. */
    public function copyPreviousRows(): void
    {
        abort_unless($this->canEdit, 403);

        TimesheetEntry::query()
            ->where('user_id', $this->person->id)
            ->forWeek($this->weekStart->subWeek())
            ->get()
            ->each(fn (TimesheetEntry $entry) => $this->keepRow($entry->rowKey()));

        unset($this->rows);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.timesheets.timesheet', [
            'projectGroups' => $projectGroups = $this->canEdit ? $this->projectGroups($this->person) : collect(),
            'picker' => $this->canEdit ? $this->picker($projectGroups) : [],
            'people' => $user->can(Permission::ViewAllTimesheets->value)
                ? User::query()->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }

    /**
     * The add-row picker's projects: the ones Mosaic has you on first, then the
     * active ones by type (Multi-family, Multiplex, CHC…), then inactive.
     *
     * @return Collection<string, Collection<int, Project>>
     */
    protected function projectGroups(User $user): Collection
    {
        $assigned = $user->ownJobNumbers();
        $mine = $this->assignedLabel();
        $order = [$mine, ...array_map(fn (string $type) => __($type), array_values(array_unique(self::ProjectTypes))), __('Other'), __('Inactive')];

        return Project::query()
            ->orderBy('job_name')
            ->get(['job_number', 'job_name', 'division', 'active'])
            ->groupBy(fn (Project $project) => match (true) {
                in_array($project->job_number, $assigned, true) => $mine,
                ! $project->active => __('Inactive'),
                default => $this->projectType($project) ?? __('Other'),
            })
            ->sortBy(fn (Collection $group, string $label) => array_search($label, $order, true))
            ->toBase();
    }

    /**
     * What the picker's Alpine component works from. Projects outside a type
     * group carry their type beside the job number.
     *
     * @param  Collection<string, Collection<int, Project>>  $projectGroups
     * @return array{groups: array<int, array<string, mixed>>, office: array<int, array{value: string, label: string}>, categories: array<int, array<string, string>>, phases: array<int, array<string, string>>, extras: array<string, array<int, array{id: int, name: string}>>}
     */
    protected function picker(Collection $projectGroups): array
    {
        $typed = fn (string $label) => in_array($label, [$this->assignedLabel(), __('Inactive')], true);

        return [
            'groups' => $projectGroups->map(fn (Collection $projects, string $label) => [
                'label' => $label,
                'inactive' => $label === __('Inactive'),
                'items' => $projects->map(fn (Project $project) => [
                    'job' => $project->job_number,
                    'name' => $project->job_name,
                    'type' => (string) $this->projectType($project),
                    'meta' => collect([$typed($label) ? $this->projectType($project) : null, $project->job_number])->filter()->join(' · '),
                ])->values()->all(),
            ])->values()->all(),
            // Office is picked by what it was for, as on Mosaic's Office project; the rest are time off.
            'office' => array_map(fn (OfficeActivity $activity) => ['value' => $activity->value, 'label' => $activity->label()], OfficeActivity::cases()),
            'categories' => collect(TimeCategory::cases())
                ->filter(fn (TimeCategory $category) => $category->isTimeOff())
                ->map(fn (TimeCategory $category) => ['value' => $category->value, 'label' => $category->label()])
                ->values()
                ->all(),
            'phases' => [
                ['code' => '', 'name' => __('No particular phase')],
                ...array_map(fn (string $code) => ['code' => $code, 'name' => ProjectTemplates::Names[$code] ?? $code], [...Phase::codes(), Phase::Hours]),
            ],
            // Extras an admin has made active on the Extras page, by project.
            'extras' => Extra::where('status', 'active')
                ->orderBy('code')
                ->orderBy('title')
                ->get()
                ->groupBy('job_number')
                ->map(fn (Collection $extras) => $extras->map(fn (Extra $extra) => ['id' => $extra->id, 'name' => $extra->label()])->values()->all())
                ->all(),
        ];
    }

    /** The picker's first group: the projects Management has this person on. */
    protected function assignedLabel(): string
    {
        return $this->isOwn ? __('Your projects') : __(':name’s projects', ['name' => $this->person->name]);
    }

    protected function projectType(Project $project): ?string
    {
        $type = self::ProjectTypes[strtoupper((string) $project->division)] ?? null;

        return $type ? __($type) : null;
    }

    protected function entryFor(string $rowKey, string $date): ?TimesheetEntry
    {
        return $this->entries->first(
            fn (TimesheetEntry $entry) => $entry->rowKey() === $rowKey && $entry->work_date->toDateString() === $date,
        );
    }

    /**
     * What a row's Work category can be: a project's phases and active
     * extras, what office time was for, or the kinds of time off.
     *
     * @return Collection<int, array{value: string, label: string}>
     */
    protected function workOptions(TimeCategory $category, ?string $jobNumber): Collection
    {
        return match (true) {
            $category->isTimeOff() => collect(TimeCategory::cases())
                ->filter(fn (TimeCategory $kind) => $kind->isTimeOff())
                ->map(fn (TimeCategory $kind) => ['value' => $kind->value, 'label' => $kind->label()])
                ->values(),
            $category === TimeCategory::Office => collect([
                ['value' => '', 'label' => __('General')],
                ...array_map(fn (OfficeActivity $activity) => ['value' => $activity->value, 'label' => $activity->label()], OfficeActivity::cases()),
            ]),
            default => collect([
                ['value' => '', 'label' => __('No phase')],
                ...array_map(fn (string $code) => ['value' => $code, 'label' => ProjectTemplates::Names[$code] ?? $code], [...Phase::codes(), Phase::Hours]),
                ...Extra::where(['job_number' => $jobNumber, 'status' => 'active'])->orderBy('code')->get()
                    ->map(fn (Extra $extra) => ['value' => 'extra:'.$extra->id, 'label' => __('Extra: :name', ['name' => $extra->label()])]),
            ]),
        };
    }

    /** The description a row's new hours take: the one already on its days this week, or one typed before any hours. */
    protected function rowNote(string $rowKey): ?string
    {
        return $this->entries->first(fn (TimesheetEntry $entry) => $entry->rowKey() === $rowKey && filled($entry->note))?->note
            ?? ($this->rowNotes[$rowKey] ?? null);
    }

    protected function keepRow(string $rowKey): void
    {
        if (! in_array($rowKey, $this->extraRows, true)) {
            $this->extraRows[] = $rowKey;
        }
    }

    /** Writes go to a sheet you may edit, and only for a day on the week shown. */
    protected function ensureOwnWeek(string $date): void
    {
        abort_unless($this->canEdit, 403);
        abort_unless($this->days->contains('date', $date), 422);
    }

    protected function normalizedWeek(?string $date): string
    {
        try {
            $day = $date ? CarbonImmutable::parse($date) : CarbonImmutable::today();
        } catch (\Throwable) {
            $day = CarbonImmutable::today();
        }

        return $day->startOfWeek()->toDateString();
    }

    protected function refreshWeek(): void
    {
        unset($this->weekStart, $this->person, $this->isOwn, $this->canEdit, $this->days, $this->entries, $this->rows, $this->totals, $this->timeOffThisYear);
    }
}
