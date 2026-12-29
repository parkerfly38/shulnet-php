<?php

namespace App\Database\SqlServer;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

class QueryGrammar extends SqlServerGrammar
{
    /**
     * SQL Server refuses to sort by the same column twice, as when a query adds to a relationship's own order. Only
     * the first time has any effect, so the rest are left out.
     */
    protected function compileOrdersToArray(Builder $query, $orders)
    {
        $seen = [];

        return parent::compileOrdersToArray($query, array_filter($orders, function (array $order) use (&$seen) {
            if (! is_string($order['column'] ?? null) || ! isset($order['direction'])) {
                return true;
            }
            $column = $this->wrap($order['column']);
            $repeat = isset($seen[$column]);
            $seen[$column] = true;

            return ! $repeat;
        }));
    }
}
