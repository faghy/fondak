<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * The visitor's address and whether it may open Fondak.
 *
 * Behind a reverse proxy the real address comes from X-Forwarded-For or
 * X-Real-IP, but only when the request comes from one of the configured
 * trusted proxies: anyone else could write those headers.
 */
final class Client
{
    private static ?string $ip = null;

    public static function ip(): string
    {
        if (self::$ip !== null) {
            return self::$ip;
        }
        $ip = self::normalize((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        $proxies = (array) Config::get('trusted_proxies');
        if ($proxies && self::inList($ip, $proxies)) {
            // X-Forwarded-For grows to the right: the first address that is
            // not one of our proxies, reading from the right, is the client.
            $chain = array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')));
            $real = trim((string) ($_SERVER['HTTP_X_REAL_IP'] ?? ''));
            foreach (array_reverse($chain) as $hop) {
                $hop = self::normalize($hop);
                if ($hop !== '' && !self::inList($hop, $proxies)) {
                    $real = $hop;
                    break;
                }
            }
            if (filter_var($real, FILTER_VALIDATE_IP)) {
                $ip = self::normalize($real);
            }
        }
        return self::$ip = $ip;
    }

    /** Whether the configured `allow` list admits the visitor (no list: everyone). */
    public static function allowed(): bool
    {
        $allow = Config::get('allow');
        return $allow === null || self::inList(self::ip(), (array) $allow);
    }

    /** Whether $ip is one of the addresses or networks (CIDR) in $list. */
    public static function inList(string $ip, array $list): bool
    {
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return false;
        }
        foreach ($list as $entry) {
            [$net, $bits] = array_pad(explode('/', trim((string) $entry), 2), 2, null);
            $netBin = @inet_pton(self::normalize($net));
            if ($netBin === false || strlen($netBin) !== strlen($bin)) {
                continue;
            }
            $bits = $bits === null ? strlen($bin) * 8 : max(0, min((int) $bits, strlen($bin) * 8));
            $bytes = intdiv($bits, 8);
            $rest = $bits % 8;
            if (substr($bin, 0, $bytes) !== substr($netBin, 0, $bytes)) {
                continue;
            }
            if ($rest === 0 || ((ord($bin[$bytes]) ^ ord($netBin[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0) {
                return true;
            }
        }
        return false;
    }

    /** IPv4 written as IPv6 (::ffff:1.2.3.4) becomes plain IPv4. */
    private static function normalize(string $ip): string
    {
        return preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m) ? $m[1] : $ip;
    }
}
