<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * Hardened PHP session: strict cookies, idle and absolute timeouts, CSRF
 * token and the login credentials.
 *
 * The password is needed on every request (there is no persistent
 * connection), so it is kept encrypted (AES-256-GCM) in the session, while
 * the key lives only in an HttpOnly cookie: the session files alone or the
 * cookie alone are not enough to recover it.
 */
final class Session
{
    private const NAME = 'fondak_sid';
    private const KEY_COOKIE = 'fondak_key';
    private const CIPHER = 'aes-256-gcm';

    public static function start(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cache_limiter', 'nocache');
        session_name(self::NAME);
        session_set_cookie_params(['lifetime' => 0] + array_diff_key(self::cookieOptions(), ['expires' => 0]));
        session_start();

        $now = time();
        $started = $_SESSION['_started'] ?? $now;
        $seen = $_SESSION['_seen'] ?? $now;
        if ($now - $seen > Config::get('idle_minutes') * 60 || $now - $started > Config::get('max_hours') * 3600) {
            self::destroy();
            session_start();
            $started = $now;
        }
        $_SESSION['_started'] = $started;
        $_SESSION['_seen'] = $now;
        $_SESSION['_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function csrf(): string
    {
        return $_SESSION['_csrf'];
    }

    /** POST requests must carry the token and must not come from another site. */
    public static function checkCsrf(): bool
    {
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
        $token = $_POST['_csrf'] ?? '';
        return in_array($site, ['same-origin', 'none'], true)
            && is_string($token)
            && hash_equals(self::csrf(), $token);
    }

    /** @param array{server:int, user:string, password:string, read_only:bool} $login */
    public static function login(array $login): void
    {
        session_regenerate_id(true);
        $key = random_bytes(32);
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($login['password'], self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        unset($login['password']);
        $_SESSION = [
            '_started' => time(),
            '_seen' => time(),
            '_csrf' => bin2hex(random_bytes(32)),
            'login' => $login + ['secret' => base64_encode($iv . $tag . $cipher)],
        ];
        setcookie(self::KEY_COOKIE, base64_encode($key), self::cookieOptions());
    }

    /** @return ?array{server:int, user:string, password:string, read_only:bool} */
    public static function credentials(): ?array
    {
        $login = $_SESSION['login'] ?? null;
        $key = base64_decode((string) ($_COOKIE[self::KEY_COOKIE] ?? ''), true);
        if (!$login || !$key || strlen($key) !== 32) {
            return null;
        }
        $raw = base64_decode($login['secret'], true);
        $password = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($password === false) {
            return null;
        }
        unset($login['secret']);
        return $login + ['password' => $password];
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        $expired = ['expires' => 1] + self::cookieOptions();
        setcookie(self::NAME, '', $expired);
        setcookie(self::KEY_COOKIE, '', $expired);
        session_destroy();
    }

    public static function flash(string $type, string $message): void
    {
        $_SESSION['_flash'][] = [$type, $message];
    }

    /** @return list<array{0:string, 1:string}> */
    public static function takeFlashes(): array
    {
        $flashes = $_SESSION['_flash'] ?? [];
        unset($_SESSION['_flash']);
        return $flashes;
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    private static function cookieOptions(): array
    {
        return [
            'expires' => 0,
            'path' => self::basePath(),
            'secure' => self::isHttps(),
            'httponly' => true,
            'samesite' => 'Strict',
        ];
    }

    /** Folder of index.php in the URL, so cookies stay within Fondak. */
    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
        return rtrim($dir, '/') . '/';
    }
}
