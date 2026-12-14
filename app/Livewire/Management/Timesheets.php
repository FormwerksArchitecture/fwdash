<?php

namespace App\Livewire\Management;

use App\Actions\Management\EnsureUserForTeamMemberAction;
use App\Enums\Permission;
use App\Enums\TimeCategory;
use App\Models\ProjectWorkPlan;
use App\Models\TeamMember;
use App\Models\TimesheetEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

/**
 * Everyone's week at a glance, flagging anyone short of a full week (7.5 h a
 * weekday; for this week, the weekdays already over). Open a person's week to
 * read it, or fix it with Manage timesheets.
 *
 * @property-read CarbonImmutable $weekStart
 * @property-read Collection<int, string> $days
 * @property-read float $expected
 * @property-read Collection<int, array{member: TeamMember, user: ?User, byDay: array<string, float>, project: float, office: float, timeOff: float, total: float, short: float}> $rows
 */
#[Title('Timesheets · Management')]
class Timesheets extends Component
{
    #[Url]
    public ?string $week = null;

    public function mount(): void
    {
        $this->authorize(Permission::ViewAllTimesheets->value);

        $this->week = $this->normalizedWeek($this->week);
    }

    #[Computed]
    public function weekStart(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->week);
    }

    /** @return Collection<int, string> */
    #[Computed]
    public function days(): Collection
    {
        return collect(range(0, 6))->map(fn (int $offset) => $this->weekStart->addDays($offset)->toDateString());
    }

    /** The hours a full-time person should have logged by now this week. */
    #[Computed]
    public function expected(): float
    {
        $weekdaysOver = $this->days
            ->map(fn (string $date) => CarbonImmutable::parse($date))
            ->filter(fn (CarbonImmutable $day) => $day->isWeekday() && $day->lt(CarbonImmutable::today()))
            ->count();

        return $weekdaysOver * ProjectWorkPlan::FullDay;
    }

    /** @return Collection<int, array{member: TeamMember, user: ?User, byDay: array<string, float>, project: float, office: float, timeOff: float, total: float, short: float}> */
    #[Computed]
    public function rows(): Collection
    {
        $users = User::all()->keyBy(fn (User $user) => Str::lower($user->email));
        $entries = TimesheetEntry::query()
            ->forWeek($this->weekStart)
            ->get(['user_id', 'work_date', 'category', 'hours'])
            ->groupBy('user_id');

        return TeamMember::active()
            ->orderBy('name')
            ->get()
            ->map(function (TeamMember $member) use ($users, $entries) {
                $user = $member->email ? $users->get(Str::lower($member->email)) : null;
                $mine = $user ? $entries->get($user->id, collect()) : collect();
                $sum = fn (Collection $rows) => round((float) $rows->sum(fn (TimesheetEntry $entry) => (float) $entry->hours), 2);
                $total = $sum($mine);

                return [
                    'member' => $member,
                    'user' => $user,
                    'byDay' => $this->days->mapWithKeys(fn (string $date) => [$date => $sum($mine->filter(fn (TimesheetEntry $entry) => $entry->work_date->toDateString() === $date))])->all(),
                    'project' => $sum($mine->where('category', TimeCategory::Project)),
                    'office' => $sum($mine->where('category', TimeCategory::Office)),
                    'timeOff' => $sum($mine->filter(fn (TimesheetEntry $entry) => $entry->category->isTimeOff())),
                    'total' => $total,
                    'short' => max(0.0, round($this->expected - $total, 2)),
                ];
            });
    }

    public function goToWeek(?string $date): void
    {
        $this->week = $this->normalizedWeek($date);
        unset($this->weekStart, $this->days, $this->expected, $this->rows);
    }

    public function previousWeek(): void
    {
        $this->goToWeek($this->weekStart->subWeek()->toDateString());
    }

    public function nextWeek(): void
    {
        $this->goToWeek($this->weekStart->addWeek()->toDateString());
    }

    /** Opens a person's week, setting up their sign-in first if they have not signed in yet. */
    public function openWeek(int $memberId, EnsureUserForTeamMemberAction $ensureUser): Redirector|RedirectResponse
    {
        $this->authorize(Permission::ViewAllTimesheets->value);

        $user = $ensureUser->execute(TeamMember::findOrFail($memberId));

        return redirect()->route('timesheets', ['person' => $user->id, 'week' => $this->week]);
    }

    public function render(): View
    {
        return view('livewire.management.timesheets', [
            'canFix' => auth()->user()->can(Permission::ManageTimesheets->value),
        ]);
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
}
