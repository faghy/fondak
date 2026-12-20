<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** Downloads: a table as CSV or INSERT statements, or a pg_dump. */
final class Export
{
    /** Streams a table through a cursor: memory stays flat on any size. */
    public static function table(Db $db, array $rel, array $columns, string $format, string $file, string $delimiter): void
    {
        $delimiter = match ($delimiter) {
            ';' => ';', 'tab' => "\t", default => ',',
        };
        self::download($file . ($format === 'csv' ? '.csv' : '.sql'), $format === 'csv' ? 'text/csv' : 'application/sql');
        $out = fopen('php://output', 'wb');
        $names = array_column($columns, 'name');
        $table = $db->ident($rel['schema'], $rel['name']);
        if ($format === 'csv') {
            fputcsv($out, $names, $delimiter, '"', '');
        } else {
            fwrite($out, '-- Fondak ' . VERSION . ' · ' . gmdate('Y-m-d H:i:s') . " UTC\n-- " . $table . "\n\n");
            $insert = 'INSERT INTO ' . $table . ' (' . implode(', ', array_map(static fn ($n) => $db->ident($n), $names)) . ') VALUES (';
        }
        $db->query('BEGIN');
        $db->query("DECLARE fondak_export NO SCROLL CURSOR FOR SELECT * FROM $table");
        do {
            $rows = pg_fetch_all($db->query('FETCH 2000 FROM fondak_export'), PGSQL_NUM);
            foreach ($rows as $row) {
                if ($format === 'csv') {
                    fputcsv($out, $row, $delimiter, '"', '');
                } else {
                    fwrite($out, $insert . implode(', ', array_map(
                        static fn ($v) => $v === null ? 'NULL' : $db->literal($v),
                        $row
                    )) . ");\n");
                }
            }
            flush();
        } while (count($rows) === 2000);
        $db->query('COMMIT');
        fclose($out);
    }

    /**
     * Runs pg_dump into a private temporary file, then sends it. Returns
     * pg_dump's error when it fails (nothing has been sent yet then).
     */
    public static function pgDump(array $env, array $args, string $file): string
    {
        $bin = Config::tool('pg_dump');
        if ($bin === null) {
            return 'pg_dump';
        }
        $tmp = tempnam(Config::dataDir(), 'dump');
        chmod($tmp, 0600);
        $cmd = array_merge([$bin, '--no-password', '--format=plain', '--no-owner', '--file=' . $tmp], $args);
        $proc = proc_open($cmd, [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
        if (!is_resource($proc)) {
            @unlink($tmp);
            return 'pg_dump';
        }
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        if (proc_close($proc) !== 0) {
            @unlink($tmp);
            return trim(preg_replace('/^pg_dump: (error: )?/m', '', (string) $error)) ?: 'pg_dump';
        }
        self::download($file . '.sql', 'application/sql');
        header('Content-Length: ' . filesize($tmp));
        readfile($tmp);
        unlink($tmp);
        exit;
    }

    private static function download(string $name, string $type): void
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        header('Content-Type: ' . $type . '; charset=utf-8');
        header("Content-Disposition: attachment; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name));
        while (ob_get_level()) {
            ob_end_clean();
        }
    }
}
