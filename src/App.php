<?php
// Copyright (C) 2026 Serafino Christian
// SPDX-License-Identifier: GPL-2.0-or-later

declare(strict_types=1);

namespace Fondak;

defined('FONDAK') || exit;

/**
 * Handles one request. The context lives in the query string (db, schema,
 * table, p = page); POST requests carry an action `a` and a CSRF token.
 */
final class App
{
    private Db $db;
    private Catalog $catalog;
    private array $login;
    private array $server;
    private bool $readOnly;
    private string $dbName = '';
    /** Shared with every page through the layout. */
    private array $page = [];

    public function __construct(private readonly ?Host $host = null)
    {
    }

    /**
     * Handles the request. A host program passes itself and its settings;
     * standalone Fondak reads config.php and signs users in itself.
     */
    public static function run(?Host $host = null, ?array $settings = null): void
    {
        Config::load($settings);
        if (!Client::allowed()) {
            // Refused before any session or cookie: nothing about Fondak is revealed.
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            exit("403 Forbidden\n");
        }
        Session::start();
        I18n::init();
        self::headers();
        $app = new self($host);
        try {
            $app->handle();
        } catch (DbError $e) {
            $app->render('error', ['title' => t('error.db'), 'error' => $e]);
        } catch (\Throwable $e) {
            error_log('Fondak: ' . $e);
            http_response_code(500);
            $app->render('error', ['title' => t('error.generic'), 'error' => null]);
        }
    }

    private static function headers(): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; "
            . "connect-src 'self'; form-action 'self'; frame-ancestors 'self'; base-uri 'none'");
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: no-referrer');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header('Cache-Control: no-store');
        header_remove('X-Powered-By');
    }

    private function handle(): void
    {
        $action = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' ? (string) ($_POST['a'] ?? '') : '';
        if ($action !== '' && !Session::checkCsrf()) {
            http_response_code(400);
            Session::flash('error', t('error.csrf'));
            $this->redirect($this->here());
        }
        $dbName = (string) ($_GET['db'] ?? '');
        // lock=1: this window stays on the database (and the site) it was opened on.
        if (($_GET['lock'] ?? '') === '1' && $dbName !== '') {
            $site = $_GET['site'] ?? null;
            sticky(['db' => $dbName, 'site' => is_string($site) ? trim($site) : null, 'lock' => '1']);
        }
        if ($this->host !== null) {
            if (!$this->hosted($dbName, $action)) {
                return;
            }
        } elseif (!$this->standalone($dbName, $action)) {
            return;
        }
        if ($this->dbName === '') {
            $this->render('home', ['title' => t('nav.databases'), 'version' => isset($this->db) ? $this->db->serverVersion() : null]);
            return;
        }
        $this->page['locked'] = isset(sticky()['lock']);
        $this->cleitext($action);
        $this->page['tree'] = $this->catalog->relations();

        $schema = (string) ($_GET['schema'] ?? '');
        $table = (string) ($_GET['table'] ?? '');
        $p = (string) ($_GET['p'] ?? '');
        if ($table !== '') {
            $this->table($schema, $table, $p, $action);
            return;
        }
        match ($p) {
            'sql' => $this->sql($action, ''),
            'export' => $this->exportDatabase($action),
            'import' => $this->import($action),
            default => $this->render('database', ['title' => $dbName]),
        };
    }

    // Signing in

    /** Standalone: Fondak's own login, then a connection. False when a page was already sent. */
    private function standalone(string $dbName, string $action): bool
    {
        if ($action === 'login') {
            $this->login();
        }
        $login = Session::credentials();
        if ($login === null || ($server = Config::server($login['server'])) === null) {
            $this->showLogin();
            return false;
        }
        if ($action === 'logout') {
            Session::destroy();
            $this->redirect(url());
        }
        $this->login = $login;
        $this->server = $server;
        $this->readOnly = Config::get('read_only') || $login['read_only'];
        $allowed = Config::get('databases');
        if ($dbName !== '' && is_array($allowed) && !in_array($dbName, $allowed, true)) {
            $dbName = '';
        }
        $this->dbName = $dbName;
        $this->db = Db::connect($server, $login['user'], $login['password'], $dbName ?: $server['dbname'], $this->readOnly);
        $this->catalog = new Catalog($this->db);
        $this->page = ['databases' => $this->catalog->databases(), 'db' => $dbName];
        return true;
    }

    /**
     * Hosted: the host lists the databases (on every request) and gives an
     * account for each; nothing is connected until a database is chosen.
     */
    private function hosted(string $dbName, string $action): bool
    {
        if ($action === 'logout') {
            $to = $this->host->close(Session::allOpened());
            Session::destroy();
            $this->redirect($to);
        }
        $list = $this->host->databases();
        if ($list === null) {
            http_response_code(403);
            $this->render('error', ['title' => t('error.signed_out'), 'error' => null, 'text' => t('error.signed_out_text')]);
            return false;
        }
        $this->page = ['databases' => $list, 'db' => ''];
        if ($dbName !== '' && !in_array($dbName, array_column($list, 'name'), true)) {
            // Asked by name (a link from the host) but not among the visitor's databases.
            $this->login = ['user' => '', 'label' => ''];
            sticky([]);
            http_response_code(403);
            $this->render('error', ['title' => t('error.no_database'), 'error' => null, 'text' => t('error.no_database_text', ['db' => $dbName])]);
            return false;
        }
        if ($dbName === '') {
            $this->login = ['user' => '', 'label' => ''];
            $this->readOnly = (bool) Config::get('read_only');
            return true;
        }
        // An account given earlier may have been revoked: ask once more.
        for ($try = 0; ; $try++) {
            $login = Session::opened($dbName);
            if ($login === null) {
                $login = $this->host->open($dbName);
                Session::remember($dbName, $login);
            }
            $this->readOnly = Config::get('read_only') || !empty($login['read_only']);
            try {
                $this->db = Db::connect($login['server'], $login['user'], $login['password'], $dbName, $this->readOnly, $login['role'] ?? null);
                break;
            } catch (DbError $e) {
                Session::forget($dbName);
                if ($try > 0) {
                    throw $e;
                }
            }
        }
        $this->login = $login;
        $this->server = $login['server'];
        $this->dbName = $dbName;
        $this->page['db'] = $dbName;
        $this->catalog = new Catalog($this->db);
        return true;
    }

    // Login form

    private function showLogin(string $error = ''): void
    {
        $servers = array_column(Config::get('servers'), 'name');
        $target = array_intersect_key($_GET, array_flip(['db', 'schema', 'table', 'p', 'site', 'lock']));
        $this->render('login', ['title' => t('login.title'), 'servers' => $servers, 'error' => $error, 'action' => url($target)]);
    }

    private function login(): never
    {
        $wait = RateLimit::wait();
        if ($wait > 0) {
            $this->showLogin(t('login.locked', ['minutes' => (int) ceil($wait / 60)]));
            exit;
        }
        $index = (int) ($_POST['server'] ?? 0);
        $user = trim((string) ($_POST['user'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $server = Config::server($index);
        $readOnly = !empty($_POST['read_only']);
        try {
            if ($server === null || $user === '' || $password === '') {
                throw new DbError('missing');
            }
            Db::connect($server, $user, $password, $server['dbname'], true);
        } catch (DbError) {
            RateLimit::fail();
            usleep(random_int(150000, 400000));
            // The reason (user, password, database) is never revealed.
            $this->showLogin(t('login.failed'));
            exit;
        }
        RateLimit::clear();
        Session::login(['server' => $index, 'user' => $user, 'password' => $password, 'read_only' => $readOnly]);
        // Back to the page asked for, e.g. a link from the Cleitext Toolkit.
        $this->redirect(url(array_intersect_key($_GET, array_flip(['db', 'schema', 'table', 'p', 'site', 'lock']))));
    }

    // Cleitext site context

    private function cleitext(string $action): void
    {
        if (!Cleitext::detect($this->db)) {
            return;
        }
        $key = 'site:' . ($this->host ? 'host' : $this->login['server']) . ':' . $this->dbName;
        $sites = Cleitext::canListSites($this->db) ? Cleitext::sites($this->db) : null;
        $locked = sticky()['lock'] ?? null;
        if ($locked !== null) {
            // The site comes with every request and cannot be changed here.
            $wanted = sticky()['site'] ?? null;
            $current = $wanted === null ? null : Cleitext::resolve($wanted, $sites);
            if ($wanted !== null && $current === null) {
                Session::flash('error', t('site.unknown'));
            }
        } else {
            $current = $this->chosenSite($key, $action, $sites);
        }
        if ($current !== null) {
            Cleitext::apply($this->db, $current);
        }
        $info = null;
        foreach ($sites ?? [] as $site) {
            if ($site['id'] === $current) {
                $info = $site;
            }
        }
        $this->page['cleitext'] = ['sites' => $sites, 'current' => $current, 'info' => $info, 'locked' => $locked !== null && $current !== null];
    }

    /** The site chosen in this session for the database; a change redirects. */
    private function chosenSite(string $key, string $action, ?array $sites): ?string
    {
        $wanted = $action === 'site' ? (string) ($_POST['site'] ?? '') : ($_GET['site'] ?? null);
        if (is_string($wanted)) {
            $wanted = trim($wanted);
            $id = $wanted === '' ? null : Cleitext::resolve($wanted, $sites);
            if ($wanted !== '' && $id === null) {
                Session::flash('error', t('site.unknown'));
            } else {
                Session::set($key, $id);
            }
            $this->redirect($this->here(['site' => null]));
        }
        return Session::get($key);
    }

    // Tables and views

    private function table(string $schema, string $name, string $p, string $action): void
    {
        $rel = $this->catalog->relation($schema, $name);
        if ($rel !== null && $rel['can_select'] !== 't' && Cleitext::usePluginRole($this->db, $schema)) {
            $rel = $this->catalog->relation($schema, $name);
            $this->page['plugin_role'] = true;
        }
        if ($rel === null) {
            http_response_code(404);
            $this->render('error', ['title' => t('error.not_found'), 'error' => null]);
            return;
        }
        $columns = $this->catalog->columns($rel['oid']);
        $pk = Catalog::primaryKey($columns);
        $writable = !$this->readOnly && in_array($rel['kind'], ['r', 'p'], true) && $pk !== [];
        $this->page += ['schema' => $schema, 'table' => $name, 'rel' => $rel, 'p' => $p ?: 'browse'];
        $vars = ['title' => $schema . '.' . $name, 'columns' => $columns, 'pk' => $pk, 'writable' => $writable];

        if ($action === 'save' && $writable) {
            $this->saveRow($rel, $columns, $pk);
        }
        if ($action === 'delete' && $writable) {
            $this->deleteRows($rel, $pk);
        }
        if ($action === 'export') {
            $this->exportTable($rel, $columns);
        }
        match ($p) {
            'structure' => $this->render('structure', $vars + [
                'indexes' => $this->catalog->indexes($rel['oid']),
                'constraints' => $this->catalog->constraints($rel['oid']),
                'policies' => $rel['rls'] === 't' ? $this->catalog->policies($schema, $name) : [],
                'definition' => in_array($rel['kind'], ['v', 'm'], true) ? $this->catalog->viewDefinition($rel['oid']) : null,
            ]),
            'edit', 'insert' => $this->render('edit', $vars + ['row' => $p === 'edit' ? $this->loadRow($rel, $pk) : null]),
            'sql' => $this->sql($action, 'SELECT * FROM ' . $this->db->ident($schema, $name) . "\nLIMIT 100;"),
            'export' => $this->render('export', $vars + ['pgDump' => Config::tool('pg_dump') !== null]),
            default => $this->render('browse', $vars + $this->browse($rel, $columns, $pk)),
        };
    }

    private function browse(array $rel, array $columns, array $pk): array
    {
        $names = array_column($columns, 'name');
        $size = max(1, min(1000, (int) ($_GET['size'] ?? Config::get('page_size'))));
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $sort = in_array($_GET['sort'] ?? null, $names, true) ? $_GET['sort'] : null;
        $desc = ($_GET['dir'] ?? '') === 'desc';
        $filters = array_filter(
            is_array($_GET['f'] ?? null) ? $_GET['f'] : [],
            static fn ($v, $k) => is_string($v) && trim($v) !== '' && in_array($k, $names, true),
            ARRAY_FILTER_USE_BOTH
        );

        $where = [];
        $params = [];
        foreach ($filters as $column => $value) {
            $where[] = $this->filter($this->db->ident($column), trim($value), $params);
        }
        $from = 'FROM ' . $this->db->ident($rel['schema'], $rel['name']) . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
        $order = $sort !== null
            ? $this->db->ident($sort) . ($desc ? ' DESC' : '')
            : implode(', ', array_map(fn ($c) => $this->db->ident($c), $pk));

        $estimate = (int) $rel['estimate'];
        $approx = !$where && $estimate > 100000;
        $total = $approx ? $estimate : (int) $this->db->value("SELECT count(*) $from", $params);
        $result = $this->db->query(
            "SELECT * $from" . ($order !== '' ? " ORDER BY $order" : '') . ' LIMIT ' . $size . ' OFFSET ' . (($page - 1) * $size),
            $params
        );
        return [
            'rows' => pg_fetch_all($result, PGSQL_ASSOC),
            'total' => $total, 'approx' => $approx, 'page' => $page, 'size' => $size,
            'sort' => $sort, 'desc' => $desc, 'filters' => $filters,
        ];
    }

    /**
     * One column filter. Plain text searches (case-insensitive); a leading
     * operator compares with the column's own type: = != > >= < <=, and
     * NULL / !NULL test for missing values.
     */
    private function filter(string $col, string $value, array &$params): string
    {
        $upper = strtoupper($value);
        if ($upper === 'NULL' || $upper === '!NULL') {
            return $col . ($upper === 'NULL' ? ' IS NULL' : ' IS NOT NULL');
        }
        if (preg_match('/^(!=|>=|<=|=|>|<)\s*(.*)$/s', $value, $m)) {
            $params[] = $m[2];
            return $col . ' ' . ($m[1] === '!=' ? '<>' : $m[1]) . ' $' . count($params);
        }
        $params[] = '%' . addcslashes($value, '%_\\') . '%';
        return $col . '::text ILIKE $' . count($params);
    }

    /** Primary key values from the request's `k`, or null when invalid. */
    private function keyFrom(string $encoded, array $pk): ?array
    {
        $values = json_decode((string) base64_decode(strtr($encoded, '-_', '+/'), true), true);
        if (!is_array($values) || !array_is_list($values) || count($values) !== count($pk)) {
            return null;
        }
        foreach ($values as $v) {
            if (!is_string($v) && !is_int($v)) {
                return null;
            }
        }
        return array_combine($pk, $values);
    }

    private function whereKey(array $key, array &$params): string
    {
        $parts = [];
        foreach ($key as $column => $value) {
            $params[] = $value;
            $parts[] = $this->db->ident($column) . ' = $' . count($params);
        }
        return implode(' AND ', $parts);
    }

    private function loadRow(array $rel, array $pk): array
    {
        $key = $this->keyFrom((string) ($_GET['k'] ?? ''), $pk);
        $params = [];
        $row = $key === null ? null : $this->db->row(
            'SELECT * FROM ' . $this->db->ident($rel['schema'], $rel['name']) . ' WHERE ' . $this->whereKey($key, $params),
            $params
        );
        if ($row === null) {
            Session::flash('error', t('row.missing'));
            $this->redirect($this->here(['p' => null, 'k' => null]));
        }
        return $row;
    }

    private function saveRow(array $rel, array $columns, array $pk): never
    {
        $values = is_array($_POST['v'] ?? null) ? $_POST['v'] : [];
        $nulls = is_array($_POST['null'] ?? null) ? $_POST['null'] : [];
        $defaults = is_array($_POST['def'] ?? null) ? $_POST['def'] : [];
        $key = isset($_POST['k']) ? $this->keyFrom((string) $_POST['k'], $pk) : null;
        $insert = !isset($_POST['k']);
        $set = [];
        $params = [];
        foreach ($columns as $c) {
            if ($c['generated'] !== '' || ($insert && ($c['identity'] === 'a' || isset($defaults[$c['name']])))) {
                continue;
            }
            if (!$insert && !array_key_exists($c['name'], $values) && !isset($nulls[$c['name']])) {
                continue;
            }
            $params[] = isset($nulls[$c['name']]) ? null : (string) ($values[$c['name']] ?? '');
            $set[$this->db->ident($c['name'])] = '$' . count($params);
        }
        $table = $this->db->ident($rel['schema'], $rel['name']);
        $back = $this->here(['p' => null, 'k' => null]);
        try {
            if ($insert) {
                $this->db->query($set
                    ? "INSERT INTO $table (" . implode(', ', array_keys($set)) . ') VALUES (' . implode(', ', $set) . ')'
                    : "INSERT INTO $table DEFAULT VALUES", $params);
                Session::flash('ok', t('row.inserted'));
            } elseif ($key !== null && $set) {
                $assign = implode(', ', array_map(static fn ($c, $p) => "$c = $p", array_keys($set), $set));
                $this->changeOne("UPDATE $table SET $assign WHERE " . $this->whereKey($key, $params), $params);
                Session::flash('ok', t('row.updated'));
            }
        } catch (DbError $e) {
            Session::flash('error', $e->getMessage() . ($e->detail !== '' ? ' — ' . $e->detail : ''));
            $back = $this->here();
            if ($insert) {
                Session::set('_draft', ['v' => $values, 'null' => $nulls, 'def' => $defaults]);
            }
        }
        $this->redirect($back);
    }

    /** Runs a statement that must change exactly one row, or nothing at all. */
    private function changeOne(string $sql, array $params): void
    {
        $this->db->query('BEGIN');
        $count = pg_affected_rows($this->db->query($sql, $params));
        if ($count !== 1) {
            $this->db->query('ROLLBACK');
            throw new DbError(t('row.changed_count', ['count' => $count]));
        }
        $this->db->query('COMMIT');
    }

    private function deleteRows(array $rel, array $pk): never
    {
        $keys = array_filter(array_map(fn ($k) => is_string($k) ? $this->keyFrom($k, $pk) : null, (array) ($_POST['keys'] ?? [])));
        $table = $this->db->ident($rel['schema'], $rel['name']);
        $deleted = 0;
        try {
            $this->db->query('BEGIN');
            foreach ($keys as $key) {
                $params = [];
                $deleted += pg_affected_rows($this->db->query("DELETE FROM $table WHERE " . $this->whereKey($key, $params), $params));
            }
            $this->db->query('COMMIT');
            Session::flash('ok', t('row.deleted', ['count' => $deleted]));
        } catch (DbError $e) {
            Session::flash('error', $e->getMessage() . ($e->detail !== '' ? ' — ' . $e->detail : ''));
        }
        $this->redirect($this->here(['p' => null, 'k' => null]));
    }

    // SQL console

    private function sql(string $action, string $default): void
    {
        $sql = $action === 'sql' ? (string) ($_POST['sql'] ?? '') : ($default !== '' ? $default : '');
        $runs = [];
        $notices = [];
        $openTransaction = false;
        if ($action === 'sql' && trim($sql) !== '') {
            $runs = $this->db->script($sql);
            $notices = $this->db->notices();
            $openTransaction = $this->db->inTransaction();
            $history = array_values(array_diff(Session::get('history') ?? [], [$sql]));
            array_unshift($history, $sql);
            Session::set('history', array_slice($history, 0, 20));
        }
        $this->render('sql', [
            'title' => t('nav.sql'), 'sql' => $sql, 'runs' => $runs, 'notices' => $notices,
            'openTransaction' => $openTransaction, 'history' => Session::get('history') ?? [],
        ]);
    }

    // Export and import

    private function exportTable(array $rel, array $columns): never
    {
        $format = ($_POST['format'] ?? 'csv') === 'sql' ? 'sql' : 'csv';
        $file = $rel['schema'] . '.' . $rel['name'];
        if ($format === 'sql' && ($_POST['with'] ?? 'data') !== 'data' && Config::tool('pg_dump') !== null) {
            $this->pgDump($file, ['--table=' . $this->db->ident($rel['schema'], $rel['name'])]);
        }
        Export::table($this->db, $rel, $columns, $format, $file, (string) ($_POST['delimiter'] ?? ','));
        exit;
    }

    private function exportDatabase(string $action): void
    {
        if ($action === 'export') {
            $this->pgDump($this->dbName, []);
        }
        $this->render('export', ['title' => t('nav.export'), 'pgDump' => Config::tool('pg_dump') !== null]);
    }

    private function pgDump(string $file, array $args): void
    {
        $args = array_merge($args, match ((string) ($_POST['with'] ?? 'both')) {
            'schema' => ['--schema-only'],
            'data' => ['--data-only'],
            default => [],
        });
        if (!empty($_POST['rls'])) {
            $args[] = '--enable-row-security';
        }
        if (!empty($this->login['role'])) {
            $args[] = '--role=' . $this->login['role'];
        }
        $error = Export::pgDump($this->env(), $args, $file);
        Session::flash('error', t('export.failed', ['error' => $error]));
        $this->redirect($this->here());
    }

    private function import(string $action): void
    {
        if ($action === 'import' && !$this->readOnly) {
            $upload = $_FILES['file'] ?? null;
            if (!is_array($upload) || $upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                Session::flash('error', t('import.no_file'));
            } else {
                [$ok, $output] = Import::run($this->db, $upload['tmp_name'], (string) $upload['name']);
                Session::flash($ok ? 'ok' : 'error', $ok ? t('import.done') : t('import.failed', ['error' => $output]));
            }
            $this->redirect($this->here());
        }
        $this->render('import', [
            'title' => t('nav.import'),
            'maxUpload' => min(self::iniBytes((string) ini_get('upload_max_filesize')), self::iniBytes((string) ini_get('post_max_size')) ?: PHP_INT_MAX),
        ]);
    }

    /** libpq environment for pg_dump: the password never goes in its arguments. */
    private function env(): array
    {
        $options = '-c statement_timeout=0';
        if ($site = $this->page['cleitext']['current'] ?? null) {
            $options .= ' -c app.site_id=' . $site;
        }
        if ($this->readOnly) {
            $options .= ' -c default_transaction_read_only=on';
        }
        return [
            'PGHOST' => $this->server['host'], 'PGPORT' => (string) $this->server['port'],
            'PGUSER' => $this->login['user'], 'PGPASSWORD' => $this->login['password'],
            'PGDATABASE' => $this->dbName, 'PGSSLMODE' => $this->server['sslmode'],
            'PGAPPNAME' => 'Fondak', 'PGCONNECT_TIMEOUT' => '5', 'PGOPTIONS' => $options,
            'PGCLIENTENCODING' => 'UTF8', 'PATH' => '/usr/bin:/bin', 'LANG' => 'C.UTF-8',
        ];
    }

    private static function iniBytes(string $value): int
    {
        $n = (int) $value;
        return match (strtolower(substr(trim($value), -1))) {
            'g' => $n << 30, 'm' => $n << 20, 'k' => $n << 10, default => $n,
        };
    }

    // Responses

    private function render(string $template, array $vars): void
    {
        $vars += $this->page + [
            'login' => $this->login ?? null,
            'serverName' => $this->server['name'] ?? '',
            'readOnly' => $this->readOnly ?? false,
            'flashes' => Session::takeFlashes(),
            'template' => $template,
        ];
        $vars['draft'] = Session::get('_draft');
        Session::set('_draft', null);
        View::render($vars);
    }

    /** The current page's URL with some parameters changed (null removes). */
    private function here(array $change = []): string
    {
        $keep = array_intersect_key($_GET, array_flip(['db', 'schema', 'table', 'p', 'k', 'page', 'sort', 'dir', 'f', 'size']));
        return url(array_merge($keep, $change));
    }

    private function redirect(string $to): never
    {
        header('Location: ' . $to, true, 303);
        exit;
    }
}
