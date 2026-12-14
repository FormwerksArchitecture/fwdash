<?php

namespace App\Livewire\Management;

use App\Actions\Management\EnsureUserForTeamMemberAction;
use App\Actions\Team\SaveTeamMemberAction;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The staff list and what each person can do in the Dashboard. Adding someone
 * sets up their sign-in too, so they can log time from their first day.
 *
 * @property-read Collection<int, array{member: TeamMember, user: ?User}> $people
 * @property-read Collection<int, User> $notOnList
 */
#[Title('People · Management')]
class People extends Component
{
    public bool $editorOpen = false;

    public ?int $editingId = null;

    public bool $showLeft = false;

    /** @var array{name: string, full_name: string, email: string, tier: string, grp: string, default_boss: string, active: bool, role: string} */
    public array $form = [];

    public function mount(): void
    {
        $this->authorize(Permission::EditTeam->value);
    }

    /** @return Collection<int, array{member: TeamMember, user: ?User}> */
    #[Computed]
    public function people(): Collection
    {
        $users = User::with('roles')->get()->keyBy(fn (User $user) => Str::lower($user->email));

        return TeamMember::query()
            ->when(! $this->showLeft, fn ($query) => $query->where('active', true))
            ->orderByDesc('active')
            ->orderByRaw("case tier when 'partner' then 0 when 'pm' then 1 else 2 end")
            ->orderBy('name')
            ->get()
            ->map(fn (TeamMember $member) => [
                'member' => $member,
                'user' => $member->email ? $users->get(Str::lower($member->email)) : null,
            ]);
    }

    /** People who have signed in but are not on the staff list. */
    #[Computed]
    public function notOnList(): Collection
    {
        $emails = TeamMember::whereNotNull('email')->pluck('email')->map(fn (string $email) => Str::lower($email));

        return User::with('roles')->orderBy('name')->get()
            ->reject(fn (User $user) => $emails->contains(Str::lower($user->email)))
            ->values();
    }

    public function addPerson(?int $fromUserId = null): void
    {
        $this->authorize(Permission::EditTeam->value);

        $user = $fromUserId ? User::findOrFail($fromUserId) : null;

        $this->editingId = null;
        $this->form = [
            'name' => $user ? Str::before($user->name, ' ') : '',
            'full_name' => $user->name ?? '',
            'email' => $user->email ?? '',
            'tier' => 'staff',
            'grp' => 'other',
            'default_boss' => '',
            'active' => true,
            'role' => $user?->primaryRole()->value ?? Role::Staff->value,
        ];
        $this->resetValidation();
        $this->editorOpen = true;
    }

    public function editPerson(int $id): void
    {
        $this->authorize(Permission::EditTeam->value);

        $member = TeamMember::findOrFail($id);
        $user = $member->email ? User::where('email', Str::lower($member->email))->first() : null;

        $this->editingId = $id;
        $this->form = [
            'name' => $member->name,
            'full_name' => $member->full_name ?? '',
            'email' => $member->email ?? '',
            'tier' => $member->tier,
            'grp' => $member->grp ?? 'other',
            'default_boss' => $member->default_boss ?? '',
            'active' => $member->active,
            'role' => $user?->primaryRole()->value ?? Role::Staff->value,
        ];
        $this->resetValidation();
        $this->editorOpen = true;
    }

    public function savePerson(SaveTeamMemberAction $saveMember, EnsureUserForTeamMemberAction $ensureUser, AuditLogger $audit): void
    {
        $this->authorize(Permission::EditTeam->value);

        $this->validate(['form.role' => ['required', Rule::enum(Role::class)]], attributes: ['form.role' => __('access')]);

        $member = DB::transaction(function () use ($saveMember, $ensureUser, $audit) {
            $member = $saveMember->execute($this->form, $this->editingId ? TeamMember::findOrFail($this->editingId) : null);

            if ($member->email) {
                $role = Role::from($this->form['role']);
                $user = $ensureUser->execute($member, auth()->user()->can(Permission::ManageUsers->value) ? $role : null);

                if ($user->primaryRole() !== $role && auth()->user()->can(Permission::ManageUsers->value)) {
                    $this->changeRole($user, $role, $audit);
                }
            }

            return $member;
        });

        $this->editorOpen = false;
        unset($this->people, $this->notOnList);

        session()->flash('status', __(':name saved.', ['name' => $member->displayName()]));
    }

    /** Access for someone on the staff list, setting up their sign-in if they have not signed in yet. */
    public function setMemberRole(int $memberId, string $role, EnsureUserForTeamMemberAction $ensureUser, AuditLogger $audit): void
    {
        $this->authorize(Permission::ManageUsers->value);

        $role = Role::from($role);
        $user = $ensureUser->execute(TeamMember::findOrFail($memberId), $role);

        if ($user->primaryRole() !== $role) {
            $this->changeRole($user, $role, $audit);
        }

        unset($this->people, $this->notOnList);
    }

    public function setRole(int $userId, string $role, AuditLogger $audit): void
    {
        $this->authorize(Permission::ManageUsers->value);

        $this->changeRole(User::findOrFail($userId), Role::from($role), $audit);

        unset($this->people, $this->notOnList);
    }

    public function render(): View
    {
        return view('livewire.management.people', [
            'roles' => Role::cases(),
            'partners' => TeamMember::active()->where('tier', 'partner')->orderBy('name')->get(),
            'canSetRoles' => auth()->user()->can(Permission::ManageUsers->value),
        ]);
    }

    protected function changeRole(User $user, Role $role, AuditLogger $audit): void
    {
        if ($user->is(auth()->user()) && $role !== Role::Admin) {
            $this->addError('role', __('You cannot remove your own admin access.'));

            return;
        }

        $before = ['role' => $user->primaryRole()->value];
        $user->syncRoles($role->value);

        $audit->log('update', 'users', $user->id, before: $before, after: ['role' => $role->value]);
    }
}
