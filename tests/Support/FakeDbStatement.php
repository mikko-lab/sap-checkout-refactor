<?php

namespace Tests\Support;

/**
 * Minimal stand-in for OSC\OM\DbStatement, covering only the methods the
 * extracted Checkout units actually call (prepare/bindInt/execute/fetch/
 * value/valueInt/valueDecimal/hasValue). Not a general-purpose PDO fake.
 */
class FakeDbStatement
{
    private $rows;
    private $position = -1;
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

        return true;
    }

    public function fetch()
    {
        $this->position++;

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
        return $this->rows[$this->position] ?? [];
    }
}
