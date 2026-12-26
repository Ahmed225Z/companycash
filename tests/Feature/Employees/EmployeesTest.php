<?php

use App\Domain\Clients\Models\Client;
use App\Domain\Organization\Actions\CancelEmployeeMove;
use App\Domain\Organization\Actions\CreateEmployee;
use App\Domain\Organization\Actions\DeleteEmployee;
use App\Domain\Organization\Actions\MoveEmployee;
use App\Domain\Organization\Actions\UpdateEmployee;
use App\Domain\Organization\Exceptions\EmployeeException;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use App\Livewire\Employees\Departments;
use App\Livewire\Employees\Form;
use App\Livewire\Employees\Table;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.7 — the employees, and the team each of them was on in each month
|--------------------------------------------------------------------------
|
| The acceptance criterion is one sentence: "an employee moved department
| in a given month, so the reports of the months before it stay on their
| old department". It is a sentence about rows and dates rather than about
| a screen, so that is where this file starts — a move is a line of
| history, and asking about March after a move in June still answers
| March.
|
| The other half of the phase is the bridge P12.6 left here (D-078): an
| employee's account is the only link between the payroll and the person
| who signs in, and the three states it allows all have to stay ordinary.
| A salesperson with an account and no employee row, an employee who never
| signs in, and somebody who has left whose account is switched off while
| their old clients stay on it — none of them is an error, and each one is
| a test below.
*/

/**
 * One of the nine teams the schema arrives with.
 */
function team(string $slug): Department
{
    return Department::query()->where('slug', $slug)->sole();
}

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 10:00:00');

    $this->manager = User::factory()->manager()->create(['name' => 'المدير']);
    $this->officeManager = User::factory()->officeManager()->create(['name' => 'الأوفيس مانجر']);
    $this->sales = User::factory()->sales()->create(['name' => 'سيلز أول']);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('somebody hired starts their department history on their first day', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'أحمد',
        'job_title' => 'مبرمج',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '8500',
    ]);

    expect($employee->salary)->toBe('8500.00')
        ->and($employee->is_sales)->toBeFalse()
        ->and($employee->ended_on)->toBeNull()
        ->and($employee->assignments()->count())->toBe(1)
        ->and($employee->departmentOn('2026-01-01')->slug)->toBe('programming')
        // The history starts on the first day and not on the day the row
        // was typed, which is what makes January answerable at all.
        ->and($employee->assignments()->first()->from_date->toDateString())->toBe('2026-01-01');

    // And the trail has it, under the name the morph map gives.
    expect(DB::table('activity_logs')
        ->where('subject_type', 'employee')
        ->where('subject_id', $employee->getKey())
        ->where('action', 'created')
        ->value('new_values'))->toContain(team('programming')->name);
});

test('an employee nobody filed starts on the shared department', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'منى',
        'started_on' => '2026-02-01',
        'salary' => '5000',
    ]);

    expect($employee->departmentOn()->is_shared)->toBeTrue();
});

test('a move in June leaves March where it was', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'سارة',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '9000',
    ]);

    app(MoveEmployee::class)->handle($employee, team('branding'), '2026-06-01');

    $employee->refresh();

    expect($employee->assignments()->count())->toBe(2)
        // Every month this person has lived, read as the month it was.
        ->and($employee->departmentOn('2026-01-01')->slug)->toBe('programming')
        ->and($employee->departmentOn('2026-03-15')->slug)->toBe('programming')
        ->and($employee->departmentOn('2026-05-31')->slug)->toBe('programming')
        ->and($employee->departmentOn('2026-06-01')->slug)->toBe('branding')
        ->and($employee->departmentOn('2026-12-31')->slug)->toBe('branding');

    // And the same answer read the way a report reads it: everybody's
    // department on one date, in one query.
    expect(Employee::departmentIdsOn('2026-03-15'))
        ->toBe([$employee->getKey() => team('programming')->getKey()])
        ->and(Employee::departmentIdsOn('2026-07-01'))
        ->toBe([$employee->getKey() => team('branding')->getKey()]);
});

test('nothing before the first day, and nothing after the last one', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'خالد',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-03-01',
        'ended_on' => '2026-09-30',
        'salary' => '7000',
    ]);

    expect(fn () => app(MoveEmployee::class)->handle($employee, team('branding'), '2026-02-01'))
        ->toThrow(EmployeeException::class);

    expect(fn () => app(MoveEmployee::class)->handle($employee, team('branding'), '2026-10-01'))
        ->toThrow(EmployeeException::class);

    expect($employee->assignments()->count())->toBe(1);
});

test('a move to the team they are already on is refused', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'هدى',
        'department_id' => team('hosting')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '6000',
    ]);

    expect(fn () => app(MoveEmployee::class)->handle($employee, team('hosting'), '2026-04-01'))
        ->toThrow(EmployeeException::class);

    // And moving back to a team they used to be on is not the same thing.
    app(MoveEmployee::class)->handle($employee, team('branding'), '2026-04-01');
    app(MoveEmployee::class)->handle($employee->refresh(), team('hosting'), '2026-08-01');

    expect($employee->refresh()->departmentOn('2026-09-01')->slug)->toBe('hosting')
        ->and($employee->departmentOn('2026-05-01')->slug)->toBe('branding');
});

test('a second move on the same day corrects the first one', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'مصطفى',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '7500',
    ]);

    app(MoveEmployee::class)->handle($employee, team('branding'), '2026-06-01');
    app(MoveEmployee::class)->handle($employee->refresh(), team('photography'), '2026-06-01');

    $employee->refresh();

    expect($employee->assignments()->count())->toBe(2)
        ->and($employee->departmentOn('2026-06-01')->slug)->toBe('photography')
        ->and($employee->departmentOn('2026-05-01')->slug)->toBe('programming');
});

test('a move can be taken back out, and the first day cannot', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'ياسمين',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '8000',
    ]);

    $move = app(MoveEmployee::class)->handle($employee, team('branding'), '2026-06-01');

    app(CancelEmployeeMove::class)->handle($employee->refresh(), $move);

    $employee->refresh();

    expect($employee->assignments()->count())->toBe(1)
        ->and($employee->departmentOn('2026-07-01')->slug)->toBe('programming');

    $first = $employee->assignments()->first();

    expect(fn () => app(CancelEmployeeMove::class)->handle($employee, $first))
        ->toThrow(EmployeeException::class);

    expect($employee->refresh()->assignments()->count())->toBe(1);
});

test('a starting date that moves takes the first day with it', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'نهى',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-03-01',
        'salary' => '6500',
    ]);

    app(MoveEmployee::class)->handle($employee, team('branding'), '2026-08-01');

    // Corrected backwards: February was their first month after all, and
    // it is the team they started in that keeps it.
    app(UpdateEmployee::class)->handle($employee->refresh(), ['started_on' => '2026-02-01']);

    $employee->refresh();

    expect($employee->assignments()->count())->toBe(2)
        ->and($employee->departmentOn('2026-02-01')->slug)->toBe('programming')
        ->and($employee->departmentOn('2026-09-01')->slug)->toBe('branding');

    // And forwards, past a move: the history begins again on the new
    // first day, carrying the team in force on it.
    app(UpdateEmployee::class)->handle($employee->refresh(), ['started_on' => '2026-10-01']);

    $employee->refresh();

    expect($employee->assignments()->count())->toBe(1)
        ->and($employee->assignments()->first()->from_date->toDateString())->toBe('2026-10-01')
        ->and($employee->departmentOn('2026-10-01')->slug)->toBe('branding');
});

test('one account is one employee, and the refusal names who holds it', function () {
    $this->actingAs($this->manager);

    app(CreateEmployee::class)->handle([
        'name' => 'صاحب الحساب',
        'user_id' => $this->sales->getKey(),
        'department_id' => team('sales-marketing')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '9000',
    ]);

    try {
        app(CreateEmployee::class)->handle([
            'name' => 'حد تاني',
            'user_id' => $this->sales->getKey(),
            'started_on' => '2026-01-01',
            'salary' => '9000',
        ]);

        $this->fail('a second employee took the same account');
    } catch (EmployeeException $exception) {
        expect($exception->getMessage())->toContain('صاحب الحساب')
            ->and($exception->field)->toBe('user_id');
    }

    expect(Employee::query()->count())->toBe(1);
});

test('the three states the commission has to live with all hold', function () {
    $this->actingAs($this->manager);

    // One: a salesperson with an account and no employee row. The
    // commission report has to say so rather than compute a zero.
    $client = Client::factory()->of($this->sales)->create();

    expect(Employee::forSalesUser($this->sales))->toBeNull();

    // Two: an employee who never signs in, which is most of them.
    $quiet = app(CreateEmployee::class)->handle([
        'name' => 'عامل الاستضافة',
        'department_id' => team('hosting')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '4000',
    ]);

    expect($quiet->user_id)->toBeNull()
        ->and($quiet->account)->toBeNull();

    // Three: they do have a row, they have left, and their account was
    // switched off — and the client they sold to is still theirs.
    $employee = app(CreateEmployee::class)->handle([
        'name' => 'سيلز أول',
        'user_id' => $this->sales->getKey(),
        'department_id' => team('sales-marketing')->getKey(),
        'started_on' => '2026-01-01',
        'ended_on' => '2026-11-30',
        'salary' => '9000',
        'is_sales' => true,
        'commission_rate' => '2.5',
    ]);

    $this->sales->update(['is_active' => false]);

    expect(Employee::forSalesUser($this->sales)->getKey())->toBe($employee->getKey())
        ->and($this->sales->fresh()->employee->getKey())->toBe($employee->getKey())
        ->and(Client::query()->ownedBy($this->sales)->pluck('id')->all())->toBe([$client->getKey()])
        ->and($employee->hasLeft())->toBeTrue()
        ->and($employee->isEmployedOn('2026-12-01'))->toBeFalse()
        ->and($employee->isEmployedOn('2026-06-01'))->toBeTrue()
        // The commission report reaches the employee the long way round,
        // through the account the client names (D-078).
        ->and(Employee::forSalesUser($client->fresh()->sales_user_id)->name)->toBe('سيلز أول');
});

test('a leaving date before the starting date is refused', function () {
    $this->actingAs($this->manager);

    expect(fn () => app(CreateEmployee::class)->handle([
        'name' => 'تاريخ غلط',
        'started_on' => '2026-05-01',
        'ended_on' => '2026-04-01',
        'salary' => '5000',
    ]))->toThrow(EmployeeException::class);

    expect(Employee::query()->count())->toBe(0);
});

test('a commission rate is kept only for somebody who sells, and from a day', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'مش سيلز',
        'started_on' => '2026-01-01',
        'salary' => '5000',
        'is_sales' => false,
        'commission_rate' => '3',
    ]);

    expect($employee->commissionRateOn())->toBeNull();

    app(UpdateEmployee::class)->handle($employee, [
        'is_sales' => true,
        'commission_rate' => '3',
        'commission_from' => '2026-03-01',
    ]);

    // From March, and not before it: the rate is a timeline now (P12.8),
    // so February is still somebody with no commission.
    expect($employee->refresh()->commissionRateOn('2026-03-01'))->toBe('3.00')
        ->and($employee->commissionRateOn('2026-02-28'))->toBeNull();

    // And switched back off, the rate stops from today rather than
    // disappearing from the months it was actually paid for.
    app(UpdateEmployee::class)->handle($employee, ['is_sales' => false]);

    expect($employee->refresh()->commissionRateOn())->toBeNull()
        ->and($employee->commissionRateOn('2026-03-01'))->toBe('3.00');
});

test('deleting an employee takes their history with them', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'اتكتب بالغلط',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '5000',
    ]);

    app(MoveEmployee::class)->handle($employee, team('branding'), '2026-06-01');

    app(DeleteEmployee::class)->handle($employee->refresh());

    expect(Employee::query()->count())->toBe(0)
        ->and(DB::table('employee_departments')->count())->toBe(0)
        ->and(DB::table('activity_logs')
            ->where('subject_type', 'employee')
            ->where('action', 'deleted')
            ->exists())->toBeTrue();
});

test('the screen lists the employees with the team each one is on now', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'على الشاشة',
        'job_title' => 'مصمم',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '7000',
    ]);

    app(MoveEmployee::class)->handle($employee, team('branding'), '2026-06-01');

    Employee::factory()->startedOn('2026-01-01')->left('2026-05-31')->create(['name' => 'اللي مشي']);

    Livewire::test(Table::class)
        ->assertSee('على الشاشة')
        ->assertSee(team('branding')->name)
        ->assertDontSee(team('programming')->name)
        ->assertSee('اللي مشي')
        // Narrowed to whoever is still here, the leaver drops out.
        ->set('state', 'employed')
        ->assertSee('على الشاشة')
        ->assertDontSee('اللي مشي')
        ->set('state', 'left')
        ->assertSee('اللي مشي')
        ->assertDontSee('على الشاشة')
        ->set('state', '')
        ->set('search', 'مصمم')
        ->assertSee('على الشاشة')
        ->assertDontSee('اللي مشي');
});

test('the screen hires somebody and the drawer refuses a taken account', function () {
    $this->actingAs($this->manager);

    Livewire::test(Form::class)
        ->dispatch('employee-create')
        ->set('name', 'جديد')
        ->set('job_title', 'محاسب')
        ->set('department_id', (string) team('administration')->getKey())
        ->set('started_on', '2026-04-01')
        ->set('salary', '6000')
        ->set('user_id', (string) $this->officeManager->getKey())
        ->call('save')
        ->assertHasNoErrors()
        ->assertDispatched('employees-changed');

    $employee = Employee::query()->where('name', 'جديد')->sole();

    expect($employee->departmentOn('2026-04-01')->slug)->toBe('administration')
        ->and($employee->user_id)->toBe($this->officeManager->getKey());

    // The same account again, on a second row: refused against the field
    // it is about, with the row still in the form.
    Livewire::test(Form::class)
        ->dispatch('employee-create')
        ->set('name', 'تاني')
        ->set('department_id', (string) team('administration')->getKey())
        ->set('started_on', '2026-04-01')
        ->set('salary', '6000')
        ->set('user_id', (string) $this->officeManager->getKey())
        ->call('save')
        ->assertHasErrors('user_id');

    expect(Employee::query()->count())->toBe(1);
});

test('the drawer moves somebody from a date and will not undo their first day', function () {
    $this->actingAs($this->manager);

    $employee = app(CreateEmployee::class)->handle([
        'name' => 'بتتنقل',
        'department_id' => team('programming')->getKey(),
        'started_on' => '2026-01-01',
        'salary' => '7000',
    ]);

    $component = Livewire::test(Departments::class)
        ->dispatch('employee-history', employee: $employee->getKey())
        ->set('department_id', (string) team('google-ads')->getKey())
        ->set('from_date', '2026-07-01')
        ->call('move')
        ->assertHasNoErrors()
        ->assertDispatched('employees-changed');

    $employee->refresh();

    expect($employee->departmentOn('2026-07-01')->slug)->toBe('google-ads')
        ->and($employee->departmentOn('2026-06-30')->slug)->toBe('programming');

    // The same date again, to the team they are now on: refused on the
    // field, and the history stays two lines long.
    $component
        ->set('department_id', (string) team('google-ads')->getKey())
        ->set('from_date', '2026-07-01')
        ->call('move')
        ->assertHasErrors('department_id');

    expect($employee->refresh()->assignments()->count())->toBe(2);

    // And the first line is not offered a way out.
    $first = $employee->assignments()->reorder()->chronological()->first();

    $component->call('cancel', $first->getKey());

    expect($employee->refresh()->assignments()->count())->toBe(2);
});

test('nobody but the manager reaches the employees', function () {
    foreach ([$this->officeManager, $this->sales] as $user) {
        $this->actingAs($user);

        $this->get(route('employees.index'))->assertForbidden();

        Livewire::test(Table::class)->assertForbidden();
    }

    $this->actingAs($this->manager);

    $this->get(route('employees.index'))->assertOk();
});
