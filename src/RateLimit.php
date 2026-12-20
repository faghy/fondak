<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** Failed logins per client address, in small locked files. */
final class RateLimit
{
    /** Seconds until the address may try again (0: it may now). */
    public static function wait(): int
    {
        $entry = self::read();
        if ($entry['fails'] < Config::get('login_attempts')) {
            return 0;
        }
        return max(0, $entry['since'] + Config::get('login_lockout') * 60 - time());
    }

    public static function fail(): void
    {
        self::update(static function (array $e): array {
            $window = Config::get('login_lockout') * 60;
            if (time() - $e['since'] > $window) {
                $e = ['fails' => 0, 'since' => time()];
            }
            $e['fails']++;
            $e['since'] = $e['fails'] >= Config::get('login_attempts') ? time() : $e['since'];
            return $e;
        });
    }

    public static function clear(): void
    {
        @unlink(self::file());
    }

    private static function read(): array
    {
        $data = json_decode((string) @file_get_contents(self::file()), true);
        $entry = is_array($data) ? $data + ['fails' => 0, 'since' => 0] : ['fails' => 0, 'since' => 0];
        // An old run of failures that never reached the limit expires.
        if ($entry['fails'] < Config::get('login_attempts') && time() - $entry['since'] > Config::get('login_lockout') * 60) {
            return ['fails' => 0, 'since' => time()];
        }
        return $entry;
    }

    private static function update(callable $change): void
    {
        $handle = fopen(self::file(), 'c+');
        if (!$handle) {
            return;
        }
        flock($handle, LOCK_EX);
        $data = json_decode((string) stream_get_contents($handle), true);
        $entry = $change(is_array($data) ? $data + ['fails' => 0, 'since' => time()] : ['fails' => 0, 'since' => time()]);
        ftruncate($handle, 0);
        rewind($handle);
        fwrite($handle, json_encode($entry));
        flock($handle, LOCK_UN);
        fclose($handle);
    }

    private static function file(): string
    {
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        // IPv6 clients usually own a whole /64: count them together.
        if (str_contains($ip, ':') && ($bin = @inet_pton($ip)) !== false) {
            $ip = bin2hex(substr($bin, 0, 8));
        }
        $dir = Config::dataDir() . '/logins';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir . '/' . hash('sha256', $ip) . '.json';
    }
}
