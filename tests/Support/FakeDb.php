<?php

namespace Tests\Support;

/**
 * Minimal stand-in for OSC\OM\Db. Query responses are registered by a
 * substring match against the SQL text (see registerQuery()) rather than
 * exact statement matching, since the production code builds SQL with the
 * ":table_x" placeholder syntax and we only need to distinguish between the
 * handful of distinct queries each unit issues.
 */
class FakeDb
{
    /** @var array<string,array> substring => canned rows */
    private array $queryResponses = [];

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
                return new FakeDbStatement($statement, $rows);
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
