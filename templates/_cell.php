<?php namespace Fondak; defined('FONDAK') || exit;
/**
 * One value for a grid cell: [class, html]. Long values are cut, line
 * breaks shown as ↵; the full value (up to a limit) is in the title.
 */
return static function (?string $value, string $category): array {
    if ($value === null) {
        return ['null', 'NULL'];
    }
    if ($category === 'B') {
        return [$value === 't' ? 'bool-t' : 'bool-f', $value === 't' ? 'true' : 'false'];
    }
    $short = preg_replace('/^(.{160}).+$/su', '$1…', $value) ?? substr($value, 0, 160);
    $short = str_replace(["\r\n", "\n", "\r", "\t"], ['↵', '↵', '↵', '⇥'], $short);
    $title = strlen($value) > 160 ? ' title="' . e(preg_replace('/^(.{1000}).+$/su', '$1…', $value)) . '"' : '';
    return [$category === 'N' ? 'num' : '', '<span' . $title . '>' . e($short) . '</span>'];
};
