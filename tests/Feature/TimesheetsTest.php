<?php

use App\Actions\Timesheets\SaveTimesheetEntryAction;
use App\Enums\OfficeActivity;
use App\Enums\TimeCategory;
use App\Livewire\Timesheets\Timesheet;
use App\Models\Project;
use App\Models\TimesheetEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-28 10:00');

    Project::create(['job_number' => '#8016', 'job_name' => 'Seaton', 'active' => true]);
});

it('lets every role open their timesheet', function (string $role) {
    $user = User::factory()->{$role}()->create();

    $this->actingAs($user)->get(route('timesheets'))->assertOk()->assertSee('Timesheets');
})->with(['admin', 'manager', 'staff']);

it('limits staff to their projects and timesheets', function () {
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)->get(route('timesheets'))->assertOk()
        ->assertSee(route('projects.index'))
        ->assertDontSee(route('overview'));

    $this->actingAs($staff)->get(route('overview'))->assertForbidden();
});

it('saves, changes and clears hours in a cell', function () {
    $user = User::factory()->staff()->create();
    $row = TimesheetEntry::makeRowKey(TimeCategory::Project, '#8016', 'SD');

    $component = Livewire::actingAs($user)->test(Timesheet::class)
        ->assertSet('week', '2026-10-26')
        ->call('saveHours', $row, '2026-10-27', '1:30')
        ->assertHasNoErrors();

    $entry = TimesheetEntry::sole();
    expect($entry->user_id)->toBe($user->id)
        ->and($entry->job_number)->toBe('#8016')
        ->and($entry->phase_code)->toBe('SD')
        ->and($entry->hours)->toBe('1.50');

    $component->call('saveHours', $row, '2026-10-27', '7.5');
    expect(TimesheetEntry::sole()->hours)->toBe('7.50');

    $component->call('saveHours', $row, '2026-10-27', '');
    expect(TimesheetEntry::count())->toBe(0);
});

it('puts one description on every day of a row and on the row’s new hours', function () {
    $user = User::factory()->staff()->create();
    $row = TimesheetEntry::makeRowKey(TimeCategory::Office, null, null);

    Livewire::actingAs($user)->test(Timesheet::class)
        ->call('saveHours', $row, '2026-10-27', '2')
        ->call('saveHours', $row, '2026-10-28', '1')
        ->call('saveRowNote', $row, 'Staff meeting')
        ->assertHasNoErrors()
        ->call('saveHours', $row, '2026-10-28', '2.5')
        ->call('saveHours', $row, '2026-10-29', '1');

    expect(TimesheetEntry::orderBy('work_date')->get(['hours', 'note'])->toArray())->toBe([
        ['hours' => '2.00', 'note' => 'Staff meeting'],
        ['hours' => '2.50', 'note' => 'Staff meeting'],
        ['hours' => '1.00', 'note' => 'Staff meeting'],
    ]);
});

it('saves a description typed before the hours along with them', function () {
    $user = User::factory()->staff()->create();
    $row = TimesheetEntry::makeRowKey(TimeCategory::Office, null, null);

    $component = Livewire::actingAs($user)->test(Timesheet::class)
        ->set('extraRows', [$row])
        ->call('saveRowNote', $row, 'Staff meeting')
        ->assertHasNoErrors();

    expect(TimesheetEntry::count())->toBe(0);

    $component->call('saveHours', $row, '2026-10-28', '1.5');

    expect(TimesheetEntry::sole())
        ->hours->toBe('1.50')
        ->note->toBe('Staff meeting');
});

it('moves a row’s hours when its work category changes', function () {
    $user = User::factory()->staff()->create();
    TimesheetEntry::factory()->for($user)->forProject('#8016', 'SD')->count(2)->sequence(['work_date' => '2026-10-26'], ['work_date' => '2026-10-27'])->create();
    TimesheetEntry::factory()->for($user)->forProject('#8016', 'SD')->create(['work_date' => '2026-10-19']);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-10-28', 'category' => TimeCategory::Vacation]);

    Livewire::actingAs($user)->test(Timesheet::class)
        ->call('changeWorkCategory', 'project|#8016|SD', 'DPP')
        ->assertHasNoErrors()
        ->call('changeWorkCategory', 'vacation||', 'sick')
        ->assertHasNoErrors();

    expect(TimesheetEntry::where('job_number', '#8016')->orderBy('work_date')->pluck('phase_code')->all())->toBe(['SD', 'DPP', 'DPP'])
        ->and(TimesheetEntry::whereDate('work_date', '2026-10-28')->sole()->category)->toBe(TimeCategory::Sick);
});

it('will not merge a row into one already on the week, or turn time off into work', function () {
    $user = User::factory()->staff()->create();
    TimesheetEntry::factory()->for($user)->forProject('#8016', 'SD')->create(['work_date' => '2026-10-26']);
    TimesheetEntry::factory()->for($user)->forProject('#8016', 'DPP')->create(['work_date' => '2026-10-26']);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-10-28', 'category' => TimeCategory::Vacation]);

    $component = Livewire::actingAs($user)->test(Timesheet::class)
        ->call('changeWorkCategory', 'project|#8016|SD', 'DPP')
        ->assertHasErrors('timesheet');

    expect(TimesheetEntry::where('phase_code', 'SD')->count())->toBe(1);

    $component->call('changeWorkCategory', 'vacation||', 'project')->assertStatus(422);
});

it('refuses hours that are not quarter hours, or a day over 24 hours', function () {
    $user = User::factory()->staff()->create();
    $row = TimesheetEntry::makeRowKey(TimeCategory::Office, null, null);

    Livewire::actingAs($user)->test(Timesheet::class)
        ->call('saveHours', $row, '2026-10-27', '1.1')
        ->assertHasErrors(['timesheet' => 'Log time in quarter hours (0.25, 0.5, 0.75).'])
        ->call('saveHours', $row, '2026-10-27', 'abc')
        ->assertHasErrors('timesheet')
        ->call('saveHours', $row, '2026-10-27', '20')
        ->call('saveHours', TimesheetEntry::makeRowKey(TimeCategory::Project, '#8016', null), '2026-10-27', '5')
        ->assertHasErrors('timesheet');

    expect(TimesheetEntry::count())->toBe(1);
});

it('refuses project time for a project that does not exist', function () {
    $user = User::factory()->staff()->create();

    expect(fn () => app(SaveTimesheetEntryAction::class)->execute($user, 'project|#9999|', '2026-10-27', '1'))
        ->toThrow(ValidationException::class);
});

it('only writes to days in the week shown', function () {
    $user = User::factory()->staff()->create();

    Livewire::actingAs($user)->test(Timesheet::class)
        ->call('saveHours', 'office||', '2026-11-04', '1')
        ->assertStatus(422);
});

it('shows a week with its rows and totals', function () {
    $user = User::factory()->staff()->create();
    TimesheetEntry::factory()->for($user)->forProject('#8016', 'CA')->create(['work_date' => '2026-10-26', 'hours' => 6]);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-10-26', 'hours' => 1.5, 'category' => TimeCategory::Office]);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-10-19', 'hours' => 7.5, 'category' => TimeCategory::Vacation]);

    $component = Livewire::actingAs($user)->test(Timesheet::class);

    expect($component->get('rows')->pluck('key')->all())->toBe(['project|#8016|CA', 'office||'])
        ->and($component->get('totals')['total'])->toBe(7.5)
        ->and($component->get('totals')['byDay'])->toBe(['2026-10-26' => 7.5]);

    $component->assertSee('Seaton')->assertSeeHtml('<option value="CA" selected>Construction Administration</option>');
});

it('adds an empty row and copies last week\'s rows', function () {
    $user = User::factory()->staff()->create();
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-10-20', 'category' => TimeCategory::Sick]);

    Livewire::actingAs($user)->test(Timesheet::class)
        ->set('newRow', ['category' => 'project', 'job_number' => '#8016', 'phase_code' => 'DPP'])
        ->call('addRow')
        ->assertHasNoErrors()
        ->call('copyPreviousRows')
        ->assertSet('extraRows', ['project|#8016|DPP', 'sick||'])
        ->assertSee('Seaton')
        ->assertSee('Sick');

    expect(TimesheetEntry::count())->toBe(1);
});

it('removes a row and its hours for the week', function () {
    $user = User::factory()->staff()->create();
    TimesheetEntry::factory()->for($user)->forProject('#8016')->count(2)->sequence(['work_date' => '2026-10-26'], ['work_date' => '2026-10-27'])->create();
    TimesheetEntry::factory()->for($user)->forProject('#8016')->create(['work_date' => '2026-10-19']);

    Livewire::actingAs($user)->test(Timesheet::class)
        ->call('askToRemoveRow', 'project|#8016|')
        ->assertSet('confirmingRemove', true)
        ->assertSee('This takes Seaton off this week')
        ->call('removeRow', 'project|#8016|')
        ->assertSet('confirmingRemove', false);

    expect(TimesheetEntry::pluck('work_date')->map->toDateString()->all())->toBe(['2026-10-19']);
});

it('removes a row with no hours without asking', function () {
    $user = User::factory()->staff()->create();

    Livewire::actingAs($user)->test(Timesheet::class)
        ->set('newRow', ['category' => 'office', 'job_number' => '', 'phase_code' => ''])
        ->call('addRow')
        ->call('askToRemoveRow', 'office||')
        ->assertSet('confirmingRemove', false)
        ->assertSet('extraRows', []);
});

it('lets admins and managers fix anyone\'s week', function (string $role) {
    $manager = User::factory()->{$role}()->create();
    $staff = User::factory()->staff()->create(['name' => 'Zaldy Cortes']);
    TimesheetEntry::factory()->for($staff)->forProject('#8016')->create(['work_date' => '2026-10-27', 'hours' => 4]);

    Livewire::actingAs($manager)->test(Timesheet::class, ['personId' => $staff->id, 'week' => '2026-10-26'])
        ->assertSee('Zaldy Cortes’s week. Changes you make here are saved to their timesheet.')
        ->assertSee('Seaton')
        ->call('saveHours', 'project|#8016|', '2026-10-27', '8')
        ->assertHasNoErrors();

    expect(TimesheetEntry::sole())
        ->user_id->toBe($staff->id)
        ->hours->toBe('8.00');
})->with(['admin', 'manager']);

it('keeps staff to their own week', function () {
    $user = User::factory()->staff()->create();
    $other = User::factory()->staff()->create();

    $this->actingAs($user)->get(route('timesheets', ['person' => $other->id]))->assertForbidden();
});

it('hides other people\'s weeks while an admin previews as staff', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->staff()->create();

    $this->actingAs($admin)->withSession(['view_as' => 'staff']);

    $this->get(route('timesheets'))->assertOk()->assertDontSee('Whose timesheet');
    $this->get(route('timesheets', ['person' => $other->id]))->assertForbidden();
});

it('adds up this year’s time off by kind, in hours and days', function () {
    $user = User::factory()->staff()->create();
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-03-02', 'hours' => 7.5, 'category' => TimeCategory::Vacation]);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-03-03', 'hours' => 7.5, 'category' => TimeCategory::Vacation]);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-06-10', 'hours' => 3.75, 'category' => TimeCategory::Sick]);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2025-12-29', 'hours' => 7.5, 'category' => TimeCategory::Vacation]);
    TimesheetEntry::factory()->for($user)->create(['work_date' => '2026-10-26', 'hours' => 4, 'category' => TimeCategory::Office]);
    TimesheetEntry::factory()->for(User::factory()->staff())->create(['work_date' => '2026-04-01', 'hours' => 7.5, 'category' => TimeCategory::Sick]);

    $timeOff = Livewire::actingAs($user)->test(Timesheet::class)
        ->assertSee('Time off in 2026')
        ->instance()->timeOffThisYear->keyBy(fn (array $kind) => $kind['category']->value);

    expect($timeOff->keys()->all())->toBe(['vacation', 'sick', 'banked time', 'unpaid time off'])
        ->and($timeOff['vacation'])->toMatchArray(['hours' => 15.0, 'days' => 2.0])
        ->and($timeOff['sick'])->toMatchArray(['hours' => 3.75, 'days' => 0.5])
        ->and($timeOff['banked time']['hours'])->toBe(0.0);
});

it('logs office time against what it was for, as Mosaic’s Office phases', function () {
    $user = User::factory()->staff()->create();

    Livewire::actingAs($user)->test(Timesheet::class)
        ->set('newRow', ['category' => 'office', 'job_number' => '', 'phase_code' => OfficeActivity::Meetings->value])
        ->call('addRow')
        ->assertHasNoErrors()
        ->assertSet('extraRows', ['office||Meetings'])
        ->call('saveHours', 'office||Meetings', '2026-10-28', '1')
        ->assertSee('Meetings');

    expect(TimesheetEntry::sole())
        ->category->toBe(TimeCategory::Office)
        ->phase_code->toBe('Meetings')
        ->job_number->toBeNull();
});

it('refuses office time for something that is not an office option', function () {
    $user = User::factory()->staff()->create();

    Livewire::actingAs($user)->test(Timesheet::class)
        ->set('newRow', ['category' => 'office', 'job_number' => '', 'phase_code' => 'DPP'])
        ->call('addRow')
        ->assertHasErrors('newRow.phase_code');

    expect(fn () => app(SaveTimesheetEntryAction::class)->execute($user, 'office||Lunch', '2026-10-28', '1'))
        ->toThrow(ValidationException::class);
});
