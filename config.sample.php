<?php
// Fondak configuration. Copy this file to config.php (or point the
// FONDAK_CONFIG environment variable to a file outside the web root) and
// change what you need: every key is optional.

return [
    // PostgreSQL servers offered at login. Users can never type a host of
    // their own: only these can be reached.
    'servers' => [
        [
            'name'    => 'Local',
            'host'    => 'localhost',   // or a socket directory, e.g. /var/run/postgresql
            'port'    => 5432,
            'sslmode' => 'prefer',      // disable | allow | prefer | require | verify-ca | verify-full
            'dbname'  => 'postgres',    // database used to log in and list the others
        ],
    ],

    // Who may open Fondak, like MySQL's remote access: IP addresses or
    // networks (CIDR). null lets everyone reach the login page.
    //   ['127.0.0.1', '::1']                  only this machine
    //   ['203.0.113.10', '192.168.1.0/24']    an office and a network
    // Everyone else gets 403 before any page or cookie.
    'allow' => null,

    // Reverse proxies (load balancers, HAProxy, Cloudflare...) whose
    // X-Forwarded-For / X-Real-IP headers tell the visitor's real address.
    // Headers from any other address are ignored. Used by 'allow' and by
    // the login limiter.
    'trusted_proxies' => [],

    // Only these databases are shown (exact names). null shows every database
    // the user may connect to.
    'databases' => null,

    // Read-only mode for everyone. Users can also choose it at login.
    'read_only' => false,

    // Show pg_catalog, information_schema and the other system schemas.
    'show_system_schemas' => false,

    // Rows per page when browsing, and the longest a statement may run (ms).
    'page_size'         => 50,
    'statement_timeout' => 30000,

    // Session: minutes of inactivity before logout, and maximum length (hours).
    'idle_minutes'  => 30,
    'max_hours'     => 12,

    // Login attempts per address before a pause, and the pause (minutes).
    'login_attempts' => 5,
    'login_lockout'  => 15,

    // Writable folder for the login limiter. null: the system temp folder.
    'data_dir' => null,

    // pg_dump: its path, 'auto' to look for it, or false to disable it.
    'pg_dump' => 'auto',

    // Default language (it | en) when the browser asks for none of them.
    'language' => 'it',
];
