<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** Interface language: the user's choice (cookie), else the browser's. */
final class I18n
{
    public const LANGUAGES = ['it' => 'Italiano', 'en' => 'English'];
    private const COOKIE = 'fondak_lang';

    private static string $lang = 'it';
    private static array $strings = [];

    public static function init(): void
    {
        $chosen = $_GET['lang'] ?? $_COOKIE[self::COOKIE] ?? null;
        if (is_string($chosen) && isset(self::LANGUAGES[$chosen])) {
            self::$lang = $chosen;
            if (isset($_GET['lang'])) {
                setcookie(self::COOKIE, $chosen, [
                    'expires' => time() + 31536000, 'path' => Session::basePath(),
                    'secure' => Session::isHttps(), 'httponly' => true, 'samesite' => 'Lax',
                ]);
            }
        } else {
            self::$lang = self::fromBrowser() ?? (isset(self::LANGUAGES[Config::get('language')]) ? Config::get('language') : 'it');
        }
        self::$strings = require ROOT . '/lang/' . self::$lang . '.php';
    }

    public static function lang(): string
    {
        return self::$lang;
    }

    /** The text for $key, with {name} placeholders filled in. */
    public static function t(string $key, array $vars = []): string
    {
        $text = self::$strings[$key] ?? $key;
        if ($vars) {
            $text = strtr($text, array_combine(array_map(static fn ($k) => '{' . $k . '}', array_keys($vars)), array_map('strval', $vars)));
        }
        return $text;
    }

    private static function fromBrowser(): ?string
    {
        preg_match_all('/([a-z]{2})(?:-[A-Za-z]+)?\s*(?:;\s*q=([0-9.]+))?/', strtolower((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')), $m, PREG_SET_ORDER);
        usort($m, static fn ($a, $b) => (float) ($b[2] ?? 1) <=> (float) ($a[2] ?? 1));
        foreach ($m as $match) {
            if (isset(self::LANGUAGES[$match[1]])) {
                return $match[1];
            }
        }
        return null;
    }
}
