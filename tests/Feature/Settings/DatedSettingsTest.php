<?php

use App\Domain\Catalog\Actions\CreateService;
use App\Domain\Catalog\Actions\DeleteService;
use App\Domain\Catalog\Actions\UpdateService;
use App\Domain\Catalog\Models\Service;
use App\Domain\Organization\Actions\CreateEmployee;
use App\Domain\Organization\Models\Employee;
use App\Domain\Settings\Actions\DeleteSettingValue;
use App\Domain\Settings\Actions\RecordSettingValue;
use App\Domain\Settings\Exceptions\SettingException;
use App\Domain\Settings\Models\SettingLine;
use App\Domain\Settings\Timeline;
use App\Livewire\Settings\Dated;
use App\Livewire\Settings\Panel;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| P12.8 — the settings that have a date of effect
|--------------------------------------------------------------------------
|
| §2's seventh principle: every rate and every rule is edited from the
| settings rather than written in the code, "and has a date of effect so
| the old calculations do not change". The acceptance criterion is §15-4,
| and it is the first test in this file: the VAT goes from 14% to 15% from
| the first of next month, the movements already recorded do not change,
| and the new ones use the new rate.
|
| The income movements themselves are P12.9, so what is measured here is
| the reading they will be computed with — asked about a date, the way the
| engine will ask it. A test that waited for the engine would be a test of
| this phase written after it, and the figure the engine stores is already
| decided by the answer below.
|
| The other half is the two rates that were columns until now: a service's
| tax on revenue (P12.6) and a salesperson's commission (P12.7). Both
| arrived with a note saying this phase would date them, and both are read
| here the same way as the company's own figures — because a rate kept in
| two places with two readings is the bug this phase exists to prevent.
*/

beforeEach(function () {
    Carbon::setTestNow('2026-12-08 10:00:00');

    $this->manager = User::factory()->manager()->create();
    $this->officeManager = User::factory()->officeManager()->create();

    $this->actingAs($this->manager);
});

afterEach(function () {
    Carbon::setTestNow();
});

test('§15-4 — the rate changes from the first of next month and the old months do not move', function () {
    // Nothing recorded: the documented default answers every date, which
    // is what a fresh installation has to do.
    expect(Settings::asOf('vat_on_ad_spend_percent'))->toBe('14.00')
        ->and(Settings::asOf('vat_on_ad_spend_percent', '2016-01-01'))->toBe('14.00');

    app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '15', '2027-01-01');

    expect(Settings::asOf('vat_on_ad_spend_percent', '2026-12-31'))->toBe('14.00')
        ->and(Settings::asOf('vat_on_ad_spend_percent', '2027-01-01'))->toBe('15.00')
        ->and(Settings::asOf('vat_on_ad_spend_percent', '2027-06-15'))->toBe('15.00')
        // And today, which is still December, is still on the old rate:
        // a decision dated in the future is not a decision about now.
        ->and(setting('vat_on_ad_spend_percent'))->toBe('14.00');
});

test('a value asked for with no date is a value asked for today', function () {
    app(RecordSettingValue::class)->handle('extra_discount_percent', '4', '2026-06-01');

    expect(setting('extra_discount_percent'))->toBe('4.00')
        ->and(Settings::asOf('extra_discount_percent', '2026-05-31'))->toBe('3.00');
});

test('the same day twice is a correction and not a second rate', function () {
    app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '15', '2027-01-01');
    app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '16', '2027-01-01');

    expect(Timeline::lines('vat_on_ad_spend_percent'))->toHaveCount(1)
        ->and(Settings::asOf('vat_on_ad_spend_percent', '2027-01-01'))->toBe('16.00');
});

test('a setting with no date of effect is refused rather than dated quietly', function () {
    expect(fn () => app(RecordSettingValue::class)->handle('company_name', 'Xtreme 2'))
        ->toThrow(SettingException::class)
        ->and(fn () => app(RecordSettingValue::class)->handle('nothing_at_all', '5'))
        ->toThrow(SettingException::class);

    // And the plain setting is still written the plain way.
    Settings::set('company_name', 'Xtreme 2');

    expect(DB::table('settings')->where('key', 'company_name')->exists())->toBeTrue()
        ->and(DB::table('settings_history')->count())->toBe(0);
});

test('a value the setting cannot hold is refused by the writer, not only by the form', function () {
    expect(fn () => app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '140'))
        ->toThrow(SettingException::class)
        ->and(fn () => app(RecordSettingValue::class)->handle('shared_allocation_method', 'somehow'))
        ->toThrow(SettingException::class)
        ->and(DB::table('settings_history')->count())->toBe(0);
});

test('an empty approval ceiling is stored as nothing and means no approval', function () {
    expect(Settings::asOf('approval_required_above'))->toBeNull();

    app(RecordSettingValue::class)->handle('approval_required_above', '10000', '2026-12-01');

    expect(Settings::asOf('approval_required_above'))->toBe('10000.00');

    // Switched off again from today: the month it was on keeps its rule.
    app(RecordSettingValue::class)->handle('approval_required_above', '', '2026-12-08');

    expect(Settings::asOf('approval_required_above'))->toBeNull()
        ->and(Settings::asOf('approval_required_above', '2026-12-07'))->toBe('10000.00');
});

test('a line taken out puts the day back on the value before it', function () {
    app(RecordSettingValue::class)->handle('alert_payroll_share_max', 60, '2026-06-01');
    app(RecordSettingValue::class)->handle('alert_payroll_share_max', 65, '2026-09-01');

    expect(Settings::asOf('alert_payroll_share_max'))->toBe(65);

    $wrong = SettingLine::query()
        ->where('key', 'alert_payroll_share_max')
        ->whereDate('effective_from', '2026-09-01')
        ->sole();

    app(DeleteSettingValue::class)->handle($wrong);

    expect(Settings::asOf('alert_payroll_share_max'))->toBe(60);

    // And with the whole timeline gone, the default answers again.
    Settings::forget('alert_payroll_share_max');

    expect(Settings::asOf('alert_payroll_share_max'))
        ->toBe(Settings::DEFAULTS['alert_payroll_share_max'])
        ->and(Timeline::lines('alert_payroll_share_max'))->toHaveCount(0);
});

test('every change to a dated setting leaves a line in the trail with its date on it', function () {
    app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '15', '2027-01-01');

    $line = DB::table('activity_logs')->where('subject_type', 'setting')->latest('id')->first();

    $old = json_decode((string) $line->old_values, true);
    $new = json_decode((string) $line->new_values, true);

    expect($line->action)->toBe('updated')
        ->and($old['vat_on_ad_spend_percent'])->toBe('14.00')
        ->and($new['vat_on_ad_spend_percent'])->toBe('15.00')
        ->and($new['effective_from'])->toBe('2027-01-01');

    // A correction that corrects nothing is not an edit.
    $before = DB::table('activity_logs')->count();

    app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '15.00', '2027-01-01');

    expect(DB::table('activity_logs')->count())->toBe($before);
});

test('a service is taxed at the rate of the day of the movement', function () {
    $smm = Service::query()->where('code', 'smm')->firstOrFail();

    // §6-أ: zero for every service until somebody sets a rate, and no
    // line is written for a zero.
    expect($smm->taxOnRevenueOn('2020-01-01'))->toBe('0.00');

    app(UpdateService::class)->handle($smm, [
        'tax_on_revenue_rate' => '5',
        'tax_from' => '2026-07-01',
    ]);

    app(UpdateService::class)->handle($smm->refresh(), [
        'tax_on_revenue_rate' => '7.5',
        'tax_from' => '2027-01-01',
    ]);

    expect($smm->taxOnRevenueOn('2026-06-30'))->toBe('0.00')
        ->and($smm->taxOnRevenueOn('2026-07-01'))->toBe('5.00')
        ->and($smm->taxOnRevenueOn('2026-12-08'))->toBe('5.00')
        ->and($smm->taxOnRevenueOn('2027-03-01'))->toBe('7.50')
        // The rate in force today, which is what the card shows.
        ->and($smm->taxOnRevenueOn())->toBe('5.00');

    // One query for every service on one day, which is the shape P14.4
    // reads them in.
    $rates = Service::taxRatesOn(Service::query()->pluck('id')->all(), '2026-12-08');

    expect($rates)->toBe([$smm->getKey() => '5.00']);
});

test('a rate the form hands back unchanged writes no line at all', function () {
    $smm = Service::query()->where('code', 'smm')->firstOrFail();

    app(UpdateService::class)->handle($smm, ['tax_on_revenue_rate' => '0', 'tax_from' => '2026-12-08']);

    expect(DB::table('settings_history')->count())->toBe(0);

    app(UpdateService::class)->handle($smm, ['name_ar' => 'سوشيال', 'tax_on_revenue_rate' => '0']);

    expect(DB::table('settings_history')->count())->toBe(0)
        ->and($smm->fresh()->name_ar)->toBe('سوشيال');
});

test('a new service starts its rate from the day the form says', function () {
    $service = app(CreateService::class)->handle([
        'name_ar' => 'دعم فني',
        'name_en' => 'Support',
        'department_id' => DB::table('departments')->where('slug', 'hosting')->value('id'),
        'tax_on_revenue_rate' => '3',
        'tax_from' => '2026-12-01',
    ]);

    expect($service->taxOnRevenueOn('2026-11-30'))->toBe('0.00')
        ->and($service->taxOnRevenueOn('2026-12-01'))->toBe('3.00');

    // And the timeline goes with the row, because no foreign key can take
    // it: one table holds every rate in the system.
    app(DeleteService::class)->handle($service);

    expect(DB::table('settings_history')->count())->toBe(0);
});

test('a commission is read by the month it is being paid for', function () {
    $employee = app(CreateEmployee::class)->handle([
        'name' => 'سيلز أول',
        'started_on' => '2026-01-01',
        'salary' => '9000',
        'is_sales' => true,
        'commission_rate' => '2.5',
    ]);

    app(RecordSettingValue::class)->handle(
        Employee::COMMISSION_RATE,
        '3',
        '2026-07-01',
        $employee,
    );

    expect($employee->commissionRateOn('2025-12-31'))->toBeNull()
        ->and($employee->commissionRateOn('2026-03-01'))->toBe('2.50')
        ->and($employee->commissionRateOn('2026-07-01'))->toBe('3.00')
        ->and(Employee::commissionRatesOn([$employee->getKey()], '2026-03-01'))
        ->toBe([$employee->getKey() => '2.50']);
});

test('the screen records a rate from a day, and the plain card no longer draws it', function () {
    Livewire::actingAs($this->manager)
        ->test(Dated::class)
        ->call('edit', 'vat_on_ad_spend_percent')
        ->assertSet('value', '14.00')
        ->set('value', '15')
        ->set('effective_from', '2027-01-01')
        ->call('save')
        ->assertHasNoErrors();

    expect(Settings::asOf('vat_on_ad_spend_percent', '2027-01-01'))->toBe('15.00')
        ->and(Settings::asOf('vat_on_ad_spend_percent'))->toBe('14.00');

    // The plain settings card holds no dated key at all: one value drawn
    // as two controls is how two controls come to disagree (D-068).
    Livewire::actingAs($this->manager)
        ->test(Panel::class)
        ->assertSet('values.vat_on_ad_spend_percent', null)
        ->assertSet('values.company_name', 'Xtreme');
});

test('the screen refuses a rate nobody can hold, where the reader is looking', function () {
    Livewire::actingAs($this->manager)
        ->test(Dated::class)
        ->call('edit', 'vat_on_ad_spend_percent')
        ->set('value', '140')
        ->call('save')
        ->assertHasErrors('value');

    expect(DB::table('settings_history')->count())->toBe(0);
});

test('the dated card is the manager’s, like the settings it sits with', function () {
    Livewire::actingAs($this->officeManager)
        ->test(Dated::class)
        ->assertForbidden();
});

test('the card shows each setting with the day its figure started', function () {
    app(RecordSettingValue::class)->handle('shared_allocation_method', Settings::SHARE_REVENUE, '2026-10-01');

    $groups = Livewire::actingAs($this->manager)
        ->test(Dated::class)
        ->viewData('groups');

    $rows = collect($groups)->flatten(1)->keyBy('key');

    expect($rows)->toHaveCount(count(Settings::DATED))
        ->and($rows['shared_allocation_method']['since'])->toBe('2026-10-01')
        ->and($rows['shared_allocation_method']['lines'])->toHaveCount(1)
        // A setting nobody has moved says so rather than showing a date
        // it never had.
        ->and($rows['vat_on_ad_spend_percent']['since'])->toBeNull()
        ->and($rows['vat_on_ad_spend_percent']['value'])->toContain('14');
});

test('no two controls on the settings screen answer to the same id', function () {
    // The browser caught this twice in P12.4 and P12.5 and no test did:
    // a second card on a screen is a second chance for two controls to
    // carry one id, and the one that loses is the one nobody can type in.
    $html = $this->actingAs($this->manager)
        ->get(route('settings.index'))
        ->assertOk()
        ->getContent();

    preg_match_all('/\sid="([^"]+)"/', $html, $matches);

    $duplicated = array_keys(array_filter(
        array_count_values($matches[1]),
        fn (int $count) => $count > 1,
    ));

    expect($duplicated)->toBe([]);
});

test('the company’s whole timeline is read in one query however many settings ask', function () {
    app(RecordSettingValue::class)->handle('vat_on_ad_spend_percent', '15', '2027-01-01');
    app(RecordSettingValue::class)->handle('extra_discount_percent', '4', '2027-01-01');

    Settings::flush();

    DB::enableQueryLog();

    foreach (Settings::DATED as $key) {
        Settings::asOf($key, '2027-02-01');
        Settings::asOf($key, '2026-01-01');
    }

    $queries = collect(DB::getQueryLog())
        ->filter(fn (array $query) => str_contains($query['query'], 'settings_history'));

    DB::disableQueryLog();

    expect($queries)->toHaveCount(1);
});
