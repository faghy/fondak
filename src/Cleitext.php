<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * Cleitext databases: multi-site tables filtered by row level security on
 * `app.site_id`. Without a site every client sees those tables empty, so
 * Fondak sets the chosen site on each request's connection.
 */
final class Cleitext
{
    public const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    public static function detect(Db $db): bool
    {
        return $db->value(
            "SELECT to_regprocedure('public.cleitext_current_site_id()') IS NOT NULL
                AND to_regclass('public.sites') IS NOT NULL"
        ) === 't';
    }

    /** Whether the user can read every site: superuser, BYPASSRLS, or owner of a non-forced `sites`. */
    public static function canListSites(Db $db): bool
    {
        return $db->value(
            "SELECT r.rolsuper OR r.rolbypassrls OR (NOT c.relforcerowsecurity AND pg_has_role(c.relowner, 'USAGE'))
             FROM pg_roles r, pg_class c
             WHERE r.rolname = current_user AND c.oid = 'public.sites'::regclass"
        ) === 't';
    }

    /** @return list<array{id:string, slug:string, name:string, status:string, domains:?string}> */
    public static function sites(Db $db): array
    {
        return $db->all(
            "SELECT s.id, s.slug, s.name, s.status,
                    (SELECT string_agg(d.host, ', ' ORDER BY d.is_primary DESC, d.host)
                     FROM public.site_domains d WHERE d.site_id = s.id) AS domains
             FROM public.sites s ORDER BY s.name"
        );
    }

    /** The site's id from an id or a slug, or null when it does not exist. */
    public static function resolve(string $value, ?array $sites): ?string
    {
        if ($sites === null) {
            return preg_match(self::UUID, $value) ? strtolower($value) : null;
        }
        foreach ($sites as $site) {
            if (strcasecmp($site['id'], $value) === 0 || $site['slug'] === $value) {
                return $site['id'];
            }
        }
        return null;
    }

    public static function apply(Db $db, string $siteId): void
    {
        $db->query("SELECT set_config('app.site_id', $1, false)", [$siteId]);
    }

    /**
     * Plugin tables (schemas plg_<slug>) may be readable only by the
     * plugin's role: switch to it for this request when the user may.
     */
    public static function usePluginRole(Db $db, string $schema): bool
    {
        if (!str_starts_with($schema, 'plg_')
            || $db->value("SELECT to_regprocedure('public.cleitext_plugin_role(text)') IS NOT NULL") !== 't') {
            return false;
        }
        $role = $db->value('SELECT public.cleitext_plugin_role($1)', [substr($schema, 4)]);
        if ($role === null || $db->value("SELECT pg_has_role(r.oid, 'MEMBER') FROM pg_roles r WHERE r.rolname = $1", [$role]) !== 't') {
            return false;
        }
        try {
            $db->query('SET ROLE ' . $db->ident($role));
            return true;
        } catch (DbError) {
            return false;
        }
    }
}
