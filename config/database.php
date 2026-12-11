<?php
return [
    'default' => env('DB_CONNECTION', 'mysql'),
    'connections' => [
        'mysql' => [
            'driver' => 'mysql', 'url' => env('DB_URL'),
            'host' => env('DB_HOST', '127.0.0.1'), 'port' => env('DB_PORT', '3306'),
            'database' => env('DB_DATABASE', 'kings_palace_crm'),
            'username' => env('DB_USERNAME', 'crm_app'), 'password' => env('DB_PASSWORD', ''),
            'unix_socket' => env('DB_SOCKET', ''), 'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci', 'prefix' => '', 'prefix_indexes' => true,
            'strict' => true, 'engine' => 'InnoDB',
        ],
        // Explicitly selected only when upgrading a copy of the old database for import.
        'sqlite' => [
            'driver' => 'sqlite', 'database' => env('CRM_LEGACY_SQLITE', database_path('legacy-import.sqlite')),
            'prefix' => '', 'foreign_key_constraints' => true, 'busy_timeout' => 5000,
        ],
    ],
    'migrations' => ['table' => 'migrations', 'update_date_on_publish' => true],
];
