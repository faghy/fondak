<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** Settings from config.php merged over the defaults. */
final class Config
{
    private const DEFAULTS = [
        'servers' => [[
            'name' => 'Local', 'host' => 'localhost', 'port' => 5432,
            'sslmode' => 'prefer', 'dbname' => 'postgres',
        ]],
        'allow' => null,
        'trusted_proxies' => [],
        'databases' => null,
        'read_only' => false,
        'show_system_schemas' => false,
        'page_size' => 50,
        'statement_timeout' => 30000,
        'idle_minutes' => 30,
        'max_hours' => 12,
        'login_attempts' => 5,
        'login_lockout' => 15,
        'data_dir' => null,
        'pg_dump' => 'auto',
        'language' => 'it',
        'base_url' => '',
    ];

    private static array $values = self::DEFAULTS;

    /** Reads config.php, or takes the settings a host program gives. */
    public static function load(?array $settings = null): void
    {
        if ($settings !== null) {
            self::$values = array_replace(self::DEFAULTS, $settings);
            return;
        }
        $file = getenv('FONDAK_CONFIG') ?: ROOT . '/config.php';
        if (is_file($file)) {
            $custom = require $file;
            if (!is_array($custom)) {
                throw new \RuntimeException('config.php must return an array');
            }
            self::$values = array_replace(self::DEFAULTS, $custom);
        }
    }

    public static function get(string $key): mixed
    {
        return self::$values[$key] ?? null;
    }

    /** A configured server, by its position in the list. */
    public static function server(int $index): ?array
    {
        $server = self::$values['servers'][$index] ?? null;
        return is_array($server) ? $server + self::DEFAULTS['servers'][0] : null;
    }

    /** A writable folder of Fondak's own, created on first use. */
    public static function dataDir(): string
    {
        $dir = self::$values['data_dir'] ?: sys_get_temp_dir() . '/fondak-' . substr(hash('sha256', ROOT), 0, 12);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new \RuntimeException('Cannot create the data folder');
        }
        return $dir;
    }

    /** Absolute path of an executable such as pg_dump, or null. */
    public static function tool(string $name): ?string
    {
        $setting = self::$values[$name] ?? false;
        if ($setting === false || !function_exists('proc_open')) {
            return null;
        }
        if ($setting !== 'auto') {
            return is_executable($setting) ? $setting : null;
        }
        // The newest version wins: pg_dump refuses servers newer than itself.
        $found = glob('/usr/lib/postgresql/*/bin/' . $name) ?: [];
        natsort($found);
        $found = array_reverse($found);
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $dir) {
            $found[] = rtrim($dir, '/') . '/' . $name;
        }
        foreach ($found as $path) {
            if (@is_executable($path)) {
                return $path;
            }
        }
        return null;
    }
}
