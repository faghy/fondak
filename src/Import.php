<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * Runs an SQL file, also a plain pg_dump with COPY ... FROM stdin blocks,
 * in a single transaction and without psql: psql would also run its own
 * commands, \! included, which execute programs on the web server.
 *
 * The file is read line by line (also .gz) and split at the semicolons
 * outside strings, quoted names, dollar quotes and comments.
 */
final class Import
{
    private const BATCH = 1 << 20;

    /** @return array{0:bool, 1:string} success and error message */
    public static function run(Db $db, string $path, string $name): array
    {
        $gz = str_ends_with(strtolower($name), '.gz');
        if ($gz && !function_exists('gzopen')) {
            return [false, 'zlib'];
        }
        $handle = fopen(($gz ? 'compress.zlib://' : '') . $path, 'rb');
        if (!$handle) {
            return [false, $name];
        }
        $db->query('BEGIN');
        try {
            $batch = '';
            foreach (self::statements($handle) as $line => $sql) {
                if (preg_match('/^(?:\s+|--[^\n]*\n)*COPY\s.+\sFROM\s+stdin\b/is', $sql)) {
                    self::flush($db, $batch, $line);
                    $db->copyIn($sql, self::copyData($handle));
                    continue;
                }
                $batch .= $sql . "\n";
                if (strlen($batch) > self::BATCH) {
                    self::flush($db, $batch, $line);
                }
            }
            self::flush($db, $batch, 0);
            $db->query('COMMIT');
            return [true, ''];
        } catch (DbError $e) {
            $db->script('ROLLBACK');
            return [false, $e->getMessage() . ($e->detail !== '' ? ' — ' . $e->detail : '')];
        } finally {
            fclose($handle);
        }
    }

    private static function flush(Db $db, string &$batch, int $line): void
    {
        if (trim($batch) === '') {
            return;
        }
        foreach ($db->script($batch) as $run) {
            if ($run['error']) {
                throw new DbError(($line ? t('import.near_line', ['line' => $line]) . ' ' : '') . $run['error']->getMessage(), $run['error']->sqlState, $run['error']->detail);
            }
        }
        $batch = '';
    }

    /** Lines of a COPY block, up to its terminating \. */
    private static function copyData($handle): \Generator
    {
        while (($line = fgets($handle)) !== false) {
            if (rtrim($line, "\r\n") === '\\.') {
                return;
            }
            yield $line;
        }
    }

    /**
     * Complete statements, keyed by the line where they end.
     *
     * @return \Generator<int, string>
     */
    private static function statements($handle): \Generator
    {
        $buffer = '';
        $state = '';   // '' code, ' string, E escape string, " name, $ dollar quote, * comment
        $tag = '';
        $depth = 0;
        $n = 0;
        while (($line = fgets($handle)) !== false) {
            $n++;
            $len = strlen($line);
            $i = 0;
            while ($i < $len) {
                switch ($state) {
                    case '':
                        $i += strcspn($line, "'\";-/\$\\", $i);
                        if ($i >= $len) {
                            break;
                        }
                        $c = $line[$i];
                        $prev = $i > 0 ? $line[$i - 1] : ($buffer === '' ? ' ' : substr($buffer, -1));
                        if ($c === "'") {
                            $state = ($prev === 'e' || $prev === 'E') && !preg_match('/[\w$]/', $i > 1 ? $line[$i - 2] : ' ') ? 'E' : "'";
                        } elseif ($c === '"') {
                            $state = '"';
                        } elseif ($c === '-' && ($line[$i + 1] ?? '') === '-') {
                            $i = $len;
                            break;
                        } elseif ($c === '/' && ($line[$i + 1] ?? '') === '*') {
                            $state = '*';
                            $depth = 1;
                            $i++;
                        } elseif ($c === '$' && !preg_match('/[\w$]/', $prev) && preg_match('/\G\$([A-Za-z_]\w*)?\$/', $line, $m, 0, $i)) {
                            $state = '$';
                            $tag = $m[0];
                            $i += strlen($tag) - 1;
                        } elseif ($c === ';') {
                            $buffer .= substr($line, 0, $i + 1);
                            $line = substr($line, $i + 1);
                            $len = strlen($line);
                            $i = -1;
                            if (trim($buffer) !== ';') {
                                yield $n => $buffer;
                            }
                            $buffer = '';
                        } elseif ($c === '\\') {
                            // pg_dump 17.6+ wraps its output in \restrict ... \unrestrict:
                            // those lines are dropped; any other psql command is refused.
                            if (trim(substr($line, 0, $i)) !== '' || !preg_match('/\G\\\\(un)?restrict\b/', $line, $m, 0, $i)) {
                                throw new DbError(t('import.meta', ['line' => $n]));
                            }
                            $line = substr($line, 0, $i);
                            $len = $i;
                        }
                        $i++;
                        break;
                    case "'":
                    case '"':
                        $end = strpos($line, $state, $i);
                        if ($end === false) {
                            $i = $len;
                        } elseif (($line[$end + 1] ?? '') === $state) {
                            $i = $end + 2;
                        } else {
                            $i = $end + 1;
                            $state = '';
                        }
                        break;
                    case 'E':
                        $i += strcspn($line, "'\\", $i);
                        if ($i >= $len) {
                            break;
                        }
                        if ($line[$i] === '\\') {
                            $i += 2;
                        } elseif (($line[$i + 1] ?? '') === "'") {
                            $i += 2;
                        } else {
                            $i++;
                            $state = '';
                        }
                        break;
                    case '$':
                        $end = strpos($line, $tag, $i);
                        $i = $end === false ? $len : $end + strlen($tag);
                        $state = $end === false ? '$' : '';
                        break;
                    case '*':
                        $i += strcspn($line, '/*', $i);
                        if ($i >= $len) {
                            break;
                        }
                        if (substr($line, $i, 2) === '/*') {
                            $depth++;
                            $i += 2;
                        } elseif (substr($line, $i, 2) === '*/') {
                            $i += 2;
                            if (--$depth === 0) {
                                $state = '';
                            }
                        } else {
                            $i++;
                        }
                        break;
                }
            }
            $buffer .= $line;
        }
        if (trim($buffer) !== '') {
            yield $n => $buffer;
        }
    }
}
