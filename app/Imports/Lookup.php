<?php

namespace App\Imports;

use App\Domain\Catalog\Models\DirectCostType;
use App\Domain\Catalog\Models\Service;
use App\Domain\Clients\Models\ClientSource;
use App\Domain\Organization\Models\Department;
use App\Domain\Organization\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The names a file writes, and the rows they mean.
 *
 * By code, by slug, and by either name — Annex C writes `Media` and
 * `ad_spend` where the tables hold `media-production` and `ad-spend`.
 * What matches nothing is refused with the word the file used, never
 * guessed at: a salary filed on the wrong team is worse than a row
 * somebody has to correct.
 */
final class Lookup
{
    /** Annex C's word where it is not the table's own. */
    private const ANNEX = [
        Service::class => ['media' => 'media-production'],
        DirectCostType::class => [
            'hosting' => 'client-hosting',
            'photography' => 'external-photography',
            'printing' => 'client-printing',
        ],
    ];

    /** @var array<class-string, array<string, list<Model>>> */
    private array $index = [];

    public function service(string $text): Service
    {
        return $this->find(Service::class, $text, 'service');
    }

    public function costType(string $text): DirectCostType
    {
        return $this->find(DirectCostType::class, $text, 'cost_type');
    }

    public function department(string $text): Department
    {
        return $this->find(Department::class, $text, 'department');
    }

    public function source(string $text): ClientSource
    {
        return $this->find(ClientSource::class, $text, 'source');
    }

    /**
     * By name, or by the number the employees' screen gives them where
     * two people share one.
     */
    public function employee(string $text): Employee
    {
        return $this->find(Employee::class, $text, 'employee');
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @return T
     *
     * @throws RowProblem
     */
    private function find(string $model, string $text, string $what): Model
    {
        $key = Value::key($text);
        $this->index[$model] ??= $this->index($model);

        $found = $this->index[$model][$key]
            ?? $this->index[$model][Value::key(self::ANNEX[$model][$key] ?? '')]
            ?? [];

        if (count($found) === 1) {
            return $found[0];
        }

        throw RowProblem::because(__('imports.errors.'.($found === [] ? 'unknown_' : 'ambiguous_').$what, ['value' => $text]));
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<string, list<Model>>
     */
    private function index(string $model): array
    {
        $index = [];

        /** @var Builder<Model> $query */
        $query = $model::query();

        foreach ($query->get() as $row) {
            $spellings = array_filter([
                $row->getAttribute('code'), $row->getAttribute('slug'), $row->getAttribute('name_ar'),
                $row->getAttribute('name_en'), $row->getAttribute('name'),
                $row instanceof Employee ? (string) $row->getKey() : null,
            ]);

            foreach (array_unique(array_map(fn (string $spelling) => Value::key($spelling), $spellings)) as $key) {
                $index[$key][] = $row;
            }
        }

        return $index;
    }
}
