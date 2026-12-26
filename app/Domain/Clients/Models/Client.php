<?php

namespace App\Domain\Clients\Models;

use App\Domain\Clients\Enums\ClientStatus;
use App\Models\User;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody the company sells to.
 *
 * The fields are §5's. What makes this row more than a contact card is
 * what points at it: every income movement names a client (§6), the
 * receivables in P13 are a client's unpaid balance, and §10 reads the top
 * ten clients, each one's share of the income and a concentration warning
 * when one of them passes 25%.
 *
 * Two things live here rather than in the actions, because both have to
 * give the same answer wherever they are asked:
 *
 * `normalisePhone()` is the one spelling of a mobile. A number is stored
 * as digits, which is what makes "0100 123 4567" and "01001234567" the
 * same client to the unique index.
 *
 * `duplicates()` is §5's "prevent duplicates by mobile/name", and it is a
 * query rather than an index because of the example the document gives —
 * "عميل أ" and "شركة أ" are one client written down twice, and no index
 * sees that. What it does *not* treat as a duplicate is two clients at
 * the same company: a company with two contacts is two rows, and refusing
 * the second would be refusing a fact (D-078).
 */
class Client extends Model
{
    /** @use HasFactory<ClientFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'company',
        'phone',
        'email',
        'country',
        'default_currency',
        'sales_user_id',
        'source_id',
        'first_deal_at',
        'status',
        'is_system',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'first_deal_at' => 'date',
            'status' => ClientStatus::class,
            'is_system' => 'boolean',
        ];
    }

    protected static function newFactory(): ClientFactory
    {
        return ClientFactory::new();
    }

    /**
     * A mobile as the column keeps it: digits and nothing else.
     *
     * Null for a client who has no number, and for a string that turns
     * out to hold none — an empty cell in an imported file is not a
     * phone, and storing it as "" would make the unique index refuse the
     * second client who also has no number.
     */
    public static function normalisePhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return $digits === '' ? null : $digits;
    }

    /**
     * Clients that are plainly this one already.
     *
     * Three matches, and each one is a sentence from §5: the same mobile,
     * the same name, or this name written where another client's company
     * is (and the other way round) — which is the "عميل أ / شركة أ" the
     * document names.
     *
     * @return Builder<self>
     */
    public static function duplicates(string $name, ?string $company, ?string $phone, ?int $ignore = null): Builder
    {
        $name = self::handle($name);
        $company = self::handle((string) $company);
        $phone = self::normalisePhone($phone);

        return static::query()
            ->when($ignore !== null, fn (Builder $query) => $query->whereKeyNot($ignore))
            ->where(function (Builder $query) use ($name, $company, $phone) {
                $query
                    ->when($phone !== null, fn (Builder $query) => $query->orWhere('phone', $phone))
                    ->orWhereRaw('LOWER(TRIM(name)) = ?', [$name])
                    ->orWhereRaw('LOWER(TRIM(company)) = ?', [$name])
                    ->when($company !== '', fn (Builder $query) => $query
                        ->orWhereRaw('LOWER(TRIM(name)) = ?', [$company]));
            });
    }

    /**
     * A name as it is compared: lower case, trimmed, inner runs of
     * whitespace collapsed to one.
     */
    private static function handle(string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $value)));
    }

    /**
     * The clients somebody deals with: not the one the imported monthly
     * totals are filed under.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeReal(Builder $query): Builder
    {
        return $query->where('clients.is_system', false);
    }

    /**
     * «إجمالي مستورد»: who a month's imported total is filed under, for
     * the years nobody kept the detail of (§11). Made the first time a
     * total is imported.
     */
    public static function importedTotals(): self
    {
        return static::query()->where('is_system', true)->first() ?? static::query()->create([
            'name' => 'إجمالي مستورد',
            'status' => ClientStatus::Active,
            'is_system' => true,
        ]);
    }

    /**
     * The salesperson responsible — the account, not the employee row.
     *
     * §4 asks "are these mine?" about whoever is reading the screen, so
     * the column points at the account that signs in. The employee the
     * commission is paid to is reached through it from P12.7 on.
     */
    public function salesperson(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(ClientSource::class, 'source_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('name');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', ClientStatus::Active);
    }

    /**
     * The clients this account is responsible for.
     *
     * The narrow half of row 5 of §4, written once: the screen filters
     * by it, and the policy answers "may I edit this one?" with the same
     * column (see App\Policies\ClientPolicy).
     */
    public function scopeOwnedBy(Builder $query, User|int $user): Builder
    {
        return $query->where('sales_user_id', $user instanceof User ? $user->getKey() : $user);
    }

    /**
     * Clients whose name, company or phone holds these words.
     */
    public function scopeMatching(Builder $query, string $term): Builder
    {
        $term = trim($term);

        if ($term === '') {
            return $query;
        }

        $like = '%'.$term.'%';

        return $query->where(fn (Builder $query) => $query
            ->where('name', 'like', $like)
            ->orWhere('company', 'like', $like)
            ->orWhere('phone', 'like', '%'.(self::normalisePhone($term) ?? $term).'%')
        );
    }
}
