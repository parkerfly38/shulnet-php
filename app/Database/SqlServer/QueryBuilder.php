<?php

namespace App\Database\SqlServer;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Query\Builder;

class QueryBuilder extends Builder
{
    /** A query can carry 2,100 values at most, so longer lists of IDs are written into the SQL instead. */
    private const LONG = 1000;

    public function whereIn($column, $values, $boolean = 'and', $not = false)
    {
        if ($values instanceof Arrayable) {
            $values = $values->toArray();
        }
        if (is_array($values) && count($values) > self::LONG && array_all($values, fn ($value) => is_int($value))) {
            return $this->whereIntegerInRaw($column, $values, $boolean, $not);
        }

        return parent::whereIn($column, $values, $boolean, $not);
    }
}
