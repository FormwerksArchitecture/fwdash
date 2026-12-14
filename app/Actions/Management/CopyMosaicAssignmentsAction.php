<?php

namespace App\Actions\Management;

use App\Models\AuditLog;
use App\Models\MosaicProjectRole;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\TeamMember;
use App\Support\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Brings over who Mosaic has on each project, once, so Project teams starts
 * where Mosaic left off. Only current roles for people on the staff list and
 * projects the Dashboard knows; anyone already on a project is left as is.
 */
class CopyMosaicAssignmentsAction
{
    /** Mosaic roles that make someone the PM on the job rather than a member. */
    protected const PmRoles = ['Project Manager', 'Senior Project Manager'];

    public function __construct(protected AuditLogger $audit) {}

    /** Whether the copy has been done; it is offered only once, so people taken off stay off. */
    public static function hasRun(): bool
    {
        return AuditLog::where(['table_name' => 'project_assignments', 'record_key' => 'mosaic-copy'])->exists();
    }

    /** @return int How many people were put on projects. */
    public function execute(): int
    {
        $members = TeamMember::active()->whereNotNull('email')->pluck('name', 'email')->mapWithKeys(fn (string $name, string $email) => [Str::lower($email) => $name]);
        $projects = Project::pluck('job_number')->flip();
        $existing = ProjectAssignment::get(['job_number', 'member_name'])->map(fn (ProjectAssignment $row) => "{$row->job_number}|{$row->member_name}")->flip();
        $setBy = auth()->user()->name ?? 'system';

        $rows = MosaicProjectRole::query()
            ->current()
            ->get(['email', 'job_number', 'role'])
            ->map(fn (MosaicProjectRole $role) => [
                'job_number' => $role->job_number,
                'member_name' => $members[Str::lower($role->email)] ?? null,
                'role' => in_array($role->role, self::PmRoles, true) ? 'pm' : 'member',
                'position' => in_array($role->role, ProjectAssignment::Positions, true) ? $role->role : null,
            ])
            ->filter(fn (array $row) => $row['member_name'] !== null && $projects->has($row['job_number']))
            ->unique(fn (array $row) => "{$row['job_number']}|{$row['member_name']}")
            ->reject(fn (array $row) => $existing->has("{$row['job_number']}|{$row['member_name']}"))
            ->map(fn (array $row) => [...$row, 'set_by' => $setBy, 'set_at' => now()])
            ->values();

        DB::transaction(function () use ($rows) {
            $rows->chunk(200)->each(fn ($chunk) => ProjectAssignment::insert($chunk->all()));

            $this->audit->log('insert', 'project_assignments', 'mosaic-copy', after: ['count' => $rows->count()]);
        });

        return $rows->count();
    }
}
