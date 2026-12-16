<?php
/**
 * adminer.php — компактная админка SQLite для userCMS.
 *
 * Заменяет сторонний Adminer: одна база db.sqlite рядом с config.ini,
 * авторизация через сессию userCMS, таблицы, записи, структура, SQL,
 * импорт и экспорт. Без внешних зависимостей и CDN.
 *
 * Требования: PHP 7.4+ с расширениями pdo_sqlite и sqlite3.
 */

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');

define('ADMINER_VERSION', '1.0.0');
define('ADMINER_PAGE_SIZE', 20);
define('ADMINER_ALL_LIMIT', 5000);
define('ADMINER_SQL_LIMIT', 500);
define('ADMINER_IMPORT_LIMIT', 32 * 1024 * 1024);

/* ------------------------------------------------------------------ */
/*  Загрузка окружения                                                */
/* ------------------------------------------------------------------ */

$adminerBaseDir = __DIR__;
if (!is_file($adminerBaseDir . '/config.ini') && is_file($adminerBaseDir . '/www/config.ini')) {
    $adminerBaseDir .= '/www';
}
define('ADMINER_BASE_DIR', $adminerBaseDir);
define('ADMINER_DB_PATH', $adminerBaseDir . '/db.sqlite');

$adminerConfig  = adminer_config(ADMINER_BASE_DIR);
$adminerSiteUrl = isset($adminerConfig['site_url']) ? trim((string) $adminerConfig['site_url']) : '';
if ($adminerSiteUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
    $adminerSiteUrl = adminer_scheme() . '://' . $_SERVER['HTTP_HOST'];
}

$SELF = adminer_self_url();

adminer_session_start();
adminer_require_auth();

if (empty($_SESSION['adminer_csrf']) || !is_string($_SESSION['adminer_csrf'])) {
    $_SESSION['adminer_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['adminer_csrf'];

$dbError = '';
$pdo     = null;
try {
    $pdo = adminer_connect();
} catch (Throwable $e) {
    $dbError = $e->getMessage();
}

$action = isset($_GET['action']) ? (string) $_GET['action'] : '';
$table  = isset($_GET['table']) ? (string) $_GET['table'] : '';
$allowedActions = array('', 'home', 'browse', 'structure', 'edit', 'new', 'sql', 'create', 'import', 'export');
if (!in_array($action, $allowedActions, true)) {
    $action = '';
}

$state = array(
    'action'      => null,
    'formErrors'  => array(),
    'formAttempt' => false,
    'createError' => '',
    'createValues' => null,
    'importError' => '',
    'sqlState'    => null,
);

if ($pdo !== null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!empty($_SERVER['CONTENT_LENGTH']) && empty($_POST) && empty($_FILES)) {
        adminer_flash('error', 'Загрузка не удалась: файл превышает лимит post_max_size сервера.');
        adminer_redirect(array('action' => 'import'));
    }
    adminer_check_csrf();
    $op    = isset($_POST['op']) ? (string) $_POST['op'] : '';
    $state = adminer_handle_post($pdo, $op, $table);
    if ($state['action'] !== null) {
        $action = $state['action'];
    }
}

if ($pdo !== null && isset($_GET['download'])) {
    adminer_handle_download($pdo, (string) $_GET['download'], $table);
}

if ($pdo !== null && isset($_GET['ajax']) && $_GET['ajax'] === 'count') {
    adminer_ajax_count($pdo, isset($_GET['table']) ? (string) $_GET['table'] : '');
}

if ($pdo === null) {
    adminer_render_missing_db($dbError);
    exit;
}

$tables = adminer_tables($pdo);
$known  = array();
foreach ($tables as $item) {
    $known[$item['name']] = true;
}

$meta = null;
if ($table !== '') {
    if (!isset($known[$table])) {
        adminer_flash('error', 'Таблица «' . $table . '» не найдена.');
        adminer_redirect(array());
    }
    $meta = adminer_table_meta($pdo, $table);
}

if ($action === '' || $action === 'home') {
    $action = ($table !== '' && $action === '') ? 'browse' : ($action === 'home' ? 'home' : 'home');
    if ($table !== '' && $action === 'home' && !isset($_GET['action'])) {
        $action = 'browse';
    }
}

$needsTable = in_array($action, array('browse', 'structure', 'edit', 'new'), true);
if ($needsTable && $meta === null) {
    adminer_flash('info', 'Сначала выберите таблицу в левом меню.');
    adminer_redirect(array());
}

if ($action === 'browse' && $meta !== null && $meta['type'] === 'view') {
    // Представления тоже можно просматривать, но не редактировать — страница сама это учтёт.
}

if (($action === 'edit' || $action === 'new') && $meta !== null) {
    if ($meta['type'] === 'view') {
        adminer_flash('error', 'Представление нельзя редактировать.');
        adminer_redirect(array('table' => $meta['name'], 'action' => 'browse'));
    }
    if ($action === 'edit' && empty($_GET['row'])) {
        adminer_flash('error', 'Не указана запись для редактирования.');
        adminer_redirect(array('table' => $meta['name'], 'action' => 'browse'));
    }
}

/* ------------------------------------------------------------------ */
/*  Базовые утилиты                                                   */
/* ------------------------------------------------------------------ */

function adminer_config($dir)
{
    $file = $dir . '/config.ini';
    if (!is_file($file)) {
        return array();
    }
    $data = @parse_ini_file($file, false, INI_SCANNER_RAW);
    return is_array($data) ? $data : array();
}

function adminer_scheme()
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return 'https';
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO'])) {
        $proto = strtolower(trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_PROTO'])[0]));
        if ($proto === 'https') {
            return 'https';
        }
    }
    return 'http';
}

function adminer_is_https()
{
    return adminer_scheme() === 'https';
}

function adminer_self_url()
{
    $script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '';
    if ($script === '') {
        return '/adminer.php';
    }
    return $script;
}

function adminer_session_start()
{
    if (session_status() === PHP_SESSION_NONE) {
        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params(array(
                'lifetime' => 0,
                'path'     => '/',
                'httponly' => true,
                'samesite' => 'Lax',
                'secure'   => adminer_is_https(),
            ));
        } else {
            session_set_cookie_params(0, '/', '', adminer_is_https(), true);
        }
        session_start();
    }
}

function adminer_auth_ok()
{
    if (empty($_SESSION['auth']) || (int) $_SESSION['auth'] <= 0 || empty($_SESSION['login'])) {
        return false;
    }
    if (isset($_SESSION['access']) && (int) $_SESSION['access'] < 1) {
        return false;
    }
    return true;
}

function adminer_login_url()
{
    global $adminerSiteUrl;
    if ($adminerSiteUrl === '') {
        return '';
    }
    return rtrim($adminerSiteUrl, '/') . '/admin/users/login';
}

function adminer_current_route()
{
    global $adminerSiteUrl;
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : adminer_self_url();
    if ($adminerSiteUrl !== '' && strpos($uri, $adminerSiteUrl) === 0) {
        $uri = substr($uri, strlen($adminerSiteUrl));
    }
    return $uri === '' ? adminer_self_url() : $uri;
}

function adminer_require_auth()
{
    if (adminer_auth_ok()) {
        return;
    }
    $_SESSION['backend_route'] = adminer_current_route();
    $login = adminer_login_url();
    if ($login !== '') {
        header('Location: ' . $login, true, 302);
        echo '<!doctype html><meta charset="utf-8"><p>Требуется авторизация. <a href="' . adminer_e($login) . '">Войти в админку</a>.</p>';
    } else {
        http_response_code(403);
        echo '<!doctype html><meta charset="utf-8"><title>403</title><p>Требуется авторизация в админке userCMS.</p>';
    }
    exit;
}

function adminer_connect()
{
    if (!is_file(ADMINER_DB_PATH)) {
        throw new RuntimeException('Файл базы данных не найден: ' . basename(ADMINER_DB_PATH) . '. Установите userCMS или положите db.sqlite рядом с adminer.php.');
    }
    if (!is_readable(ADMINER_DB_PATH)) {
        throw new RuntimeException('Файл базы данных недоступен для чтения: ' . basename(ADMINER_DB_PATH) . '.');
    }
    $pdo = new PDO('sqlite:' . ADMINER_DB_PATH, null, null, array(
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT            => 5,
    ));
    $pdo->exec('PRAGMA busy_timeout = 5000');
    $pdo->query('SELECT 1')->fetchColumn();
    return $pdo;
}

function adminer_sqlite3()
{
    static $db = null;
    if ($db instanceof SQLite3) {
        return $db;
    }
    if (!class_exists('SQLite3')) {
        throw new RuntimeException('Расширение SQLite3 в PHP не подключено.');
    }
    $db = new SQLite3(ADMINER_DB_PATH);
    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    return $db;
}

function adminer_e($value)
{
    $flags = ENT_QUOTES;
    if (defined('ENT_SUBSTITUTE')) {
        $flags |= ENT_SUBSTITUTE;
    }
    return htmlspecialchars((string) $value, $flags, 'UTF-8');
}

function adminer_quote($identifier)
{
    return '"' . str_replace('"', '""', (string) $identifier) . '"';
}

function adminer_post($key, $default = null)
{
    return array_key_exists($key, $_POST) ? $_POST[$key] : $default;
}

function adminer_flash($type, $message)
{
    if (!isset($_SESSION['adminer_flash']) || !is_array($_SESSION['adminer_flash'])) {
        $_SESSION['adminer_flash'] = array();
    }
    $_SESSION['adminer_flash'][] = array('type' => $type, 'message' => $message);
}

function adminer_take_flashes()
{
    $list = array();
    if (isset($_SESSION['adminer_flash']) && is_array($_SESSION['adminer_flash'])) {
        $list = $_SESSION['adminer_flash'];
        $_SESSION['adminer_flash'] = array();
    }
    return $list;
}

function adminer_u(array $params = array(), $keep = true)
{
    global $SELF;
    $query = $keep ? $_GET : array();
    foreach ($params as $key => $value) {
        if ($value === null) {
            unset($query[$key]);
        } else {
            $query[$key] = $value;
        }
    }
    $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    return $SELF . ($qs !== '' ? '?' . $qs : '');
}

function adminer_link(array $params = array())
{
    global $SELF;
    $query = array();
    foreach ($params as $key => $value) {
        if ($value !== null && $value !== '') {
            $query[$key] = $value;
        }
    }
    $qs = http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    return $SELF . ($qs !== '' ? '?' . $qs : '');
}

function adminer_redirect(array $params = array(), $keep = false)
{
    header('Location: ' . adminer_u($params, $keep), true, 302);
    exit;
}

function adminer_check_csrf()
{
    $sent = isset($_POST['csrf']) ? (string) $_POST['csrf'] : '';
    $have = isset($_SESSION['adminer_csrf']) ? (string) $_SESSION['adminer_csrf'] : '';
    if ($have === '' || $sent === '' || !hash_equals($have, $sent)) {
        http_response_code(400);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><meta charset="utf-8"><title>400</title>';
        echo '<p style="font:14px/1.5 system-ui,sans-serif;padding:24px">Сессия устарела. <a href="' . adminer_e(adminer_self_url()) . '">Обновите страницу</a> и повторите действие.</p>';
        exit;
    }
}

function adminer_format_bytes($bytes)
{
    $bytes = (float) $bytes;
    $units = array('Б', 'КБ', 'МБ', 'ГБ', 'ТБ');
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    if ($i === 0) {
        return number_format($bytes, 0, ',', ' ') . ' ' . $units[$i];
    }
    return number_format($bytes, 1, ',', ' ') . ' ' . $units[$i];
}

function adminer_is_utf8($value)
{
    if ($value === null || $value === '') {
        return true;
    }
    return preg_match('//u', (string) $value) === 1;
}

function adminer_cell($value, $limit = 160)
{
    if ($value === null) {
        return '<span class="cell-null">NULL</span>';
    }
    if (is_bool($value)) {
        return '<span class="cell-num">' . ($value ? '1' : '0') . '</span>';
    }
    if (is_int($value) || is_float($value)) {
        return '<span class="cell-num">' . adminer_e((string) $value) . '</span>';
    }
    $value = (string) $value;
    if (!adminer_is_utf8($value)) {
        $length = strlen($value);
        return '<span class="cell-blob" title="Двоичные данные">BLOB · ' . adminer_format_bytes($length) . '</span>';
    }
    $plain = $value;
    if (function_exists('mb_substr')) {
        $shown = mb_substr($plain, 0, $limit, 'UTF-8');
        $cut   = mb_strlen($plain, 'UTF-8') > $limit;
    } else {
        $shown = substr($plain, 0, $limit);
        $cut   = strlen($plain) > $limit;
    }
    $shown = preg_replace('/\s+/u', ' ', $shown);
    $title = $plain;
    if (function_exists('mb_substr') && mb_strlen($title, 'UTF-8') > 400) {
        $title = mb_substr($title, 0, 400, 'UTF-8') . '…';
    } elseif (strlen($title) > 400) {
        $title = substr($title, 0, 400) . '…';
    }
    $html = '<span class="cell-text" title="' . adminer_e($title) . '">' . adminer_e($shown);
    if ($cut || strlen($plain) > strlen($shown)) {
        $html .= '<span class="cell-more">…</span>';
    }
    return $html . '</span>';
}

function adminer_icon($name, $size = 16)
{
    $paths = array(
        'table'    => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/>',
        'view'     => '<path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12Z"/><circle cx="12" cy="12" r="2.5"/>',
        'search'   => '<circle cx="11" cy="11" r="7"/><path d="m20 20-3.2-3.2"/>',
        'code'     => '<path d="m8 8-4 4 4 4M16 8l4 4-4 4"/>',
        'plus'     => '<path d="M12 5v14M5 12h14"/>',
        'upload'   => '<path d="M12 16V4m0 0 4 4m-4-4L8 8"/><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>',
        'download' => '<path d="M12 4v12m0 0 4-4m-4 4-4-4"/><path d="M4 18v1a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-1"/>',
        'database' => '<ellipse cx="12" cy="6" rx="8" ry="3"/><path d="M4 6v6c0 1.7 3.6 3 8 3s8-1.3 8-3V6"/><path d="M4 12v6c0 1.7 3.6 3 8 3s8-1.3 8-3v-6"/>',
        'edit'     => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'trash'    => '<path d="M4 7h16M9 7V5a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v2m-9 0 1 13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1l1-13"/>',
        'copy'     => '<rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/>',
        'home'     => '<path d="m3 10 9-7 9 7v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/><path d="M9 21v-7h6v7"/>',
        'menu'     => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'x'        => '<path d="M6 6l12 12M18 6 6 18"/>',
        'back'     => '<path d="M19 12H5m0 0 6-6m-6 6 6 6"/>',
        'filter'   => '<path d="M4 5h16l-6 7v6l-4 2v-8Z"/>',
        'file'     => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z"/><path d="M14 3v5h5"/>',
        'key'      => '<circle cx="7.5" cy="15.5" r="4.5"/><path d="m11 12 9-9m-4 4 3 3m-6-3 3 3"/>',
        'refresh'  => '<path d="M20 11a8 8 0 1 0-2.3 5.7"/><path d="M20 4v7h-7"/>',
    );
    $path = isset($paths[$name]) ? $paths[$name] : $paths['table'];
    return '<svg class="icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $path . '</svg>';
}

/* ------------------------------------------------------------------ */
/*  Схема                                                             */
/* ------------------------------------------------------------------ */

function adminer_has_table(PDO $pdo, $table)
{
    $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE name = ? AND type IN ('table', 'view') LIMIT 1");
    $stmt->execute(array($table));
    return (bool) $stmt->fetchColumn();
}

function adminer_columns(PDO $pdo, $table)
{
    $stmt = $pdo->query('PRAGMA table_info(' . $pdo->quote($table) . ')');
    $cols = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : array();
    $out  = array();
    foreach ($cols as $col) {
        $col['name']      = (string) $col['name'];
        $col['type']      = (string) $col['type'];
        $col['notnull']   = (int) $col['notnull'];
        $col['pk']        = (int) $col['pk'];
        $col['dflt_value'] = $col['dflt_value'];
        $out[] = $col;
    }
    return $out;
}

function adminer_table_meta(PDO $pdo, $table)
{
    $stmt = $pdo->prepare("SELECT type, sql FROM sqlite_master WHERE name = ? AND type IN ('table', 'view') LIMIT 1");
    $stmt->execute(array($table));
    $info = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$info) {
        return null;
    }
    $type    = (string) $info['type'];
    $sql     = (string) $info['sql'];
    $columns = adminer_columns($pdo, $table);

    $pkCols = array();
    $pkTypes = array();
    foreach ($columns as $col) {
        if ((int) $col['pk'] > 0) {
            $pkCols[]  = $col['name'];
            $pkTypes[] = strtoupper(trim($col['type']));
        }
    }

    $autoPk = false;
    if (count($pkCols) === 1 && stripos($sql, 'AUTOINCREMENT') !== false && preg_match('/^INT/', $pkTypes[0])) {
        $autoPk = true;
    }

    $lower = array();
    foreach ($columns as $col) {
        $lower[strtolower($col['name'])] = true;
    }
    $withoutRowid = stripos($sql, 'WITHOUT ROWID') !== false;
    $hasRowidAlias = isset($lower['rowid']) || isset($lower['oid']) || isset($lower['_rowid_']);
    $useRowid = ($type === 'table' && !$withoutRowid && !$hasRowidAlias && empty($pkCols));

    $alias = '__rowid';
    $n = 0;
    while (isset($lower[strtolower($alias)])) {
        $alias = '__rowid_' . (++$n);
    }

    return array(
        'name'         => $table,
        'type'         => $type,
        'sql'          => $sql,
        'columns'      => $columns,
        'pk_cols'      => $pkCols,
        'auto_pk'      => $autoPk,
        'without_rowid'=> $withoutRowid,
        'rowid'        => $useRowid,
        'rowid_alias'  => $alias,
        'has_identity' => $useRowid || !empty($pkCols),
    );
}

function adminer_sort_column(array $meta)
{
    foreach ($meta['columns'] as $col) {
        if (strtolower($col['name']) === 'id') {
            return $col['name'];
        }
    }
    if (!empty($meta['pk_cols'])) {
        return $meta['pk_cols'][0];
    }
    if ($meta['rowid']) {
        return 'rowid';
    }
    if (!empty($meta['columns'])) {
        return $meta['columns'][0]['name'];
    }
    return 'rowid';
}

function adminer_identity(array $meta, array $row)
{
    if ($meta['rowid']) {
        return array('rowid' => (string) $row[$meta['rowid_alias']]);
    }
    $identity = array();
    foreach ($meta['pk_cols'] as $col) {
        $identity[$col] = isset($row[$col]) ? (string) $row[$col] : null;
    }
    return $identity;
}

function adminer_encode_identity(array $identity)
{
    $json = json_encode($identity, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        $json = json_encode($identity);
    }
    return rtrim(strtr(base64_encode((string) $json), '+/', '-_'), '=');
}

function adminer_decode_identity($token, array $meta)
{
    if (!is_string($token) || $token === '') {
        return null;
    }
    $b64 = strtr($token, '-_', '+/');
    $pad = strlen($b64) % 4;
    if ($pad > 0) {
        $b64 .= str_repeat('=', 4 - $pad);
    }
    $json = base64_decode($b64, true);
    if ($json === false || $json === '') {
        return null;
    }
    $data = json_decode($json, true);
    if (!is_array($data)) {
        return null;
    }
    if ($meta['rowid']) {
        if (!array_key_exists('rowid', $data)) {
            return null;
        }
        return array('rowid' => (string) $data['rowid']);
    }
    $identity = array();
    foreach ($meta['pk_cols'] as $col) {
        if (!array_key_exists($col, $data)) {
            return null;
        }
        $identity[$col] = $data[$col] === null ? null : (string) $data[$col];
    }
    if (count($data) !== count($identity)) {
        return null;
    }
    return $identity;
}

function adminer_identity_where(array $meta, array $identity, array &$params)
{
    if ($meta['rowid']) {
        $params[] = $identity['rowid'];
        return 'rowid = ?';
    }
    $parts = array();
    foreach ($meta['pk_cols'] as $col) {
        $parts[]  = adminer_quote($col) . ' IS ?';
        $params[] = isset($identity[$col]) ? $identity[$col] : null;
    }
    return $parts ? implode(' AND ', $parts) : '0';
}

function adminer_row_select(array $meta, $withAlias = true)
{
    $prefix = ($meta['rowid'] && $withAlias) ? 'rowid AS ' . adminer_quote($meta['rowid_alias']) . ', ' : '';
    return 'SELECT ' . $prefix . '* FROM ' . adminer_quote($meta['name']);
}

function adminer_fetch_row(PDO $pdo, array $meta, array $identity)
{
    $params = array();
    $where  = adminer_identity_where($meta, $identity, $params);
    $stmt   = $pdo->prepare(adminer_row_select($meta) . ' WHERE ' . $where . ' LIMIT 1');
    $stmt->execute($params);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : $row;
}

function adminer_count(PDO $pdo, $table)
{
    $stmt = $pdo->query('SELECT COUNT(*) FROM ' . adminer_quote($table));
    return (int) $stmt->fetchColumn();
}

function adminer_tables(PDO $pdo)
{
    $rows = $pdo->query("SELECT name, type, sql FROM sqlite_master
        WHERE type IN ('table', 'view') AND name NOT LIKE 'sqlite_%'
        ORDER BY name COLLATE NOCASE")->fetchAll(PDO::FETCH_ASSOC);
    $out = array();
    $deadline = microtime(true) + 1.5;
    foreach ($rows as $row) {
        $count = null;
        if (microtime(true) < $deadline) {
            try {
                $count = adminer_count($pdo, $row['name']);
            } catch (Throwable $e) {
                $count = null;
            }
        }
        $out[] = array(
            'name'  => (string) $row['name'],
            'type'  => (string) $row['type'],
            'sql'   => (string) $row['sql'],
            'count' => $count,
        );
    }
    return $out;
}

function adminer_ajax_count(PDO $pdo, $table)
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($table === '' || !adminer_has_table($pdo, $table)) {
        http_response_code(404);
        echo json_encode(array('ok' => false, 'error' => 'not found'));
        exit;
    }
    try {
        $count = adminer_count($pdo, $table);
        echo json_encode(array('ok' => true, 'count' => $count));
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(array('ok' => false, 'error' => $e->getMessage()));
    }
    exit;
}

/* ------------------------------------------------------------------ */
/*  Записи                                                            */
/* ------------------------------------------------------------------ */

function adminer_is_blob_type($type)
{
    return stripos((string) $type, 'BLOB') !== false;
}

function adminer_is_numeric_type($type)
{
    $type = strtoupper(trim((string) $type));
    return (bool) preg_match('/(INT|REAL|FLOA|DOUB|NUM|DEC|BOOL)/', $type);
}

function adminer_validate_identifier($name)
{
    $name = trim((string) $name);
    if ($name === '') {
        throw new InvalidArgumentException('Имя не может быть пустым.');
    }
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
        throw new InvalidArgumentException('Имя «' . $name . '»: разрешены латиница, цифры и _, первый символ — буква или _.');
    }
    if (strncasecmp($name, 'sqlite_', 7) === 0) {
        throw new InvalidArgumentException('Имена, начинающиеся с sqlite_, зарезервированы.');
    }
    return $name;
}

function adminer_validate_type($type)
{
    $type = trim((string) $type);
    if ($type === '') {
        return 'TEXT';
    }
    if (!preg_match('/^[A-Za-z][A-Za-z0-9_ ]*(?:\(\s*[0-9]+\s*(?:,\s*[0-9]+\s*)?\))?$/', $type)) {
        throw new InvalidArgumentException('Недопустимый тип поля: ' . $type);
    }
    return $type;
}

function adminer_default_literal($raw)
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return 'NULL';
    }
    if (preg_match('/^-?[0-9]+(?:\.[0-9]+)?$/', $raw)) {
        return $raw;
    }
    if (strcasecmp($raw, 'NULL') === 0 || strcasecmp($raw, 'CURRENT_TIMESTAMP') === 0 || strcasecmp($raw, 'CURRENT_TIME') === 0 || strcasecmp($raw, 'CURRENT_DATE') === 0) {
        return strtoupper($raw);
    }
    return "'" . str_replace("'", "''", $raw) . "'";
}

function adminer_save_row(PDO $pdo, array $meta, $isNew)
{
    $errors = array();
    $plans  = array();
    $columns = $meta['columns'];

    $autoIndex = -1;
    if ($isNew && $meta['auto_pk']) {
        foreach ($columns as $i => $col) {
            if ((int) $col['pk'] > 0) {
                $autoIndex = $i;
                break;
            }
        }
    }

    foreach ($columns as $i => $col) {
        $name    = $col['name'];
        $type    = $col['type'];
        $notnull = (int) $col['notnull'];
        $default = $col['dflt_value'];
        $isPk    = (int) $col['pk'] > 0;

        if ($i === $autoIndex) {
            continue;
        }
        if (!$isNew && $isPk) {
            continue;
        }
        if (!$isNew && adminer_is_blob_type($type)) {
            continue;
        }

        $isNull = !empty($_POST['null' . $i]);
        if ($isNull) {
            if ($notnull) {
                $errors[] = 'Поле «' . $name . '» не может быть пустым (NOT NULL).';
            }
            $plans[$i] = array('null' => true, 'value' => null);
            continue;
        }

        if (adminer_is_blob_type($type)) {
            $plans[$i] = array('null' => true, 'value' => null);
            continue;
        }

        $value = isset($_POST['v' . $i]) ? (string) $_POST['v' . $i] : '';

        if ($isNew) {
            if ($value === '' && $default !== null && !$isPk) {
                continue; // пусть сработает DEFAULT
            }
            if ($value === '' && $notnull === 0) {
                $plans[$i] = array('null' => true, 'value' => null);
                continue;
            }
            if ($value === '' && $notnull === 1) {
                $errors[] = 'Заполните обязательное поле «' . $name . '».';
                $plans[$i] = array('null' => false, 'value' => '');
                continue;
            }
        }

        if ($value !== '' && adminer_is_numeric_type($type) && !is_numeric($value)) {
            $errors[] = 'Поле «' . $name . '» должно быть числом.';
        }
        $plans[$i] = array('null' => false, 'value' => $value);
    }

    if ($errors) {
        return array('errors' => $errors);
    }

    try {
        if ($isNew) {
            $names   = array();
            $marks   = array();
            $params  = array();
            foreach ($plans as $i => $plan) {
                $names[]   = adminer_quote($columns[$i]['name']);
                $marks[]   = '?';
                $params[]  = $plan['null'] ? null : $plan['value'];
            }
            if (!$names) {
                $pdo->exec('INSERT INTO ' . adminer_quote($meta['name']) . ' DEFAULT VALUES');
            } else {
                $sql = 'INSERT INTO ' . adminer_quote($meta['name']) . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $marks) . ')';
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
            }
            return array('errors' => array(), 'inserted' => true);
        }

        $sets   = array();
        $params = array();
        foreach ($plans as $i => $plan) {
            $sets[]   = adminer_quote($columns[$i]['name']) . ' = ?';
            $params[] = $plan['null'] ? null : $plan['value'];
        }
        if (!$sets) {
            return array('errors' => array('Нет полей, доступных для изменения.'));
        }
        $identity = adminer_decode_identity(isset($_POST['identity']) ? $_POST['identity'] : '', $meta);
        if ($identity === null) {
            return array('errors' => array('Не удалось определить запись (повреждён идентификатор).'));
        }
        $where = adminer_identity_where($meta, $identity, $params);
        $sql   = 'UPDATE ' . adminer_quote($meta['name']) . ' SET ' . implode(', ', $sets) . ' WHERE ' . $where;
        $stmt  = $pdo->prepare($sql);
        $stmt->execute($params);
        return array('errors' => array(), 'updated' => $stmt->rowCount());
    } catch (PDOException $e) {
        return array('errors' => array(adminer_pdo_message($e)));
    }
}

function adminer_pdo_message(PDOException $e)
{
    $message = $e->getMessage();
    $pos = strpos($message, 'SQLSTATE');
    if ($pos !== false) {
        $message = trim(substr($message, $pos));
    }
    return $message;
}

function adminer_delete_row(PDO $pdo, array $meta, array $identity)
{
    $params = array();
    $where  = adminer_identity_where($meta, $identity, $params);
    if ($where === '0') {
        throw new RuntimeException('У таблицы нет первичного ключа, удаление невозможно.');
    }
    $stmt = $pdo->prepare('DELETE FROM ' . adminer_quote($meta['name']) . ' WHERE ' . $where);
    $stmt->execute($params);
    return $stmt->rowCount();
}

function adminer_clone_row(PDO $pdo, array $meta, array $identity)
{
    $columns = array();
    $skip = null;
    if ($meta['auto_pk']) {
        foreach ($meta['columns'] as $col) {
            if ((int) $col['pk'] > 0) {
                $skip = $col['name'];
                break;
            }
        }
    }
    foreach ($meta['columns'] as $col) {
        if ($col['name'] === $skip) {
            continue;
        }
        $columns[] = adminer_quote($col['name']);
    }
    $params = array();
    $where  = adminer_identity_where($meta, $identity, $params);
    if ($where === '0') {
        throw new RuntimeException('У таблицы нет первичного ключа, клонирование невозможно.');
    }
    if (!$columns) {
        $pdo->exec('INSERT INTO ' . adminer_quote($meta['name']) . ' DEFAULT VALUES');
        return;
    }
    $sql = 'INSERT INTO ' . adminer_quote($meta['name']) . ' (' . implode(', ', $columns) . ')
            SELECT ' . implode(', ', $columns) . ' FROM ' . adminer_quote($meta['name']) . ' WHERE ' . $where;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
}

/* ------------------------------------------------------------------ */
/*  Пост-обработчик                                                   */
/* ------------------------------------------------------------------ */

function adminer_handle_post(PDO $pdo, $op, $table)
{
    $state = array(
        'action'       => null,
        'formErrors'   => array(),
        'formAttempt'  => false,
        'createError'  => '',
        'createValues' => null,
        'importError'  => '',
        'sqlState'     => null,
    );

    if ($op === '') {
        adminer_flash('error', 'Неизвестное действие.');
        adminer_redirect(array());
    }

    if ($op === 'run_sql') {
        $state['action'] = 'sql';
        $sql = isset($_POST['sql']) ? (string) $_POST['sql'] : '';
        try {
            $state['sqlState'] = adminer_execute_sql($pdo, $sql);
        } catch (Throwable $e) {
            $state['sqlState'] = array('error' => $e->getMessage(), 'sql' => $sql);
        }
        return $state;
    }

    if ($op === 'save_row') {
        $mode = isset($_POST['mode']) && $_POST['mode'] === 'new' ? 'new' : 'edit';
        if ($table === '' || !adminer_has_table($pdo, $table)) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array());
        }
        $meta = adminer_table_meta($pdo, $table);
        if ($meta === null || $meta['type'] === 'view') {
            adminer_flash('error', 'Эту таблицу нельзя изменять.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
        $result = adminer_save_row($pdo, $meta, $mode === 'new');
        if (!empty($result['errors'])) {
            $state['action']      = $mode;
            $state['formErrors']  = $result['errors'];
            $state['formAttempt'] = true;
            return $state;
        }
        adminer_flash('success', $mode === 'new' ? 'Запись добавлена.' : 'Изменения сохранены.');
        $identity = null;
        if ($mode === 'new' && $meta['auto_pk']) {
            $id = (int) $pdo->lastInsertId();
            if ($id > 0) {
                foreach ($meta['columns'] as $col) {
                    if ((int) $col['pk'] > 0) {
                        $identity = array($col['name'] => (string) $id);
                        break;
                    }
                }
            }
        }
        adminer_redirect(array('table' => $table, 'action' => 'browse'));
        return $state;
    }

    if ($op === 'delete_row') {
        if ($table === '' || !adminer_has_table($pdo, $table)) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array());
        }
        $meta = adminer_table_meta($pdo, $table);
        if ($meta === null) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array());
        }
        $identity = adminer_decode_identity(isset($_POST['row']) ? $_POST['row'] : '', $meta);
        if ($identity === null) {
            adminer_flash('error', 'Не удалось определить запись.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
        try {
            $n = adminer_delete_row($pdo, $meta, $identity);
            adminer_flash($n > 0 ? 'success' : 'info', $n > 0 ? 'Запись удалена.' : 'Запись не найдена.');
        } catch (Throwable $e) {
            adminer_flash('error', 'Не удалось удалить: ' . $e->getMessage());
        }
        adminer_redirect(array('table' => $table, 'action' => 'browse'));
        return $state;
    }

    if ($op === 'bulk_delete' || $op === 'bulk_clone') {
        if ($table === '' || !adminer_has_table($pdo, $table)) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array());
        }
        $meta = adminer_table_meta($pdo, $table);
        if ($meta === null) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
        $tokens = isset($_POST['rows']) ? $_POST['rows'] : array();
        if (!is_array($tokens) || !$tokens) {
            adminer_flash('info', 'Ничего не выбрано.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
        $identities = array();
        foreach ($tokens as $token) {
            $identity = adminer_decode_identity($token, $meta);
            if ($identity !== null) {
                $identities[] = $identity;
            }
        }
        if (!$identities) {
            adminer_flash('error', 'Не удалось определить выбранные записи.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
        $done = 0;
        try {
            $pdo->beginTransaction();
            foreach ($identities as $identity) {
                if ($op === 'bulk_delete') {
                    adminer_delete_row($pdo, $meta, $identity);
                } else {
                    adminer_clone_row($pdo, $meta, $identity);
                }
                $done++;
            }
            $pdo->commit();
            adminer_flash('success', ($op === 'bulk_delete' ? 'Удалено записей: ' : 'Клонировано записей: ') . $done);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            adminer_flash('error', 'Операция отменена: ' . $e->getMessage());
        }
        adminer_redirect(array('table' => $table, 'action' => 'browse'));
        return $state;
    }

    if ($op === 'create_table') {
        $state['action'] = 'create';
        try {
            $name = adminer_create_table($pdo, $_POST);
            adminer_flash('success', 'Таблица «' . $name . '» создана.');
            adminer_redirect(array('table' => $name, 'action' => 'browse'));
        } catch (Throwable $e) {
            $state['createError']  = $e->getMessage();
            $state['createValues'] = adminer_create_values_from_post();
        }
        return $state;
    }

    if ($op === 'alter_table') {
        if ($table === '' || !adminer_has_table($pdo, $table)) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array());
        }
        $meta = adminer_table_meta($pdo, $table);
        if ($meta === null) {
            adminer_flash('error', 'Таблица не найдена.');
            adminer_redirect(array());
        }
        $alter = isset($_POST['alter']) ? (string) $_POST['alter'] : '';
        try {
            if ($alter === 'add_column') {
                $name = adminer_validate_identifier(isset($_POST['column']) ? $_POST['column'] : '');
                $type = adminer_validate_type(isset($_POST['type']) ? $_POST['type'] : 'TEXT');
                $ddl  = 'ALTER TABLE ' . adminer_quote($table) . ' ADD COLUMN ' . adminer_quote($name) . ' ' . $type;
                if (!empty($_POST['notnull'])) {
                    $ddl .= ' NOT NULL';
                }
                $default = trim((string) adminer_post('default', ''));
                if ($default !== '') {
                    $ddl .= ' DEFAULT ' . adminer_default_literal($default);
                }
                $pdo->exec($ddl);
                adminer_flash('success', 'Колонка «' . $name . '» добавлена.');
            } elseif ($alter === 'rename_table') {
                $newName = adminer_validate_identifier(isset($_POST['new_name']) ? $_POST['new_name'] : '');
                if ($newName === $table) {
                    throw new RuntimeException('Новое имя совпадает с текущим.');
                }
                $pdo->exec('ALTER TABLE ' . adminer_quote($table) . ' RENAME TO ' . adminer_quote($newName));
                adminer_flash('success', 'Таблица переименована в «' . $newName . '».');
                adminer_redirect(array('table' => $newName, 'action' => 'structure'));
            } elseif ($alter === 'create_index') {
                $idxName = adminer_validate_identifier(isset($_POST['index_name']) ? $_POST['index_name'] : '');
                $colsRaw = trim((string) adminer_post('index_columns', ''));
                $parts   = array_filter(array_map('trim', explode(',', $colsRaw)), 'strlen');
                if (!$parts) {
                    throw new RuntimeException('Укажите колонки индекса через запятую.');
                }
                $known = array();
                foreach ($meta['columns'] as $col) {
                    $known[$col['name']] = true;
                }
                $quoted = array();
                foreach ($parts as $part) {
                    if (!isset($known[$part])) {
                        throw new RuntimeException('Колонка «' . $part . '» не найдена.');
                    }
                    $quoted[] = adminer_quote($part);
                }
                $ddl = 'CREATE ' . (!empty($_POST['unique']) ? 'UNIQUE ' : '') . 'INDEX '
                    . adminer_quote($idxName) . ' ON ' . adminer_quote($table) . ' (' . implode(', ', $quoted) . ')';
                $pdo->exec($ddl);
                adminer_flash('success', 'Индекс «' . $idxName . '» создан.');
            } elseif ($alter === 'drop_index') {
                $idxName = isset($_POST['index_name']) ? (string) $_POST['index_name'] : '';
                $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE type = 'index' AND name = ? AND tbl_name = ?");
                $stmt->execute(array($idxName, $table));
                if (!$stmt->fetchColumn()) {
                    throw new RuntimeException('Индекс не найден.');
                }
                $pdo->exec('DROP INDEX ' . adminer_quote($idxName));
                adminer_flash('success', 'Индекс «' . $idxName . '» удалён.');
            } elseif ($alter === 'drop_object') {
                if (empty($_POST['confirm'])) {
                    throw new RuntimeException('Подтвердите удаление.');
                }
                if ($meta['type'] === 'view') {
                    $pdo->exec('DROP VIEW ' . adminer_quote($table));
                } else {
                    $pdo->exec('DROP TABLE ' . adminer_quote($table));
                }
                adminer_flash('success', ($meta['type'] === 'view' ? 'Представление' : 'Таблица') . ' «' . $table . '» удалено.');
                adminer_redirect(array());
            } else {
                throw new RuntimeException('Неизвестное изменение структуры.');
            }
        } catch (Throwable $e) {
            adminer_flash('error', $e->getMessage());
        }
        adminer_redirect(array('table' => $table, 'action' => 'structure'));
        return $state;
    }

    if ($op === 'import') {
        $state['action'] = 'import';
        try {
            $message = adminer_import($pdo);
            adminer_flash('success', $message);
            adminer_redirect(array());
        } catch (Throwable $e) {
            $state['importError'] = $e->getMessage();
        }
        return $state;
    }

    adminer_flash('error', 'Неизвестное действие: ' . $op);
    adminer_redirect(array());
    return $state;
}

/* ------------------------------------------------------------------ */
/*  Создание таблицы                                                  */
/* ------------------------------------------------------------------ */

function adminer_create_values_from_post()
{
    $values = array(
        'name'    => isset($_POST['name']) ? (string) $_POST['name'] : '',
        'columns' => array(),
    );
    $names     = isset($_POST['cname']) ? (array) $_POST['cname'] : array();
    $types     = isset($_POST['ctype']) ? (array) $_POST['ctype'] : array();
    $notnull   = isset($_POST['cnotnull']) ? (array) $_POST['cnotnull'] : array();
    $pk        = isset($_POST['cpk']) ? (array) $_POST['cpk'] : array();
    $ai        = isset($_POST['cai']) ? (array) $_POST['cai'] : array();
    $defaults  = isset($_POST['cdefault']) ? (array) $_POST['cdefault'] : array();
    $count = max(count($names), count($types), count($defaults));
    for ($i = 0; $i < $count; $i++) {
        $values['columns'][] = array(
            'name'    => isset($names[$i]) ? (string) $names[$i] : '',
            'type'    => isset($types[$i]) ? (string) $types[$i] : 'TEXT',
            'notnull' => !empty($notnull[$i]),
            'pk'      => !empty($pk[$i]),
            'ai'      => !empty($ai[$i]),
            'default' => isset($defaults[$i]) ? (string) $defaults[$i] : '',
        );
    }
    return $values;
}

function adminer_create_table(PDO $pdo, array $input)
{
    $name = adminer_validate_identifier(isset($input['name']) ? $input['name'] : '');
    $stmt = $pdo->prepare("SELECT 1 FROM sqlite_master WHERE name = ? AND type IN ('table', 'view')");
    $stmt->execute(array($name));
    if ($stmt->fetchColumn()) {
        throw new RuntimeException('Объект «' . $name . '» уже существует.');
    }
    $names    = isset($input['cname']) ? (array) $input['cname'] : array();
    $types    = isset($input['ctype']) ? (array) $input['ctype'] : array();
    $notnull  = isset($input['cnotnull']) ? (array) $input['cnotnull'] : array();
    $pk       = isset($input['cpk']) ? (array) $input['cpk'] : array();
    $ai       = isset($input['cai']) ? (array) $input['cai'] : array();
    $defaults = isset($input['cdefault']) ? (array) $input['cdefault'] : array();
    $count    = max(count($names), count($types), count($defaults));
    $defs     = array();
    $pkCols   = array();
    $autoIdx  = -1;
    $seen     = array();

    for ($i = 0; $i < $count; $i++) {
        $colName = isset($names[$i]) ? trim((string) $names[$i]) : '';
        if ($colName === '') {
            continue;
        }
        $colName = adminer_validate_identifier($colName);
        $key = strtolower($colName);
        if (isset($seen[$key])) {
            throw new RuntimeException('Колонка «' . $colName . '» указана дважды.');
        }
        $seen[$key] = true;

        $type = adminer_validate_type(isset($types[$i]) ? $types[$i] : 'TEXT');
        $isPk = !empty($pk[$i]);
        $isAi = !empty($ai[$i]);
        if ($isAi && !$isPk) {
            throw new RuntimeException('AUTOINCREMENT доступен только для PRIMARY KEY.');
        }
        if ($isAi) {
            if (strtoupper($type) !== 'INTEGER' && strtoupper($type) !== 'INT') {
                throw new RuntimeException('AUTOINCREMENT требует тип INTEGER (колонка «' . $colName . '»).');
            }
            if ($autoIdx >= 0) {
                throw new RuntimeException('AUTOINCREMENT можно указать только для одной колонки.');
            }
            $autoIdx = count($defs);
        }
        if ($isPk) {
            $pkCols[] = $colName;
        }

        $def = adminer_quote($colName) . ' ' . $type;
        if (!empty($notnull[$i])) {
            $def .= ' NOT NULL';
        }
        $default = isset($defaults[$i]) ? trim((string) $defaults[$i]) : '';
        if ($default !== '') {
            $def .= ' DEFAULT ' . adminer_default_literal($default);
        }
        $defs[] = array('ddl' => $def, 'name' => $colName);
    }

    if (!$defs) {
        throw new RuntimeException('Добавьте хотя бы одну колонку.');
    }
    if ($autoIdx >= 0 && count($pkCols) > 1) {
        throw new RuntimeException('AUTOINCREMENT несовместим с составным первичным ключом.');
    }

    if ($autoIdx >= 0) {
        $defs[$autoIdx]['ddl'] .= ' PRIMARY KEY AUTOINCREMENT';
    } elseif ($pkCols) {
        $quoted = array();
        foreach ($pkCols as $col) {
            $quoted[] = adminer_quote($col);
        }
        $defs[] = array('ddl' => 'PRIMARY KEY (' . implode(', ', $quoted) . ')', 'name' => '');
    }

    $ddlParts = array();
    foreach ($defs as $def) {
        $ddlParts[] = $def['ddl'];
    }
    $sql = 'CREATE TABLE ' . adminer_quote($name) . " (\n    " . implode(",\n    ", $ddlParts) . "\n)";
    $pdo->exec($sql);
    return $name;
}

/* ------------------------------------------------------------------ */
/*  SQL                                                               */
/* ------------------------------------------------------------------ */

function adminer_execute_sql(PDO $pdo, $sql)
{
    $sql = trim((string) $sql);
    if ($sql === '') {
        throw new RuntimeException('Введите SQL-запрос.');
    }
    $start = microtime(true);
    $statements = adminer_sql_split($sql);
    if (!$statements) {
        throw new RuntimeException('Введите SQL-запрос.');
    }

    $affected = 0;
    $result = null;
    $total = count($statements);
    foreach ($statements as $index => $statement) {
        $isSelect = (bool) preg_match('/^\s*(SELECT|WITH|PRAGMA|EXPLAIN|VALUES)\b/i', $statement);
        try {
            if ($isSelect) {
                $stmt = $pdo->query($statement);
                $columns = array();
                for ($i = 0; $i < $stmt->columnCount(); $i++) {
                    $meta = $stmt->getColumnMeta($i);
                    $columns[] = isset($meta['name']) ? (string) $meta['name'] : 'col' . ($i + 1);
                }
                $rows = array();
                $truncated = false;
                while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                    if (count($rows) >= ADMINER_SQL_LIMIT) {
                        $truncated = true;
                        break;
                    }
                    $rows[] = $row;
                }
                $result = array(
                    'columns'   => $columns,
                    'rows'      => $rows,
                    'truncated' => $truncated,
                );
            } else {
                $count = $pdo->exec($statement);
                if ($count !== false && $count > 0) {
                    $affected += (int) $count;
                }
            }
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if ($total > 1) {
                $message = 'Запрос №' . ($index + 1) . ': ' . $message;
            }
            throw new RuntimeException($message);
        }
    }

    if ($result !== null) {
        return array(
            'columns'   => $result['columns'],
            'rows'      => $result['rows'],
            'truncated' => $result['truncated'],
            'affected'  => $affected > 0 ? $affected : null,
            'duration'  => microtime(true) - $start,
            'sql'       => $sql,
        );
    }
    return array(
        'columns'   => array(),
        'rows'      => array(),
        'truncated' => false,
        'affected'  => $affected,
        'duration'  => microtime(true) - $start,
        'sql'       => $sql,
    );
}

function adminer_sql_split($sql)
{
    $out   = array();
    $buf   = '';
    $len   = strlen($sql);
    $i     = 0;
    $quote = null;

    while ($i < $len) {
        $ch = $sql[$i];

        if ($quote !== null) {
            $buf .= $ch;
            if ($quote === ']') {
                if ($ch === ']') {
                    $quote = null;
                }
                $i++;
                continue;
            }
            if ($ch === $quote) {
                if ($i + 1 < $len && $sql[$i + 1] === $quote) {
                    $buf .= $sql[$i + 1];
                    $i += 2;
                    continue;
                }
                $quote = null;
            }
            $i++;
            continue;
        }

        if ($ch === '-' && substr($sql, $i, 2) === '--') {
            $nl = strpos($sql, "\n", $i);
            if ($nl === false) {
                $buf .= substr($sql, $i);
                break;
            }
            $buf .= substr($sql, $i, $nl - $i + 1);
            $i = $nl + 1;
            continue;
        }
        if ($ch === '/' && substr($sql, $i, 2) === '/*') {
            $end = strpos($sql, '*/', $i + 2);
            if ($end === false) {
                $buf .= substr($sql, $i);
                break;
            }
            $buf .= substr($sql, $i, $end - $i + 2);
            $i = $end + 2;
            continue;
        }
        if ($ch === "'" || $ch === '"' || $ch === '`' || $ch === '[') {
            $quote = ($ch === '[') ? ']' : $ch;
            $buf .= $ch;
            $i++;
            continue;
        }
        if ($ch === ';') {
            $stmt = trim($buf);
            if ($stmt !== '') {
                $out[] = $stmt;
            }
            $buf = '';
            $i++;
            continue;
        }
        $buf .= $ch;
        $i++;
    }

    $stmt = trim($buf);
    if ($stmt !== '') {
        $out[] = $stmt;
    }
    return $out;
}

/* ------------------------------------------------------------------ */
/*  Импорт                                                            */
/* ------------------------------------------------------------------ */

function adminer_upload_error($code)
{
    $map = array(
        UPLOAD_ERR_INI_SIZE   => 'Файл превышает upload_max_filesize.',
        UPLOAD_ERR_FORM_SIZE  => 'Файл превышает лимит формы.',
        UPLOAD_ERR_PARTIAL    => 'Файл загружен не полностью.',
        UPLOAD_ERR_NO_FILE    => 'Файл не выбран.',
        UPLOAD_ERR_NO_TMP_DIR => 'Нет временной папки для загрузки.',
        UPLOAD_ERR_CANT_WRITE => 'Не удалось записать файл на диск.',
        UPLOAD_ERR_EXTENSION  => 'Загрузка остановлена расширением PHP.',
    );
    return isset($map[$code]) ? $map[$code] : 'Неизвестная ошибка загрузки (' . $code . ').';
}

function adminer_import(PDO $pdo)
{
    if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
        throw new RuntimeException('Файл не выбран.');
    }
    $file = $_FILES['file'];
    $code = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
    if ($code !== UPLOAD_ERR_OK) {
        throw new RuntimeException(adminer_upload_error($code));
    }
    $tmp = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Временный файл не найден.');
    }
    $size = filesize($tmp);
    if ($size === false || $size <= 0) {
        throw new RuntimeException('Файл пуст.');
    }
    if ($size > ADMINER_IMPORT_LIMIT) {
        throw new RuntimeException('Файл больше ' . adminer_format_bytes(ADMINER_IMPORT_LIMIT) . '.');
    }
    $original = isset($file['name']) ? (string) $file['name'] : 'import';
    $head = file_get_contents($tmp, false, null, 0, 16);
    $isSqlite = ($head === "SQLite format 3\0");
    $isSql = (bool) preg_match('/\.sql$/i', $original);

    if ($isSqlite) {
        adminer_import_sqlite($tmp);
        return 'База данных заменена файлом ' . $original . ' (' . adminer_format_bytes($size) . ').';
    }
    if (!$isSql && $head !== false && !preg_match('/^\s*(--|\/\*|BEGIN|PRAGMA|CREATE|INSERT|DROP|ALTER)/i', $head)) {
        throw new RuntimeException('Не удалось определить формат файла. Ожидается .sql или файл SQLite.');
    }

    $sql = file_get_contents($tmp);
    if ($sql === false) {
        throw new RuntimeException('Не удалось прочитать файл.');
    }
    if (!adminer_is_utf8($sql)) {
        $sql = adminer_to_utf8($sql);
    }
    $statements = adminer_sql_split($sql);
    if (!$statements) {
        throw new RuntimeException('В файле не найдено SQL-запросов.');
    }
    set_time_limit(0);
    if (!empty($_POST['clear'])) {
        adminer_clear_db($pdo);
    }
    $db = adminer_sqlite3();
    $db->exec('PRAGMA foreign_keys = OFF');
    $index = 0;
    foreach ($statements as $statement) {
        $index++;
        try {
            $db->exec($statement);
        } catch (Throwable $e) {
            $db->exec('PRAGMA foreign_keys = ON');
            throw new RuntimeException('Ошибка в запросе №' . $index . ': ' . $e->getMessage());
        }
    }
    $db->exec('PRAGMA foreign_keys = ON');
    return 'Импорт выполнен: ' . count($statements) . ' запросов.';
}

function adminer_to_utf8($value)
{
    if (function_exists('mb_convert_encoding')) {
        $converted = @mb_convert_encoding($value, 'UTF-8', 'Windows-1251');
        if (is_string($converted) && adminer_is_utf8($converted)) {
            return $converted;
        }
    }
    $converted = @iconv('Windows-1251', 'UTF-8//IGNORE', $value);
    return is_string($converted) ? $converted : $value;
}

function adminer_import_sqlite($tmp)
{
    if (!class_exists('SQLite3')) {
        throw new RuntimeException('Для замены файла БД нужно расширение SQLite3.');
    }
    $dest = new SQLite3(ADMINER_DB_PATH);
    $dest->enableExceptions(true);
    $dest->busyTimeout(5000);
    $src = new SQLite3($tmp, SQLITE3_OPEN_READONLY);
    $src->enableExceptions(true);
    if (method_exists($src, 'backup')) {
        $src->backup($dest);
    } else {
        $src->close();
        $dest->close();
        if (!@copy($tmp, ADMINER_DB_PATH)) {
            throw new RuntimeException('Не удалось заменить файл базы данных.');
        }
        return;
    }
    $src->close();
    $dest->close();
}

function adminer_clear_db(PDO $pdo)
{
    $objects = $pdo->query("SELECT type, name FROM sqlite_master
        WHERE name NOT LIKE 'sqlite_%' AND type IN ('view', 'table')")->fetchAll(PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = OFF');
    foreach ($objects as $object) {
        if ($object['type'] === 'view') {
            $pdo->exec('DROP VIEW IF EXISTS ' . adminer_quote($object['name']));
        }
    }
    foreach ($objects as $object) {
        if ($object['type'] === 'table') {
            $pdo->exec('DROP TABLE IF EXISTS ' . adminer_quote($object['name']));
        }
    }
    $pdo->exec('PRAGMA foreign_keys = ON');
}

/* ------------------------------------------------------------------ */
/*  Экспорт и скачивание                                              */
/* ------------------------------------------------------------------ */

function adminer_download_headers($filename, $type)
{
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . str_replace('"', '', $filename) . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');
    header('X-Content-Type-Options: nosniff');
}

function adminer_handle_download(PDO $pdo, $what, $table)
{
    set_time_limit(0);

    if ($what === 'file') {
        if (!is_file(ADMINER_DB_PATH)) {
            http_response_code(404);
            exit;
        }
        adminer_download_headers('db.sqlite', 'application/vnd.sqlite3');
        header('Content-Length: ' . filesize(ADMINER_DB_PATH));
        readfile(ADMINER_DB_PATH);
        exit;
    }

    if ($what === 'csv') {
        if ($table === '' || !adminer_has_table($pdo, $table)) {
            http_response_code(404);
            echo 'Таблица не найдена.';
            exit;
        }
        adminer_download_headers(preg_replace('/[^A-Za-z0-9_.-]+/', '_', $table) . '.csv', 'text/csv; charset=utf-8');
        adminer_export_csv($pdo, $table);
        exit;
    }

    if ($what === 'sql' || $what === 'schema') {
        $onlySchema = ($what === 'schema');
        $suffix = ($table !== '' ? '_' . preg_replace('/[^A-Za-z0-9_.-]+/', '_', $table) : '') . ($onlySchema ? '_schema' : '') . '.sql';
        adminer_download_headers('db' . $suffix, 'application/sql; charset=utf-8');
        adminer_export_sql($pdo, $onlySchema, $table !== '' ? $table : null);
        exit;
    }

    http_response_code(400);
    echo 'Неизвестный формат экспорта.';
    exit;
}

function adminer_export_columns(PDO $pdo, $table)
{
    try {
        $cols = $pdo->query('PRAGMA table_xinfo(' . $pdo->quote($table) . ')')->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        $cols = array();
    }
    if (!$cols) {
        $cols = adminer_columns($pdo, $table);
    }
    $out = array();
    foreach ($cols as $col) {
        $hidden = isset($col['hidden']) ? (int) $col['hidden'] : 0;
        if ($hidden === 2 || $hidden === 3) {
            continue;
        }
        $out[] = array('name' => (string) $col['name'], 'type' => (string) $col['type']);
    }
    return $out;
}

function adminer_export_value(PDO $pdo, $value, $type)
{
    if ($value === null) {
        return 'NULL';
    }
    if (adminer_is_numeric_type($type) && is_numeric($value)) {
        return (string) $value;
    }
    $quoted = $pdo->quote((string) $value);
    return $quoted === false ? "''" : $quoted;
}

function adminer_export_sql(PDO $pdo, $schemaOnly = false, $onlyTable = null)
{
    $now = date('Y-m-d H:i:s');
    echo "-- adminer.php SQL dump\n";
    echo "-- userCMS / SQLite " . adminer_sqlite_version($pdo) . "\n";
    echo "-- " . $now . "\n\n";
    echo "PRAGMA foreign_keys = OFF;\n";
    echo "BEGIN TRANSACTION;\n\n";

    $stmt = $pdo->prepare("SELECT type, name, tbl_name, sql FROM sqlite_master
        WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%'
        AND type IN ('table', 'view', 'index', 'trigger')
        ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'view' THEN 1 WHEN 'index' THEN 2 ELSE 3 END, name");
    $stmt->execute();
    $objects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $tables = array();
    $others = array();
    foreach ($objects as $object) {
        if ($onlyTable !== null && $object['tbl_name'] !== $onlyTable) {
            continue;
        }
        if ($object['type'] === 'table') {
            $tables[] = $object;
        } else {
            $others[] = $object;
        }
    }

    foreach ($tables as $object) {
        echo '-- Table: ' . $object['name'] . "\n";
        echo $object['sql'] . ";\n\n";
    }

    if (!$schemaOnly && $onlyTable === null) {
        foreach ($tables as $object) {
            $cols = adminer_export_columns($pdo, $object['name']);
            if (!$cols) {
                continue;
            }
            $names = array();
            foreach ($cols as $col) {
                $names[] = adminer_quote($col['name']);
            }
            echo '-- Data: ' . $object['name'] . "\n";
            $stmt = $pdo->query('SELECT ' . implode(', ', $names) . ' FROM ' . adminer_quote($object['name']));
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $values = array();
                foreach ($cols as $col) {
                    $values[] = adminer_export_value($pdo, $row[$col['name']], $col['type']);
                }
                echo 'INSERT INTO ' . adminer_quote($object['name']) . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $values) . ");\n";
            }
            echo "\n";
        }

        if (adminer_has_sequence($pdo)) {
            $rows = $pdo->query('SELECT name, seq FROM sqlite_sequence')->fetchAll(PDO::FETCH_ASSOC);
            if ($rows) {
                echo "-- Sequences\n";
                echo "DELETE FROM sqlite_sequence;\n";
                foreach ($rows as $row) {
                    echo 'INSERT INTO sqlite_sequence (name, seq) VALUES ('
                        . $pdo->quote((string) $row['name']) . ', ' . (int) $row['seq'] . ");\n";
                }
                echo "\n";
            }
        }
    } elseif (!$schemaOnly && $onlyTable !== null) {
        $cols = adminer_export_columns($pdo, $onlyTable);
        $names = array();
        foreach ($cols as $col) {
            $names[] = adminer_quote($col['name']);
        }
        if ($names) {
            $stmt = $pdo->query('SELECT ' . implode(', ', $names) . ' FROM ' . adminer_quote($onlyTable));
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $values = array();
                foreach ($cols as $col) {
                    $values[] = adminer_export_value($pdo, $row[$col['name']], $col['type']);
                }
                echo 'INSERT INTO ' . adminer_quote($onlyTable) . ' (' . implode(', ', $names) . ') VALUES (' . implode(', ', $values) . ");\n";
            }
            echo "\n";
        }
    }

    foreach ($others as $object) {
        if ($onlyTable !== null) {
            continue;
        }
        echo '-- ' . ucfirst($object['type']) . ': ' . $object['name'] . "\n";
        echo $object['sql'] . ";\n\n";
    }

    echo "COMMIT;\n";
    echo "PRAGMA foreign_keys = ON;\n";
}

function adminer_has_sequence(PDO $pdo)
{
    $stmt = $pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence' LIMIT 1");
    return (bool) $stmt->fetchColumn();
}

function adminer_sqlite_version(PDO $pdo)
{
    try {
        return (string) $pdo->query('SELECT sqlite_version()')->fetchColumn();
    } catch (Throwable $e) {
        return '?';
    }
}

function adminer_export_csv(PDO $pdo, $table)
{
    $cols = adminer_columns($pdo, $table);
    $out  = fopen('php://output', 'w');
    if ($out === false) {
        return;
    }
    $header = array();
    foreach ($cols as $col) {
        $header[] = $col['name'];
    }
    fputcsv($out, $header, ';');
    $stmt = $pdo->query('SELECT * FROM ' . adminer_quote($table));
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $line = array();
        foreach ($cols as $col) {
            $value = isset($row[$col['name']]) ? $row[$col['name']] : null;
            if ($value !== null && !adminer_is_utf8($value)) {
                $value = 'base64:' . base64_encode($value);
            }
            $line[] = $value;
        }
        fputcsv($out, $line, ';');
    }
    fclose($out);
}

/* ------------------------------------------------------------------ */
/*  Каркас страницы                                                   */
/* ------------------------------------------------------------------ */

function adminer_page_start($title, $bodyClass = '')
{
    $fullTitle = $title !== '' ? $title . ' — adminer' : 'adminer';
    echo '<!doctype html>';
    echo '<html lang="ru"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow">';
    echo '<title>' . adminer_e($fullTitle) . '</title>';
    echo '<style>' . adminer_css() . '</style>';
    echo '<script>try{if(localStorage.getItem("adminer_sidebar_hidden")==="1"){document.documentElement.classList.add("sidebar-collapsed");}}catch(e){}</script>';
    echo '</head><body class="' . adminer_e($bodyClass) . '">';
    echo '<div class="sidebar-backdrop" data-sidebar-close></div>';
    echo '<div class="layout">';
    adminer_sidebar();
    echo '<main class="main" id="main">';
    adminer_render_flashes();
}

function adminer_page_end()
{
    echo '</main></div>';
    echo '<script>' . adminer_js() . '</script>';
    echo '</body></html>';
}

function adminer_render_flashes()
{
    $flashes = adminer_take_flashes();
    if (!$flashes) {
        return;
    }
    echo '<div class="flash-stack">';
    foreach ($flashes as $flash) {
        $type = isset($flash['type']) ? (string) $flash['type'] : 'info';
        if (!in_array($type, array('success', 'error', 'info'), true)) {
            $type = 'info';
        }
        echo '<div class="alert alert-' . $type . '" role="status">' . adminer_e($flash['message']) . '</div>';
    }
    echo '</div>';
}

function adminer_sidebar()
{
    global $tables, $table, $action, $adminerSiteUrl, $pdo;

    $activeTable = in_array($action, array('browse', 'structure', 'edit', 'new'), true) ? $table : '';
    $dbSize = is_file(ADMINER_DB_PATH) ? filesize(ADMINER_DB_PATH) : 0;
    $version = $pdo instanceof PDO ? adminer_sqlite_version($pdo) : '—';

    echo '<aside class="sidebar" id="sidebar">';
    echo '<div class="brand-row">';
    echo '<a class="brand" href="' . adminer_e(adminer_link(array())) . '">';
    echo '<span class="brand-mark">u</span>';
    echo '<span class="brand-text"><b>userCMS</b><small>SQLite adminer</small></span>';
    echo '</a>';
    echo '<button class="icon-btn sidebar-close" type="button" data-sidebar-close aria-label="Закрыть меню">' . adminer_icon('x', 18) . '</button>';
    echo '</div>';

    echo '<div class="side-search">' . adminer_icon('search', 15);
    echo '<input type="search" placeholder="Фильтр таблиц" data-table-filter autocomplete="off" aria-label="Фильтр таблиц">';
    echo '</div>';

    echo '<div class="side-label">Таблицы <span data-table-total>' . count($tables) . '</span></div>';
    echo '<nav class="table-list" data-table-list aria-label="Таблицы базы данных">';

    if (!$tables) {
        echo '<p class="side-empty">В базе пока нет таблиц.</p>';
    }
    foreach ($tables as $item) {
        $isActive = ($activeTable === $item['name']);
        $iconName = $item['type'] === 'view' ? 'view' : 'table';
        echo '<a class="table-item' . ($isActive ? ' is-active' : '') . '" href="' . adminer_e(adminer_link(array('table' => $item['name'], 'action' => 'browse'))) . '" data-name="' . adminer_e(strtolower($item['name'])) . '">';
        echo '<span class="table-icon">' . adminer_icon($iconName, 15) . '</span>';
        echo '<span class="table-name">' . adminer_e($item['name']) . '</span>';
        if ($item['count'] !== null) {
            echo '<span class="count" title="Записей: ' . (int) $item['count'] . '">' . number_format((int) $item['count'], 0, ',', ' ') . '</span>';
        } else {
            echo '<span class="count count-loading" data-count-url="' . adminer_e(adminer_link(array('ajax' => 'count', 'table' => $item['name']))) . '" title="Загрузка количества">…</span>';
        }
        echo '</a>';
    }
    echo '</nav>';
    echo '<p class="side-empty" data-table-empty hidden>Ничего не найдено.</p>';

    echo '<div class="side-nav">';
    echo '<div class="side-label">Инструменты</div>';
    $tools = array(
        array('sql', 'code', 'Любой SQL-запрос'),
        array('create', 'plus', 'Создать таблицу'),
        array('import', 'upload', 'Импорт'),
        array('export', 'download', 'Экспорт'),
    );
    foreach ($tools as $tool) {
        echo '<a class="side-action' . ($action === $tool[0] ? ' is-active' : '') . '" href="' . adminer_e(adminer_link(array('action' => $tool[0]))) . '">';
        echo adminer_icon($tool[1], 16) . '<span>' . adminer_e($tool[2]) . '</span>';
        echo '</a>';
    }
    echo '</div>';

    echo '<div class="sidebar-footer">';
    echo '<a class="db-file" href="' . adminer_e(adminer_link(array('download' => 'file'))) . '" title="Скачать db.sqlite">' . adminer_icon('database', 15) . '<span>db.sqlite</span><span class="db-size">' . adminer_format_bytes($dbSize) . '</span></a>';
    echo '<div class="db-meta"><span>SQLite ' . adminer_e($version) . '</span><span>v' . ADMINER_VERSION . '</span></div>';
    if ($adminerSiteUrl !== '') {
        echo '<a class="site-link" href="' . adminer_e($adminerSiteUrl) . '" target="_blank" rel="noopener">Открыть сайт →</a>';
    }
    echo '</div>';
    echo '</aside>';
}

function adminer_head($eyebrow, $title, $subtitle = '', $actionsHtml = '')
{
    echo '<header class="topbar">';
    echo '<div class="topbar-main">';
    echo '<button class="icon-btn sidebar-toggle" type="button" data-sidebar-toggle aria-label="Меню" aria-controls="sidebar" aria-expanded="true">' . adminer_icon('menu', 20) . '</button>';
    echo '<div class="topbar-text">';
    echo '<p class="eyebrow">' . adminer_e($eyebrow) . '</p>';
    echo '<h1>' . adminer_e($title) . '</h1>';
    if ($subtitle !== '') {
        echo '<p class="sub">' . adminer_e($subtitle) . '</p>';
    }
    echo '</div></div>';
    if ($actionsHtml !== '') {
        echo '<div class="topbar-actions">' . $actionsHtml . '</div>';
    }
    echo '</header>';
}

function adminer_plural($n, $one, $few, $many)
{
    $n = abs((int) $n);
    $mod10 = $n % 10;
    $mod100 = $n % 100;
    if ($mod10 === 1 && $mod100 !== 11) {
        return $one;
    }
    if ($mod10 >= 2 && $mod10 <= 4 && ($mod100 < 10 || $mod100 >= 20)) {
        return $few;
    }
    return $many;
}

function adminer_records_label($n)
{
    return $n . ' ' . adminer_plural($n, 'запись', 'записи', 'записей');
}

function adminer_pager($page, $pages, $total, $perPage)
{
    if ($pages <= 1) {
        return '';
    }
    echo '<div class="pager" aria-label="Страницы">';
    if ($page > 1) {
        echo '<a href="' . adminer_e(adminer_u(array('page' => $page - 1, 'all' => null))) . '" aria-label="Предыдущая страница">‹</a>';
    } else {
        echo '<span class="is-disabled">‹</span>';
    }
    $last = 0;
    for ($i = 1; $i <= $pages; $i++) {
        $include = ($i <= 2 || $i >= $pages - 1 || abs($i - $page) <= 1);
        if (!$include) {
            if ($last !== -1) {
                echo '<span class="pager-gap">…</span>';
                $last = -1;
            }
            continue;
        }
        $last = $i;
        if ($i === $page) {
            echo '<span class="current" aria-current="page">' . $i . '</span>';
        } else {
            echo '<a href="' . adminer_e(adminer_u(array('page' => $i, 'all' => null))) . '">' . $i . '</a>';
        }
    }
    if ($page < $pages) {
        echo '<a href="' . adminer_e(adminer_u(array('page' => $page + 1, 'all' => null))) . '" aria-label="Следующая страница">›</a>';
    } else {
        echo '<span class="is-disabled">›</span>';
    }
    echo '</div>';
}

/* ------------------------------------------------------------------ */
/*  Главная                                                           */
/* ------------------------------------------------------------------ */

function adminer_render_home()
{
    global $tables, $pdo;

    $tableCount = 0;
    $viewCount = 0;
    foreach ($tables as $item) {
        if ($item['type'] === 'view') {
            $viewCount++;
        } else {
            $tableCount++;
        }
    }
    $dbSize = is_file(ADMINER_DB_PATH) ? filesize(ADMINER_DB_PATH) : 0;
    $version = $pdo instanceof PDO ? adminer_sqlite_version($pdo) : '—';

    adminer_page_start('Главная');
    adminer_head('userCMS', 'База данных', 'SQLite · ' . basename(ADMINER_DB_PATH));

    echo '<section class="hero">';
    echo '<p class="eyebrow">Панель управления</p>';
    echo '<h2>Сначала выберите таблицу</h2>';
    echo '<p class="lead">Слева — все таблицы и представления базы. Выберите нужную, чтобы посмотреть последние записи, изменить структуру или выполнить запрос.</p>';
    echo '<div class="hero-actions">';
    echo '<a class="btn btn-dark" href="' . adminer_e(adminer_link(array('action' => 'sql'))) . '">' . adminer_icon('code', 16) . 'Любой SQL-запрос</a>';
    echo '<a class="btn" href="' . adminer_e(adminer_link(array('action' => 'create'))) . '">' . adminer_icon('plus', 16) . 'Создать таблицу</a>';
    echo '<a class="btn" href="' . adminer_e(adminer_link(array('action' => 'import'))) . '">' . adminer_icon('upload', 16) . 'Импорт</a>';
    echo '<a class="btn" href="' . adminer_e(adminer_link(array('action' => 'export'))) . '">' . adminer_icon('download', 16) . 'Экспорт</a>';
    echo '</div>';
    echo '<div class="stats">';
    echo '<div class="stat"><b>' . $tableCount . '</b><span>' . adminer_plural($tableCount, 'таблица', 'таблицы', 'таблиц') . '</span></div>';
    echo '<div class="stat"><b>' . $viewCount . '</b><span>' . adminer_plural($viewCount, 'представление', 'представления', 'представлений') . '</span></div>';
    echo '<div class="stat"><b>' . adminer_format_bytes($dbSize) . '</b><span>размер базы</span></div>';
    echo '<div class="stat"><b>' . adminer_e($version) . '</b><span>SQLite</span></div>';
    echo '</div>';
    echo '</section>';

    echo '<div class="home-grid">';
    echo '<div class="card home-card"><div class="card-icon">' . adminer_icon('table', 18) . '</div><h3>Таблицы</h3><p>Слева показаны таблицы и количество записей. Счётчики подгружаются по очереди, чтобы не тормозить страницу.</p></div>';
    echo '<div class="card home-card"><div class="card-icon">' . adminer_icon('key', 18) . '</div><h3>Записи</h3><p>Внутри таблицы — последние 20 записей с сортировкой по id (или первому полю) по убыванию. Есть поиск, пагинация и «весь результат».</p></div>';
    echo '<div class="card home-card"><div class="card-icon">' . adminer_icon('download', 18) . '</div><h3>Резервные копии</h3><p>Экспорт в SQL или CSV и скачивание файла db.sqlite целиком — для переноса сайта и бэкапа.</p></div>';
    echo '</div>';

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Просмотр таблицы                                                  */
/* ------------------------------------------------------------------ */

function adminer_render_browse(PDO $pdo, array $meta)
{
    global $table;

    $filter = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
    if (function_exists('mb_substr')) {
        $filter = mb_substr($filter, 0, 200, 'UTF-8');
    } else {
        $filter = substr($filter, 0, 200);
    }
    $filterCol = isset($_GET['col']) ? (string) $_GET['col'] : '';
    $perPage = isset($_GET['per_page']) ? (int) $_GET['per_page'] : ADMINER_PAGE_SIZE;
    if (!in_array($perPage, array(20, 50, 100), true)) {
        $perPage = ADMINER_PAGE_SIZE;
    }
    $page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
    $showAll = !empty($_GET['all']);

    $params = array();
    $where = '';
    if ($filter !== '') {
        $needle = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $filter) . '%';
        $searchCols = array();
        if ($filterCol !== '') {
            foreach ($meta['columns'] as $col) {
                if ($col['name'] === $filterCol) {
                    $searchCols[] = $col['name'];
                    break;
                }
            }
        } else {
            foreach ($meta['columns'] as $col) {
                $searchCols[] = $col['name'];
            }
        }
        if ($searchCols) {
            $likes = array();
            foreach ($searchCols as $colName) {
                $likes[] = 'CAST(' . adminer_quote($colName) . " AS TEXT) LIKE ? ESCAPE '\\'";
                $params[] = $needle;
            }
            $where = ' WHERE (' . implode(' OR ', $likes) . ')';
        }
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM ' . adminer_quote($meta['name']) . $where);
    $countStmt->execute($params);
    $total = (int) $countStmt->fetchColumn();

    $sortParam = isset($_GET['sort']) ? (string) $_GET['sort'] : '';
    $dirParam = isset($_GET['dir']) ? strtolower((string) $_GET['dir']) : '';
    $sortName = '';
    $sortRequested = false;
    foreach ($meta['columns'] as $col) {
        if ($sortParam !== '' && $col['name'] === $sortParam) {
            $sortName = $col['name'];
            $sortRequested = true;
            break;
        }
    }
    if (!$sortRequested) {
        $sortName = adminer_sort_column($meta);
        $sortDir = 'desc';
    } else {
        $sortDir = ($dirParam === 'asc' || $dirParam === 'desc') ? $dirParam : 'asc';
    }
    $sortExpr = ($sortName === 'rowid' && $meta['rowid']) ? 'rowid' : adminer_quote($sortName);
    $orderBy = $sortExpr . ' ' . strtoupper($sortDir);
    $secondaryName = adminer_sort_column($meta);
    if (strcasecmp($secondaryName, $sortName) !== 0) {
        $secondaryExpr = ($secondaryName === 'rowid' && $meta['rowid']) ? 'rowid' : adminer_quote($secondaryName);
        $orderBy .= ', ' . $secondaryExpr . ' DESC';
    }

    if ($showAll) {
        $limit = ADMINER_ALL_LIMIT;
        $offset = 0;
    } else {
        $pages = max(1, (int) ceil($total / $perPage));
        if ($page > $pages) {
            $page = $pages;
        }
        $offset = ($page - 1) * $perPage;
        $limit = $perPage;
    }

    $select = 'SELECT ' . ($meta['rowid'] ? 'rowid AS ' . adminer_quote($meta['rowid_alias']) . ', ' : '') . '* FROM ' . adminer_quote($meta['name']);
    $sql = $select . $where . ' ORDER BY ' . $orderBy . ' LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $pages = max(1, (int) ceil($total / $perPage));
    $shown = count($rows);

    adminer_page_start($meta['name']);

    $actions = '';
    if ($meta['type'] === 'table') {
        $actions .= '<a class="btn btn-dark" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'new'))) . '">' . adminer_icon('plus', 15) . 'Новая запись</a>';
        $actions .= '<a class="btn" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'structure'))) . '">' . adminer_icon('edit', 15) . 'Структура</a>';
    }
    $actions .= '<a class="btn" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'export'))) . '">' . adminer_icon('download', 15) . 'Экспорт</a>';

    $subtitle = adminer_records_label($total) . ' · сортировка по ' . $sortName . ' ' . strtoupper($sortDir);
    if ($meta['type'] === 'view') {
        $subtitle .= ' · представление';
    }
    adminer_head('Таблица', $meta['name'], $subtitle, $actions);

    if (!$meta['has_identity'] && $meta['type'] === 'table') {
        echo '<div class="alert alert-info">У таблицы нет первичного ключа и rowid: записи можно смотреть, но не редактировать.</div>';
    }

    echo '<div class="card filter-card">';
    echo '<form class="filter-bar" method="get" action="' . adminer_e(adminer_self_url()) . '">';
    echo '<input type="hidden" name="action" value="browse">';
    echo '<input type="hidden" name="table" value="' . adminer_e($meta['name']) . '">';
    if ($sortRequested) {
        echo '<input type="hidden" name="sort" value="' . adminer_e($sortName) . '">';
        echo '<input type="hidden" name="dir" value="' . adminer_e($sortDir) . '">';
    }
    echo '<div class="search-field">' . adminer_icon('search', 16);
    echo '<input type="search" name="q" value="' . adminer_e($filter) . '" placeholder="Поиск по таблице" aria-label="Поиск по таблице">';
    echo '</div>';
    echo '<select name="col" aria-label="Поле поиска">';
    echo '<option value="">Все поля</option>';
    foreach ($meta['columns'] as $col) {
        echo '<option value="' . adminer_e($col['name']) . '"' . ($filterCol === $col['name'] ? ' selected' : '') . '>' . adminer_e($col['name']) . '</option>';
    }
    echo '</select>';
    echo '<select name="per_page" aria-label="Записей на страницу">';
    foreach (array(20, 50, 100) as $n) {
        echo '<option value="' . $n . '"' . ($perPage === $n ? ' selected' : '') . '>' . $n . ' на страницу</option>';
    }
    echo '</select>';
    echo '<button class="btn" type="submit">Найти</button>';
    if ($filter !== '') {
        echo '<a class="btn btn-ghost" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'browse'))) . '">Сбросить</a>';
    }
    echo '</form></div>';

    if ($showAll && $total > ADMINER_ALL_LIMIT) {
        echo '<div class="alert alert-info">Показаны первые ' . ADMINER_ALL_LIMIT . ' из ' . $total . ' записей. <a href="' . adminer_e(adminer_u(array('all' => null, 'page' => null))) . '">Вернуться к страницам</a>.</div>';
    }

    echo '<div class="card grid-card">';
    echo '<form method="post" action="' . adminer_e(adminer_u()) . '" id="grid-form">';
    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
    echo '<div class="grid-toolbar">';
    echo '<span class="sel-count">Выбрано: <b data-selected-count>0</b></span>';
    if ($meta['type'] === 'table' && $meta['has_identity']) {
        echo '<button class="btn btn-sm" type="submit" name="op" value="bulk_clone">' . adminer_icon('copy', 14) . 'Клонировать</button>';
        echo '<button class="btn btn-sm btn-danger" type="submit" name="op" value="bulk_delete" data-confirm="Удалить выбранные записи? Это действие необратимо.">' . adminer_icon('trash', 14) . 'Удалить</button>';
    }
    echo '<span class="toolbar-spacer"></span>';
    echo '<span class="hint">' . ($total > 0 ? 'Показано ' . $shown . ' из ' . $total : 'Пусто') . '</span>';
    echo '</div>';
    echo '<div class="table-wrap"><table class="grid">';
    echo '<thead><tr>';
    echo '<th class="check">';
    if ($meta['type'] === 'table' && $meta['has_identity'] && $rows) {
        echo '<input type="checkbox" data-select-all aria-label="Выбрать все">';
    }
    echo '</th>';
    echo '<th class="idx">#</th>';
    foreach ($meta['columns'] as $col) {
        $flags = '';
        if ((int) $col['pk'] > 0) {
            $flags .= ' <span class="pk-badge" title="Первичный ключ">PK</span>';
        }
        if ($meta['auto_pk'] && (int) $col['pk'] > 0) {
            $flags .= ' <span class="pk-badge pk-auto" title="AUTOINCREMENT">AI</span>';
        }
        $isSorted = ($col['name'] === $sortName);
        $nextDir = $isSorted ? ($sortDir === 'asc' ? 'desc' : 'asc') : 'asc';
        $ariaSort = $isSorted ? ' aria-sort="' . ($sortDir === 'asc' ? 'ascending' : 'descending') . '"' : '';
        $sortTitle = $isSorted && $sortDir === 'asc' ? 'Сортировать по убыванию' : 'Сортировать по возрастанию';
        echo '<th class="sortable"' . $ariaSort . '>';
        echo '<a class="th-sort' . ($isSorted ? ' is-sorted' : '') . '" href="' . adminer_e(adminer_u(array('action' => 'browse', 'table' => $table, 'sort' => $col['name'], 'dir' => $nextDir, 'page' => null, 'all' => null))) . '" title="' . adminer_e($sortTitle) . '">';
        echo '<span class="th-name">' . adminer_e($col['name']) . $flags;
        echo '<span class="sort-arrow" aria-hidden="true">' . ($isSorted ? ($sortDir === 'asc' ? '▲' : '▼') : '↕') . '</span>';
        echo '</span><span class="col-type">' . adminer_e($col['type'] !== '' ? $col['type'] : 'ANY') . '</span>';
        echo '</a></th>';
    }
    echo '<th class="actions"><span class="visually-hidden">Действия</span></th>';
    echo '</tr></thead><tbody>';

    if (!$rows) {
        echo '<tr><td class="empty" colspan="' . (count($meta['columns']) + 3) . '">';
        echo $filter !== '' ? 'Ничего не найдено по запросу «' . adminer_e($filter) . '».' : 'В таблице пока нет записей.';
        echo '</td></tr>';
    }

    $rowIndex = 0;
    foreach ($rows as $row) {
        $rowIndex++;
        $identity = $meta['has_identity'] ? adminer_identity($meta, $row) : null;
        $token = $identity !== null ? adminer_encode_identity($identity) : '';
        echo '<tr>';
        echo '<td class="check">';
        if ($token !== '' && $meta['type'] === 'table') {
            echo '<input type="checkbox" name="rows[]" value="' . adminer_e($token) . '" data-row-check aria-label="Выбрать запись">';
        }
        echo '</td>';
        echo '<td class="idx">' . ($offset + $rowIndex) . '</td>';
        foreach ($meta['columns'] as $col) {
            echo '<td>' . adminer_cell(isset($row[$col['name']]) ? $row[$col['name']] : null) . '</td>';
        }
        echo '<td class="actions">';
        if ($token !== '' && $meta['type'] === 'table') {
            echo '<a class="btn btn-sm" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'edit', 'row' => $token))) . '">' . adminer_icon('edit', 13) . 'править</a>';
            echo '<button class="icon-btn icon-btn-danger" type="submit" form="row-del-' . $rowIndex . '" aria-label="Удалить запись" title="Удалить" data-confirm="Удалить эту запись?">' . adminer_icon('trash', 15) . '</button>';
        } else {
            echo '<span class="muted">—</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';

    echo '<div class="grid-footer"><div class="footer-info">';
    echo 'Всего: <b>' . $total . '</b> ' . adminer_plural($total, 'запись', 'записи', 'записей');
    if ($filter !== '') {
        echo ' · фильтр «' . adminer_e($filter) . '»';
    }
    echo '</div><div class="footer-controls">';
    if ($showAll) {
        echo '<a class="btn btn-sm" href="' . adminer_e(adminer_u(array('all' => null, 'page' => null))) . '">Постранично</a>';
    } elseif ($total > $perPage) {
        echo adminer_pager($page, $pages, $total, $perPage);
        echo '<a class="btn btn-sm" href="' . adminer_e(adminer_u(array('all' => 1, 'page' => null))) . '">Весь результат</a>';
    }
    echo '</div></div>';
    echo '</form>';

    $rowIndex = 0;
    foreach ($rows as $row) {
        $rowIndex++;
        if (!$meta['has_identity'] || $meta['type'] !== 'table') {
            continue;
        }
        $identity = adminer_identity($meta, $row);
        echo '<form id="row-del-' . $rowIndex . '" method="post" action="' . adminer_e(adminer_u()) . '" class="hidden-form">';
        echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
        echo '<input type="hidden" name="op" value="delete_row">';
        echo '<input type="hidden" name="row" value="' . adminer_e(adminer_encode_identity($identity)) . '">';
        echo '</form>';
    }
    echo '</div>';

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Структура                                                         */
/* ------------------------------------------------------------------ */

function adminer_render_structure(PDO $pdo, array $meta)
{
    global $table;

    adminer_page_start('Структура ' . $meta['name']);
    $actions = '<a class="btn" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'browse'))) . '">' . adminer_icon('back', 15) . 'К записям</a>';
    if ($meta['type'] === 'table') {
        $actions .= '<a class="btn btn-dark" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'new'))) . '">' . adminer_icon('plus', 15) . 'Новая запись</a>';
    }
    adminer_head('Структура', $meta['name'], ($meta['type'] === 'view' ? 'Представление' : 'Таблица') . ' · колонок: ' . count($meta['columns']), $actions);

    echo '<div class="card">';
    echo '<div class="card-header"><div><h3>Колонки</h3><p class="card-sub">PRAGMA table_info</p></div></div>';
    echo '<div class="table-wrap"><table class="grid grid-compact">';
    echo '<thead><tr><th class="idx">#</th><th>Колонка</th><th>Тип</th><th>NOT NULL</th><th>DEFAULT</th><th>Ключ</th></tr></thead><tbody>';
    $i = 0;
    foreach ($meta['columns'] as $col) {
        $i++;
        echo '<tr><td class="idx">' . $i . '</td>';
        echo '<td><b>' . adminer_e($col['name']) . '</b></td>';
        echo '<td><span class="mono">' . adminer_e($col['type'] !== '' ? $col['type'] : 'ANY') . '</span></td>';
        echo '<td>' . ((int) $col['notnull'] ? 'да' : '<span class="muted">нет</span>') . '</td>';
        echo '<td>' . ($col['dflt_value'] !== null ? '<span class="mono">' . adminer_e($col['dflt_value']) . '</span>' : '<span class="muted">—</span>') . '</td>';
        echo '<td>';
        if ((int) $col['pk'] > 0) {
            echo '<span class="pk-badge">PK</span>';
        }
        if ($meta['auto_pk'] && (int) $col['pk'] > 0) {
            echo ' <span class="pk-badge pk-auto">AI</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div></div>';

    if ($meta['type'] === 'table') {
        $indexes = $pdo->query('PRAGMA index_list(' . $pdo->quote($meta['name']) . ')')->fetchAll(PDO::FETCH_ASSOC);
        echo '<div class="card">';
        echo '<div class="card-header"><div><h3>Индексы</h3><p class="card-sub">Автоиндексы первичного ключа удалить нельзя</p></div></div>';
        if ($indexes) {
            echo '<div class="index-list">';
            foreach ($indexes as $index) {
                $cols = $pdo->query('PRAGMA index_info(' . $pdo->quote($index['name']) . ')')->fetchAll(PDO::FETCH_ASSOC);
                $names = array();
                foreach ($cols as $col) {
                    $names[] = $col['name'];
                }
                $isSystem = $index['origin'] !== 'c';
                echo '<div class="index-row">';
                echo '<div class="index-main"><span class="mono"><b>' . adminer_e($index['name']) . '</b></span>';
                echo ' <span class="badge">' . (!empty($index['unique']) ? 'UNIQUE' : 'INDEX') . '</span>';
                echo '<div class="index-cols">' . adminer_e(implode(', ', $names)) . '</div></div>';
                if ($isSystem) {
                    echo '<span class="muted">системный</span>';
                } else {
                    echo '<form method="post" action="' . adminer_e(adminer_u()) . '" class="inline-form">';
                    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
                    echo '<input type="hidden" name="op" value="alter_table">';
                    echo '<input type="hidden" name="alter" value="drop_index">';
                    echo '<input type="hidden" name="index_name" value="' . adminer_e($index['name']) . '">';
                    echo '<button class="btn btn-sm btn-danger" type="submit" data-confirm="Удалить индекс ' . adminer_e($index['name']) . '?">' . adminer_icon('trash', 13) . 'Удалить</button>';
                    echo '</form>';
                }
                echo '</div>';
            }
            echo '</div>';
        } else {
            echo '<p class="muted">Индексов нет.</p>';
        }
        echo '<hr class="separator">';
        echo '<form method="post" action="' . adminer_e(adminer_u()) . '" class="index-form">';
        echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
        echo '<input type="hidden" name="op" value="alter_table">';
        echo '<input type="hidden" name="alter" value="create_index">';
        echo '<div class="inline-fields">';
        echo '<input type="text" name="index_name" placeholder="имя индекса" required>';
        echo '<input type="text" name="index_columns" placeholder="колонки через запятую" required>';
        echo '<label class="checkbox"><input type="checkbox" name="unique" value="1">UNIQUE</label>';
        echo '<button class="btn" type="submit">Создать индекс</button>';
        echo '</div></form></div>';

        $fks = $pdo->query('PRAGMA foreign_key_list(' . $pdo->quote($meta['name']) . ')')->fetchAll(PDO::FETCH_ASSOC);
        if ($fks) {
            echo '<div class="card">';
            echo '<div class="card-header"><div><h3>Внешние ключи</h3></div></div>';
            echo '<div class="table-wrap"><table class="grid grid-compact"><thead><tr><th>Колонка</th><th>Ссылается на</th><th>ON UPDATE</th><th>ON DELETE</th></tr></thead><tbody>';
            foreach ($fks as $fk) {
                echo '<tr><td class="mono">' . adminer_e($fk['from']) . '</td>';
                echo '<td class="mono">' . adminer_e($fk['table']) . '.' . adminer_e($fk['to']) . '</td>';
                echo '<td>' . adminer_e($fk['on_update']) . '</td><td>' . adminer_e($fk['on_delete']) . '</td></tr>';
            }
            echo '</tbody></table></div></div>';
        }
    }

    echo '<div class="card">';
    echo '<div class="card-header"><div><h3>SQL</h3><p class="card-sub">Исходный CREATE из sqlite_master</p></div></div>';
    echo '<pre class="sql-box">' . adminer_e($meta['sql'] !== '' ? $meta['sql'] : '—') . '</pre>';
    echo '</div>';

    echo '<div class="card" id="alter">';
    echo '<div class="card-header"><div><h3>Изменить таблицу</h3><p class="card-sub">SQLite поддерживает ограниченный набор ALTER TABLE</p></div></div>';

    if ($meta['type'] === 'table') {
        echo '<h4 class="subhead">Добавить колонку</h4>';
        echo '<form method="post" action="' . adminer_e(adminer_u()) . '">';
        echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
        echo '<input type="hidden" name="op" value="alter_table">';
        echo '<input type="hidden" name="alter" value="add_column">';
        echo '<div class="inline-fields">';
        echo '<input type="text" name="column" placeholder="имя колонки" required>';
        echo '<select name="type"><option>TEXT</option><option>INTEGER</option><option>REAL</option><option>NUMERIC</option><option>BLOB</option></select>';
        echo '<input type="text" name="default" placeholder="DEFAULT (необязательно)">';
        echo '<label class="checkbox"><input type="checkbox" name="notnull" value="1">NOT NULL</label>';
        echo '<button class="btn" type="submit">Добавить</button>';
        echo '</div></form>';

        echo '<hr class="separator">';
        echo '<h4 class="subhead">Переименовать таблицу</h4>';
        echo '<form method="post" action="' . adminer_e(adminer_u()) . '">';
        echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
        echo '<input type="hidden" name="op" value="alter_table">';
        echo '<input type="hidden" name="alter" value="rename_table">';
        echo '<div class="inline-fields">';
        echo '<input type="text" name="new_name" placeholder="новое имя" value="' . adminer_e($meta['name']) . '" required>';
        echo '<button class="btn" type="submit" data-confirm="Переименовать таблицу?">Переименовать</button>';
        echo '</div></form>';
    }

    echo '<hr class="separator">';
    echo '<h4 class="subhead danger-title">Удалить ' . ($meta['type'] === 'view' ? 'представление' : 'таблицу') . '</h4>';
    echo '<form method="post" action="' . adminer_e(adminer_u()) . '" class="danger-zone">';
    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
    echo '<input type="hidden" name="op" value="alter_table">';
    echo '<input type="hidden" name="alter" value="drop_object">';
    echo '<label class="checkbox"><input type="checkbox" name="confirm" value="1" required>Понимаю, что данные будут удалены безвозвратно</label>';
    echo '<button class="btn btn-danger" type="submit" data-confirm="Удалить ' . adminer_e($meta['name']) . '?">' . adminer_icon('trash', 14) . 'Удалить ' . ($meta['type'] === 'view' ? 'представление' : 'таблицу') . '</button>';
    echo '</form></div>';

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Редактирование записи                                             */
/* ------------------------------------------------------------------ */

function adminer_render_form(PDO $pdo, array $meta, $isNew, array $state)
{
    global $table;

    $identity = null;
    $row = null;
    if (!$isNew) {
        $identity = adminer_decode_identity(isset($_GET['row']) ? $_GET['row'] : '', $meta);
        if ($identity === null) {
            adminer_flash('error', 'Не удалось определить запись.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
        $row = adminer_fetch_row($pdo, $meta, $identity);
        if ($row === null) {
            adminer_flash('error', 'Запись не найдена — возможно, её уже удалили.');
            adminer_redirect(array('table' => $table, 'action' => 'browse'));
        }
    }

    adminer_page_start($isNew ? 'Новая запись' : 'Редактирование');
    $actions = '<a class="btn" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'browse'))) . '">' . adminer_icon('back', 15) . 'К записям</a>';
    $subtitle = $isNew ? 'Новая запись в ' . $meta['name'] : 'Запись в ' . $meta['name'];
    adminer_head($isNew ? 'Новая запись' : 'Редактирование', $meta['name'], $subtitle, $actions);

    echo '<div class="card form-card">';
    if (!empty($state['formErrors'])) {
        echo '<div class="alert alert-error"><div><b>Проверьте поля:</b><ul>';
        foreach ($state['formErrors'] as $error) {
            echo '<li>' . adminer_e($error) . '</li>';
        }
        echo '</ul></div></div>';
    }

    echo '<form method="post" action="' . adminer_e(adminer_u()) . '" class="record-form">';
    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
    echo '<input type="hidden" name="op" value="save_row">';
    echo '<input type="hidden" name="mode" value="' . ($isNew ? 'new' : 'edit') . '">';
    if (!$isNew && $identity !== null) {
        echo '<input type="hidden" name="identity" value="' . adminer_e(adminer_encode_identity($identity)) . '">';
    }

    echo '<div class="form-grid">';
    foreach ($meta['columns'] as $i => $col) {
        $name = $col['name'];
        $type = $col['type'];
        $isPk = (int) $col['pk'] > 0;
        $isAuto = $isNew && $meta['auto_pk'] && $isPk;
        $readonlyPk = !$isNew && $isPk;
        $isBlob = adminer_is_blob_type($type);
        $isLongText = (stripos($type, 'TEXT') !== false || stripos($type, 'CLOB') !== false || stripos($type, 'CHAR') !== false);

        $current = $row !== null && array_key_exists($name, $row) ? $row[$name] : null;
        $isNull = ($row !== null && $current === null);
        if (!empty($state['formAttempt'])) {
            if (array_key_exists('v' . $i, $_POST)) {
                $current = (string) $_POST['v' . $i];
            }
            $isNull = !empty($_POST['null' . $i]);
        }
        if ($isPk && $row !== null && $current === null) {
            $current = $row[$name];
        }

        echo '<div class="field' . ($isLongText ? ' field-wide' : '') . '">';
        echo '<div class="field-head"><label for="f' . $i . '">' . adminer_e($name) . '</label>';
        echo '<span class="col-type">' . adminer_e($type !== '' ? $type : 'ANY') . '</span>';
        echo '<span class="field-flags">';
        if ($isPk) {
            echo '<span class="pk-badge">PK</span>';
        }
        if ($isAuto) {
            echo '<span class="pk-badge pk-auto">AI</span>';
        }
        if ((int) $col['notnull']) {
            echo '<span class="badge">NOT NULL</span>';
        }
        if ($col['dflt_value'] !== null) {
            echo '<span class="badge" title="Значение по умолчанию">DEFAULT ' . adminer_e($col['dflt_value']) . '</span>';
        }
        echo '</span></div>';

        if ($isAuto) {
            echo '<div class="field-readonly">AUTOINCREMENT — значение назначит SQLite</div>';
        } elseif ($readonlyPk) {
            echo '<div class="field-readonly"><span class="mono">' . adminer_e($current === null ? 'NULL' : $current) . '</span> <span class="muted">— первичный ключ не изменяется</span></div>';
        } elseif ($isBlob && !$isNew) {
            $len = $current === null ? 0 : strlen((string) $current);
            echo '<div class="field-readonly">' . adminer_icon('file', 14) . ' BLOB · ' . adminer_format_bytes($len) . ' <span class="muted">— двоичные данные не редактируются</span></div>';
        } elseif ($isLongText) {
            echo '<textarea id="f' . $i . '" name="v' . $i . '" rows="5" data-value-input' . ($isNull ? ' disabled' : '') . '>' . adminer_e($current === null ? '' : $current) . '</textarea>';
        } else {
            echo '<input type="text" id="f' . $i . '" name="v' . $i . '" value="' . adminer_e($current === null ? '' : $current) . '" data-value-input' . ($isNull ? ' disabled' : '') . ($isBlob ? ' placeholder="BLOB"' : '') . ' autocomplete="off">';
        }

        if (!$isAuto && !$readonlyPk) {
            echo '<label class="checkbox null-toggle"><input type="checkbox" name="null' . $i . '" value="1" data-null-toggle' . ($isNull ? ' checked' : '') . '>NULL</label>';
        }
        echo '</div>';
    }
    echo '</div>';

    echo '<div class="form-actions">';
    echo '<button class="btn btn-dark" type="submit">' . adminer_icon('edit', 15) . ($isNew ? 'Добавить запись' : 'Сохранить изменения') . '</button>';
    echo '<a class="btn btn-ghost" href="' . adminer_e(adminer_link(array('table' => $table, 'action' => 'browse'))) . '">Отмена</a>';
    echo '</div>';
    echo '</form></div>';

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Создание таблицы                                                  */
/* ------------------------------------------------------------------ */

function adminer_render_create(array $state)
{
    $values = $state['createValues'];
    if (!is_array($values) || empty($values['columns'])) {
        $values = array(
            'name' => '',
            'columns' => array(
                array('name' => 'id', 'type' => 'INTEGER', 'notnull' => true, 'pk' => true, 'ai' => true, 'default' => ''),
                array('name' => '', 'type' => 'TEXT', 'notnull' => false, 'pk' => false, 'ai' => false, 'default' => ''),
                array('name' => '', 'type' => 'TEXT', 'notnull' => false, 'pk' => false, 'ai' => false, 'default' => ''),
                array('name' => '', 'type' => 'TEXT', 'notnull' => false, 'pk' => false, 'ai' => false, 'default' => ''),
            ),
        );
    }
    while (count($values['columns']) < 3) {
        $values['columns'][] = array('name' => '', 'type' => 'TEXT', 'notnull' => false, 'pk' => false, 'ai' => false, 'default' => '');
    }

    $types = array('TEXT', 'INTEGER', 'REAL', 'NUMERIC', 'BLOB', 'VARCHAR(255)', 'DATETIME');

    adminer_page_start('Создать таблицу');
    $actions = '<a class="btn" href="' . adminer_e(adminer_link(array())) . '">' . adminer_icon('back', 15) . 'На главную</a>';
    adminer_head('Новый объект', 'Создать таблицу', 'Колонки, первичный ключ и автоинкремент', $actions);

    echo '<div class="card form-card">';
    if (!empty($state['createError'])) {
        echo '<div class="alert alert-error">' . adminer_e($state['createError']) . '</div>';
    }
    echo '<form method="post" action="' . adminer_e(adminer_link(array('action' => 'create'))) . '">';
    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
    echo '<input type="hidden" name="op" value="create_table">';

    echo '<div class="field"><div class="field-head"><label for="table-name">Имя таблицы</label></div>';
    echo '<input type="text" id="table-name" name="name" value="' . adminer_e($values['name']) . '" placeholder="например, gallery_items" required pattern="[A-Za-z_][A-Za-z0-9_]*"></div>';

    echo '<div class="card-header create-head"><div><h3>Колонки</h3><p class="card-sub">AUTOINCREMENT доступен только для INTEGER PRIMARY KEY</p></div>';
    echo '<button class="btn btn-sm" type="button" data-add-col>' . adminer_icon('plus', 14) . 'Добавить колонку</button></div>';

    echo '<div class="col-head"><span>Имя</span><span>Тип</span><span>NOT NULL</span><span>PK</span><span>AI</span><span>DEFAULT</span><span></span></div>';
    echo '<div data-col-list data-next="' . count($values['columns']) . '">';
    foreach ($values['columns'] as $i => $col) {
        echo adminer_create_row_html($i, $col, $types);
    }
    echo '</div>';

    echo '<div class="form-actions">';
    echo '<button class="btn btn-dark" type="submit">' . adminer_icon('plus', 15) . 'Создать таблицу</button>';
    echo '<a class="btn btn-ghost" href="' . adminer_e(adminer_link(array())) . '">Отмена</a>';
    echo '</div>';
    echo '</form></div>';

    echo '<template id="col-template">' . adminer_create_row_html('__INDEX__', array('name' => '', 'type' => 'TEXT', 'notnull' => false, 'pk' => false, 'ai' => false, 'default' => ''), $types) . '</template>';

    adminer_page_end();
}

function adminer_create_row_html($index, array $col, array $types)
{
    $i = $index;
    $type = isset($col['type']) ? (string) $col['type'] : 'TEXT';
    $options = array();
    $found = false;
    foreach ($types as $option) {
        $selected = (strcasecmp($option, $type) === 0);
        if ($selected) {
            $found = true;
        }
        $options[] = '<option value="' . adminer_e($option) . '"' . ($selected ? ' selected' : '') . '>' . adminer_e($option) . '</option>';
    }
    if (!$found && $type !== '') {
        array_unshift($options, '<option value="' . adminer_e($type) . '" selected>' . adminer_e($type) . '</option>');
    }

    $html  = '<div class="col-row">';
    $html .= '<input type="text" name="cname[' . $i . ']" value="' . adminer_e(isset($col['name']) ? $col['name'] : '') . '" placeholder="название">';
    $html .= '<select name="ctype[' . $i . ']">' . implode('', $options) . '</select>';
    $html .= '<label class="checkbox"><input type="checkbox" name="cnotnull[' . $i . ']" value="1"' . (!empty($col['notnull']) ? ' checked' : '') . '>NOT NULL</label>';
    $html .= '<label class="checkbox"><input type="checkbox" name="cpk[' . $i . ']" value="1"' . (!empty($col['pk']) ? ' checked' : '') . '>PK</label>';
    $html .= '<label class="checkbox"><input type="checkbox" name="cai[' . $i . ']" value="1"' . (!empty($col['ai']) ? ' checked' : '') . '>AI</label>';
    $html .= '<input type="text" name="cdefault[' . $i . ']" value="' . adminer_e(isset($col['default']) ? $col['default'] : '') . '" placeholder="DEFAULT">';
    $html .= '<button class="icon-btn" type="button" data-remove-row aria-label="Удалить колонку">' . adminer_icon('x', 15) . '</button>';
    $html .= '</div>';
    return $html;
}

/* ------------------------------------------------------------------ */
/*  SQL                                                               */
/* ------------------------------------------------------------------ */

function adminer_render_sql(array $state)
{
    $sql = isset($_POST['sql']) ? (string) $_POST['sql'] : '';
    $result = $state['sqlState'];

    adminer_page_start('SQL-запрос');
    $actions = '<a class="btn" href="' . adminer_e(adminer_link(array())) . '">' . adminer_icon('back', 15) . 'На главную</a>';
    adminer_head('Инструменты', 'Любой SQL-запрос', 'SELECT, INSERT, UPDATE, DELETE, DDL и несколько запросов через ;', $actions);

    echo '<div class="card form-card">';
    echo '<form method="post" action="' . adminer_e(adminer_link(array('action' => 'sql'))) . '">';
    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
    echo '<input type="hidden" name="op" value="run_sql">';
    echo '<textarea class="sql-editor" name="sql" rows="8" placeholder="SELECT * FROM pages LIMIT 20;" data-sql-editor spellcheck="false">' . adminer_e($sql) . '</textarea>';
    echo '<div class="form-actions">';
    echo '<button class="btn btn-dark" type="submit">' . adminer_icon('code', 15) . 'Выполнить</button>';
    echo '<span class="hint">Ctrl+Enter — выполнить. SELECT ограничен ' . ADMINER_SQL_LIMIT . ' строками.</span>';
    echo '</div></form></div>';

    if (is_array($result)) {
        if (!empty($result['error'])) {
            echo '<div class="alert alert-error"><div><b>Ошибка SQL</b><pre class="error-pre">' . adminer_e($result['error']) . '</pre></div></div>';
        } else {
            $duration = isset($result['duration']) ? (float) $result['duration'] : 0;
            $durationText = number_format($duration * 1000, 1, ',', ' ');
            if (!empty($result['columns'])) {
                echo '<div class="card grid-card">';
                echo '<div class="card-header"><div><h3>Результат</h3><p class="card-sub">' . count($result['rows']) . ' ' . adminer_plural(count($result['rows']), 'строка', 'строки', 'строк') . ' · ' . $durationText . ' мс' . (!empty($result['affected']) ? ' · затронуто строк: ' . (int) $result['affected'] : '') . '</p></div></div>';
                if (!empty($result['truncated'])) {
                    echo '<div class="alert alert-info">Показаны первые ' . ADMINER_SQL_LIMIT . ' строк — добавьте LIMIT или уточните WHERE.</div>';
                }
                echo '<div class="table-wrap"><table class="grid"><thead><tr><th class="idx">#</th>';
                foreach ($result['columns'] as $column) {
                    echo '<th>' . adminer_e($column) . '</th>';
                }
                echo '</tr></thead><tbody>';
                $i = 0;
                foreach ($result['rows'] as $row) {
                    $i++;
                    echo '<tr><td class="idx">' . $i . '</td>';
                    foreach ($result['columns'] as $column) {
                        echo '<td>' . adminer_cell(isset($row[$column]) ? $row[$column] : null) . '</td>';
                    }
                    echo '</tr>';
                }
                if (!$result['rows']) {
                    echo '<tr><td class="empty" colspan="' . (count($result['columns']) + 1) . '">Запрос не вернул строк.</td></tr>';
                }
                echo '</tbody></table></div></div>';
            } else {
                echo '<div class="alert alert-success"><span class="alert-icon">' . adminer_icon('database', 18) . '</span><span>Выполнено. Затронуто строк: <b>' . (int) $result['affected'] . '</b> · ' . $durationText . ' мс</span></div>';
            }
        }
    }

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Импорт                                                            */
/* ------------------------------------------------------------------ */

function adminer_render_import(array $state)
{
    $uploadMax = ini_get('upload_max_filesize');
    $postMax = ini_get('post_max_size');

    adminer_page_start('Импорт');
    $actions = '<a class="btn" href="' . adminer_e(adminer_link(array())) . '">' . adminer_icon('back', 15) . 'На главную</a>';
    adminer_head('Инструменты', 'Импорт базы', 'SQL-дамп или файл SQLite · до ' . adminer_format_bytes(ADMINER_IMPORT_LIMIT), $actions);

    if (!empty($state['importError'])) {
        echo '<div class="alert alert-error"><div><b>Импорт не выполнен</b><p>' . adminer_e($state['importError']) . '</p></div></div>';
    }

    echo '<div class="card form-card">';
    echo '<form method="post" action="' . adminer_e(adminer_link(array('action' => 'import'))) . '" enctype="multipart/form-data">';
    echo '<input type="hidden" name="csrf" value="' . adminer_e($GLOBALS['csrf']) . '">';
    echo '<input type="hidden" name="op" value="import">';
    echo '<input type="hidden" name="MAX_FILE_SIZE" value="' . ADMINER_IMPORT_LIMIT . '">';

    echo '<label class="dropzone">';
    echo '<span class="dropzone-icon">' . adminer_icon('upload', 26) . '</span>';
    echo '<span class="dropzone-title">Выберите .sql или .sqlite</span>';
    echo '<span class="dropzone-sub">Дамп Adminer, наш SQL-экспорт или файл SQLite. Файл SQLite полностью заменит текущую базу.</span>';
    echo '<input type="file" name="file" accept=".sql,.sqlite,.db,application/sql,application/vnd.sqlite3" required>';
    echo '</label>';

    echo '<div class="import-options">';
    echo '<label class="checkbox"><input type="checkbox" name="clear" value="1">Очистить существующие таблицы перед SQL-импортом</label>';
    echo '<p class="hint">Для SQL-дампа с BEGIN/COMMIT очистка обычно не нужна. Для файла SQLite база заменяется целиком.</p>';
    echo '</div>';

    echo '<div class="form-actions"><button class="btn btn-dark" type="submit" data-confirm="Начать импорт? Текущие данные могут быть перезаписаны.">' . adminer_icon('upload', 15) . 'Импортировать</button>';
    echo '<a class="btn btn-ghost" href="' . adminer_e(adminer_link(array())) . '">Отмена</a></div>';
    echo '</form></div>';

    echo '<div class="card notes-card"><h3>Ограничения сервера</h3><ul class="notes-list">';
    echo '<li>upload_max_filesize: <span class="mono">' . adminer_e((string) $uploadMax) . '</span></li>';
    echo '<li>post_max_size: <span class="mono">' . adminer_e((string) $postMax) . '</span></li>';
    echo '<li>Ограничение adminer.php: <span class="mono">' . adminer_format_bytes(ADMINER_IMPORT_LIMIT) . '</span></li>';
    echo '<li>Перед импортом сделайте резервную копию — экспорт SQL или файла базы.</li>';
    echo '</ul></div>';

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Экспорт                                                           */
/* ------------------------------------------------------------------ */

function adminer_render_export()
{
    global $tables;

    adminer_page_start('Экспорт');
    $actions = '<a class="btn" href="' . adminer_e(adminer_link(array())) . '">' . adminer_icon('back', 15) . 'На главную</a>';
    adminer_head('Инструменты', 'Экспорт базы', 'SQL-дамп, CSV по таблице или копия db.sqlite', $actions);

    $dbSize = is_file(ADMINER_DB_PATH) ? filesize(ADMINER_DB_PATH) : 0;

    echo '<div class="cards-2">';
    echo '<div class="card export-card">';
    echo '<div class="card-icon">' . adminer_icon('code', 18) . '</div>';
    echo '<h3>SQL-дамп</h3>';
    echo '<p>Структура и данные всех таблиц, индексы, представления и триггеры. Подходит для переноса.</p>';
    echo '<div class="card-actions">';
    echo '<a class="btn btn-dark" href="' . adminer_e(adminer_link(array('download' => 'sql'))) . '">' . adminer_icon('download', 15) . 'Скачать SQL</a>';
    echo '<a class="btn" href="' . adminer_e(adminer_link(array('download' => 'schema'))) . '">Только структура</a>';
    echo '</div></div>';

    echo '<div class="card export-card">';
    echo '<div class="card-icon">' . adminer_icon('database', 18) . '</div>';
    echo '<h3>Файл базы</h3>';
    echo '<p>Точная копия <span class="mono">db.sqlite</span> — самый быстрый способ сделать полный бэкап.</p>';
    echo '<p class="export-meta">Размер: <b>' . adminer_format_bytes($dbSize) . '</b></p>';
    echo '<div class="card-actions"><a class="btn btn-dark" href="' . adminer_e(adminer_link(array('download' => 'file'))) . '">' . adminer_icon('download', 15) . 'Скачать db.sqlite</a></div>';
    echo '</div>';
    echo '</div>';

    echo '<div class="card">';
    echo '<div class="card-header"><div><h3>По таблицам</h3><p class="card-sub">CSV с разделителем ; и SQL только по этой таблице</p></div></div>';
    if (!$tables) {
        echo '<p class="muted">В базе нет таблиц.</p>';
    } else {
        echo '<div class="export-list">';
        foreach ($tables as $item) {
            echo '<div class="export-row">';
            echo '<span class="export-name">' . adminer_icon($item['type'] === 'view' ? 'view' : 'table', 15) . '<span>' . adminer_e($item['name']) . '</span>';
            if ($item['count'] !== null) {
                echo '<span class="count">' . number_format((int) $item['count'], 0, ',', ' ') . '</span>';
            }
            echo '</span>';
            echo '<span class="export-actions">';
            echo '<a class="btn btn-sm" href="' . adminer_e(adminer_link(array('download' => 'csv', 'table' => $item['name']))) . '">CSV</a>';
            echo '<a class="btn btn-sm" href="' . adminer_e(adminer_link(array('download' => 'sql', 'table' => $item['name']))) . '">SQL</a>';
            echo '</span></div>';
        }
        echo '</div>';
    }
    echo '</div>';

    adminer_page_end();
}

/* ------------------------------------------------------------------ */
/*  Нет базы                                                          */
/* ------------------------------------------------------------------ */

function adminer_render_missing_db($error)
{
    http_response_code(500);
    $install = is_file(ADMINER_BASE_DIR . '/install.php');
    echo '<!doctype html><html lang="ru"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<meta name="robots" content="noindex, nofollow">';
    echo '<title>База данных не найдена — adminer</title>';
    echo '<style>' . adminer_css() . '</style></head><body class="setup-body">';
    echo '<main class="setup-card">';
    echo '<div class="brand setup-brand"><span class="brand-mark">u</span><span class="brand-text"><b>userCMS</b><small>SQLite adminer</small></span></div>';
    echo '<h1>База данных не найдена</h1>';
    echo '<p class="lead">' . adminer_e($error) . '</p>';
    echo '<div class="setup-path"><span class="muted">Ожидаемый файл:</span><br><span class="mono">' . adminer_e(ADMINER_DB_PATH) . '</span></div>';
    echo '<ol class="setup-steps">';
    echo '<li>Установите userCMS — откройте <span class="mono">install.php</span> и заполните данные.</li>';
    echo '<li>Либо положите готовый <span class="mono">db.sqlite</span> рядом с <span class="mono">adminer.php</span> и <span class="mono">config.ini</span>.</li>';
    echo '<li>Проверьте права на запись в папку сайта.</li>';
    echo '</ol>';
    if ($install) {
        echo '<a class="btn btn-dark" href="install.php">Перейти к установке</a>';
    }
    echo '</main></body></html>';
}

/* ------------------------------------------------------------------ */
/*  Фатальная ошибка                                                  */
/* ------------------------------------------------------------------ */

function adminer_render_fatal(Throwable $e)
{
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ru"><head><meta charset="utf-8"><title>Ошибка — adminer</title><style>' . adminer_css() . '</style></head><body class="setup-body">';
    }
    echo '<main class="setup-card"><h1>Ошибка</h1>';
    echo '<p class="lead">' . adminer_e($e->getMessage()) . '</p>';
    echo '<p class="muted">Файл: ' . adminer_e(basename($e->getFile())) . ':' . (int) $e->getLine() . '</p>';
    echo '<a class="btn" href="' . adminer_e(adminer_self_url()) . '">На главную</a></main>';
    if (!headers_sent()) {
        echo '</body></html>';
    }
}

/* ------------------------------------------------------------------ */
/*  Маршрутизация                                                     */
/* ------------------------------------------------------------------ */

try {
    switch ($action) {
        case 'browse':
            adminer_render_browse($pdo, $meta);
            break;
        case 'structure':
            adminer_render_structure($pdo, $meta);
            break;
        case 'edit':
            adminer_render_form($pdo, $meta, false, $state);
            break;
        case 'new':
            adminer_render_form($pdo, $meta, true, $state);
            break;
        case 'sql':
            adminer_render_sql($state);
            break;
        case 'create':
            adminer_render_create($state);
            break;
        case 'import':
            adminer_render_import($state);
            break;
        case 'export':
            adminer_render_export();
            break;
        case 'home':
        default:
            adminer_render_home();
            break;
    }
} catch (Throwable $e) {
    adminer_render_fatal($e);
}

/* ------------------------------------------------------------------ */
/*  Стили                                                             */
/* ------------------------------------------------------------------ */

function adminer_css()
{
    return <<<'CSS'
:root {
    --bg: #f1f2f4;
    --surface: #ffffff;
    --surface-2: #fafbfc;
    --line: #e4e6ea;
    --line-strong: #cfd3da;
    --text: #16181d;
    --muted: #6b7280;
    --dark: #111318;
    --dark-2: #24272e;
    --danger: #b42318;
    --danger-bg: #fef3f2;
    --success: #067647;
    --success-bg: #ecfdf3;
    --radius: 20px;
    --radius-sm: 10px;
    --shadow: 0 1px 2px rgba(16, 24, 40, .04), 0 10px 28px rgba(16, 24, 40, .05);
    --mono: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace;
    --sans: "Inter", "Segoe UI", system-ui, -apple-system, "Helvetica Neue", Arial, sans-serif;
}

* { box-sizing: border-box; }
[hidden] { display: none !important; }

html, body { min-height: 100%; }

body {
    margin: 0;
    background:
        radial-gradient(1100px 520px at 18% -12%, #ffffff 0%, rgba(255, 255, 255, 0) 62%),
        var(--bg);
    color: var(--text);
    font-family: var(--sans);
    font-size: 14px;
    line-height: 1.48;
    -webkit-font-smoothing: antialiased;
}

a { color: inherit; }
button, input, select, textarea { font-family: inherit; }

::selection { background: #dfe3ea; }

.icon { flex: 0 0 auto; display: block; }

.mono { font-family: var(--mono); font-size: 12.5px; }
.muted { color: var(--muted); }
.hint { color: var(--muted); font-size: 12px; }

.visually-hidden {
    position: absolute !important;
    width: 1px; height: 1px;
    padding: 0; margin: -1px;
    overflow: hidden; clip: rect(0 0 0 0);
    white-space: nowrap; border: 0;
}

/* ---------- каркас ---------- */

.layout { display: flex; min-height: 100vh; }

.sidebar {
    width: 270px;
    flex: 0 0 270px;
    height: 100vh;
    position: sticky;
    top: 0;
    display: flex;
    flex-direction: column;
    padding: 22px 14px 16px;
    background: rgba(250, 250, 251, .92);
    border-right: 1px solid var(--line);
    overflow-y: auto;
    z-index: 30;
    backdrop-filter: blur(8px);
}

.main {
    flex: 1;
    min-width: 0;
    padding: 26px 34px 72px;
    max-width: 1600px;
}

@media (min-width: 1025px) {
    html.sidebar-collapsed .sidebar { display: none; }
    .topbar .sidebar-toggle { display: none; }
    html.sidebar-collapsed .topbar .sidebar-toggle { display: inline-flex; margin-top: -3px; }
}

.brand-row { display: flex; align-items: center; gap: 8px; padding: 0 6px 18px; }
.brand {
    display: flex; align-items: center; gap: 10px;
    text-decoration: none; min-width: 0;
}
.brand-mark {
    width: 34px; height: 34px;
    display: inline-flex; align-items: center; justify-content: center;
    border-radius: 10px;
    background: var(--dark);
    color: #fff;
    font-weight: 700;
    font-size: 19px;
    letter-spacing: -.03em;
    box-shadow: 0 4px 12px rgba(17, 19, 24, .18);
}
.brand-text { display: flex; flex-direction: column; line-height: 1.15; min-width: 0; }
.brand-text b { font-size: 14px; font-weight: 650; letter-spacing: -.01em; }
.brand-text small { font-size: 10.5px; color: var(--muted); letter-spacing: .02em; }

.sidebar-close { margin-left: auto; display: inline-flex; }

.side-search {
    display: flex; align-items: center; gap: 8px;
    margin: 0 2px 16px;
    padding: 0 11px;
    height: 36px;
    border: 1px solid var(--line);
    border-radius: 10px;
    background: #fff;
    color: var(--muted);
    transition: border-color .15s, box-shadow .15s;
}
.side-search:focus-within { border-color: var(--line-strong); box-shadow: 0 0 0 3px rgba(17, 19, 24, .06); }
.side-search input {
    border: 0; outline: 0; padding: 0; height: 32px;
    background: transparent; width: 100%;
    font-size: 13px; color: var(--text);
}

.side-label {
    display: flex; align-items: center; justify-content: space-between;
    padding: 0 10px 6px;
    font-size: 10.5px; font-weight: 600;
    letter-spacing: .13em; text-transform: uppercase;
    color: #8b929e;
}
.side-label span { letter-spacing: 0; color: var(--muted); }

.table-list { display: flex; flex-direction: column; gap: 1px; }
.table-item {
    display: flex; align-items: center; gap: 8px;
    padding: 7px 10px;
    border-radius: 9px;
    text-decoration: none;
    color: #34383f;
    font-size: 13px;
    min-width: 0;
    transition: background .12s, color .12s;
}
.table-item:hover { background: #eef0f3; }
.table-item.is-active { background: var(--dark); color: #fff; }
.table-item.is-active .count { background: rgba(255, 255, 255, .14); border-color: transparent; color: #fff; }
.table-icon { color: #9aa1ac; display: flex; }
.table-item.is-active .table-icon { color: rgba(255, 255, 255, .7); }
.table-name {
    flex: 1; min-width: 0;
    overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
}
.count {
    margin-left: auto;
    flex: 0 0 auto;
    min-width: 22px;
    padding: 1px 6px;
    border: 1px solid var(--line);
    border-radius: 999px;
    background: #fff;
    color: var(--muted);
    font-size: 10.5px;
    font-variant-numeric: tabular-nums;
    text-align: center;
    line-height: 16px;
}
.count-loading { color: #a6adb8; }
.count-error { color: var(--danger); }

.side-empty { padding: 6px 10px; margin: 0; color: var(--muted); font-size: 12px; }

.side-nav { margin-top: 18px; padding-top: 12px; border-top: 1px solid var(--line); }
.side-action {
    display: flex; align-items: center; gap: 9px;
    padding: 7px 10px;
    border-radius: 9px;
    text-decoration: none;
    color: #34383f;
    font-size: 13px;
    transition: background .12s;
}
.side-action:hover { background: #eef0f3; }
.side-action.is-active { background: #eceef1; font-weight: 600; }
.side-action .icon { color: #8b929e; }

.sidebar-footer {
    margin-top: auto;
    padding: 16px 8px 2px;
    border-top: 1px solid var(--line);
    color: var(--muted);
    font-size: 11px;
}
.db-file {
    display: flex; align-items: center; gap: 6px;
    text-decoration: none;
    color: #4b5058;
    margin-bottom: 7px;
}
.db-file:hover { color: var(--text); }
.db-file .icon { color: #9aa1ac; }
.db-size { margin-left: auto; font-variant-numeric: tabular-nums; }
.db-meta { display: flex; justify-content: space-between; font-size: 10.5px; color: #9aa1ac; }
.site-link {
    display: inline-block; margin-top: 9px;
    text-decoration: none; color: #4b5058; font-size: 11px;
}
.site-link:hover { color: var(--text); }

.sidebar-backdrop { display: none; }

/* ---------- шапка ---------- */

.topbar {
    display: flex; align-items: flex-start; justify-content: space-between;
    gap: 18px;
    margin: 0 0 22px;
}
.topbar-main { display: flex; align-items: flex-start; gap: 10px; min-width: 0; }
.topbar-text { min-width: 0; }
.eyebrow {
    margin: 0 0 5px;
    font-size: 10.5px; font-weight: 600;
    text-transform: uppercase; letter-spacing: .15em;
    color: #8b929e;
}
h1 {
    margin: 0;
    font-size: 25px;
    line-height: 1.15;
    font-weight: 650;
    letter-spacing: -.025em;
    word-break: break-word;
}
.sub { margin: 6px 0 0; color: var(--muted); font-size: 12.5px; }
.topbar-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; }
.sidebar-toggle { display: none; }

/* ---------- кнопки ---------- */

.btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 7px;
    height: 36px;
    padding: 0 14px;
    border: 1px solid var(--line);
    border-radius: 10px;
    background: #fff;
    color: var(--text);
    font: inherit;
    font-size: 12.5px;
    font-weight: 600;
    letter-spacing: .005em;
    text-decoration: none;
    cursor: pointer;
    white-space: nowrap;
    transition: border-color .15s, box-shadow .15s, transform .15s, background .15s;
}
.btn:hover { border-color: var(--line-strong); box-shadow: 0 2px 8px rgba(16, 24, 40, .06); }
.btn:active { transform: translateY(1px); box-shadow: none; }
.btn-dark { background: var(--dark); border-color: var(--dark); color: #fff; }
.btn-dark:hover { background: var(--dark-2); border-color: var(--dark-2); }
.btn-ghost { background: transparent; border-color: transparent; color: var(--muted); }
.btn-ghost:hover { background: #eceef1; border-color: transparent; color: var(--text); box-shadow: none; }
.btn-danger { color: var(--danger); border-color: #efc9c5; background: #fff; }
.btn-danger:hover { background: var(--danger-bg); border-color: #e4a9a3; box-shadow: none; }
.btn-sm { height: 30px; padding: 0 10px; font-size: 12px; border-radius: 8px; }

.icon-btn {
    display: inline-flex; align-items: center; justify-content: center;
    width: 32px; height: 32px;
    padding: 0;
    border: 1px solid transparent;
    border-radius: 8px;
    background: transparent;
    color: var(--muted);
    cursor: pointer;
    transition: background .12s, color .12s;
}
.icon-btn:hover { background: #eceef1; color: var(--text); }
.icon-btn-danger:hover { background: var(--danger-bg); color: var(--danger); }

/* ---------- карточки ---------- */

.card {
    background: var(--surface);
    border: 1px solid var(--line);
    border-radius: var(--radius);
    box-shadow: var(--shadow);
    padding: 20px 22px;
    margin-bottom: 18px;
}
.card-header {
    display: flex; align-items: flex-start; justify-content: space-between;
    gap: 14px;
    margin-bottom: 14px;
}
.card-header h3 { margin: 0; font-size: 15px; font-weight: 650; letter-spacing: -.01em; }
.card h3 { margin: 0 0 8px; font-size: 15px; font-weight: 650; letter-spacing: -.01em; }
.card-sub { margin: 4px 0 0; color: var(--muted); font-size: 12px; }
.card p { margin: 0 0 10px; color: #4b5058; font-size: 13px; }
.card p:last-child { margin-bottom: 0; }
.card-icon {
    width: 38px; height: 38px;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid var(--line);
    border-radius: 11px;
    background: var(--surface-2);
    color: #454a52;
    margin-bottom: 14px;
}
.card-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 16px; }
.separator { border: 0; border-top: 1px solid var(--line); margin: 18px 0; }
.subhead { margin: 0 0 10px; font-size: 12.5px; font-weight: 650; letter-spacing: .01em; }
.danger-title { color: var(--danger); }
.danger-zone {
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px; flex-wrap: wrap;
    padding: 14px;
    border: 1px solid #f2d6d2;
    border-radius: 14px;
    background: #fffafa;
}

/* ---------- главная ---------- */

.hero {
    position: relative;
    padding: 38px 36px 30px;
    margin-bottom: 18px;
    border: 1px solid var(--line);
    border-radius: 26px;
    background: linear-gradient(180deg, #ffffff 0%, #fbfcfd 100%);
    box-shadow: var(--shadow);
    overflow: hidden;
}
.hero::after {
    content: "";
    position: absolute;
    right: -120px; top: -160px;
    width: 360px; height: 360px;
    border-radius: 50%;
    background: radial-gradient(circle at 40% 40%, #f0f2f5 0%, rgba(240, 242, 245, 0) 70%);
    pointer-events: none;
}
.hero h2 {
    margin: 0 0 10px;
    font-size: 34px;
    line-height: 1.1;
    font-weight: 650;
    letter-spacing: -.035em;
}
.lead { max-width: 580px; margin: 0; color: var(--muted); font-size: 14.5px; }
.hero-actions { display: flex; flex-wrap: wrap; gap: 9px; margin-top: 24px; position: relative; z-index: 1; }
.stats {
    display: flex; flex-wrap: wrap; gap: 32px;
    margin-top: 30px; padding-top: 20px;
    border-top: 1px solid var(--line);
    position: relative; z-index: 1;
}
.stat b { display: block; font-size: 19px; font-weight: 650; letter-spacing: -.02em; }
.stat span { font-size: 10.5px; text-transform: uppercase; letter-spacing: .12em; color: #8b929e; }

.home-grid { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 18px; }
.home-card { margin: 0; }
.home-card p { margin: 0; color: var(--muted); font-size: 12.5px; }

/* ---------- уведомления ---------- */

.flash-stack { margin-bottom: 16px; }
.alert {
    display: flex; gap: 10px; align-items: flex-start;
    padding: 11px 14px;
    margin-bottom: 12px;
    border: 1px solid var(--line);
    border-radius: 12px;
    background: #fff;
    font-size: 13px;
}
.alert:last-child { margin-bottom: 0; }
.alert-error { border-color: #f1c8c3; background: var(--danger-bg); color: #7a1c13; }
.alert-success { border-color: #b4e3c8; background: var(--success-bg); color: #04543a; }
.alert-info { border-color: #dde1e7; background: #f8fafc; color: #3c424b; }
.alert-icon { display: flex; margin-top: 1px; }
.alert p { margin: 4px 0 0; }
.alert ul { margin: 6px 0 0; padding-left: 18px; }
.alert pre { margin: 6px 0 0; }
.error-pre {
    font-family: var(--mono);
    font-size: 12px;
    white-space: pre-wrap;
    word-break: break-word;
}

/* ---------- фильтр ---------- */

.filter-card { padding: 14px 16px; }
.filter-bar { display: flex; align-items: center; gap: 9px; flex-wrap: wrap; }
.filter-bar select { width: auto; min-width: 130px; }
.search-field {
    position: relative;
    display: flex; align-items: center; gap: 8px;
    flex: 1 1 240px;
    min-width: 200px;
    padding: 0 11px;
    border: 1px solid var(--line);
    border-radius: 10px;
    background: #fff;
    color: var(--muted);
}
.search-field:focus-within { border-color: var(--line-strong); box-shadow: 0 0 0 3px rgba(17, 19, 24, .06); }
.search-field input {
    border: 0; outline: 0; padding: 0;
    height: 36px; width: 100%;
    background: transparent;
    font-size: 13px;
    color: var(--text);
}

/* ---------- формы ---------- */

input[type="text"],
input[type="search"],
input[type="password"],
input[type="number"],
input[type="email"],
select,
textarea {
    width: 100%;
    border: 1px solid var(--line);
    border-radius: 10px;
    background: #fff;
    color: var(--text);
    padding: 9px 11px;
    font: inherit;
    font-size: 13px;
    outline: 0;
    transition: border-color .15s, box-shadow .15s;
}
input[type="text"]:focus,
input[type="search"]:focus,
input[type="password"]:focus,
input[type="number"]:focus,
input[type="email"]:focus,
select:focus,
textarea:focus {
    border-color: #b9bfc9;
    box-shadow: 0 0 0 3px rgba(17, 19, 24, .07);
}
textarea { resize: vertical; min-height: 90px; }
input.is-disabled, textarea.is-disabled { background: #f6f7f9; color: #9aa1ac; }

.checkbox {
    display: inline-flex; align-items: center; gap: 7px;
    font-size: 12px; color: #4b5058;
    cursor: pointer; user-select: none;
    white-space: nowrap;
}
.checkbox input {
    width: 14px; height: 14px;
    margin: 0;
    accent-color: var(--dark);
    cursor: pointer;
}

.field { margin-bottom: 18px; min-width: 0; }
.field-wide { grid-column: 1 / -1; }
.field-head { display: flex; align-items: center; gap: 8px; margin-bottom: 7px; flex-wrap: wrap; }
.field-head label { font-size: 12.5px; font-weight: 650; letter-spacing: .005em; }
.field-flags { display: flex; align-items: center; gap: 5px; margin-left: auto; flex-wrap: wrap; }
.field-readonly {
    display: flex; align-items: center; gap: 6px;
    padding: 9px 11px;
    border: 1px dashed var(--line-strong);
    border-radius: 10px;
    background: var(--surface-2);
    color: #6f7680;
    font-size: 12px;
    min-height: 38px;
}
.null-toggle { margin-top: 6px; }
.form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0 20px; }
.form-actions {
    display: flex; align-items: center; gap: 9px; flex-wrap: wrap;
    margin-top: 8px; padding-top: 16px;
    border-top: 1px solid var(--line);
}
.form-actions .hint { margin-left: auto; }
.record-form .form-grid { margin-bottom: 2px; }

.badge {
    display: inline-flex; align-items: center;
    height: 19px;
    padding: 0 6px;
    border: 1px solid var(--line);
    border-radius: 6px;
    background: var(--surface-2);
    color: #6b7280;
    font-size: 9.5px;
    font-weight: 650;
    letter-spacing: .05em;
    text-transform: uppercase;
    white-space: nowrap;
}
.pk-badge {
    display: inline-flex; align-items: center;
    height: 19px;
    padding: 0 6px;
    border: 1px solid #d4d8df;
    border-radius: 6px;
    background: #eef0f3;
    color: #34383f;
    font-size: 9.5px;
    font-weight: 700;
    letter-spacing: .05em;
}
.pk-auto { background: var(--dark); border-color: var(--dark); color: #fff; }

/* ---------- таблицы ---------- */

.grid-card { padding: 0; overflow: hidden; }
.grid-toolbar {
    display: flex; align-items: center; gap: 9px; flex-wrap: wrap;
    padding: 12px 16px;
    border-bottom: 1px solid var(--line);
    background: #fff;
}
.sel-count { font-size: 12px; color: var(--muted); margin-right: 4px; }
.sel-count b { color: var(--text); font-variant-numeric: tabular-nums; }
.toolbar-spacer { flex: 1; }
.grid-toolbar .hint { margin-left: auto; }

.table-wrap { width: 100%; overflow: auto; }
.table-scroll-top {
    display: none;
    width: 100%;
    height: 16px;
    overflow-x: auto;
    overflow-y: hidden;
    background: #fafbfc;
    scrollbar-width: thin;
}
.table-scroll-top.is-visible { display: block; }
.table-scroll-top > div { height: 1px; }
.table-scroll-top::-webkit-scrollbar { height: 12px; }
.table-scroll-top::-webkit-scrollbar-track { background: #f1f3f6; }
.table-scroll-top::-webkit-scrollbar-thumb {
    background: #c5cbd6;
    border: 2px solid #f1f3f6;
    border-radius: 999px;
}
.table-scroll-top::-webkit-scrollbar-thumb:hover { background: #9fa8b7; }
table.grid {
    width: 100%;
    border-collapse: separate;
    border-spacing: 0;
    font-size: 12.5px;
}
table.grid th {
    position: sticky; top: 0; z-index: 1;
    padding: 9px 12px;
    background: #fafbfc;
    border-bottom: 1px solid var(--line);
    color: #6b7280;
    font-size: 10.5px;
    font-weight: 650;
    letter-spacing: .06em;
    text-transform: uppercase;
    text-align: left;
    white-space: nowrap;
}
.th-name { display: inline-flex; align-items: center; gap: 5px; }
.col-type {
    display: block;
    margin-top: 2px;
    color: #a0a6b0;
    font-size: 9.5px;
    font-weight: 500;
    letter-spacing: .04em;
}
table.grid th.sortable { padding: 0; }
.th-sort {
    display: flex;
    flex-direction: column;
    align-items: flex-start;
    width: 100%;
    padding: 9px 12px;
    box-sizing: border-box;
    color: inherit;
    text-decoration: none;
    cursor: pointer;
    transition: background .12s, color .12s;
}
.th-sort:hover { background: #f1f3f6; color: var(--text); }
.th-sort:focus-visible { outline: 2px solid rgba(17, 19, 24, .4); outline-offset: -2px; }
.th-sort .sort-arrow {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 12px;
    margin-left: 2px;
    font-size: 10px;
    line-height: 1;
    color: #a0a6b0;
    opacity: .35;
    transition: opacity .12s, color .12s;
}
.th-sort:hover .sort-arrow { opacity: .8; }
.th-sort.is-sorted { color: var(--text); }
.th-sort.is-sorted .sort-arrow { opacity: 1; color: var(--text); }
table.grid td {
    padding: 9px 12px;
    border-bottom: 1px solid #eff1f4;
    vertical-align: top;
    max-width: 340px;
}
table.grid tbody tr:last-child td { border-bottom: 0; }
table.grid tbody tr:hover td { background: #fafbfc; }
table.grid .check { width: 38px; }
table.grid .idx {
    width: 48px;
    color: #a0a6b0;
    font-variant-numeric: tabular-nums;
    font-size: 11.5px;
    text-align: right;
}
table.grid .actions { text-align: right; white-space: nowrap; width: 1%; }
table.grid .actions .btn { vertical-align: middle; }
table.grid .actions .icon-btn { vertical-align: middle; margin-left: 2px; }
table.grid .empty {
    padding: 42px 18px;
    text-align: center;
    color: var(--muted);
    font-size: 13px;
}
.grid-compact td, .grid-compact th { padding: 8px 11px; }
.grid-compact td { font-size: 12.5px; }

.cell-text {
    display: block;
    max-width: 300px;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.cell-more { color: #a0a6b0; }
.cell-null { color: #a0a6b0; font-style: italic; font-size: 12px; }
.cell-num { font-variant-numeric: tabular-nums; }
.cell-blob { color: #6b7280; font-family: var(--mono); font-size: 11px; }

.grid-footer {
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px; flex-wrap: wrap;
    padding: 12px 16px;
    border-top: 1px solid var(--line);
    background: #fff;
}
.footer-info { font-size: 12px; color: var(--muted); }
.footer-info b { color: var(--text); font-variant-numeric: tabular-nums; }
.footer-controls { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }

.pager { display: inline-flex; align-items: center; gap: 4px; flex-wrap: wrap; }
.pager a, .pager > span {
    display: inline-flex; align-items: center; justify-content: center;
    min-width: 30px; height: 30px;
    padding: 0 8px;
    border: 1px solid var(--line);
    border-radius: 8px;
    background: #fff;
    color: var(--text);
    font-size: 12px;
    text-decoration: none;
    font-variant-numeric: tabular-nums;
}
.pager a:hover { border-color: var(--line-strong); }
.pager .current { background: var(--dark); border-color: var(--dark); color: #fff; }
.pager .is-disabled { color: #c3c8d0; background: #fafbfc; }
.pager .pager-gap { border: 0; background: transparent; color: #a0a6b0; min-width: 18px; }

.hidden-form { display: none; }

/* ---------- структура ---------- */

.index-list { display: flex; flex-direction: column; }
.index-row {
    display: flex; align-items: center; justify-content: space-between;
    gap: 14px;
    padding: 10px 0;
    border-bottom: 1px solid #eff1f4;
}
.index-row:last-child { border-bottom: 0; }
.index-main { min-width: 0; }
.index-cols { margin-top: 2px; color: var(--muted); font-size: 11.5px; }
.inline-form { margin: 0; }
.inline-fields { display: flex; align-items: center; gap: 9px; flex-wrap: wrap; }
.inline-fields input[type="text"] { flex: 1 1 170px; width: auto; }
.inline-fields select { flex: 0 0 130px; width: auto; }

.sql-box {
    margin: 0;
    padding: 15px 16px;
    border: 1px solid var(--line);
    border-radius: 12px;
    background: var(--surface-2);
    color: #34383f;
    font-family: var(--mono);
    font-size: 12px;
    line-height: 1.55;
    white-space: pre-wrap;
    word-break: break-word;
    overflow-x: auto;
}

/* ---------- SQL ---------- */

.sql-editor {
    min-height: 150px;
    font-family: var(--mono);
    font-size: 12.5px;
    line-height: 1.55;
    tab-size: 4;
}

/* ---------- создание таблицы ---------- */

.create-head { margin: 18px 0 12px; }
.col-head, .col-row {
    display: grid;
    grid-template-columns: minmax(120px, 1.35fr) minmax(110px, 1fr) 78px 44px 40px minmax(120px, 1fr) 34px;
    gap: 8px;
    align-items: center;
}
.col-head {
    padding: 0 6px 5px;
    color: #8b929e;
    font-size: 9.5px;
    font-weight: 650;
    letter-spacing: .08em;
    text-transform: uppercase;
}
.col-row {
    padding: 7px 6px;
    border-bottom: 1px dashed var(--line);
}
.col-row:last-child { border-bottom: 0; }
.col-row .checkbox { font-size: 11px; }
.col-row .icon-btn { width: 30px; height: 30px; }

/* ---------- импорт / экспорт ---------- */

.dropzone {
    position: relative;
    display: flex; flex-direction: column; align-items: center;
    gap: 5px;
    padding: 34px 24px;
    border: 1.5px dashed var(--line-strong);
    border-radius: 16px;
    background: var(--surface-2);
    text-align: center;
    cursor: pointer;
    transition: border-color .15s, background .15s;
}
.dropzone:hover { border-color: #aab1bc; background: #f6f8fa; }
.dropzone-icon {
    width: 52px; height: 52px;
    display: inline-flex; align-items: center; justify-content: center;
    border: 1px solid var(--line);
    border-radius: 14px;
    background: #fff;
    color: #454a52;
    margin-bottom: 6px;
}
.dropzone-title { font-size: 14px; font-weight: 650; }
.dropzone-sub { max-width: 460px; color: var(--muted); font-size: 12px; }
.dropzone input[type="file"] {
    position: absolute;
    inset: 0;
    width: 100%; height: 100%;
    opacity: 0;
    cursor: pointer;
}
.import-options { margin-top: 16px; }
.import-options .hint { margin: 6px 0 0; }
.notes-card h3 { margin-bottom: 10px; }
.notes-list { margin: 0; padding-left: 18px; color: #4b5058; font-size: 12.5px; }
.notes-list li { margin-bottom: 5px; }

.cards-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
.export-card { margin-bottom: 18px; }
.export-meta { font-size: 12px; color: var(--muted); }
.export-list { display: flex; flex-direction: column; }
.export-row {
    display: flex; align-items: center; justify-content: space-between;
    gap: 12px;
    padding: 9px 0;
    border-bottom: 1px solid #eff1f4;
}
.export-row:last-child { border-bottom: 0; }
.export-name { display: flex; align-items: center; gap: 8px; min-width: 0; font-size: 13px; }
.export-name .icon { color: #9aa1ac; }
.export-name .count { margin-left: 4px; }
.export-actions { display: flex; gap: 5px; }

/* ---------- служебные страницы ---------- */

.setup-body {
    display: flex; align-items: center; justify-content: center;
    min-height: 100vh;
    padding: 28px;
}
.setup-card {
    width: 100%; max-width: 560px;
    padding: 34px;
    border: 1px solid var(--line);
    border-radius: 24px;
    background: #fff;
    box-shadow: var(--shadow);
}
.setup-brand { padding: 0 0 20px; }
.setup-card h1 { font-size: 23px; margin-bottom: 10px; }
.setup-card .lead { font-size: 13.5px; margin-bottom: 18px; }
.setup-path {
    padding: 12px 14px;
    margin-bottom: 18px;
    border: 1px solid var(--line);
    border-radius: 12px;
    background: var(--surface-2);
    font-size: 12px;
    word-break: break-all;
}
.setup-steps { margin: 0 0 22px; padding-left: 20px; color: #4b5058; font-size: 12.5px; }
.setup-steps li { margin-bottom: 7px; }

/* ---------- адаптив ---------- */

@media (max-width: 1200px) {
    .home-grid { grid-template-columns: 1fr 1fr; }
    .hero h2 { font-size: 30px; }
}

@media (max-width: 1024px) {
    .sidebar {
        position: fixed;
        left: 0; top: 0;
        transform: translateX(-102%);
        transition: transform .2s ease;
        box-shadow: 0 20px 60px rgba(16, 24, 40, .18);
        background: #fafafb;
    }
    body.sidebar-open .sidebar { transform: translateX(0); }
    .sidebar-backdrop {
        display: block;
        position: fixed; inset: 0;
        background: rgba(17, 19, 24, .35);
        opacity: 0; pointer-events: none;
        transition: opacity .2s;
        z-index: 25;
    }
    body.sidebar-open .sidebar-backdrop { opacity: 1; pointer-events: auto; }
    .sidebar-close { display: inline-flex; }
    .sidebar-toggle { display: inline-flex; margin-top: -3px; }
    .main { padding: 18px 18px 56px; }
    .topbar { flex-direction: column; align-items: stretch; }
    .topbar-actions { justify-content: flex-start; }
    .form-grid { grid-template-columns: 1fr; }
    .field-wide { grid-column: auto; }
    .cards-2, .home-grid { grid-template-columns: 1fr; }
    .hero { padding: 28px 22px 24px; border-radius: 22px; }
    .hero h2 { font-size: 27px; }
    .stats { gap: 22px; }
    .filter-bar select { flex: 1 1 130px; }
    .grid-toolbar .hint { display: none; }
    .col-head { display: none; }
    .col-row { grid-template-columns: 1fr 1fr; }
    .col-row .checkbox { justify-self: start; }
    .col-row .icon-btn { justify-self: end; }
    .danger-zone { align-items: flex-start; flex-direction: column; }
}

@media (max-width: 640px) {
    h1 { font-size: 21px; }
    .card { padding: 16px; border-radius: 16px; }
    .hero { padding: 22px 18px; }
    .hero h2 { font-size: 23px; }
    .hero-actions .btn { flex: 1 1 auto; }
    .stats { gap: 16px; }
    .stat b { font-size: 17px; }
    .grid-toolbar { padding: 10px 12px; }
    .grid-footer { padding: 10px 12px; }
    table.grid td, table.grid th { padding: 8px 9px; }
    table.grid th.sortable { padding: 0; }
    .th-sort { padding: 8px 9px; }
    .cell-text { max-width: 190px; }
    .setup-card { padding: 24px 20px; }
    .pager a, .pager > span { min-width: 27px; height: 27px; font-size: 11px; }
}

@media (prefers-reduced-motion: reduce) {
    * { transition: none !important; }
}

:focus-visible {
    outline: 2px solid #111318;
    outline-offset: 2px;
}
CSS;
}

/* ------------------------------------------------------------------ */
/*  Скрипты                                                           */
/* ------------------------------------------------------------------ */

function adminer_js()
{
    return <<<'JS'
(function () {
    'use strict';

    function formatNumber(n) {
        return String(n).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    }

    /* Ленивый подсчёт записей в сайдбаре */
    var counters = Array.prototype.slice.call(document.querySelectorAll('[data-count-url]'));
    if (counters.length) {
        var index = 0;
        var loadNext = function () {
            if (index >= counters.length) { return; }
            var el = counters[index++];
            fetch(el.getAttribute('data-count-url'), {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            }).then(function (response) {
                return response.json();
            }).then(function (data) {
                if (data && data.ok) {
                    el.textContent = formatNumber(data.count);
                    el.classList.remove('count-loading');
                } else {
                    el.textContent = '—';
                    el.classList.add('count-error');
                }
            }).catch(function () {
                el.textContent = '—';
                el.classList.add('count-error');
            }).then(function () {
                window.setTimeout(loadNext, 50);
            });
        };
        loadNext();
    }

    /* Фильтр таблиц */
    var filterInput = document.querySelector('[data-table-filter]');
    if (filterInput) {
        var links = Array.prototype.slice.call(document.querySelectorAll('[data-table-list] .table-item'));
        var empty = document.querySelector('[data-table-empty]');
        var total = document.querySelector('[data-table-total]');
        filterInput.addEventListener('input', function () {
            var query = this.value.trim().toLowerCase();
            var visible = 0;
            links.forEach(function (link) {
                var name = link.getAttribute('data-name') || '';
                var match = query === '' || name.indexOf(query) !== -1;
                link.hidden = !match;
                if (match) { visible++; }
            });
            if (empty) { empty.hidden = visible !== 0; }
            if (total) { total.textContent = visible; }
        });
    }

    /* Сайдбар: скрытие на десктопе и off-canvas на мобильных */
    var body = document.body;
    var root = document.documentElement;
    var mobileSidebar = window.matchMedia('(max-width: 1024px)');
    var sidebarStorageKey = 'adminer_sidebar_hidden';
    var sidebarToggleButtons = Array.prototype.slice.call(document.querySelectorAll('[data-sidebar-toggle]'));

    function sidebarExpanded() {
        return mobileSidebar.matches
            ? body.classList.contains('sidebar-open')
            : !root.classList.contains('sidebar-collapsed');
    }
    function syncSidebarAria() {
        var expanded = sidebarExpanded() ? 'true' : 'false';
        sidebarToggleButtons.forEach(function (button) {
            button.setAttribute('aria-expanded', expanded);
        });
    }
    function rememberSidebarHidden(hidden) {
        try {
            if (hidden) { localStorage.setItem(sidebarStorageKey, '1'); }
            else { localStorage.removeItem(sidebarStorageKey); }
        } catch (e) {}
    }
    function hideSidebar() {
        if (mobileSidebar.matches) {
            body.classList.remove('sidebar-open');
        } else {
            root.classList.add('sidebar-collapsed');
            rememberSidebarHidden(true);
        }
        syncSidebarAria();
        if (sidebarToggleButtons.length) {
            sidebarToggleButtons[0].focus();
        }
    }
    function toggleSidebar() {
        if (mobileSidebar.matches) {
            body.classList.toggle('sidebar-open');
        } else {
            var hidden = root.classList.toggle('sidebar-collapsed');
            rememberSidebarHidden(hidden);
        }
        syncSidebarAria();
    }

    sidebarToggleButtons.forEach(function (button) {
        button.addEventListener('click', toggleSidebar);
    });
    Array.prototype.forEach.call(document.querySelectorAll('[data-sidebar-close]'), function (button) {
        button.addEventListener('click', hideSidebar);
    });
    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && sidebarExpanded()) {
            hideSidebar();
        }
    });
    if (mobileSidebar.addEventListener) {
        mobileSidebar.addEventListener('change', syncSidebarAria);
    } else if (mobileSidebar.addListener) {
        mobileSidebar.addListener(syncSidebarAria);
    }
    syncSidebarAria();

    /* Выбор строк */
    var selectAll = document.querySelector('[data-select-all]');
    var checkboxes = Array.prototype.slice.call(document.querySelectorAll('[data-row-check]'));
    var selectedLabel = document.querySelector('[data-selected-count]');
    function updateSelection() {
        var selected = checkboxes.filter(function (box) { return box.checked; }).length;
        if (selectedLabel) { selectedLabel.textContent = selected; }
        if (selectAll) {
            selectAll.checked = selected > 0 && selected === checkboxes.length;
            selectAll.indeterminate = selected > 0 && selected < checkboxes.length;
        }
    }
    if (selectAll) {
        selectAll.addEventListener('change', function () {
            checkboxes.forEach(function (box) { box.checked = selectAll.checked; });
            updateSelection();
        });
    }
    checkboxes.forEach(function (box) { box.addEventListener('change', updateSelection); });
    updateSelection();

    /* NULL-переключатели */
    Array.prototype.forEach.call(document.querySelectorAll('[data-null-toggle]'), function (toggle) {
        var field = toggle.closest('.field');
        var input = field ? field.querySelector('[data-value-input]') : null;
        if (!input) { return; }
        toggle.addEventListener('change', function () {
            if (toggle.checked) {
                input.setAttribute('data-previous', input.value);
                input.value = '';
                input.disabled = true;
            } else {
                input.disabled = false;
                if (input.hasAttribute('data-previous')) {
                    input.value = input.getAttribute('data-previous');
                    input.removeAttribute('data-previous');
                }
            }
        });
    });

    /* Подтверждения */
    document.addEventListener('submit', function (event) {
        var submitter = event.submitter;
        if (!submitter) { return; }
        var message = submitter.getAttribute('data-confirm');
        if (message && !window.confirm(message)) {
            event.preventDefault();
        }
    }, true);

    /* Автосабмит «на страницу» */
    var perPage = document.querySelector('.filter-bar select[name="per_page"]');
    if (perPage) {
        perPage.addEventListener('change', function () {
            if (this.form) { this.form.submit(); }
        });
    }

    /* Ctrl+Enter в SQL */
    var editor = document.querySelector('[data-sql-editor]');
    if (editor) {
        editor.addEventListener('keydown', function (event) {
            if ((event.ctrlKey || event.metaKey) && event.key === 'Enter') {
                event.preventDefault();
                if (editor.form) {
                    if (editor.form.requestSubmit) { editor.form.requestSubmit(); }
                    else { editor.form.submit(); }
                }
            }
        });
    }

    /* Колонки при создании таблицы */
    var colList = document.querySelector('[data-col-list]');
    var colTemplate = document.getElementById('col-template');
    if (colList && colTemplate) {
        var nextIndex = parseInt(colList.getAttribute('data-next') || '0', 10);
        var addButton = document.querySelector('[data-add-col]');
        if (addButton) {
            addButton.addEventListener('click', function () {
                var html = colTemplate.innerHTML.replace(/__INDEX__/g, String(nextIndex++));
                var wrapper = document.createElement('div');
                wrapper.innerHTML = html.trim();
                var row = wrapper.firstElementChild;
                if (row) {
                    colList.appendChild(row);
                    var first = row.querySelector('input[name^="cname"]');
                    if (first) { first.focus(); }
                }
            });
        }
        colList.addEventListener('click', function (event) {
            var button = event.target.closest('[data-remove-row]');
            if (!button) { return; }
            var row = button.closest('.col-row');
            if (row) { row.remove(); }
        });
    }

    /* Дублирующая горизонтальная прокрутка над таблицами */
    Array.prototype.forEach.call(document.querySelectorAll('.table-wrap'), function (wrap) {
        if (!wrap.parentNode) { return; }
        var top = document.createElement('div');
        top.className = 'table-scroll-top';
        top.setAttribute('aria-hidden', 'true');
        var spacer = document.createElement('div');
        top.appendChild(spacer);
        wrap.parentNode.insertBefore(top, wrap);

        function sync(from, to) {
            if (to.scrollLeft !== from.scrollLeft) {
                to.scrollLeft = from.scrollLeft;
            }
        }
        top.addEventListener('scroll', function () { sync(top, wrap); });
        wrap.addEventListener('scroll', function () { sync(wrap, top); });

        function refresh() {
            var width = wrap.scrollWidth;
            spacer.style.width = width + 'px';
            var overflow = width > wrap.clientWidth + 1;
            top.classList.toggle('is-visible', overflow);
            if (!overflow) {
                wrap.scrollLeft = 0;
                top.scrollLeft = 0;
            } else if (top.scrollLeft !== wrap.scrollLeft) {
                top.scrollLeft = wrap.scrollLeft;
            }
        }
        refresh();
        if (window.ResizeObserver) {
            var observer = new ResizeObserver(refresh);
            observer.observe(wrap);
            var table = wrap.querySelector('table');
            if (table) { observer.observe(table); }
        } else {
            window.addEventListener('resize', refresh);
        }
        window.addEventListener('load', refresh);
    });
})();
JS;
}