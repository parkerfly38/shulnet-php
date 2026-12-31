<?php

namespace App\Database\SqlServer;

use Illuminate\Database\Connectors\SqlServerConnector;

class Connector extends SqlServerConnector
{
    /** Dates are sent year first. Under some server languages, such as British English, SQL Server would swap day and month. */
    public function connect(array $config)
    {
        $pdo = parent::connect($config);
        $pdo->exec('set dateformat ymd');

        return $pdo;
    }
}
