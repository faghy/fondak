<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** Escapes text for HTML (content and quoted attributes). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

function t(string $key, array $vars = []): string
{
    return I18n::t($key, $vars);
}

/**
 * Parameters every link keeps, and that a link cannot change: a window
 * opened on one database (and site) with lock=1 stays there.
 */
function sticky(?array $set = null): array
{
    static $sticky = [];
    if ($set !== null) {
        $sticky = array_filter($set, static fn ($v) => $v !== null && $v !== '');
    }
    return $sticky;
}

/** The sticky parameters as hidden fields, for forms sent with GET. */
function sticky_fields(): string
{
    $out = '';
    foreach (sticky() as $k => $v) {
        $out .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    return $out;
}

/** A link to Fondak's page with these parameters (null ones are left out). */
function url(array $params = []): string
{
    $base = (string) Config::get('base_url');
    $params = array_filter(array_merge($params, sticky()), static fn ($v) => $v !== null && $v !== '' && $v !== []);
    return $params ? $base . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986) : ($base !== '' ? $base : './');
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(Session::csrf()) . '">';
}

function icon(string $name): string
{
    return '<svg class="i" aria-hidden="true"><use href="assets/icons.svg?v=' . VERSION . '#' . e($name) . '"></use></svg>';
}

function bytes(int|string|null $size): string
{
    if ($size === null || $size === '') {
        return '–';
    }
    $size = (float) $size;
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $i = 0;
    while ($size >= 1024 && $i < 4) {
        $size /= 1024;
        $i++;
    }
    return number(round($size, $i ? 1 : 0), $i ? 1 : 0) . ' ' . $units[$i];
}

function number(int|float|string|null $n, int $decimals = 0): string
{
    if ($n === null || $n === '') {
        return '–';
    }
    return I18n::lang() === 'it'
        ? number_format((float) $n, $decimals, ',', '.')
        : number_format((float) $n, $decimals, '.', ',');
}

/** Encodes a row's primary key values for a link or a form. */
function row_key(array $values): string
{
    return rtrim(strtr(base64_encode(json_encode(array_values($values), JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
}
