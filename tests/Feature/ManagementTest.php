<?php

use App\Enums\Role;
use App\Enums\TimeCategory;
use App\Livewire\Management\People;
use App\Livewire\Management\ProjectTeams;
use App\Livewire\Management\TimeOff;
use App\Livewire\Management\Timesheets;
use App\Livewire\Timesheets\Timesheet;
use App\Models\MosaicProjectRole;
use App\Models\Project;
use App\Models\ProjectAssignment;
use App\Models\TeamMember;
use App\Models\TimeOffAllowance;
use App\Models\TimesheetEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-10-28 10:00');

    Project::create(['job_number' => '#8016', 'job_name' => 'Seaton', 'active' => true]);
    Project::create(['job_number' => '#1026', 'job_name' => '4855 Paton St', 'active' => true]);
});

it('adds someone to the staff list with a sign-in and the access an admin chose', function () {
    Livewire::actingAs(User::factory()->admin()->create())->test(People::class)
        ->call('addPerson')
        ->set('form.name', 'Priya')
        ->set('form.full_name', 'Priya Testwood')
        ->set('form.email', 'Priya.Testwood@formwerks.ca')
        ->set('form.role', Role::Manager->value)
        ->call('savePerson')
        ->assertHasNoErrors()
        ->assertSet('editorOpen', false)
        ->assertSee('Priya Testwood');

    expect(TeamMember::where('name', 'Priya')->sole()->email)->toBe('priya.testwood@formwerks.ca')
        ->and(User::where('email', 'priya.testwood@formwerks.ca')->sole())
        ->name->toBe('Priya Testwood')
        ->primaryRole()->toBe(Role::Manager);
});

it('starts people a manager adds as staff, whatever access was picked', function () {
    Livewire::actingAs(User::factory()->manager()->create())->test(People::class)
        ->call('addPerson')
        ->set('form.name', 'Priya')
        ->set('form.email', 'priya.testwood@formwerks.ca')
        ->set('form.role', Role::Admin->value)
        ->call('savePerson')
        ->assertHasNoErrors()
        ->call('setRole', User::where('email', 'priya.testwood@formwerks.ca')->sole()->id, Role::Admin->value)
        ->assertForbidden();

    expect(User::where('email', 'priya.testwood@formwerks.ca')->sole()->primaryRole())->toBe(Role::Staff);
});

it('gives someone who has not signed in yet the access an admin picks', function () {
    $member = TeamMember::create(['name' => 'PatTester', 'email' => 'pat.tester@formwerks.ca', 'tier' => 'pm']);

    Livewire::actingAs(User::factory()->admin()->create())->test(People::class)
        ->call('setMemberRole', $member->id, Role::Manager->value);

    expect(User::where('email', 'pat.tester@formwerks.ca')->sole()->primaryRole())->toBe(Role::Manager);
});

it('keeps an admin from taking away their own admin access', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)->test(People::class)
        ->call('setRole', $admin->id, Role::Staff->value)
        ->assertHasErrors('role');

    expect($admin->fresh()->primaryRole())->toBe(Role::Admin);
});

it('ticks a person onto a project and lists it first on their timesheet', function () {
    TeamMember::create(['name' => 'PatTester', 'email' => 'pat.tester@formwerks.ca', 'tier' => 'staff']);
    $pat = User::factory()->staff()->create(['email' => 'pat.tester@formwerks.ca']);

    Livewire::actingAs(User::factory()->manager()->create())->test(ProjectTeams::class, ['person' => 'PatTester'])
        ->call('toggle', '#8016')
        ->call('toggle', '#1026')
        ->call('toggle', '#1026');

    expect(ProjectAssignment::where('member_name', 'PatTester')->pluck('job_number')->all())->toBe(['#8016']);

    $picker = Livewire::actingAs($pat)->test(Timesheet::class)->viewData('picker');
    expect($picker['groups'][0]['label'])->toBe('Your projects')
        ->and(array_column($picker['groups'][0]['items'], 'job'))->toBe(['#8016']);
});

it('copies who Mosaic has on each project, once', function () {
    TeamMember::create(['name' => 'PatTester', 'email' => 'pat.tester@formwerks.ca', 'tier' => 'staff']);
    MosaicProjectRole::create(['email' => 'Pat.Tester@formwerks.ca', 'job_number' => '#8016', 'role' => 'Senior Project Manager']);
    MosaicProjectRole::create(['email' => 'pat.tester@formwerks.ca', 'job_number' => '#1026', 'role' => 'Technologist']);
    MosaicProjectRole::create(['email' => 'pat.tester@formwerks.ca', 'job_number' => '#9999', 'role' => 'Technologist']);
    MosaicProjectRole::create(['email' => 'pat.tester@formwerks.ca', 'job_number' => '#1026', 'role' => 'Principal', 'end_date' => '2025-01-01']);
    MosaicProjectRole::create(['email' => 'stranger@example.com', 'job_number' => '#8016', 'role' => 'Technologist']);

    Livewire::actingAs(User::factory()->manager()->create())->test(ProjectTeams::class)
        ->assertSee('Copy from Mosaic')
        ->call('copyFromMosaic')
        ->assertDontSee('Copy from Mosaic')
        ->call('copyFromMosaic')
        ->assertStatus(409);

    expect(ProjectAssignment::orderBy('job_number')->get(['job_number', 'member_name', 'role', 'position'])->toArray())->toBe([
        ['job_number' => '#1026', 'member_name' => 'PatTester', 'role' => 'member', 'position' => 'Technologist'],
        ['job_number' => '#8016', 'member_name' => 'PatTester', 'role' => 'pm', 'position' => 'Senior Project Manager'],
    ]);
});

it('flags anyone short of 7.5 hours for each weekday already over', function () {
    TeamMember::create(['name' => 'PatTester', 'email' => 'pat.tester@formwerks.ca', 'tier' => 'staff']);
    TeamMember::create(['name' => 'SamTester', 'email' => 'sam.tester@formwerks.ca', 'tier' => 'staff']);
    $pat = User::factory()->staff()->create(['email' => 'pat.tester@formwerks.ca']);
    $sam = User::factory()->staff()->create(['email' => 'sam.tester@formwerks.ca']);
    TimesheetEntry::factory()->for($pat)->forProject('#8016')->create(['work_date' => '2026-10-26', 'hours' => 7.5]);
    TimesheetEntry::factory()->for($pat)->create(['work_date' => '2026-10-27', 'hours' => 7.5, 'category' => TimeCategory::Vacation]);
    TimesheetEntry::factory()->for($sam)->forProject('#8016')->create(['work_date' => '2026-10-26', 'hours' => 5]);

    $rows = Livewire::actingAs(User::factory()->manager()->create())->test(Timesheets::class)
        ->assertSet('week', '2026-10-26')
        ->get('rows')
        ->keyBy(fn (array $row) => $row['member']->name);

    expect($rows['PatTester'])->total->toBe(15.0)->project->toBe(7.5)->timeOff->toBe(7.5)->short->toBe(0.0)
        ->and($rows['SamTester'])->total->toBe(5.0)->short->toBe(10.0);
});

it('sets up a sign-in for someone who has not signed in yet when their week is opened', function () {
    $member = TeamMember::create(['name' => 'PatTester', 'email' => 'pat.tester@formwerks.ca', 'full_name' => 'Pat Tester', 'tier' => 'staff']);

    Livewire::actingAs(User::factory()->manager()->create())->test(Timesheets::class)
        ->call('openWeek', $member->id)
        ->assertRedirect(route('timesheets', ['person' => User::where('email', 'pat.tester@formwerks.ca')->sole()->id, 'week' => '2026-10-26']));

    expect(User::where('email', 'pat.tester@formwerks.ca')->sole())
        ->name->toBe('Pat Tester')
        ->primaryRole()->toBe(Role::Staff);
});

it('keeps each person’s vacation days for the year and shows what is left', function () {
    $member = TeamMember::create(['name' => 'PatTester', 'email' => 'pat.tester@formwerks.ca', 'tier' => 'staff']);
    $pat = User::factory()->staff()->create(['email' => 'pat.tester@formwerks.ca']);
    TimesheetEntry::factory()->for($pat)->create(['work_date' => '2026-03-02', 'hours' => 15, 'category' => TimeCategory::Vacation]);

    $timeOff = Livewire::actingAs(User::factory()->manager()->create())->test(TimeOff::class)
        ->call('saveAllowance', $member->id, 'vacation_days', '15')
        ->assertHasNoErrors()
        ->call('saveAllowance', $member->id, 'sick_days', 'lots')
        ->assertHasErrors('allowance');

    $row = $timeOff->get('rows')->firstWhere(fn (array $row) => $row['member']->is($member));
    expect($row)->vacationDays->toBe(15.0)->sickDays->toBeNull()
        ->and($row['taken']['vacation'])->toBe(2.0);

    Livewire::actingAs($pat)->test(Timesheet::class)->assertSee('13 of 15 days left');
});

it('copies last year’s days into this year for people with none yet', function () {
    $pat = User::factory()->staff()->create();
    $sam = User::factory()->staff()->create();
    TimeOffAllowance::factory()->for($pat)->create(['year' => 2025, 'vacation_days' => 20]);
    TimeOffAllowance::factory()->for($sam)->create(['year' => 2025, 'vacation_days' => 10]);
    TimeOffAllowance::factory()->for($sam)->create(['year' => 2026, 'vacation_days' => 12]);

    Livewire::actingAs(User::factory()->admin()->create())->test(TimeOff::class)->call('copyLastYear');

    expect(TimeOffAllowance::where('year', 2026)->orderBy('user_id')->pluck('vacation_days', 'user_id')->all())
        ->toBe([$pat->id => '20.00', $sam->id => '12.00']);
});

it('keeps staff out of Management', function (string $page) {
    Livewire::actingAs(User::factory()->staff()->create())->test($page)->assertForbidden();
})->with([People::class, ProjectTeams::class, Timesheets::class, TimeOff::class]);
