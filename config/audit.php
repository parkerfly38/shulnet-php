<?php

return [
    /*
    | How long audit entries are kept, in days, by category. `php artisan audit:prune`
    | (scheduled daily) removes older entries. Change and security history defaults to
    | about 7 years, the usual nonprofit record-keeping expectation; access history
    | (exports and views of sensitive records) to 2 years.
    */
    'retention_days' => [
        'change' => (int) env('AUDIT_RETENTION_CHANGE_DAYS', 2557),
        'security' => (int) env('AUDIT_RETENTION_SECURITY_DAYS', 2557),
        'access' => (int) env('AUDIT_RETENTION_ACCESS_DAYS', 730),
    ],

    /*
    | Staff accounts with no login in this many days are flagged on the role report.
    */
    'inactive_after_days' => (int) env('AUDIT_INACTIVE_AFTER_DAYS', 90),
];
