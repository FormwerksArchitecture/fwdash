<?php

namespace App\Livewire\Management;

use App\Actions\Management\EnsureUserForTeamMemberAction;
use App\Enums\Permission;
use App\Enums\TimeCategory;
use App\Models\ProjectWorkPlan;
use App\Models\TeamMember;
use App\Models\TimeOffAllowance;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Each person's vacation and sick days for the year against what their
 * timesheets show they have taken. A day is 7.5 hours.
 *
 * @property-read Collection<int, array{member: TeamMember, user: ?User, vacationDays: ?float, sickDays: ?float, taken: array<string, float>}> $rows
 */
#[Title('Time off · Management')]
class TimeOff extends Component
{
    /** The allowances an admin sets; the rest are only counted. */
    public const Allowances = ['vacation_days' => TimeCategory::Vacation, 'sick_days' => TimeCategory::Sick];

    #[Url]
    public ?int $year = null;

    public function mount(): void
    {
        $this->authorize(Permission::ViewAllTimesheets->value);

        $this->year ??= now()->year;
    }

    /** @return Collection<int, array{member: TeamMember, user: ?User, vacationDays: ?float, sickDays: ?float, taken: array<string, float>}> */
    #[Computed]
    public function rows(): Collection
    {
        $users = User::all()->keyBy(fn (User $user) => Str::lower($user->email));
        $allowances = TimeOffAllowance::where('year', $this->year)->get()->keyBy('user_id');
        $taken = TimesheetEntry::query()
            ->whereIn('category', array_map(fn (TimeCategory $category) => $category->value, self::timeOffCategories()))
            ->whereBetween('work_date', ["{$this->year}-01-01", "{$this->year}-12-31"])
            ->selectRaw('user_id, category, sum(hours) as hours')
            ->groupBy('user_id', 'category')
            ->get()
            ->groupBy('user_id');

        return TeamMember::active()
            ->orderBy('name')
            ->get()
            ->map(function (TeamMember $member) use ($users, $allowances, $taken) {
                $user = $member->email ? $users->get(Str::lower($member->email)) : null;
                $allowance = $user ? $allowances->get($user->id) : null;
                $hours = $user ? $taken->get($user->id, collect())->mapWithKeys(fn ($row) => [$row->category->value => (float) $row->hours]) : collect();

                return [
                    'member' => $member,
                    'user' => $user,
                    'vacationDays' => $allowance?->vacation_days === null ? null : (float) $allowance->vacation_days,
                    'sickDays' => $allowance?->sick_days === null ? null : (float) $allowance->sick_days,
                    'taken' => collect(self::timeOffCategories())->mapWithKeys(fn (TimeCategory $category) => [
                        $category->value => round(($hours[$category->value] ?? 0) / ProjectWorkPlan::FullDay, 2),
                    ])->all(),
                ];
            });
    }

    /** Sets one person's vacation or sick days for the year; blank clears it. */
    public function saveAllowance(int $memberId, string $field, ?string $value, EnsureUserForTeamMemberAction $ensureUser, AuditLogger $audit): void
    {
        $this->authorize(Permission::ManageTimesheets->value);

        abort_unless(array_key_exists($field, self::Allowances), 422);

        $value = trim((string) $value);

        if ($value !== '' && (! is_numeric($value) || (float) $value < 0 || (float) $value > 365)) {
            throw ValidationException::withMessages(['allowance' => __('Days are a number from 0 to 365.')]);
        }

        $user = $ensureUser->execute(TeamMember::findOrFail($memberId));
        $allowance = TimeOffAllowance::firstOrNew(['user_id' => $user->id, 'year' => $this->year]);
        $before = $allowance->exists ? $allowance->only($field) : null;

        $allowance->{$field} = $value === '' ? null : round((float) $value, 2);
        $allowance->save();

        $audit->log($before ? 'update' : 'insert', 'time_off_allowances', "{$user->id}|{$this->year}", before: $before, after: $allowance->only($field));

        unset($this->rows);
    }

    /** Copies last year's allowances into this year for anyone who has none yet. */
    public function copyLastYear(AuditLogger $audit): void
    {
        $this->authorize(Permission::ManageTimesheets->value);

        $copied = TimeOffAllowance::where('year', $this->year - 1)->get()
            ->reject(fn (TimeOffAllowance $last) => TimeOffAllowance::where(['user_id' => $last->user_id, 'year' => $this->year])->exists())
            ->each(fn (TimeOffAllowance $last) => TimeOffAllowance::create([...$last->only(['user_id', 'vacation_days', 'sick_days']), 'year' => $this->year]))
            ->count();

        if ($copied) {
            $audit->log('insert', 'time_off_allowances', "copy|{$this->year}", after: ['from' => $this->year - 1, 'count' => $copied]);
        }

        unset($this->rows);
    }

    public function render(): View
    {
        return view('livewire.management.time-off', [
            'canEdit' => auth()->user()->can(Permission::ManageTimesheets->value),
            'categories' => self::timeOffCategories(),
            'hasLastYear' => TimeOffAllowance::where('year', $this->year - 1)->exists(),
        ]);
    }

    /** @return array<int, TimeCategory> */
    public static function timeOffCategories(): array
    {
        return array_values(array_filter(TimeCategory::cases(), fn (TimeCategory $category) => $category->isTimeOff()));
    }
}
