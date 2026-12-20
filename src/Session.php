<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * Hardened PHP session: strict cookies, idle and absolute timeouts, CSRF
 * token and the database accounts.
 *
 * A password is needed on every request (there is no persistent
 * connection), so accounts are kept encrypted (AES-256-GCM) in the
 * session, while the key lives only in an HttpOnly cookie: the session
 * files alone or the cookie alone are not enough to recover them.
 *
 * When a host program already runs a PHP session, Fondak keeps its data
 * under its own key in it and never ends the host's session.
 */
final class Session
{
    private const NAME = 'fondak_sid';
    private const KEY_COOKIE = 'fondak_key';
    private const CIPHER = 'aes-256-gcm';

    private static array $data = [];
    private static bool $shared = false;

    public static function start(): void
    {
        self::$shared = session_status() === PHP_SESSION_ACTIVE;
        if (!self::$shared) {
            ini_set('session.use_strict_mode', '1');
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_trans_sid', '0');
            ini_set('session.cache_limiter', 'nocache');
            session_name(self::NAME);
            session_set_cookie_params(['lifetime' => 0] + array_diff_key(self::cookieOptions(), ['expires' => 0]));
            session_start();
            self::$data = &$_SESSION;
        } else {
            $_SESSION['fondak'] ??= [];
            self::$data = &$_SESSION['fondak'];
        }

        $now = time();
        $started = self::$data['_started'] ?? $now;
        $seen = self::$data['_seen'] ?? $now;
        if ($now - $seen > Config::get('idle_minutes') * 60 || $now - $started > Config::get('max_hours') * 3600) {
            self::clear();
            $started = $now;
        }
        self::$data['_started'] = $started;
        self::$data['_seen'] = $now;
        self::$data['_csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function get(string $key): mixed
    {
        return self::$data[$key] ?? null;
    }

    public static function set(string $key, mixed $value): void
    {
        if ($value === null) {
            unset(self::$data[$key]);
        } else {
            self::$data[$key] = $value;
        }
    }

    public static function csrf(): string
    {
        return self::$data['_csrf'];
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

    /** Standalone sign-in. @param array{server:int, user:string, password:string, read_only:bool} $login */
    public static function login(array $login): void
    {
        if (!self::$shared) {
            session_regenerate_id(true);
        }
        self::clear();
        self::$data['login'] = self::seal($login);
    }

    /** @return ?array{server:int, user:string, password:string, read_only:bool} */
    public static function credentials(): ?array
    {
        return isset(self::$data['login']) ? self::unseal(self::$data['login']) : null;
    }

    /** Stores the account a host gave for a database. */
    public static function remember(string $database, array $account): void
    {
        self::$data['opened'][$database] = self::seal($account);
    }

    /** The host's account for a database, while it is still valid. */
    public static function opened(string $database): ?array
    {
        $account = isset(self::$data['opened'][$database]) ? self::unseal(self::$data['opened'][$database]) : null;
        if ($account !== null && isset($account['expires']) && $account['expires'] - 60 < time()) {
            return null;
        }
        return $account;
    }

    public static function forget(string $database): void
    {
        unset(self::$data['opened'][$database]);
    }

    /** Every host account of this session, expired ones included. */
    public static function allOpened(): array
    {
        return array_values(array_filter(array_map(self::unseal(...), self::$data['opened'] ?? [])));
    }

    public static function destroy(): void
    {
        self::$data = [];
        $expired = ['expires' => 1] + self::cookieOptions();
        setcookie(self::KEY_COOKIE, '', $expired);
        if (!self::$shared) {
            setcookie(self::NAME, '', $expired);
            session_destroy();
        }
    }

    public static function flash(string $type, string $message): void
    {
        self::$data['_flash'][] = [$type, $message];
    }

    /** @return list<array{0:string, 1:string}> */
    public static function takeFlashes(): array
    {
        $flashes = self::$data['_flash'] ?? [];
        unset(self::$data['_flash']);
        return $flashes;
    }

    public static function isHttps(): bool
    {
        return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
    }

    /** Folder of index.php in the URL, so cookies stay within Fondak. */
    public static function basePath(): string
    {
        $dir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
        return rtrim($dir, '/') . '/';
    }

    /** Empties Fondak's data and gives it new keys. */
    private static function clear(): void
    {
        foreach (array_keys(self::$data) as $key) {
            unset(self::$data[$key]);
        }
        self::$data['_started'] = time();
        self::$data['_seen'] = time();
        self::$data['_csrf'] = bin2hex(random_bytes(32));
        setcookie(self::KEY_COOKIE, '', ['expires' => 1] + self::cookieOptions());
        unset($_COOKIE[self::KEY_COOKIE]);
    }

    private static function key(): string
    {
        $key = base64_decode((string) ($_COOKIE[self::KEY_COOKIE] ?? ''), true);
        if (!$key || strlen($key) !== 32) {
            $key = random_bytes(32);
            $_COOKIE[self::KEY_COOKIE] = base64_encode($key);
            setcookie(self::KEY_COOKIE, $_COOKIE[self::KEY_COOKIE], self::cookieOptions());
            // Anything sealed with an older key can no longer be opened.
            unset(self::$data['login'], self::$data['opened']);
        }
        return $key;
    }

    private static function seal(array $value): string
    {
        $key = self::key();
        $iv = random_bytes(12);
        $cipher = openssl_encrypt(json_encode($value, JSON_THROW_ON_ERROR), self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag);
        return base64_encode($iv . $tag . $cipher);
    }

    private static function unseal(string $sealed): ?array
    {
        $key = base64_decode((string) ($_COOKIE[self::KEY_COOKIE] ?? ''), true);
        $raw = base64_decode($sealed, true);
        if (!$key || strlen($key) !== 32 || $raw === false || strlen($raw) < 29) {
            return null;
        }
        $json = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        $value = $json === false ? null : json_decode($json, true);
        return is_array($value) ? $value : null;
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
}
