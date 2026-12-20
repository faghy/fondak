<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/** What the database contains, read from the system catalogs. */
final class Catalog
{
    /** Kinds of relation Fondak lists, with their label key. */
    public const KINDS = ['r' => 'table', 'p' => 'table', 'v' => 'view', 'm' => 'matview', 'f' => 'foreign'];

    private const SYSTEM = "n.nspname NOT IN ('pg_catalog', 'information_schema') AND n.nspname NOT LIKE 'pg\\_toast%' AND n.nspname NOT LIKE 'pg\\_temp\\_%'";

    public function __construct(private readonly Db $db)
    {
    }

    /** Databases the user may connect to. */
    public function databases(): array
    {
        $rows = $this->db->all(
            "SELECT datname AS name, pg_encoding_to_char(encoding) AS encoding,
                    pg_get_userbyid(datdba) AS owner,
                    CASE WHEN has_database_privilege(oid, 'CONNECT') THEN pg_database_size(oid) END AS size
             FROM pg_database
             WHERE datallowconn AND NOT datistemplate AND has_database_privilege(oid, 'CONNECT')
             ORDER BY datname"
        );
        $allowed = Config::get('databases');
        return is_array($allowed) ? array_values(array_filter($rows, static fn ($r) => in_array($r['name'], $allowed, true))) : $rows;
    }

    /** Schemas with their relations, for the sidebar and the overview. */
    public function relations(): array
    {
        $system = Config::get('show_system_schemas') ? 'true' : self::SYSTEM;
        $rows = $this->db->all(
            "SELECT n.nspname AS schema, c.relname AS name, c.relkind AS kind,
                    c.reltuples::bigint AS estimate,
                    CASE WHEN c.relkind IN ('r','p','m') THEN pg_total_relation_size(c.oid) END AS size,
                    c.relrowsecurity AS rls, c.relforcerowsecurity AS force_rls,
                    obj_description(c.oid, 'pg_class') AS comment
             FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE c.relkind IN ('r','p','v','m','f') AND NOT c.relispartition
               AND has_schema_privilege(n.oid, 'USAGE') AND $system
             ORDER BY n.nspname, c.relname"
        );
        $schemas = [];
        foreach ($this->db->all("SELECT n.nspname FROM pg_namespace n WHERE has_schema_privilege(n.oid, 'USAGE') AND $system ORDER BY 1") as $s) {
            $schemas[$s['nspname']] = [];
        }
        foreach ($rows as $row) {
            $schemas[$row['schema']][] = $row;
        }
        return $schemas;
    }

    /** One relation, or null when it does not exist or is not visible. */
    public function relation(string $schema, string $name): ?array
    {
        return $this->db->row(
            "SELECT c.oid, n.nspname AS schema, c.relname AS name, c.relkind AS kind,
                    c.reltuples::bigint AS estimate, c.relrowsecurity AS rls, c.relforcerowsecurity AS force_rls,
                    pg_has_role(c.relowner, 'USAGE') AS owned,
                    obj_description(c.oid, 'pg_class') AS comment,
                    has_table_privilege(c.oid, 'SELECT') AS can_select,
                    has_table_privilege(c.oid, 'INSERT') AS can_insert,
                    has_table_privilege(c.oid, 'UPDATE') AS can_update,
                    has_table_privilege(c.oid, 'DELETE') AS can_delete
             FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = $1 AND c.relname = $2 AND c.relkind IN ('r','p','v','m','f')",
            [$schema, $name]
        );
    }

    /** Columns in order, with type, default and primary key position. */
    public function columns(string $oid): array
    {
        return $this->db->all(
            "SELECT a.attname AS name, format_type(a.atttypid, a.atttypmod) AS type,
                    t.typcategory AS category, NOT a.attnotnull AS nullable,
                    pg_get_expr(d.adbin, d.adrelid) AS default, a.attidentity AS identity,
                    a.attgenerated AS generated, col_description(a.attrelid, a.attnum) AS comment,
                    array_position(pk.conkey, a.attnum) AS pk
             FROM pg_attribute a
             JOIN pg_type t ON t.oid = a.atttypid
             LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum
             LEFT JOIN pg_constraint pk ON pk.conrelid = a.attrelid AND pk.contype = 'p'
             WHERE a.attrelid = $1 AND a.attnum > 0 AND NOT a.attisdropped
             ORDER BY a.attnum",
            [$oid]
        );
    }

    public function indexes(string $oid): array
    {
        return $this->db->all(
            "SELECT i.relname AS name, x.indisprimary AS primary, x.indisunique AS unique,
                    pg_get_indexdef(x.indexrelid) AS definition, pg_relation_size(x.indexrelid) AS size
             FROM pg_index x JOIN pg_class i ON i.oid = x.indexrelid
             WHERE x.indrelid = $1 ORDER BY x.indisprimary DESC, i.relname",
            [$oid]
        );
    }

    /** Constraints of the table and foreign keys of other tables pointing to it. */
    public function constraints(string $oid): array
    {
        return $this->db->all(
            "SELECT c.conname AS name, c.contype AS type, pg_get_constraintdef(c.oid) AS definition,
                    c.conrelid = $1 AS own, o.nspname AS ref_schema, o.relname AS ref_table
             FROM pg_constraint c
             LEFT JOIN LATERAL (
                 SELECT n.nspname, r.relname FROM pg_class r JOIN pg_namespace n ON n.oid = r.relnamespace
                 WHERE r.oid = CASE WHEN c.conrelid = $1 THEN c.confrelid ELSE c.conrelid END
             ) o ON true
             WHERE (c.conrelid = $1 OR c.confrelid = $1) AND c.contype <> 'n'
             ORDER BY own DESC, c.contype, c.conname",
            [$oid]
        );
    }

    /** Row level security policies. */
    public function policies(string $schema, string $table): array
    {
        return $this->db->all(
            'SELECT policyname AS name, cmd, permissive, roles::text AS roles, qual, with_check
             FROM pg_policies WHERE schemaname = $1 AND tablename = $2 ORDER BY policyname',
            [$schema, $table]
        );
    }

    /** Definition of a view or materialized view. */
    public function viewDefinition(string $oid): ?string
    {
        return $this->db->value('SELECT pg_get_viewdef($1::oid, true)', [$oid]);
    }

    /** Primary key columns in key order (empty when there is none). */
    public static function primaryKey(array $columns): array
    {
        $pk = array_filter($columns, static fn ($c) => $c['pk'] !== null);
        usort($pk, static fn ($a, $b) => (int) $a['pk'] <=> (int) $b['pk']);
        return array_column($pk, 'name');
    }
}
