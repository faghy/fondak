<p align="center"><img src="assets/favicon.svg" alt="" width="72" height="72"></p>

# Fondak

**A light web tool to manage databases, for PostgreSQL.** Browse, edit, query, export and import, from any browser, phone included. Quick to install: copy the folder to a PHP web server and open it. No services, no daemons, no build step.

> Status: **early development** · License: **GPL-2.0-or-later** · 🇮🇹 [Leggi in italiano](./README.it.md) · [fondak.it](https://fondak.it)

The name comes from the *fondaco*, the warehouse where Venetian merchants kept and inventoried their goods.

## Features

- Sign in with a PostgreSQL user; servers are listed in the configuration, users cannot reach any other host.
- Databases, schemas, tables and views with row estimates and sizes.
- Data grid with paging, sorting and per-column filters (`text`, `=value`, `>10`, `NULL`, `!NULL`).
- Insert, edit and delete rows (tables with a primary key), always with confirmation; optional read-only mode enforced by PostgreSQL itself.
- Structure: columns, types, defaults, indexes, constraints, foreign keys in both directions, row level security policies, view definitions.
- SQL console: several statements at once, one result per statement, timings, server notices, errors with line and column.
- Export a table as CSV or SQL `INSERT`s (streamed, any size); export a database with `pg_dump` when the server has it.
- Import SQL files, plain `pg_dump` output with `COPY` blocks and `.gz` included, in a single transaction, without `psql`.
- Italian and English, light and dark theme, responsive layout.
- **Cleitext aware:** recognizes [Cleitext](https://github.com/faghy/cleitext) databases, whose multi-site tables are protected by row level security, and sets the chosen site (`app.site_id`) on every request, so tables are not shown empty. It warns about any table with row level security.

## Requirements

- PHP **8.2 or newer** (8.6 recommended) with the `pgsql` and `openssl` extensions (`zlib` for `.gz` imports, `mbstring` for error positions).
- A web server that runs PHP: Apache, nginx with PHP-FPM, Plesk, or `php -S` for a quick local try.
- Optional: `pg_dump` for full database exports.

## Install

```sh
git clone https://github.com/faghy/fondak.git /var/www/fondak
cp /var/www/fondak/config.sample.php /var/www/fondak/config.php   # then edit it
```

Open the folder's URL and sign in. Everything is optional in `config.php`; to keep it outside the web root, point the `FONDAK_CONFIG` environment variable to it.

Only `index.php` and `assets/` need to be reachable. Apache uses the bundled `.htaccess` files; for nginx:

```nginx
location ~ ^/fondak/(src|templates|lang|config.*\.php|.*\.md) { return 404; }
```

Serve Fondak over HTTPS only: it handles database passwords.

## Embedding

A host program, such as the Plesk extension, can run Fondak with its own sign-in: it implements `Fondak\Host` (the databases the visitor may open, and an account for each, optionally a role to act as) and calls `Fondak\App::run($host, $settings)`. Fondak then shows no login page and asks the host on every request. See `src/Host.php`.

Links can open a database directly: `?db=<name>`, with `&site=<slug or UUID>` for a Cleitext site. Adding `&lock=1` keeps that window on the database (and on the site, when given): the choosers are hidden and every link keeps them. It is a convenience, not a permission: what the visitor may open is decided by the sign-in.

## Security

- Access can be limited to chosen IP addresses or networks (`allow`), like MySQL's remote access: everyone else gets 403 before any page. Behind a reverse proxy, list it in `trusted_proxies`: forwarded headers from anyone else are ignored.
- Passwords are never stored in clear text nor in URLs: the session keeps them encrypted (AES-256-GCM) with a key held only in an `HttpOnly` cookie.
- Strict session cookies (`SameSite=Strict`), idle and absolute timeouts, CSRF tokens on every change, login attempt limiting.
- Every internal query sends values apart from the SQL (`pg_query_params`) and quotes names with the server's rules.
- Strict Content Security Policy: no inline scripts or styles, no third-party resources.
- Read-only mode sets `default_transaction_read_only` on the connection: the database refuses writes, not just the interface.

Found a vulnerability? See [SECURITY.md](./SECURITY.md).

---

© Serafino Christian · GPL-2.0-or-later. PostgreSQL is a trademark of the PostgreSQL Community Association; Fondak is an independent project.
