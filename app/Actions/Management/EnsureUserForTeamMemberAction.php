<?php

namespace App\Actions\Management;

use App\Enums\Role;
use App\Models\TeamMember;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/*
 * Timesheets and time off belong to a sign-in. Someone on the staff list who
 * has not signed in yet gets one ahead of time, as Staff, under their work
 * email; their first Microsoft sign-in then picks it up by that email.
 */
class EnsureUserForTeamMemberAction
{
    public function __construct(protected AuditLogger $audit) {}

    public function execute(TeamMember $member, ?Role $role = null): User
    {
        if (blank($member->email)) {
            throw ValidationException::withMessages(['person' => __(':name needs an email on the staff list first.', ['name' => $member->displayName()])]);
        }

        $user = User::firstOrNew(['email' => Str::lower($member->email)]);

        if (! $user->exists) {
            $user->name = $member->displayName();
            $user->save();

            $this->audit->log('insert', 'users', $user->id, after: ['name' => $user->name, 'email' => $user->email, 'role' => ($role ?? Role::Staff)->value]);
        }

        if ($user->roles()->doesntExist()) {
            $user->assignRole(($role ?? Role::Staff)->value);
        }

        return $user;
    }
}
