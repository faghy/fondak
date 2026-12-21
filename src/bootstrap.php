<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

const VERSION = '0.2.3';
const ROOT = __DIR__ . '/..';

if (PHP_VERSION_ID < 80200 || !extension_loaded('pgsql') || !extension_loaded('openssl')) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Fondak needs PHP 8.2 or newer with the pgsql and openssl extensions.\n");
}

ini_set('display_errors', '0');
ini_set('pgsql.ignore_notice', '0');
ini_set('pgsql.auto_reset_persistent', '0');

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, __NAMESPACE__ . '\\')) {
        $name = substr($class, strlen(__NAMESPACE__) + 1);
        // DbError lives with Db.
        $file = __DIR__ . '/' . ($name === 'DbError' ? 'Db' : $name) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

require __DIR__ . '/helpers.php';
