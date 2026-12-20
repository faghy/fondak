<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

use PgSql\Connection;
use PgSql\Result;

defined('FONDAK') || exit;

/** An error reported by PostgreSQL, with its details. */
final class DbError extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $sqlState = '',
        public readonly string $detail = '',
        public readonly string $hint = '',
        public readonly int $position = 0,
    ) {
        parent::__construct($message);
    }

    public static function from(Result $result): self
    {
        $field = static fn (int $f): string => (string) pg_result_error_field($result, $f);
        return new self(
            trim($field(PGSQL_DIAG_MESSAGE_PRIMARY)) ?: trim((string) pg_result_error($result)),
            $field(PGSQL_DIAG_SQLSTATE),
            $field(PGSQL_DIAG_MESSAGE_DETAIL),
            $field(PGSQL_DIAG_MESSAGE_HINT),
            (int) $field(PGSQL_DIAG_STATEMENT_POSITION),
        );
    }
}

/**
 * One connection per request, through the native pgsql extension.
 *
 * Internal queries always go through query(), which sends the values apart
 * from the SQL (extended protocol): PostgreSQL then also refuses more than
 * one statement, so a mistake cannot become a stacked injection. Only the
 * SQL console and the import use script(), which runs what the user wrote.
 */
final class Db
{
    private function __construct(private readonly Connection $conn)
    {
    }

    /**
     * @param array{host:string, port:int, sslmode:string} $server
     * @throws DbError
     */
    public static function connect(array $server, string $user, string $password, string $dbname, bool $readOnly, ?string $role = null): self
    {
        $options = '-c statement_timeout=' . (int) Config::get('statement_timeout');
        if ($readOnly) {
            $options .= ' -c default_transaction_read_only=on';
        }
        $params = [
            'host' => $server['host'],
            'port' => (string) $server['port'],
            'dbname' => $dbname,
            'user' => $user,
            'password' => $password,
            'sslmode' => $server['sslmode'],
            'connect_timeout' => '5',
            'application_name' => 'Fondak',
            'client_encoding' => 'UTF8',
            'options' => $options,
        ];
        $dsn = '';
        foreach ($params as $key => $value) {
            $dsn .= $key . "='" . strtr((string) $value, ['\\' => '\\\\', "'" => "\\'"]) . "' ";
        }
        // The libpq message can contain the host but never the password.
        set_error_handler(static function (int $no, string $msg) use (&$error): bool {
            $error = preg_replace('/^pg_connect\(\): Unable to connect to PostgreSQL server: /', '', $msg);
            return true;
        });
        try {
            $conn = pg_connect($dsn, PGSQL_CONNECT_FORCE_NEW);
        } finally {
            restore_error_handler();
        }
        if (!$conn instanceof Connection) {
            throw new DbError(trim((string) ($error ?? 'connection failed')), '08001');
        }
        $db = new self($conn);
        if ($role !== null && $role !== '' && $role !== $user) {
            // Act as the database's owner: what is created belongs to it.
            $db->query('SET ROLE ' . $db->ident($role));
        }
        return $db;
    }

    /** @throws DbError */
    public function query(string $sql, array $params = []): Result
    {
        if (!pg_send_query_params($this->conn, $sql, array_map(self::param(...), $params))) {
            throw new DbError(pg_last_error($this->conn));
        }
        $result = pg_get_result($this->conn);
        while (pg_get_result($this->conn)) {
            // Drain: the extended protocol gives one result only.
        }
        if (!$result instanceof Result) {
            throw new DbError(pg_last_error($this->conn));
        }
        $status = pg_result_status($result);
        if ($status !== PGSQL_COMMAND_OK && $status !== PGSQL_TUPLES_OK) {
            throw DbError::from($result);
        }
        return $result;
    }

    /** @return list<array<string, ?string>> */
    public function all(string $sql, array $params = []): array
    {
        return pg_fetch_all($this->query($sql, $params), PGSQL_ASSOC);
    }

    /** @return ?array<string, ?string> */
    public function row(string $sql, array $params = []): ?array
    {
        return pg_fetch_assoc($this->query($sql, $params)) ?: null;
    }

    public function value(string $sql, array $params = []): ?string
    {
        $row = pg_fetch_row($this->query($sql, $params));
        return $row === false ? null : $row[0];
    }

    /**
     * Runs a script of one or more statements as written (simple protocol)
     * and returns one entry per statement.
     *
     * @return list<array{result:?Result, error:?DbError, ms:float}>
     */
    public function script(string $sql): array
    {
        $out = [];
        $start = hrtime(true);
        if (!pg_send_query($this->conn, $sql)) {
            return [['result' => null, 'error' => new DbError(pg_last_error($this->conn)), 'ms' => 0.0]];
        }
        while ($result = pg_get_result($this->conn)) {
            $now = hrtime(true);
            $status = pg_result_status($result);
            if ($status === PGSQL_COPY_IN || $status === PGSQL_COPY_OUT) {
                // COPY with the client needs a data stream: end it and say so.
                if ($status === PGSQL_COPY_IN) {
                    pg_put_line($this->conn, "\\.\n");
                }
                pg_end_copy($this->conn);
                $out[] = ['result' => null, 'error' => new DbError(t('sql.copy')), 'ms' => ($now - $start) / 1e6];
                $start = $now;
                continue;
            }
            $failed = $status === PGSQL_FATAL_ERROR || $status === PGSQL_BAD_RESPONSE;
            $out[] = [
                'result' => $failed ? null : $result,
                'error' => $failed ? DbError::from($result) : null,
                'ms' => ($now - $start) / 1e6,
            ];
            $start = $now;
        }
        return $out;
    }

    /**
     * COPY ... FROM stdin with its data lines (each ending with a newline).
     *
     * @param iterable<string> $lines
     * @throws DbError
     */
    public function copyIn(string $sql, iterable $lines): void
    {
        pg_send_query($this->conn, $sql);
        $result = pg_get_result($this->conn);
        if (!$result instanceof Result || pg_result_status($result) !== PGSQL_COPY_IN) {
            while (pg_get_result($this->conn)) {
            }
            throw $result instanceof Result ? DbError::from($result) : new DbError(pg_last_error($this->conn));
        }
        foreach ($lines as $line) {
            pg_put_line($this->conn, $line);
        }
        pg_put_line($this->conn, "\\.\n");
        if (!pg_end_copy($this->conn)) {
            throw new DbError(trim(pg_last_error($this->conn)));
        }
    }

    /** "schema"."name" with each part quoted by the server's rules. */
    public function ident(string ...$parts): string
    {
        return implode('.', array_map(fn (string $p): string => pg_escape_identifier($this->conn, $p), $parts));
    }

    public function literal(string $value): string
    {
        return pg_escape_literal($this->conn, $value);
    }

    /** Notices raised by the last statements (RAISE NOTICE, warnings). */
    public function notices(): array
    {
        $notices = pg_last_notice($this->conn, PGSQL_NOTICE_ALL) ?: [];
        pg_last_notice($this->conn, PGSQL_NOTICE_CLEAR);
        return $notices;
    }

    public function inTransaction(): bool
    {
        return pg_transaction_status($this->conn) !== PGSQL_TRANSACTION_IDLE;
    }

    public function serverVersion(): string
    {
        return (string) (pg_version($this->conn)['server'] ?? '');
    }

    private static function param(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_bool($value) => $value ? 't' : 'f',
            default => (string) $value,
        };
    }
}
