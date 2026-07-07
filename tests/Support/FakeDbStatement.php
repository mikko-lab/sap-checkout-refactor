<?php

namespace Tests\Support;

/**
 * Minimal stand-in for OSC\OM\DbStatement, covering only the methods the
 * extracted Checkout units actually call (prepare/bindInt/execute/fetch/
 * value/valueInt/valueDecimal/hasValue). Not a general-purpose PDO fake.
 *
 * IMPORTANT fidelity detail (found via a failing OrderPersisterTest, not
 * assumed up front): the real OSC\OM\DbStatement::valueMixed() -- which
 * backs value()/valueInt()/valueDecimal()/hasValue() -- auto-fetches the
 * first row if none has been fetched yet ("if (!isset($this->result))
 * $this->fetch();"). This is why checkout_process.php's attribute lookup
 * (lines 259-271) never calls ->fetch() explicitly before reading values.
 * currentRow() below reproduces that auto-fetch-on-first-access behaviour.
 */
class FakeDbStatement
{
    private $rows;
    private $position = -1;
    private $hasFetched = false;
    private $bound = [];

    public function __construct(public readonly string $sql, array $rows = [])
    {
        $this->rows = array_values($rows);
    }

    public function bindInt($parameter, $value)
    {
        $this->bound[$parameter] = $value;

        return $this;
    }

    public function bindDecimal($parameter, $value)
    {
        $this->bound[$parameter] = $value;

        return $this;
    }

    public function bindValue($parameter, $value, $data_type = null)
    {
        $this->bound[$parameter] = $value;

        return $this;
    }

    public function execute()
    {
        $this->position = -1;
        $this->hasFetched = false;

        return true;
    }

    public function fetch()
    {
        $this->position++;
        $this->hasFetched = true;

        return $this->rows[$this->position] ?? false;
    }

    public function value($column)
    {
        return $this->currentRow()[$column] ?? null;
    }

    public function valueInt($column)
    {
        return (int) ($this->currentRow()[$column] ?? 0);
    }

    public function valueDecimal($column)
    {
        return (float) ($this->currentRow()[$column] ?? 0);
    }

    public function hasValue($column)
    {
        $value = $this->currentRow()[$column] ?? null;

        return $value !== null && $value !== '';
    }

    public function boundValue($parameter)
    {
        return $this->bound[$parameter] ?? null;
    }

    private function currentRow(): array
    {
        if (!$this->hasFetched) {
            $this->fetch();
        }

        return $this->rows[$this->position] ?? [];
    }
}
