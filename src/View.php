<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** Renders a template inside the layout. Templates escape with e(). */
final class View
{
    public static function render(array $vars): void
    {
        $content = self::capture($vars['template'], $vars);
        echo self::capture('layout', $vars + ['content' => $content]);
    }

    /** Output of a template file, with $vars as its variables. */
    public static function capture(string $template, array $vars): string
    {
        extract($vars, EXTR_SKIP);
        ob_start();
        require ROOT . '/templates/' . basename($template) . '.php';
        return (string) ob_get_clean();
    }
}
