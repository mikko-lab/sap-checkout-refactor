<?php

namespace Tests\Support;

/**
 * Minimal stand-in for OSC\OM\Db. Query responses are registered by a
 * substring match against the SQL text (see registerQuery()) rather than
 * exact statement matching, since the production code builds SQL with the
 * ":table_x" placeholder syntax and we only need to distinguish between the
 * handful of distinct queries each unit issues.
 *
 * Each registered response set is a *sequence of single rows*, one per
 * sequential prepare() call matching that substring -- NOT multiple rows
 * fetch()-able within one call (none of the extracted Checkout units loop
 * over fetch() within a single statement; that pattern only exists in
 * order.php, which is untouched, out-of-scope legacy code). If fewer rows
 * are registered than calls made, the last registered row is reused.
 */
class FakeDb
{
    /** @var array<string,array> substring => sequence of single canned rows */
    private array $queryResponses = [];

    /** @var array<string,int> substring => number of matches served so far */
    private array $queryCallCounts = [];

    /** @var string[] */
    public array $preparedStatements = [];

    /** @var array{table:string,data:array,where:?array}[] */
    public array $saveCalls = [];

    private int $nextInsertId;

    public function __construct(int $firstInsertId = 1000)
    {
        $this->nextInsertId = $firstInsertId;
    }

    public function registerQuery(string $sqlContains, array $rows): void
    {
        $this->queryResponses[$sqlContains] = $rows;
    }

    public function prepare($statement)
    {
        $this->preparedStatements[] = $statement;

        foreach ($this->queryResponses as $needle => $rows) {
            if (str_contains($statement, $needle)) {
                $callIndex = $this->queryCallCounts[$needle] ?? 0;
                $this->queryCallCounts[$needle] = $callIndex + 1;

                if ($rows === []) {
                    return new FakeDbStatement($statement, []);
                }

                $row = $rows[$callIndex] ?? $rows[array_key_last($rows)];

                return new FakeDbStatement($statement, [$row]);
            }
        }

        return new FakeDbStatement($statement, []);
    }

    public function save($table, array $data, ?array $where_condition = null, ?array $options = null)
    {
        $this->saveCalls[] = ['table' => $table, 'data' => $data, 'where' => $where_condition];

        return true;
    }

    public function lastInsertId()
    {
        return (string) $this->nextInsertId++;
    }
}
