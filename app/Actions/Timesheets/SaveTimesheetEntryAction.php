<?php

namespace App\Actions\Timesheets;

use App\Enums\OfficeActivity;
use App\Enums\Phase;
use App\Enums\TimeCategory;
use App\Models\Extra;
use App\Models\Project;
use App\Models\TimesheetEntry;
use App\Models\User;
use App\Support\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
 * Writes one cell of a person's timesheet. Blank or zero hours clear the cell.
 * Hours are quarter hours, as in Mosaic, and "1:30" means an hour and a half.
 * Time against an extra (an active one on that project) also brings the
 * month's hourly billing line for it up to date, unconfirmed.
 */
class SaveTimesheetEntryAction
{
    public const MaxHoursPerDay = 24;

    public function __construct(
        protected AuditLogger $audit,
        protected SyncExtraHoursAction $syncExtraHours,
    ) {}

    public function execute(User $user, string $rowKey, string $date, ?string $hours, ?string $note = null): ?TimesheetEntry
    {
        $row = $this->validatedRow($rowKey);
        $day = $this->validatedDate($date);
        $hours = self::parseHours($hours);
        $note = trim((string) $note) ?: null;

        $entry = TimesheetEntry::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $day)
            ->where('category', $row['category'])
            ->where(fn ($query) => $row['job_number'] === null ? $query->whereNull('job_number') : $query->where('job_number', $row['job_number']))
            ->where(fn ($query) => $row['phase_code'] === null ? $query->whereNull('phase_code') : $query->where('phase_code', $row['phase_code']))
            ->where(fn ($query) => $row['extra_id'] === null ? $query->whereNull('extra_id') : $query->where('extra_id', $row['extra_id']))
            ->first();

        if ($hours === null) {
            if ($entry) {
                $this->delete($entry, $user);
            }

            return null;
        }

        $otherHours = (float) TimesheetEntry::query()
            ->where('user_id', $user->id)
            ->whereDate('work_date', $day)
            ->when($entry, fn ($query) => $query->whereKeyNot($entry->id))
            ->sum('hours');

        if ($otherHours + (float) $hours > self::MaxHoursPerDay) {
            throw ValidationException::withMessages(['timesheet' => __('That would make :day more than :max hours.', [
                'day' => $day->format('l j M'),
                'max' => self::MaxHoursPerDay,
            ])]);
        }

        return DB::transaction(function () use ($user, $row, $day, $hours, $note, $entry) {
            if (! $entry) {
                $entry = TimesheetEntry::create([
                    ...$row,
                    'user_id' => $user->id,
                    'work_date' => $day->toDateString(),
                    'hours' => $hours,
                    'note' => $note,
                ]);

                $this->audit->log('insert', 'timesheet_entries', $entry->id, after: $entry->snapshot());
            } else {
                $before = $entry->snapshot();
                $entry->update(['hours' => $hours, 'note' => $note]);

                $this->audit->log('update', 'timesheet_entries', $entry->id, before: $before, after: $entry->snapshot());
            }

            $this->syncExtra($entry, $user);

            return $entry;
        });
    }

    /** The description on one day's hours; blank clears it. */
    public function setNote(TimesheetEntry $entry, ?string $note): void
    {
        $note = trim((string) $note) ?: null;

        if ($entry->note === $note) {
            return;
        }

        DB::transaction(function () use ($entry, $note) {
            $before = $entry->snapshot();
            $entry->update(['note' => $note]);

            $this->audit->log('update', 'timesheet_entries', $entry->id, before: $before, after: $entry->snapshot());
        });
    }

    /**
     * Moves a row's hours to another row: another phase or extra of the same
     * project, another kind of office time, or another kind of time off.
     *
     * @param  iterable<int, TimesheetEntry>  $entries
     */
    public function moveRow(User $user, iterable $entries, string $toRowKey): void
    {
        $row = $this->validatedRow($toRowKey);

        DB::transaction(function () use ($user, $entries, $row) {
            foreach ($entries as $entry) {
                $before = $entry->snapshot();
                $previous = clone $entry;

                $entry->update($row);

                $this->audit->log('update', 'timesheet_entries', $entry->id, before: $before, after: $entry->snapshot());

                $this->syncExtra($previous, $user);
                $this->syncExtra($entry->fresh(), $user);
            }
        });
    }

    public function delete(TimesheetEntry $entry, ?User $user = null): void
    {
        DB::transaction(function () use ($entry, $user) {
            $before = $entry->snapshot();
            $entry->delete();

            $this->audit->log('delete', 'timesheet_entries', $before['id'], before: $before);

            $this->syncExtra($entry, $user ?? $entry->user);
        });
    }

    protected function syncExtra(TimesheetEntry $entry, User $user): void
    {
        if ($entry->extra_id !== null && $entry->extra) {
            $this->syncExtraHours->execute($user, $entry->extra, CarbonImmutable::parse($entry->work_date));
        }
    }

    /** Hours as a decimal string, or null for a blank or zero cell. */
    public static function parseHours(?string $value): ?string
    {
        $value = trim(str_replace([' ', 'h', 'H'], '', (string) $value));

        if ($value === '') {
            return null;
        }

        if (preg_match('/^(\d+):([0-5]\d)$/', $value, $match)) {
            $value = (string) ((int) $match[1] + (int) $match[2] / 60);
        }

        if (! is_numeric($value)) {
            throw ValidationException::withMessages(['timesheet' => __('":value" isn\'t a number of hours.', ['value' => $value])]);
        }

        $hours = (float) $value;

        if ($hours < 0) {
            throw ValidationException::withMessages(['timesheet' => __('Hours cannot be negative.')]);
        }

        if ($hours == 0) {
            return null;
        }

        if (fmod($hours * 4, 1) != 0) {
            throw ValidationException::withMessages(['timesheet' => __('Log time in quarter hours (0.25, 0.5, 0.75).')]);
        }

        return number_format($hours, 2, '.', '');
    }

    /** @return array{category: TimeCategory, job_number: ?string, phase_code: ?string, extra_id: ?int} */
    protected function validatedRow(string $rowKey): array
    {
        try {
            $row = TimesheetEntry::parseRowKey($rowKey);
        } catch (\ValueError) {
            throw ValidationException::withMessages(['timesheet' => __('Unknown kind of time.')]);
        }

        if ($row['category'] === TimeCategory::Office) {
            if ($row['phase_code'] !== null && OfficeActivity::tryFrom($row['phase_code']) === null) {
                throw ValidationException::withMessages(['timesheet' => __('Unknown kind of office time.')]);
            }

            return [...$row, 'job_number' => null, 'extra_id' => null];
        }

        if (! $row['category']->needsProject()) {
            return [...$row, 'job_number' => null, 'phase_code' => null, 'extra_id' => null];
        }

        if ($row['job_number'] === null || ! Project::whereKey($row['job_number'])->exists()) {
            throw ValidationException::withMessages(['timesheet' => __('Pick a project for project time.')]);
        }

        if ($row['phase_code'] !== null && ! in_array($row['phase_code'], [...Phase::codes(), Phase::Hours], true)) {
            throw ValidationException::withMessages(['timesheet' => __('Unknown phase :phase.', ['phase' => $row['phase_code']])]);
        }

        if ($row['extra_id'] !== null) {
            $extra = Extra::find($row['extra_id']);

            if ($extra === null || $extra->job_number !== $row['job_number']) {
                throw ValidationException::withMessages(['timesheet' => __('That extra is not on this project.')]);
            }

            if ($extra->status !== 'active') {
                throw ValidationException::withMessages(['timesheet' => __(':extra is :status, so time can no longer go against it.', ['extra' => $extra->label(), 'status' => $extra->status])]);
            }

            $row['phase_code'] = Phase::Hours;
        }

        return $row;
    }

    protected function validatedDate(string $date): CarbonImmutable
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $date);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['timesheet' => __('Unknown date.')]);
        }
    }
}
