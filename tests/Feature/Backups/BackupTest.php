<?php

use App\Backups\Backup;
use App\Backups\InvalidBackup;
use App\Backups\Restore;
use App\Backups\Shape;
use App\Domain\Expenses\Models\CategoryLimitOverride;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Expenses\Models\ExpenseCategory;
use App\Domain\Treasury\Models\Account;
use App\Models\User;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/*
| P8.3 — the whole system in one file, and the way back from it.
|
| The task's own test is the first one here and it is the acceptance
| criterion word for word: take a backup, delete the data, restore, and
| every figure is where it was. It is asserted against the tables
| themselves rather than against a handful of totals, because a backup
| that gets the totals right and loses a category's colour is not a
| backup.
|
| The rest are the decisions in D-055: the deleted rows are in it, the
| format number on the front is what a reader is promised, a file that
| contradicts itself is refused before a row is touched, and an account
| that does not exist here is dropped rather than confused with whoever
| holds that id.
*/

beforeEach(function () {
    app()->setLocale('ar');

    $this->user = User::factory()->create();

    $this->actingAs($this->user);
});

/**
 * The backup, as the browser would receive it.
 */
function backupFile(): string
{
    $contents = '';

    app(Backup::class)->writeTo(function (string $chunk) use (&$contents) {
        $contents .= $chunk;
    });

    return $contents;
}

/**
 * Every row of the three tables, read the way the format reads them.
 *
 * @return array<string, mixed>
 */
function dataAsItStands(): array
{
    $tables = [];

    foreach (array_keys(Shape::TABLES) as $table) {
        $tables[$table] = DB::table($table)
            ->orderBy('id')
            ->get(Shape::columns($table))
            ->map(fn (object $row) => Shape::read($table, $row))
            ->all();
    }

    return $tables + ['settings' => Settings::effective()];
}

/**
 * Everything the backup is responsible for, gone.
 */
function wipeEverything(): void
{
    DB::table('expenses')->delete();
    DB::table('category_limit_overrides')->delete();
    DB::table('expense_categories')->delete();
    DB::table('settings')->delete();

    Settings::flush();
}

/**
 * A company with a tree, spending, an override, a deletion and settings —
 * one of everything a backup has to carry.
 */
function aCompanyWorthBackingUp(): void
{
    $advances = ExpenseCategory::factory()->named('السلف', 'Advances')->create();
    $ahmed = ExpenseCategory::factory()->named('أحمد أشرف', 'Ahmed Ashraf')->childOf($advances)->create();
    $power = ExpenseCategory::factory()->named('الكهرباء', 'Electricity')->withLimits(null, 5_000)->create();

    Expense::factory()->for_($ahmed)->on('2026-09-12')->of(1_500.25)->paidTo('أحمد أشرف')->create([
        'title' => 'سلفة',
        'account_id' => Account::query()->where('slug', 'cash')->value('id'),
        'reference' => 'ADV-19',
        'notes' => 'على حساب الشهر',
        'created_by' => auth()->id(),
    ]);

    Expense::factory()->for_($power)->on('2026-10-01')->of(3_200)->create();
    Expense::factory()->for_($advances)->on('2026-10-05')->of(900.50)->create();

    // Deleted, not gone: the trash is part of the backup.
    Expense::factory()->for_($power)->on('2026-10-07')->of(410)->create()->delete();

    CategoryLimitOverride::factory()->for_($power)
        ->covering('2026-07-01', '2026-09-30')
        ->withLimits(null, 9_000)
        ->create(['reason' => 'الصيف']);

    Settings::set('company_name', 'إكستريم');
    Settings::set('warn_threshold_percent', 65);
}

test('a backup taken, the data deleted and the backup restored leaves every figure where it was', function () {
    aCompanyWorthBackingUp();

    $before = dataAsItStands();
    $total = Money::sum(Expense::withTrashed()->pluck('amount'));

    $file = backupFile();

    wipeEverything();

    expect(DB::table('expenses')->count())->toBe(0)
        ->and(DB::table('expense_categories')->count())->toBe(0);

    $summary = app(Restore::class)->fromJson($file);

    expect(dataAsItStands())->toEqual($before)
        ->and(Money::sum(Expense::withTrashed()->pluck('amount')))->toBe($total)
        ->and($summary->categories)->toBe(3)
        ->and($summary->expenses)->toBe(4)
        ->and($summary->limitOverrides)->toBe(1)
        ->and($summary->settings)->toBe(2);
});

test('the tree comes back as a tree, with its parents and its depths', function () {
    aCompanyWorthBackingUp();

    $file = backupFile();

    wipeEverything();

    app(Restore::class)->fromJson($file);

    $ahmed = ExpenseCategory::query()->where('name_ar', 'أحمد أشرف')->sole();
    $advances = ExpenseCategory::query()->where('name_ar', 'السلف')->sole();

    expect($ahmed->parent_id)->toBe($advances->getKey())
        ->and($ahmed->depth)->toBe(1)
        ->and($ahmed->path)->toBe((string) $advances->getKey())
        // The branch query is the thing depth and path exist for: an
        // expense filed under the child still counts under the parent.
        ->and(Expense::query()->forCategoryTree($advances)->count())->toBe(2);
});

test('what was deleted is in the backup, and comes back deleted', function () {
    aCompanyWorthBackingUp();

    $deleted = Expense::onlyTrashed()->sole();

    $file = backupFile();

    wipeEverything();

    app(Restore::class)->fromJson($file);

    $restored = Expense::onlyTrashed()->sole();

    expect($restored->getKey())->toBe($deleted->getKey())
        ->and($restored->deleted_at->toDateTimeString())->toBe($deleted->deleted_at->toDateTimeString())
        // Still out of every count, exactly as it was.
        ->and(Expense::query()->count())->toBe(3);
});

test('the settings come back, and the ones nobody saved stay at their defaults', function () {
    aCompanyWorthBackingUp();

    $file = backupFile();

    wipeEverything();

    app(Restore::class)->fromJson($file);

    expect(Settings::get('company_name'))->toBe('إكستريم')
        ->and(Settings::get('warn_threshold_percent'))->toBe(65)
        // Never stored, so never in the file — and still right.
        ->and(Settings::all())->not->toHaveKey('default_currency')
        ->and(Settings::get('default_currency'))->toBe('EGP');
});

test('the file says which format it is written in, and one from another version is refused', function () {
    aCompanyWorthBackingUp();

    $document = json_decode(backupFile(), true);

    expect(array_key_first($document))->toBe('format')
        ->and($document['format'])->toBe(Backup::FORMAT)
        ->and($document['settings'])->toBeArray()
        ->and($document['categories'][0])->toHaveKey('children');

    $document['format'] = Backup::FORMAT + 1;

    expect(fn () => app(Restore::class)->from($document))->toThrow(InvalidBackup::class);

    expect(fn () => app(Restore::class)->fromJson('not a backup'))->toThrow(InvalidBackup::class);
});

test('a backup that points at a category it does not carry is refused before anything is touched', function () {
    aCompanyWorthBackingUp();

    $document = json_decode(backupFile(), true);

    // The expense stays, its category does not.
    $document['categories'] = [];

    expect(fn () => app(Restore::class)->from($document))->toThrow(InvalidBackup::class);

    // Nothing was wiped on the way to finding out.
    expect(DB::table('expenses')->count())->toBe(4)
        ->and(DB::table('expense_categories')->count())->toBe(3);
});

test('an account the backup names but this installation does not have is dropped, not guessed at', function () {
    aCompanyWorthBackingUp();

    $document = json_decode(backupFile(), true);

    $mine = array_search($this->user->id, array_column($document['expenses'], 'created_by'), true);

    expect($mine)->not->toBeFalse();

    $document['expenses'][$mine]['created_by'] = $this->user->id + 500;

    wipeEverything();

    app(Restore::class)->from($document);

    expect(Expense::withTrashed()->whereNotNull('created_by')->count())->toBe(0);
});

test('the backup is a link behind the sign-in, and comes down as a json file', function () {
    aCompanyWorthBackingUp();

    $response = $this->get(route('data.backup'));

    $response->assertOk()
        ->assertHeader('content-type', 'application/json; charset=UTF-8')
        ->assertDownload();

    // Not compared to a second backup byte for byte: the moment it was
    // taken is in the file, and two of them are not taken in the same
    // moment. What has to be there is the format and the data.
    $document = json_decode($response->streamedContent(), true);

    expect($document['format'])->toBe(Backup::FORMAT)
        ->and($document['expenses'])->toHaveCount(4)
        ->and($document['categories'])->toHaveCount(2);

    auth()->logout();

    $this->get(route('data.backup'))->assertRedirect(route('login'));
});

test('the screen offers it, and the sidebar has woken up', function () {
    $this->get(route('data.index'))
        ->assertOk()
        ->assertSee(__('exports.backup.action'))
        ->assertSee(route('data.backup'));
});
