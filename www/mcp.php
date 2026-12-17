<?php
/**
 * UserCMS MCP server.
 *
 * Один файл, который кладётся в корень сайта рядом с index.php и db.sqlite.
 * Транспорт: JSON-RPC 2.0 поверх HTTP POST (stateless MCP).
 *
 * Настройка:
 *   1. Пароль задаётся в отдельном файле mcp_pass.php в корне сайта
 *      (его создаёт install.php) в виде MD5-хеша константы
 *      MCP_PASSWORD_HASH. Файл не входит в релиз и не обновляется.
 *   2. Передавайте пароль в заголовке: Authorization: Bearer <пароль>
 *      (или X-MCP-Password / X-API-Key).
 *
 * Требования: PHP 7.0+ (рекомендуется 7.4/8.x), PDO SQLite.
 * Для резервных копий сайта нужно расширение ZipArchive.
 */

if (!defined('MCP_ROOT_DIR')) {
    define('MCP_ROOT_DIR', __DIR__);
}
if (!defined('MCP_PASS_FILE')) {
    define('MCP_PASS_FILE', rtrim(str_replace('\\', '/', MCP_ROOT_DIR), '/') . '/mcp_pass.php');
}
if (!defined('MCP_PASSWORD_HASH')) {
    if (is_file(MCP_PASS_FILE)) {
        if (!defined('MCP_PASS_GUARD')) {
            define('MCP_PASS_GUARD', true);
        }
        require MCP_PASS_FILE;
    }
    if (!defined('MCP_PASSWORD_HASH')) {
        define('MCP_PASSWORD_HASH', '');
    }
}

// Разрешённые текстовые файлы в корне сайта. Можно дополнять.
if (!defined('MCP_TEXT_FILES')) {
    define('MCP_TEXT_FILES', array(
        'robots.txt',
        '.htaccess',
        'llms.txt',
        'humans.txt',
        'ads.txt',
        '.well-known/security.txt',
    ));
}

if (!defined('MCP_MAX_BODY_BYTES')) {
    define('MCP_MAX_BODY_BYTES', 4 * 1024 * 1024);
}
if (!defined('MCP_MAX_READ_BYTES')) {
    define('MCP_MAX_READ_BYTES', 5 * 1024 * 1024);
}
if (!defined('MCP_MAX_INSTRUCTIONS_BYTES')) {
    define('MCP_MAX_INSTRUCTIONS_BYTES', 128 * 1024);
}
if (!defined('MCP_DEFAULT_PAGE_LIMIT')) {
    define('MCP_DEFAULT_PAGE_LIMIT', 200);
}
if (!defined('MCP_MAX_PAGE_LIMIT')) {
    define('MCP_MAX_PAGE_LIMIT', 1000);
}
if (!defined('MCP_FILE_READ_DEFAULT_BYTES')) {
    define('MCP_FILE_READ_DEFAULT_BYTES', 1024 * 1024);
}
if (!defined('MCP_MAX_FILE_WRITE_BYTES')) {
    define('MCP_MAX_FILE_WRITE_BYTES', 5 * 1024 * 1024);
}
// Файлы, которые file_create/file_update/file_delete не дают повредить случайно.
if (!defined('MCP_FILE_PROTECTED_WRITE')) {
    define('MCP_FILE_PROTECTED_WRITE', array(
        'db.sqlite',
        'db.sqlite-wal',
        'db.sqlite-shm',
        'db.sqlite-journal',
        'mcp_pass.php',
    ));
}
if (!defined('MCP_FILE_PROTECTED_DELETE')) {
    define('MCP_FILE_PROTECTED_DELETE', array(
        'db.sqlite',
        'db.sqlite-wal',
        'db.sqlite-shm',
        'db.sqlite-journal',
        'config.ini',
        'index.php',
        'mcp.php',
        'mcp_pass.php',
    ));
}

error_reporting(E_ALL);
ini_set('display_errors', '0');

class UserCmsMcpException extends RuntimeException
{
}

final class UserCmsMcpServer
{
    const SERVER_NAME = 'usercms-mcp';
    const SERVER_VERSION = '0.1.0';
    const DEFAULT_PROTOCOL_VERSION = '2025-06-18';

    /** @var string */
    private $root;
    /** @var PDO|null */
    private $pdo = null;
    /** @var string|null */
    private $sessionId = null;
    /** @var string */
    private $backupDir;
    /** @var string */
    private $sessionDir;
    /** @var array|null */
    private $pagesContext = null;
    /** @var array|null */
    private $configCache = null;
    /** @var array|null */
    private $autoBackupInfo = null;
    /** @var array */
    private $componentMetaCache = array();
    /** @var bool|null */
    private $priceColumnAvailable = null;
    /** @var bool|null */
    private $faqColumnAvailable = null;

    public function __construct($root)
    {
        $real = @realpath($root);
        if ($real === false || !is_dir($real)) {
            throw new UserCmsMcpException('Не найдена директория сайта: ' . $root);
        }
        $this->root = rtrim(str_replace('\\', '/', $real), '/');
        $this->backupDir = $this->root . '/temp/backups';
        $this->sessionDir = $this->root . '/temp/mcp-sessions';
    }

    // ---------------------------------------------------------------------
    // HTTP / JSON-RPC
    // ---------------------------------------------------------------------

    public function handleHttp()
    {
        while (ob_get_level() > 0) {
            @ob_end_clean();
        }

        $method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string) $_SERVER['REQUEST_METHOD']) : 'GET';
        if ($method === 'OPTIONS') {
            http_response_code(204);
            return;
        }
        if ($method !== 'POST') {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array(
                    'code' => -32600,
                    'message' => 'Метод не поддерживается. Используйте POST с JSON-RPC 2.0.',
                ),
            ), 405);
            return;
        }

        if ($this->passwordHash() === '') {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array(
                    'code' => -32001,
                    'message' => 'Пароль пустой, укажите пароль в файле mcp_pass.php или через установщик',
                ),
            ), 200);
            return;
        }

        if (!$this->isAuthorized()) {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array(
                    'code' => -32001,
                    'message' => 'Неверный пароль MCP. Передайте Authorization: Bearer <пароль>.',
                ),
            ), 200);
            return;
        }

        $this->sessionId = $this->headerValue('Mcp-Session-Id');
        if ($this->sessionId !== null) {
            $this->sessionId = trim((string) $this->sessionId);
            if ($this->sessionId === '' || strlen($this->sessionId) > 200) {
                $this->sessionId = null;
            }
        }

        $raw = file_get_contents('php://input');
        if ($raw === false) {
            $raw = '';
        }
        if (strlen($raw) > MCP_MAX_BODY_BYTES) {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array(
                    'code' => -32600,
                    'message' => 'Слишком большой запрос (максимум ' . MCP_MAX_BODY_BYTES . ' байт).',
                ),
            ), 200);
            return;
        }

        $data = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array(
                    'code' => -32700,
                    'message' => 'Ошибка разбора JSON: ' . json_last_error_msg(),
                ),
            ), 200);
            return;
        }

        $isBatch = is_array($data) && $this->isSequentialArray($data);
        if ($isBatch && count($data) === 0) {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array('code' => -32600, 'message' => 'Пустой batch-запрос.'),
            ), 200);
            return;
        }
        if (!$isBatch && !is_array($data)) {
            $this->emitJson(array(
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => array('code' => -32600, 'message' => 'Invalid Request.'),
            ), 200);
            return;
        }

        $requests = $isBatch ? $data : array($data);
        $responses = array();

        foreach ($requests as $request) {
            if (!is_array($request)) {
                $responses[] = $this->rpcErrorResponse(null, -32600, 'Invalid Request.');
                continue;
            }

            $hasId = array_key_exists('id', $request);
            $id = $hasId ? $request['id'] : null;
            $rpcMethod = isset($request['method']) && is_string($request['method']) ? $request['method'] : null;

            if ($rpcMethod === null || $rpcMethod === '') {
                $responses[] = $this->rpcErrorResponse($id, -32600, 'Не указан method.');
                continue;
            }
            if (isset($request['jsonrpc']) && $request['jsonrpc'] !== '2.0') {
                $responses[] = $this->rpcErrorResponse($id, -32600, 'Поддерживается только JSON-RPC 2.0.');
                continue;
            }

            // Notifications (без id) не получают ответа. Для служебных MCP-уведомлений
            // достаточно ничего не делать.
            if (!$hasId) {
                continue;
            }

            $params = array();
            if (isset($request['params'])) {
                if (!is_array($request['params'])) {
                    $responses[] = $this->rpcErrorResponse($id, -32602, 'params должен быть объектом.');
                    continue;
                }
                $params = $request['params'];
            }

            try {
                $result = $this->handleRpcMethod($rpcMethod, $params);
                $responses[] = array(
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => $result,
                );
            } catch (UserCmsMcpException $e) {
                $responses[] = $this->rpcErrorResponse($id, $e->getCode() ?: -32603, $e->getMessage());
            } catch (Throwable $e) {
                $responses[] = $this->rpcErrorResponse($id, -32603, 'Внутренняя ошибка MCP: ' . $e->getMessage());
            }
        }

        if ($this->sessionId !== null) {
            header('Mcp-Session-Id: ' . $this->sessionId);
        }

        if ($isBatch) {
            if (empty($responses)) {
                http_response_code(202);
                return;
            }
            $this->emitJson($responses, 200);
            return;
        }

        if (empty($responses)) {
            http_response_code(202);
            return;
        }
        $this->emitJson($responses[0], 200);
    }

    private function handleRpcMethod($method, array $params)
    {
        switch ($method) {
            case 'initialize':
                if ($this->sessionId === null) {
                    $this->sessionId = $this->randomHex(16);
                }
                return array(
                    'protocolVersion' => $this->negotiateProtocolVersion($params),
                    'capabilities' => array(
                        'tools' => array('listChanged' => false),
                    ),
                    'serverInfo' => array(
                        'name' => self::SERVER_NAME,
                        'version' => self::SERVER_VERSION,
                    ),
                    'instructions' => 'Управление сайтом UserCMS. Сначала вызовите site_info и pages_list. '
                        . 'Страницы в /pages (main + pages) можно менять через pages_create/pages_update. '
                        . 'Страницы, которые обслуживаются компонентами (news, gallery, custom и т.п.), '
                        . 'следует менять по инструкции компонента: component_info. '
                        . 'Перед первым изменением в сессии сервер автоматически делает копию БД '
                        . 'db-YYYY-MM-DD-HH-MM-SS.sqlite в /temp/backups. '
                        . 'Цены страниц хранятся в pages.price (JSON) и управляются price_get/price_set/prices_list; '
                        . 'значение price — произвольный текст («1500», «от 1000», «1000руб», «1000\\2000», «1000 $»); '
                        . 'на сайте выводятся шорткодом {plugin:price=0} (текущая страница) или {plugin:price=<id>}. '
                        . 'FAQ страниц хранится в pages.faq (JSON: question/answer) и управляется faq_get/faq_set/faqs_list; '
                        . 'на сайте выводится шорткодом {plugin:faq=0} (текущая страница, аккордеон), '
                        . '{plugin:faq=<id>} или с форматом {plugin:faq=0|list}. '
                        . 'Перед восстановлением обязателен confirm=true; сервер сам создаёт safety-бэкап БД.',
                );
            case 'ping':
                return new stdClass();
            case 'tools/list':
                return array('tools' => $this->getToolDefinitions());
            case 'tools/call':
                return $this->handleToolsCall($params);
            case 'resources/list':
                return array('resources' => array());
            case 'prompts/list':
                return array('prompts' => array());
            default:
                throw new UserCmsMcpException('Метод не найден: ' . $method, -32601);
        }
    }

    private function handleToolsCall(array $params)
    {
        if (!isset($params['name']) || !is_string($params['name']) || $params['name'] === '') {
            throw new UserCmsMcpException('Не указано имя инструмента (name).', -32602);
        }
        $name = $params['name'];
        $args = array();
        if (isset($params['arguments'])) {
            if (!is_array($params['arguments'])) {
                throw new UserCmsMcpException('arguments должен быть объектом.', -32602);
            }
            $args = $params['arguments'];
        }

        $toolNames = array();
        foreach ($this->getToolDefinitions() as $tool) {
            $toolNames[] = $tool['name'];
        }
        if (!in_array($name, $toolNames, true)) {
            throw new UserCmsMcpException('Инструмент не найден: ' . $name, -32602);
        }

        $this->autoBackupInfo = null;
        if ($this->isMutatingTool($name, $args) && !in_array($name, array('backup_restore', 'backups_purge'), true)) {
            try {
                $this->autoBackupInfo = $this->ensureAutoBackup($name);
            } catch (Throwable $e) {
                return $this->toolError('Не удалось автоматически создать бэкап БД: ' . $e->getMessage());
            }
        }

        try {
            $result = $this->dispatchTool($name, $args);
            if ($this->autoBackupInfo !== null && is_array($result)) {
                $result['auto_backup'] = $this->autoBackupInfo;
            }
            return $this->toolSuccess($result);
        } catch (UserCmsMcpException $e) {
            return $this->toolError($e->getMessage());
        } catch (Throwable $e) {
            return $this->toolError('Ошибка выполнения ' . $name . ': ' . $e->getMessage());
        }
    }

    private function dispatchTool($name, array $args)
    {
        switch ($name) {
            case 'site_info':
                return $this->toolSiteInfo();
            case 'backups_list':
                return $this->toolBackupsList($args);
            case 'backup_create':
                return $this->toolBackupCreate($args);
            case 'backup_restore':
                return $this->toolBackupRestore($args);
            case 'pages_list':
                return $this->toolPagesList($args);
            case 'pages_get':
                return $this->toolPagesGet($args);
            case 'pages_create':
                return $this->toolPagesCreate($args);
            case 'pages_update':
                return $this->toolPagesUpdate($args);
            case 'pages_delete':
                return $this->toolPagesDelete($args);
            case 'prices_list':
                return $this->toolPricesList($args);
            case 'price_get':
                return $this->toolPriceGet($args);
            case 'price_set':
                return $this->toolPriceSet($args);
            case 'faqs_list':
                return $this->toolFaqsList($args);
            case 'faq_get':
                return $this->toolFaqGet($args);
            case 'faq_set':
                return $this->toolFaqSet($args);
            case 'file_read':
                return $this->toolFileRead($args);
            case 'file_create':
                return $this->toolFileCreate($args);
            case 'file_update':
                return $this->toolFileUpdate($args);
            case 'file_delete':
                return $this->toolFileDelete($args);
            case 'sql_query':
                return $this->toolSqlQuery($args);
            case 'redirects_list':
                return $this->toolRedirectsList($args);
            case 'redirect_merge':
                return $this->toolRedirectMerge($args);
            case 'backups_purge':
                return $this->toolBackupsPurge($args);
            case 'menus_list':
                return $this->toolMenusList($args);
            case 'menu_get':
                return $this->toolMenuGet($args);
            case 'menu_create':
                return $this->toolMenuCreate($args);
            case 'menu_update':
                return $this->toolMenuUpdate($args);
            case 'menu_delete':
                return $this->toolMenuDelete($args);
            case 'menu_item_create':
                return $this->toolMenuItemCreate($args);
            case 'menu_item_update':
                return $this->toolMenuItemUpdate($args);
            case 'menu_item_delete':
                return $this->toolMenuItemDelete($args);
            case 'component_info':
                return $this->toolComponentInfo($args);
            case 'text_files_list':
                return $this->toolTextFilesList($args);
            case 'text_files_get':
                return $this->toolTextFilesGet($args);
            case 'text_files_update':
                return $this->toolTextFilesUpdate($args);
            case 'sitemap_get':
                return $this->toolSitemapGet($args);
            case 'sitemap_generate':
                return $this->toolSitemapGenerate($args);
            case 'news_list':
                return $this->toolNewsList($args);
            case 'news_get':
                return $this->toolNewsGet($args);
            case 'news_save':
                return $this->toolNewsSave($args);
            case 'news_delete':
                return $this->toolNewsDelete($args);
            case 'news_import':
                return $this->toolNewsImport($args);
            case 'blog_list':
                return $this->toolBlogList($args);
            case 'blog_get':
                return $this->toolBlogGet($args);
            case 'blog_save':
                return $this->toolBlogSave($args);
            case 'blog_delete':
                return $this->toolBlogDelete($args);
            case 'blog_import':
                return $this->toolBlogImport($args);
            case 'blog_taxonomy_list':
                return $this->toolBlogTaxonomyList($args);
            case 'blog_taxonomy_save':
                return $this->toolBlogTaxonomySave($args);
            case 'blog_taxonomy_delete':
                return $this->toolBlogTaxonomyDelete($args);
            default:
                throw new UserCmsMcpException('Инструмент не найден: ' . $name, -32602);
        }
    }

    private function isMutatingTool($name, array $args = array())
    {
        if (($name === 'news_import' || $name === 'blog_import') && !empty($args['dry_run'])) {
            return false;
        }
        if ($name === 'sql_query') {
            $mode = isset($args['mode']) && is_string($args['mode']) ? strtolower(trim($args['mode'])) : 'read';
            return $mode === 'write';
        }
        return in_array($name, array(
            'pages_create',
            'pages_update',
            'pages_delete',
            'price_set',
            'faq_set',
            'text_files_update',
            'file_create',
            'file_update',
            'file_delete',
            'redirect_merge',
            'backup_restore',
            'menu_create',
            'menu_update',
            'menu_delete',
            'menu_item_create',
            'menu_item_update',
            'menu_item_delete',
            'sitemap_generate',
            'news_save',
            'news_delete',
            'news_import',
            'blog_save',
            'blog_delete',
            'blog_import',
            'blog_taxonomy_save',
            'blog_taxonomy_delete',
        ), true);
    }

    private function toolSuccess($result)
    {
        if (!is_array($result)) {
            $result = array('result' => $result);
        }
        return array(
            'content' => array(
                array('type' => 'text', 'text' => $this->jsonEncode($result)),
            ),
            'isError' => false,
        );
    }

    private function toolError($message)
    {
        return array(
            'content' => array(
                array('type' => 'text', 'text' => (string) $message),
            ),
            'isError' => true,
        );
    }

    private function rpcErrorResponse($id, $code, $message)
    {
        return array(
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => array('code' => (int) $code, 'message' => (string) $message),
        );
    }

    private function emitJson($payload, $status = 200)
    {
        http_response_code((int) $status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        header('X-Content-Type-Options: nosniff');
        $json = $this->jsonEncode($payload);
        if ($json === false) {
            $json = '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Ошибка кодирования JSON"}}';
        }
        echo $json;
    }

    private function jsonEncode($value)
    {
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        return json_encode($value, $flags);
    }

    private function negotiateProtocolVersion(array $params)
    {
        $supported = array('2025-06-18', '2025-03-26', '2024-11-05', '2024-10-07');
        $requested = isset($params['protocolVersion']) && is_string($params['protocolVersion'])
            ? $params['protocolVersion']
            : '';
        if (in_array($requested, $supported, true)) {
            return $requested;
        }
        return self::DEFAULT_PROTOCOL_VERSION;
    }

    private function isAuthorized()
    {
        $provided = null;
        $authorization = $this->headerValue('Authorization');
        if ($authorization !== null && preg_match('/^\s*Bearer\s+(.+?)\s*$/i', $authorization, $m)) {
            $provided = $m[1];
        }
        if ($provided === null) {
            $provided = $this->headerValue('X-MCP-Password');
        }
        if ($provided === null) {
            $provided = $this->headerValue('X-API-Key');
        }
        if ($provided === null) {
            return false;
        }
        $expected = $this->passwordHash();
        if ($expected === '') {
            return false;
        }
        if (preg_match('/^[a-f0-9]{32}$/i', $expected)) {
            $actual = md5($provided);
            if (function_exists('hash_equals')) {
                return hash_equals(strtolower($expected), $actual);
            }
            return strtolower($expected) === $actual;
        }
        if (strpos($expected, '$') === 0 && function_exists('password_verify')) {
            return password_verify($provided, $expected);
        }
        return false;
    }

    private function passwordHash()
    {
        return defined('MCP_PASSWORD_HASH') ? trim((string) MCP_PASSWORD_HASH) : '';
    }

    private function headerValue($name)
    {
        $key = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        if (isset($_SERVER[$key])) {
            return trim((string) $_SERVER[$key]);
        }
        if (isset($_SERVER['REDIRECT_' . $key])) {
            return trim((string) $_SERVER['REDIRECT_' . $key]);
        }
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (is_array($headers)) {
                foreach ($headers as $k => $v) {
                    if (strcasecmp((string) $k, (string) $name) === 0) {
                        return trim((string) $v);
                    }
                }
            }
        }
        return null;
    }

    private function isSequentialArray(array $array)
    {
        if (empty($array)) {
            return true;
        }
        return array_keys($array) === range(0, count($array) - 1);
    }

    private function randomHex($bytes)
    {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($bytes));
        }
        if (function_exists('openssl_random_pseudo_bytes')) {
            return bin2hex(openssl_random_pseudo_bytes($bytes));
        }
        return sha1(uniqid((string) mt_rand(), true));
    }

    // ---------------------------------------------------------------------
    // Tool definitions
    // ---------------------------------------------------------------------

    private function getToolDefinitions()
    {
        $tools = array(
            $this->toolDef(
                'site_info',
                'Информация о сайте',
                'Сведения о сайте: site_url, версия UserCMS, тема, БД, доступность PDO SQLite/ZipArchive, '
                    . 'каталоги бэкапов, список tpl-шаблонов страниц, ограничения MCP.',
                $this->objectSchema(array(), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'backups_list',
                'Список резервных копий',
                'Список файлов в /temp/backups: db (db-*.sqlite), full (*-full.zip), no_uploads (*-no-uploads.zip).',
                $this->objectSchema(array(
                    'type' => $this->strSchema('Фильтр по типу файла (необязательно).', array(
                        'enum' => array('all', 'db', 'full', 'no_uploads'),
                    ), 'all'),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'backup_create',
                'Создать резервную копию',
                'Типы: db — только db.sqlite (db-ГГГГ-ММ-ДД-ЧЧ-ММ-СС.sqlite); '
                    . 'full — весь сайт в zip, включая uploads, mcp.php и mcp_pass.php; no_uploads — весь сайт без uploads (mcp.php и mcp_pass.php входят). '
                    . 'Каталог /temp в архив не попадает. zip-имена: backup-...-full.zip и backup-...-no-uploads.zip.',
                $this->objectSchema(array(
                    'type' => $this->strSchema('Тип копии.', array(
                        'enum' => array('db', 'full', 'no_uploads'),
                    )),
                ), array('type')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'backup_restore',
                'Восстановить из резервной копии',
                'Внимание: перезаписывает БД и/или файлы сайта. Обязателен confirm=true. '
                    . 'Перед восстановлением всегда создаётся safety-копия БД db-...sqlite. '
                    . 'Архив распаковывается поверх файлов (merge), это не откат к чистой установке; '
                    . 'temp/, mcp.php, mcp_pass.php и db.sqlite-wal/shm/journal пропускаются. '
                    . 'no_uploads не восстанавливает uploads. Перед восстановлением лучше вызвать backups_list.',
                $this->objectSchema(array(
                    'type' => $this->strSchema('Тип копии.', array(
                        'enum' => array('db', 'full', 'no_uploads'),
                    )),
                    'filename' => $this->strSchema('Имя файла из /temp/backups (без пути). Если не указано — самый свежий подходящий файл.'),
                    'confirm' => array(
                        'type' => 'boolean',
                        'description' => 'Обязательно true. Без этого восстановление не выполняется.',
                    ),
                ), array('type', 'confirm')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'backups_purge',
                'Удалить старые резервные копии',
                'Удаляет файлы бэкапов в /temp/backups. По умолчанию остаётся только самая свежая копия (keep=1). '
                    . 'keep_filename позволяет явно оставить указанный файл (он не удаляется даже при keep=0). '
                    . 'Удаляются только распознанные db/full/no_uploads; прочие файлы не трогаются. Обязателен confirm=true.',
                $this->objectSchema(array(
                    'keep' => array('type' => 'integer', 'description' => 'Сколько самых свежих копий оставить. По умолчанию 1; 0 — удалить все (если не задан keep_filename).', 'default' => 1),
                    'keep_filename' => $this->strSchema('Имя конкретного файла из temp/backups, который нужно оставить.'),
                    'confirm' => array('type' => 'boolean', 'description' => 'Обязательно true.'),
                ), array('confirm')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'file_read',
                'Прочитать произвольный файл',
                'Читает любой файл внутри корня сайта (фрагмент по offset/limit, максимум MCP_MAX_READ_BYTES). '
                    . 'encoding=text — для текстовых файлов; binary/не-UTF-8 нужно читать с encoding=base64. '
                    . 'Возвращает size, mtime, sha256 всего файла, read_bytes и truncated.',
                $this->objectSchema(array(
                    'path' => $this->strSchema('Путь относительно корня сайта, например uploads/logo.png или user_cms/themes/default/index.tpl.'),
                    'encoding' => $this->strSchema('text или base64.', array('enum' => array('text', 'base64')), 'text'),
                    'offset' => array('type' => 'integer', 'description' => 'Смещение в байтах (по умолчанию 0).', 'default' => 0),
                    'limit' => array('type' => 'integer', 'description' => 'Сколько байт читать (по умолчанию ' . MCP_FILE_READ_DEFAULT_BYTES . ', максимум ' . MCP_MAX_READ_BYTES . ').', 'default' => MCP_FILE_READ_DEFAULT_BYTES),
                ), array('path')),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'file_create',
                'Создать произвольный файл',
                'Создаёт новый файл внутри корня сайта. Нужно передать ровно одно: content (текст) или content_base64 (бинарные данные). '
                    . 'По умолчанию существующий файл не перезаписывается (overwrite=true разрешает). '
                    . 'Отсутствующие каталоги создаются только при create_dirs=true. Защищённые файлы БД (db.sqlite*) создать/перезаписать нельзя.',
                $this->objectSchema(array(
                    'path' => $this->strSchema('Путь относительно корня сайта.'),
                    'content' => $this->strSchema('Текстовое содержимое файла.'),
                    'content_base64' => $this->strSchema('Содержимое в base64 (для изображений/архивов/бинарных файлов).'),
                    'overwrite' => array('type' => 'boolean', 'description' => 'Перезаписать, если файл уже есть.', 'default' => false),
                    'create_dirs' => array('type' => 'boolean', 'description' => 'Создать отсутствующие родительские каталоги.', 'default' => false),
                ), array('path')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'file_update',
                'Изменить произвольный файл',
                'Перезаписывает существующий файл. Нужно передать ровно одно: content (текст) или content_base64 (бинарные данные). '
                    . 'expected_sha256 из file_read защищает от конкурентного изменения. Файл записывается атомарно через временный файл. '
                    . 'Для нового файла используйте file_create.',
                $this->objectSchema(array(
                    'path' => $this->strSchema('Путь относительно корня сайта.'),
                    'content' => $this->strSchema('Новое текстовое содержимое целиком.'),
                    'content_base64' => $this->strSchema('Новое содержимое в base64.'),
                    'expected_sha256' => $this->strSchema('Ожидаемый SHA-256 текущего файла (необязательно).'),
                ), array('path')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'file_delete',
                'Удалить произвольный файл',
                'Удаляет файл внутри корня сайта. Каталоги не удаляются. Обязателен confirm=true. '
                    . 'Критические файлы (db.sqlite*, config.ini, index.php, mcp.php, mcp_pass.php) защищены от удаления.',
                $this->objectSchema(array(
                    'path' => $this->strSchema('Путь относительно корня сайта.'),
                    'confirm' => array('type' => 'boolean', 'description' => 'Обязательно true.'),
                ), array('path', 'confirm')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'sql_query',
                'Выполнить SQL-запрос',
                'Произвольный SQL к SQLite (один запрос). mode=read (по умолчанию) разрешает только SELECT/WITH/EXPLAIN и включает query_only. '
                    . 'mode=write требует confirm=true и предварительно делает автобэкап БД. '
                    . 'Транзакционные команды BEGIN/COMMIT/ROLLBACK/SAVEPOINT не поддерживаются. '
                    . 'Возвращает строки для выборки или rowCount/insert_id для изменения.',
                $this->objectSchema(array(
                    'sql' => $this->strSchema('SQL-запрос без нескольких инструкций.'),
                    'mode' => $this->strSchema('read или write.', array('enum' => array('read', 'write')), 'read'),
                    'confirm' => array('type' => 'boolean', 'description' => 'Обязательно true для mode=write.', 'default' => false),
                    'limit' => array('type' => 'integer', 'description' => 'Максимум строк результата для read (по умолчанию 200, максимум 1000).', 'default' => MCP_DEFAULT_PAGE_LIMIT),
                ), array('sql')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'pages_delete',
                'Удалить страницу',
                'Удаляет обычные страницы (component=pages) по id или path. По умолчанию только страницу без дочерних; recursive=true — всех дочерних. '
                    . 'Перед удалением находит медиафайлы в uploads, на которые ссылается только удаляемая страница, и удаляет их; '
                    . 'файлы, используемые в других страницах, записях БД или теме, сохраняются. Обязателен confirm=true. '
                    . 'Страницы внутри активных компонентов (handler != pages) не удаляются.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Полный путь или URL страницы.'),
                    'recursive' => array('type' => 'boolean', 'description' => 'Удалить также дочерние pages-страницы.', 'default' => false),
                    'confirm' => array('type' => 'boolean', 'description' => 'Обязательно true.'),
                ), array('confirm')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'redirects_list',
                'Правила redirect_301',
                'Показывает встроенный аддон redirect_301: установлен ли он, активные строки activated_modules и правила old|new '
                    . 'из params. Напоминает, что сравнение идёт по request_uri без нормализации и без wildcard.',
                $this->objectSchema(array(), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'redirect_merge',
                'Склеить URL через redirect_301',
                'Добавляет или обновляет правило old_path|new_path в активном аддоне redirect_301. '
                    . 'Сравнение в аддоне точное (request_uri), поэтому пути должны быть вида /old-url и /new-url. '
                    . 'Если аддон установлен, но не активирован, activate=true (по умолчанию) активирует его. '
                    . 'Существующее правило с другим new_path заменяется только при overwrite=true.',
                $this->objectSchema(array(
                    'old_path' => $this->strSchema('Старый путь, например /old-page. Должен начинаться с /.'),
                    'new_path' => $this->strSchema('Новый путь, например /new-page или /razdel/new-page. Должен начинаться с /.'),
                    'overwrite' => array('type' => 'boolean', 'description' => 'Заменить существующее правило для old_path.', 'default' => false),
                    'activate' => array('type' => 'boolean', 'description' => 'Активировать redirect_301, если он установлен, но не активен.', 'default' => true),
                ), array('old_path', 'new_path')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'menus_list',
                'Список меню сайта',
                'Показывает оба типа меню: меню из БД (menus/menus_items, компонент menus_manager) и статические меню в файлах темы '
                    . '*.tpl (корень темы и inc/top_menu.tpl, inc/side_menu.tpl, inc/footer_menu.tpl и т.п.). '
                    . 'Показывает блоки activated_modules с position и параметром menu_id, какие позиции реально есть в теме, '
                    . 'и предупреждает, если меню из БД не выводится, потому что тема использует вшитое статическое меню. '
                    . 'Для точной структуры пунктов используйте menu_get.',
                $this->objectSchema(array(
                    'include_items' => array('type' => 'boolean', 'description' => 'Добавить пункты меню (тяжелее; по умолчанию false).', 'default' => false),
                    'include_theme' => array('type' => 'boolean', 'description' => 'Сканировать тему и статические меню (по умолчанию true).', 'default' => true),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'menu_get',
                'Получить меню',
                'Возвращает меню БД, его пункты деревом (id, parent_id, name, url, sort, class, children), '
                    . 'ссылающиеся блоки activated_modules и анализ темы: используется ли позиция меню и есть ли статические меню.',
                $this->objectSchema(array(
                    'menu_id' => array('type' => 'integer', 'description' => 'ID меню из таблицы menus.'),
                ), array('menu_id')),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'menu_create',
                'Создать меню',
                'Создаёт меню в таблице menus. Если указан position и activate_block=true, создаёт блок activated_modules '
                    . '(type=block, module_dir=menu, back_end=0, params=serialize(menu_id)) для вывода меню в теме. '
                    . 'position должна быть позицией вида [position=top_menu] в активной теме.',
                $this->objectSchema(array(
                    'name' => $this->strSchema('Название меню.'),
                    'class' => $this->strSchema('CSS-класс меню (необязательно).'),
                    'position' => $this->strSchema('Позиция блока в теме, например top_menu или aside.'),
                    'activate_block' => array('type' => 'boolean', 'description' => 'Создать блок вывода меню в теме при указанной position.', 'default' => true),
                ), array('name')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'menu_update',
                'Изменить меню',
                'Меняет name и/или class меню в таблице menus, а также frontend-блок вывода: position переносит существующий блок '
                    . 'или создаёт его, если блока ещё нет; detach_block=true удаляет все frontend-блоки этого меню. '
                    . 'Пункты меню меняются отдельными инструментами. Admin-меню защищено.',
                $this->objectSchema(array(
                    'menu_id' => array('type' => 'integer', 'description' => 'ID меню.'),
                    'name' => $this->strSchema('Новое название.'),
                    'class' => $this->strSchema('Новый CSS-класс; пустая строка очищает.'),
                    'position' => $this->strSchema('Позиция блока в теме, например top_menu или aside. Если блока нет — он будет создан.'),
                    'detach_block' => array('type' => 'boolean', 'description' => 'Удалить все frontend-блоки menu, выводящие это меню. Нельзя вместе с position.', 'default' => false),
                ), array('menu_id')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'menu_delete',
                'Удалить меню',
                'Удаляет меню и все его пункты (рекурсивно). Если на меню ссылаются frontend-блоки menu, нужно delete_blocks=true; '
                    . 'иначе операция отменяется. Меню, используемое в back_end/admin-блоке, защищено от удаления. Обязателен confirm=true.',
                $this->objectSchema(array(
                    'menu_id' => array('type' => 'integer', 'description' => 'ID меню.'),
                    'delete_blocks' => array('type' => 'boolean', 'description' => 'Удалить также frontend-блоки activated_modules, ссылающиеся на меню.', 'default' => false),
                    'confirm' => array('type' => 'boolean', 'description' => 'Обязательно true.'),
                ), array('menu_id', 'confirm')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'menu_item_create',
                'Добавить пункт меню',
                'Добавляет пункт в меню БД. parent_id должен принадлежать тому же меню, 0 — корневой пункт. '
                    . 'Если sort не задан, пункт получает sort=max+1 среди соседей.',
                $this->objectSchema(array(
                    'menu_id' => array('type' => 'integer', 'description' => 'ID меню.'),
                    'name' => $this->strSchema('Текст пункта.'),
                    'url' => $this->strSchema('Ссылка: /path, %id страницы, https://... или #якорь.'),
                    'parent_id' => array('type' => 'integer', 'description' => 'ID родителя (0 — корень).', 'default' => 0),
                    'sort' => array('type' => 'integer', 'description' => 'Порядок (по умолчанию max+1).'),
                    'class' => $this->strSchema('CSS-класс пункта.'),
                ), array('menu_id', 'name', 'url')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'menu_item_update',
                'Изменить пункт меню',
                'Меняет поля пункта меню. Можно перенести в другое меню (menu_id) и/или к другому родителю (parent_id=0 — в корень). '
                    . 'Циклы (родитель-потомок) запрещены. Если родитель меняется, sort без явного значения получает max+1.',
                $this->objectSchema(array(
                    'item_id' => array('type' => 'integer', 'description' => 'ID пункта из menus_items.'),
                    'menu_id' => array('type' => 'integer', 'description' => 'Перенести в другое меню.'),
                    'parent_id' => array('type' => 'integer', 'description' => 'Новый родитель (0 — корень).'),
                    'name' => $this->strSchema('Новый текст.'),
                    'url' => $this->strSchema('Новая ссылка.'),
                    'sort' => array('type' => 'integer', 'description' => 'Новый порядок.'),
                    'class' => $this->strSchema('Новый CSS-класс; пустая строка очищает.'),
                ), array('item_id')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'menu_item_delete',
                'Удалить пункт меню',
                'Удаляет пункт меню и всех его потомков (как встроенный менеджер меню). Обязателен confirm=true.',
                $this->objectSchema(array(
                    'item_id' => array('type' => 'integer', 'description' => 'ID пункта из menus_items.'),
                    'confirm' => array('type' => 'boolean', 'description' => 'Обязательно true.'),
                ), array('item_id', 'confirm')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'pages_list',
                'Список страниц',
                'Список строк main с полным URL (site_url + путь), slug, компонентом и владельцем (handler). '
                    . 'handler — компонент, который реально обслуживает URL: если /news/foo лежит под /news с компонентом news, '
                    . 'handler=news. Для обычных страниц handler=pages. '
                    . 'fields позволяет вернуть только нужные поля (например ["url"]). '
                    . 'include_components=true добавляет карту компонентов и подсказки структуры; '
                    . 'include_instructions=true добавляет тексты инструкций (mcp.md/README.md) компонентов.',
                $this->objectSchema(array(
                    'fields' => array(
                        'type' => 'array',
                        'description' => 'Список возвращаемых полей. По умолчанию: id, name, title, slug, path, url, component, handler, parent_id, date_edit. '
                            . 'Доступны также: keywords, description, view, theme_view, date_add, children_count, text, component_root_url, managed_by_component, instructions_available.',
                        'items' => array('type' => 'string'),
                    ),
                    'include_content' => array('type' => 'boolean', 'description' => 'Добавить поле text (если оно не указано в fields).', 'default' => false),
                    'include_components' => array('type' => 'boolean', 'description' => 'Добавить карту components и подсказки структуры.', 'default' => true),
                    'include_instructions' => array('type' => 'boolean', 'description' => 'Добавить в карту компонентов тексты доступных инструкций.', 'default' => false),
                    'component' => $this->strSchema('Фильтр по прямому main.component.'),
                    'handler' => $this->strSchema('Фильтр по владельцу URL (pages, news, gallery...).'),
                    'parent_id' => array('type' => 'integer', 'description' => 'Фильтр по main.parent_id.'),
                    'search' => $this->strSchema('Поиск без учёта регистра по name, title, url, path, description.'),
                    'limit' => array('type' => 'integer', 'description' => 'Максимум строк (по умолчанию 200, максимум 1000).', 'default' => MCP_DEFAULT_PAGE_LIMIT),
                    'offset' => array('type' => 'integer', 'description' => 'Смещение.', 'default' => 0),
                    'order' => $this->strSchema('Сортировка: path (по умолчанию), id, date_edit или name.', array(
                        'enum' => array('path', 'id', 'date_edit', 'name'),
                    ), 'path'),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'pages_get',
                'Получить страницу',
                'Вернуть одну страницу по id или path (например /about/team) со всеми полями main и текстом pages. '
                    . 'Поле price содержит прайс страницы из pages.price (columns, rows, raw, issues). '
                    . 'Поле faq содержит FAQ страницы из pages.faq (rows с question/answer, raw, issues).',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Полный путь (например /about/team) или полный URL сайта.'),
                    'include_content' => array('type' => 'boolean', 'description' => 'Вернуть текст страницы (по умолчанию true).', 'default' => true),
                    'include_price' => array('type' => 'boolean', 'description' => 'Вернуть поле price (по умолчанию true).', 'default' => true),
                    'include_faq' => array('type' => 'boolean', 'description' => 'Вернуть поле faq (по умолчанию true).', 'default' => true),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'pages_create',
                'Создать страницу',
                'Создаёт строку main (component=pages) и запись pages. Укажите name и slug (сегмент URL) '
                    . 'или path (полный путь, например /about/team). Родитель для path должен уже существовать; '
                    . 'внутри компонентов (news и т.п.) создавать pages нельзя. '
                    . 'URL должен быть уникален: явный slug/path при дубле возвращает ошибку, '
                    . 'сгенерированный из name — получает суффикс -2, -3 и т.д. '
                    . 'title/keywords/description по умолчанию берутся из name, text="", view/theme_view="index".',
                $this->objectSchema(array(
                    'name' => $this->strSchema('Заголовок/название страницы.'),
                    'slug' => $this->strSchema('Сегмент URL (без слешей).'),
                    'path' => $this->strSchema('Полный путь создаваемой страницы, например /about/team. Взаимоисключим с slug/parent_id.'),
                    'parent_id' => array('type' => 'integer', 'description' => 'ID родителя (по умолчанию 0).'),
                    'title' => $this->strSchema('SEO title (по умолчанию name).'),
                    'keywords' => $this->strSchema('SEO keywords (по умолчанию name).'),
                    'description' => $this->strSchema('SEO description (по умолчанию name).'),
                    'text' => $this->strSchema('HTML-текст страницы.'),
                    'faq' => array(
                        'type' => 'array',
                        'description' => 'FAQ страницы: [{"question":"...","answer":"..."}]. Пустые строки отбрасываются, у заполненной строки обязательны оба поля.',
                        'items' => array('type' => 'object'),
                    ),
                    'view' => $this->strSchema('Шаблон pages-front_end/views/<view>.tpl (по умолчанию index).'),
                    'theme_view' => $this->strSchema('Шаблон темы (по умолчанию index).'),
                ), array('name')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'pages_update',
                'Изменить страницу',
                'Меняет только страницы с component=pages. Указывается id или path. '
                    . 'URL не меняется, пока не передан slug или new_path (name сам по себе URL не меняет). '
                    . 'new_path задаёт полный путь и переносит страницу к нужному родителю. '
                    . 'Страницы внутри компонентов (handler != pages) можно менять с предупреждением; '
                    . 'строки с собственным component != pages не трогаются. '
                    . 'Текст pages обновляется через text. date_edit ставится автоматически.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Текущий полный путь (например /about/team) или URL.'),
                    'name' => $this->strSchema('Новое название.'),
                    'slug' => $this->strSchema('Новый сегмент URL (без слешей).'),
                    'new_path' => $this->strSchema('Новый полный путь (например /about/team). Взаимоисключим с slug/parent_id.'),
                    'parent_id' => array('type' => 'integer', 'description' => 'Новый ID родителя.'),
                    'title' => $this->strSchema('Новый SEO title.'),
                    'keywords' => $this->strSchema('Новые SEO keywords.'),
                    'description' => $this->strSchema('Новое SEO description.'),
                    'text' => $this->strSchema('Новый HTML-текст.'),
                    'faq' => array(
                        'type' => 'array',
                        'description' => 'Новый FAQ страницы: [{"question":"...","answer":"..."}]. Пустой массив очищает FAQ.',
                        'items' => array('type' => 'object'),
                    ),
                    'view' => $this->strSchema('Новый шаблон pages.'),
                    'theme_view' => $this->strSchema('Новый шаблон темы.'),
                ), array()),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'prices_list',
                'Все цены на сайте',
                'Возвращает прайсы всех страниц из pages.price для перепроверки: id/name/path/url страницы, '
                    . 'канонические columns и rows, raw JSON, найденные проблемы (issues) и количество строк. '
                    . 'По умолчанию только страницы с непустым прайсом; include_empty=true добавляет и остальные страницы. '
                    . 'search ищет по name, path и url.',
                $this->objectSchema(array(
                    'include_empty' => array('type' => 'boolean', 'description' => 'Включить страницы без прайса.', 'default' => false),
                    'search' => $this->strSchema('Поиск по названию, пути и URL страницы.'),
                    'limit' => array('type' => 'integer', 'description' => 'Максимум страниц (по умолчанию 200, максимум 1000).', 'default' => MCP_DEFAULT_PAGE_LIMIT),
                    'offset' => array('type' => 'integer', 'description' => 'Смещение.', 'default' => 0),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'price_get',
                'Получить прайс страницы',
                'Возвращает pages.price страницы (id или path) в каноническом виде: columns '
                    . '(name, extra, old_price, price с названиями), rows (name, extra, old_price, price), raw JSON и issues. '
                    . 'Скрытие пустых столбцов и «цены без скидки» выполняется только при выводе плагином.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Полный путь (например /price) или URL сайта.'),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'price_set',
                'Изменить прайс страницы',
                'Записывает pages.price страницы (id или path). Передайте либо rows — массив объектов '
                    . '{name, extra, old_price, price} (пустой массив очищает прайс), либо raw — JSON-строку того же формата. '
                    . 'columns — необязательные названия столбцов: объект {"name": "...", "extra": "...", "old_price": "...", "price": "..."} '
                    . 'или массив {"key": "...", "title": "..."}; по умолчанию сохраняются текущие названия. '
                    . 'В каждой непустой строке обязательна price — произвольная строка с ценой: число («1500», «1500,50»), «от 1000», «от 1000 рублей за сеанс», «1000руб», «1000\\2000», «1000 $» и т. п. old_price, если указана, должна по наибольшему числу в тексте быть строго больше price (для двух значений «1000\\2000» сравнивается 2000); если чисел нет — не должна совпадать с price. '
                    . 'Обновляет date_edit страницы.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Полный путь (например /price) или URL сайта.'),
                    'rows' => array(
                        'type' => 'array',
                        'description' => 'Строки прайса: [{"name":"...", "extra":"...", "old_price":"...", "price":"..."}]. Пустой массив очищает прайс.',
                        'items' => array('type' => 'object'),
                    ),
                    'columns' => array(
                        'description' => 'Названия столбцов прайса: объект key->title или массив {key,title}.',
                    ),
                    'raw' => $this->strSchema('Готовая JSON-строка прайса {"columns":[...],"rows":[...]}. Взаимоисключима с rows.'),
                ), array()),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'faqs_list',
                'Все FAQ на сайте',
                'Возвращает FAQ всех страниц из pages.faq: id/name/path/url страницы, rows '
                    . '(question, answer), raw JSON, issues и количество строк. '
                    . 'По умолчанию только страницы с непустым FAQ; include_empty=true добавляет и остальные страницы. '
                    . 'search ищет по name, path и url.',
                $this->objectSchema(array(
                    'include_empty' => array('type' => 'boolean', 'description' => 'Включить страницы без FAQ.', 'default' => false),
                    'search' => $this->strSchema('Поиск по названию, пути и URL страницы.'),
                    'limit' => array('type' => 'integer', 'description' => 'Максимум страниц (по умолчанию 200, максимум 1000).', 'default' => MCP_DEFAULT_PAGE_LIMIT),
                    'offset' => array('type' => 'integer', 'description' => 'Смещение.', 'default' => 0),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'faq_get',
                'Получить FAQ страницы',
                'Возвращает pages.faq страницы (id или path): rows (question, answer), raw JSON, issues, '
                    . 'а также готовые шорткоды для вывода аккордеона и списка.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Полный путь (например /about/team) или URL сайта.'),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'faq_set',
                'Изменить FAQ страницы',
                'Записывает pages.faq страницы (id или path). Передайте либо rows — массив объектов '
                    . '{question, answer} (пустой массив очищает FAQ), либо raw — JSON-строку того же формата. '
                    . 'Пустые строки и строки из одних пробелов отбрасываются. '
                    . 'В каждой заполненной строке обязательны вопрос и ответ. Обновляет date_edit страницы.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID строки main.'),
                    'path' => $this->strSchema('Полный путь (например /about/team) или URL сайта.'),
                    'rows' => array(
                        'type' => 'array',
                        'description' => 'Строки FAQ: [{"question":"...", "answer":"..."}]. Пустой массив очищает FAQ.',
                        'items' => array('type' => 'object'),
                    ),
                    'raw' => $this->strSchema('Готовая JSON-строка FAQ: [{"question":"...","answer":"..."}]. Взаимоисключима с rows.'),
                ), array()),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'component_info',
                'Информация о компоненте',
                'Как компонент устроен: файлы модуля, component.ini, инструкция mcp.md/README.md (если есть), '
                    . 'активные точки входа в main и таблицы БД, связанные с компонентом (по префиксу имени). '
                    . 'Вызывайте перед изменением контента, который обслуживает компонент (news, gallery, custom...).',
                $this->objectSchema(array(
                    'component' => $this->strSchema('Имя компонента, например news.'),
                    'include_instructions' => array('type' => 'boolean', 'description' => 'Вернуть текст инструкции (по умолчанию true).', 'default' => true),
                ), array('component')),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'text_files_list',
                'Список текстовых файлов',
                'Список доступных для чтения/записи текстовых файлов в корне сайта: robots.txt, .htaccess, llms.txt, '
                    . 'другие .txt/.xml/.json и .well-known/*.txt|json. PHP, config.ini, db.sqlite и файлы модулей недоступны.',
                $this->objectSchema(array(), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'text_files_get',
                'Прочитать текстовый файл',
                'Вернуть содержимое, размер, mtime и sha256. Для отсутствующего файла вернёт exists=false.',
                $this->objectSchema(array(
                    'name' => $this->strSchema('Имя файла: robots.txt, .htaccess, llms.txt, .well-known/security.txt и т.п.'),
                ), array('name')),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'text_files_update',
                'Изменить текстовый файл',
                'Создать или перезаписать разрешённый текстовый файл (robots.txt, .htaccess, llms.txt и т.п.). '
                    . 'Для защиты от конкурентных изменений можно передать expected_sha256 из text_files_get; '
                    . 'если файл изменился — ошибка. Запись атомарная настолько, насколько позволяет ФС (LOCK_EX).',
                $this->objectSchema(array(
                    'name' => $this->strSchema('Имя файла.'),
                    'content' => $this->strSchema('Новое содержимое целиком.'),
                    'expected_sha256' => $this->strSchema('Ожидаемый SHA-256 текущего файла (необязательно).'),
                    'create' => array('type' => 'boolean', 'description' => 'Создавать файл, если его нет (по умолчанию true).', 'default' => true),
                ), array('name', 'content')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'sitemap_get',
                'Получить карты сайта, новостей, блога, RSS и sitemap_feeds.xml',
                'Показывает физические файлы sitemap.xml, sitemap_news.xml, sitemap_blog.xml, rss_news.xml, rss_blog.xml и sitemap_feeds.xml в корне сайта (если есть) и предпросмотр XML, '
                    . 'который будет записан при генерации. Предпросмотр строится по main и не меняет файлы. '
                    . 'Генерация выполняется только из админки (sitemap_xml) или инструментом sitemap_generate; '
                    . 'публичный /sitemap2.xml отключён и отдаёт 404. '
                    . 'В ответе: файлы, XML, URL, фиды, предупреждения.',
                $this->objectSchema(array(
                    'include_xml' => array('type' => 'boolean', 'description' => 'Вернуть XML файлов и предпросмотра (по умолчанию true).', 'default' => true),
                    'include_urls' => array('type' => 'boolean', 'description' => 'Вернуть список URL и фидов (по умолчанию true).', 'default' => true),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'sitemap_generate',
                'Создать/обновить карты сайта, новостей, блога, RSS и sitemap_feeds.xml',
                'Пересобирает в корне сайта sitemap.xml (страницы из main), sitemap_news.xml, sitemap_blog.xml, rss_news.xml, rss_blog.xml '
                    . 'и sitemap_feeds.xml (индекс XML-карт), затем проверяет и обновляет строки Sitemap: в robots.txt. '
                    . 'Это та же операция, что кнопка в админке компонента sitemap_xml. '
                    . 'Если записей нет, соответствующие устаревшие файлы удаляются. '
                    . 'Возвращает ok, отчёт (sitemap, news, blog, rss_news, rss_blog, feeds, robots), состояние файлов и ошибки.',
                $this->objectSchema(array(), array()),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
        );
        return array_merge($tools, $this->contentToolDefinitions());
    }

    /**
     * Инструменты управления новостями и блогом (контент, таксономии, импорт).
     */
    private function contentToolDefinitions()
    {
        return array(
            $this->toolDef(
                'news_list',
                'Список новостей',
                'Постраничный список записей news. Доступны фильтры по категории, признаку is_category, статусу публикации и поисковой строке.',
                $this->objectSchema(array(
                    'parent_id' => array('type' => 'integer', 'description' => 'ID родительской категории (0 — корень).'),
                    'is_category' => array('type' => 'boolean', 'description' => 'true — только категории, false — только новости.'),
                    'published' => $this->strSchema('Фильтр по дате: all, published или scheduled.', array('enum' => array('all', 'published', 'scheduled')), 'all'),
                    'query' => $this->strSchema('Поиск по заголовку, анонсу, тексту и URL.'),
                    'order' => $this->strSchema('Сортировка: date_publish (по умолчанию), date_edit, date_create, id, header.'),
                    'limit' => array('type' => 'integer', 'description' => 'Размер страницы (1–500, по умолчанию 50).', 'default' => 50),
                    'offset' => array('type' => 'integer', 'description' => 'Смещение (по умолчанию 0).', 'default' => 0),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'news_get',
                'Получить новость',
                'Возвращает запись news по id со всеми SEO-полями и вычисленным URL.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID новости или категории.'),
                ), array('id')),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'news_save',
                'Создать или обновить новость',
                'Создаёт запись news (id не указан) или обновляет существующую. URL (slug) генерируется из header, если не передан; конфликты разрешаются суффиксом. Для категории передайте is_category=true.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID существующей записи (0 — новая).'),
                    'header' => $this->strSchema('Заголовок новости (обязателен для новой записи; используется как H1).'),
                    'url' => $this->strSchema('URL-сегмент (slug). Адрес строится по дереву категорий.'),
                    'overview' => $this->strSchema('Короткий анонс.'),
                    'text' => $this->strSchema('HTML-текст новости.'),
                    'photo' => $this->strSchema('Имя файла изображения в uploads/modules/news.'),
                    'title' => $this->strSchema('Meta title. Если пуст — формируется из header и названия сайта.'),
                    'keywords' => $this->strSchema('Meta keywords. Не дублируйте заголовок.'),
                    'description' => $this->strSchema('Meta description. Если пуст — формируется из анонса.'),
                    'date_publish' => $this->strSchema('Дата публикации: timestamp, YYYY-MM-DD или YYYY-MM-DD HH:MM (будущая дата — отложенная публикация).'),
                    'parent_id' => array('type' => 'integer', 'description' => 'ID родительской категории.'),
                    'parent' => $this->strSchema('URL или название родительской категории (альтернатива parent_id).'),
                    'is_category' => array('type' => 'boolean', 'description' => 'true — категория, false — новость.'),
                ), array()),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'news_delete',
                'Удалить новость',
                'Удаляет запись news по id. Категорию рекомендуется удалять только после переноса/удаления дочерних записей.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID записи news.'),
                ), array('id')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'news_import',
                'Массовый импорт новостей',
                'Импортирует массив новостей за один вызов. Родительские категории могут задаваться parent_id или parent (URL/название). Дубликат определяется по parent_id + url + is_category, существующая запись обновляется при upsert=true. Поддерживает dry_run.',
                $this->objectSchema(array(
                    'items' => array(
                        'type' => 'array',
                        'description' => 'Массив объектов с полями news. Обязателен header/title; остальные поля как в news_save. Для категории is_category=true.',
                        'items' => array('type' => 'object'),
                    ),
                    'upsert' => array('type' => 'boolean', 'description' => 'Обновлять существующие записи (по умолчанию true).', 'default' => true),
                    'dry_run' => array('type' => 'boolean', 'description' => 'Только проверить и посчитать, ничего не записывая.', 'default' => false),
                    'limit' => array('type' => 'integer', 'description' => 'Максимум элементов за вызов (по умолчанию 500).', 'default' => 500),
                ), array('items')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_list',
                'Список статей блога',
                'Постраничный список статей блога (включая черновики, фиксированные и отложенные). Фильтры: status, category, author, search.',
                $this->objectSchema(array(
                    'status' => $this->strSchema('Статус: draft, review, scheduled, published, archived.', array('enum' => array('draft', 'review', 'scheduled', 'published', 'archived'))),
                    'category_id' => array('type' => 'integer', 'description' => 'ID категории.'),
                    'author_id' => array('type' => 'integer', 'description' => 'ID автора.'),
                    'search' => $this->strSchema('Поиск по заголовку, slug и анонсу.'),
                    'limit' => array('type' => 'integer', 'description' => 'Размер страницы (по умолчанию 50).', 'default' => 50),
                    'offset' => array('type' => 'integer', 'description' => 'Смещение (по умолчанию 0).', 'default' => 0),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_get',
                'Получить статью блога',
                'Возвращает статью по id или slug со всеми SEO-полями, тегами, автором, категорией, серией и URL.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID статьи.'),
                    'slug' => $this->strSchema('Уникальный slug статьи (альтернатива id).'),
                ), array()),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_save',
                'Создать или обновить статью блога',
                'Создаёт статью (id не указан) или обновляет существующую с сохранением ревизии. Поддерживает черновики, ревью, отложенную публикацию, SEO-поля, теги, автора/категорию/серию и связанные статьи.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID статьи (0 — новая).'),
                    'title' => $this->strSchema('Заголовок статьи (обязателен для новой).'),
                    'slug' => $this->strSchema('Уникальный ЧПУ-slug; генерируется из title, если не передан.'),
                    'excerpt' => $this->strSchema('Анонс для списка и description.'),
                    'content' => $this->strSchema('HTML-контент статьи.'),
                    'cover' => $this->strSchema('Изображение обложки.'),
                    'status' => $this->strSchema('Статус: draft, review, scheduled, published, archived.', array('enum' => array('draft', 'review', 'scheduled', 'published', 'archived'))),
                    'published_at' => $this->strSchema('Дата публикации: timestamp, YYYY-MM-DD или YYYY-MM-DD HH:MM. Для scheduled обязательна.'),
                    'category_id' => array('type' => 'integer', 'description' => 'ID категории.'),
                    'category' => $this->strSchema('Название или slug категории; создаётся при отсутствии (альтернатива category_id).'),
                    'author_id' => array('type' => 'integer', 'description' => 'ID автора.'),
                    'author' => $this->strSchema('Имя или slug автора; создаётся при отсутствии.'),
                    'series_id' => array('type' => 'integer', 'description' => 'ID серии статей.'),
                    'series' => $this->strSchema('Название или slug серии.'),
                    'series_position' => array('type' => 'integer', 'description' => 'Позиция в серии.'),
                    'tags' => array('type' => 'array', 'description' => 'Имена или slug тегов; отсутствующие создаются.', 'items' => array('type' => 'string')),
                    'related_ids' => array('type' => 'array', 'description' => 'ID связанных статей.', 'items' => array('type' => 'integer')),
                    'meta_title' => $this->strSchema('Meta title (не дублируйте title).'),
                    'meta_description' => $this->strSchema('Meta description.'),
                    'meta_keywords' => $this->strSchema('Meta keywords.'),
                    'canonical' => $this->strSchema('Canonical URL (абсолютный или путь).'),
                    'robots' => $this->strSchema('Директива robots, например index,follow или noindex,follow.'),
                    'og_title' => $this->strSchema('og:title.'),
                    'og_description' => $this->strSchema('og:description.'),
                    'og_image' => $this->strSchema('og:image.'),
                    'is_featured' => array('type' => 'boolean', 'description' => 'Закрепить статью.'),
                    'note' => $this->strSchema('Комментарий к ревизии.'),
                ), array()),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_delete',
                'Удалить статью блога',
                'Удаляет статью, её связи тегов и ревизии.',
                $this->objectSchema(array(
                    'id' => array('type' => 'integer', 'description' => 'ID статьи.'),
                ), array('id')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
            $this->toolDef(
                'blog_import',
                'Массовый импорт статей блога',
                'Импортирует массив статей за один вызов. Поддерживает ссылки category/author/series по названию или slug, теги, SEO-поля и статусы. Дубликат определяется по slug. Предусмотрен dry_run.',
                $this->objectSchema(array(
                    'items' => array(
                        'type' => 'array',
                        'description' => 'Массив объектов статей. Поля как в blog_save; обязателен title.',
                        'items' => array('type' => 'object'),
                    ),
                    'status' => $this->strSchema('Статус для статей без status: draft, review, scheduled, published.', array('enum' => array('draft', 'review', 'scheduled', 'published')), 'draft'),
                    'upsert' => array('type' => 'boolean', 'description' => 'Обновлять существующие статьи (по умолчанию true).', 'default' => true),
                    'dry_run' => array('type' => 'boolean', 'description' => 'Только проверить и посчитать, ничего не записывая.', 'default' => false),
                    'limit' => array('type' => 'integer', 'description' => 'Максимум статей за вызов (по умолчанию 500).', 'default' => 500),
                ), array('items')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_taxonomy_list',
                'Справочники блога',
                'Возвращает категории (включая иерархию), теги, авторов или серии блога с количеством статей.',
                $this->objectSchema(array(
                    'type' => $this->strSchema('Тип справочника.', array('enum' => array('category', 'tag', 'author', 'series')), 'category'),
                ), array('type')),
                array('readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_taxonomy_save',
                'Создать или обновить элемент справочника блога',
                'Создаёт/обновляет категорию, тег, автора или серию. Для category доступны parent_id, sort, description, meta_title, meta_description; для author — position, bio, photo, same_as; для series — title, description; для tag — name.',
                $this->objectSchema(array(
                    'type' => $this->strSchema('Тип справочника.', array('enum' => array('category', 'tag', 'author', 'series'))),
                    'id' => array('type' => 'integer', 'description' => 'ID элемента (0 — новый).'),
                    'name' => $this->strSchema('Название (категория, тег, автор).'),
                    'title' => $this->strSchema('Название серии.'),
                    'slug' => $this->strSchema('URL-сегмент.'),
                    'description' => $this->strSchema('Описание.'),
                    'parent_id' => array('type' => 'integer', 'description' => 'ID родительской категории.'),
                    'sort' => array('type' => 'integer', 'description' => 'Порядок сортировки категории.'),
                    'position' => $this->strSchema('Должность автора.'),
                    'bio' => $this->strSchema('Биография автора.'),
                    'photo' => $this->strSchema('Фото автора.'),
                    'same_as' => array('type' => 'array', 'description' => 'Ссылки на профили автора (schema.org sameAs).', 'items' => array('type' => 'string')),
                    'meta_title' => $this->strSchema('Meta title.'),
                    'meta_description' => $this->strSchema('Meta description.'),
                ), array('type')),
                array('readOnlyHint' => false, 'destructiveHint' => false, 'idempotentHint' => true)
            ),
            $this->toolDef(
                'blog_taxonomy_delete',
                'Удалить элемент справочника блога',
                'Удаляет категорию, тег, автора или серию. Категория с дочерними элементами/статьями, автор со статьями и тег с публикациями не удаляются без предварительной привязки.',
                $this->objectSchema(array(
                    'type' => $this->strSchema('Тип справочника.', array('enum' => array('category', 'tag', 'author', 'series'))),
                    'id' => array('type' => 'integer', 'description' => 'ID элемента.'),
                ), array('type', 'id')),
                array('readOnlyHint' => false, 'destructiveHint' => true, 'idempotentHint' => false)
            ),
        );
    }

    private function toolDef($name, $title, $description, array $inputSchema, array $annotations = array())
    {
        $tool = array(
            'name' => $name,
            'description' => $description,
            'inputSchema' => $inputSchema,
        );
        if (!empty($annotations)) {
            $tool['annotations'] = array_merge(array('title' => $title), $annotations);
        } else {
            $tool['title'] = $title;
        }
        return $tool;
    }

    private function objectSchema(array $properties, array $required)
    {
        $schema = array(
            'type' => 'object',
            // Пустой массив в PHP кодируется как [], а JSON Schema ждёт объект.
            'properties' => empty($properties) ? new stdClass() : $properties,
            'additionalProperties' => false,
        );
        if (!empty($required)) {
            $schema['required'] = $required;
        }
        return $schema;
    }

    private function strSchema($description, array $extra = array(), $default = null)
    {
        $schema = array('type' => 'string', 'description' => $description);
        foreach ($extra as $k => $v) {
            $schema[$k] = $v;
        }
        if ($default !== null) {
            $schema['default'] = $default;
        }
        return $schema;
    }

    // ---------------------------------------------------------------------
    // Generic helpers
    // ---------------------------------------------------------------------

    private function getConfig()
    {
        if ($this->configCache !== null) {
            return $this->configCache;
        }
        $config = array();
        $file = $this->root . '/config.ini';
        if (is_file($file)) {
            $parsed = @parse_ini_file($file, false);
            if (is_array($parsed)) {
                $config = $parsed;
            }
        }
        $this->configCache = $config;
        return $config;
    }

    private function dbPath()
    {
        return $this->root . '/db.sqlite';
    }

    private function siteUrl()
    {
        $config = $this->getConfig();
        $url = isset($config['site_url']) ? trim((string) $config['site_url']) : '';
        return rtrim($url, '/');
    }

    private function pdo()
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }
        if (!is_file($this->dbPath())) {
            throw new UserCmsMcpException('Файл БД не найден: ' . $this->relativePath($this->dbPath()));
        }
        $pdo = new PDO(
            'sqlite:' . $this->dbPath(),
            null,
            null,
            array(
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            )
        );
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $this->pdo = $pdo;
        return $this->pdo;
    }

    private function closeDb()
    {
        $this->pdo = null;
    }

    private function fetchAll($sql, array $params = array())
    {
        $pdo = $this->pdo();
        if (!empty($params)) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll();
        }
        return $pdo->query($sql)->fetchAll();
    }

    private function fetchOne($sql, array $params = array())
    {
        $pdo = $this->pdo();
        if (!empty($params)) {
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $row = $stmt->fetch();
        } else {
            $row = $pdo->query($sql)->fetch();
        }
        return $row === false ? null : $row;
    }

    private function requireString(array $args, $key)
    {
        if (!isset($args[$key]) || !is_string($args[$key])) {
            throw new UserCmsMcpException('Параметр ' . $key . ' обязателен и должен быть строкой.');
        }
        return $args[$key];
    }

    private function optionalString(array $args, $key, $default = null)
    {
        if (!array_key_exists($key, $args) || $args[$key] === null) {
            return $default;
        }
        if (!is_string($args[$key])) {
            throw new UserCmsMcpException('Параметр ' . $key . ' должен быть строкой.');
        }
        return $args[$key];
    }

    private function optionalInt(array $args, $key, $default = null)
    {
        if (!array_key_exists($key, $args) || $args[$key] === null) {
            return $default;
        }
        if (!is_int($args[$key]) && !(is_string($args[$key]) && preg_match('/^-?\d+$/', $args[$key]))) {
            throw new UserCmsMcpException('Параметр ' . $key . ' должен быть целым числом.');
        }
        return (int) $args[$key];
    }

    private function optionalBool(array $args, $key, $default = false)
    {
        if (!array_key_exists($key, $args) || $args[$key] === null) {
            return (bool) $default;
        }
        if (is_bool($args[$key])) {
            return $args[$key];
        }
        throw new UserCmsMcpException('Параметр ' . $key . ' должен быть boolean.');
    }

    private function relativePath($path)
    {
        $path = str_replace('\\', '/', $path);
        $prefix = $this->root . '/';
        if (strpos($path, $prefix) === 0) {
            return substr($path, strlen($prefix));
        }
        return $path;
    }

    private function ensureDir($dir)
    {
        if (is_dir($dir)) {
            return;
        }
        if (!@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new UserCmsMcpException('Не удалось создать каталог: ' . $this->relativePath($dir));
        }
    }

    private function fileMtimeIso($mtime)
    {
        $mtime = (int) $mtime;
        return $mtime > 0 ? date('c', $mtime) : null;
    }

    private function normalizeLine($value)
    {
        return trim(str_replace(array("\r\n", "\r"), "\n", (string) $value));
    }

    private function textContains($haystack, $needle)
    {
        if ($needle === '') {
            return true;
        }
        if (function_exists('mb_stripos')) {
            return mb_stripos((string) $haystack, $needle, 0, 'UTF-8') !== false;
        }
        return stripos((string) $haystack, $needle) !== false;
    }

    // ---------------------------------------------------------------------
    // Backups
    // ---------------------------------------------------------------------

    /**
     * Реальная проверка записи. is_writable() на Windows может врать из-за ACL,
     * поэтому пробуем создать/удалить файл, а не доверяем только флагу.
     */
    private function canWriteDir($dir)
    {
        if (!is_dir($dir)) {
            return false;
        }
        $probe = $dir . '/.mcp-write-test-' . bin2hex(random_bytes(6));
        $ok = @file_put_contents($probe, '1');
        if ($ok === false) {
            return false;
        }
        @unlink($probe);
        return true;
    }

    private function canWriteFile($path)
    {
        if (!is_file($path)) {
            return false;
        }
        $handle = @fopen($path, 'r+b');
        if ($handle === false) {
            return false;
        }
        fclose($handle);
        return true;
    }

    private function ensureBackupDir()
    {
        $this->ensureDir($this->backupDir);
        if (!$this->canWriteDir($this->backupDir)) {
            throw new UserCmsMcpException('Каталог резервных копий недоступен для записи: temp/backups');
        }
    }

    private function sessionMarkerPath()
    {
        if ($this->sessionId === null) {
            return null;
        }
        $this->ensureDir($this->sessionDir);
        return $this->sessionDir . '/' . sha1($this->sessionId) . '.json';
    }

    /**
     * Автобэкап БД перед первым изменением в MCP-сессии.
     * Если клиент не присылает Mcp-Session-Id, бэкап делается перед каждым изменением
     * (это безопаснее, чем пропустить копию).
     */
    private function ensureAutoBackup($toolName)
    {
        $this->ensureBackupDir();
        $marker = $this->sessionMarkerPath();
        if ($marker !== null && is_file($marker)) {
            $info = json_decode((string) @file_get_contents($marker), true);
            if (is_array($info) && !empty($info['filename'])) {
                $candidate = $this->backupDir . '/' . basename((string) $info['filename']);
                if (is_file($candidate)) {
                    return array(
                        'created' => false,
                        'filename' => basename($candidate),
                        'reason' => 'Бэкап уже создан ранее в этой MCP-сессии.',
                    );
                }
            }
        }

        $filename = $this->createDbBackup();
        if ($marker !== null) {
            @file_put_contents($marker, $this->jsonEncode(array(
                'filename' => $filename,
                'created' => date('c'),
                'tool' => $toolName,
            )), LOCK_EX);
        }
        return array(
            'created' => true,
            'filename' => $filename,
            'reason' => 'Автоматический бэкап БД перед первым изменением.',
        );
    }

    private function markAutoBackupDone($filename, $toolName)
    {
        $marker = $this->sessionMarkerPath();
        if ($marker === null) {
            return;
        }
        @file_put_contents($marker, $this->jsonEncode(array(
            'filename' => $filename,
            'created' => date('c'),
            'tool' => $toolName,
        )), LOCK_EX);
    }

    private function uniqueFilePath($dir, $base, $extension)
    {
        $candidate = $dir . '/' . $base . $extension;
        $i = 2;
        while (file_exists($candidate)) {
            $candidate = $dir . '/' . $base . '-' . $i . $extension;
            $i++;
            if ($i > 10000) {
                throw new UserCmsMcpException('Не удалось подобрать уникальное имя файла.');
            }
        }
        return $candidate;
    }

    /**
     * Копия только БД. VACUUM INTO даёт консистентный снимок; при старом SQLite
     * используется copy() после checkpoint WAL.
     */
    private function createDbBackup()
    {
        $this->ensureBackupDir();
        if (!is_file($this->dbPath())) {
            throw new UserCmsMcpException('Файл БД не найден: db.sqlite');
        }
        $target = $this->uniqueFilePath($this->backupDir, 'db-' . date('Y-m-d-H-i-s'), '.sqlite');

        $created = false;
        try {
            $pdo = $this->pdo();
            $quoted = $pdo->quote($target);
            $pdo->exec('VACUUM INTO ' . $quoted);
            $created = is_file($target);
        } catch (Throwable $e) {
            $created = false;
        }

        if (!$created) {
            if (is_file($target)) {
                @unlink($target);
            }
            try {
                $pdo = $this->pdo();
                $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (Throwable $e) {
                // не критично для режима без WAL
            }
            if (!@copy($this->dbPath(), $target)) {
                throw new UserCmsMcpException('Не удалось скопировать db.sqlite в temp/backups.');
            }
        }

        if (!is_file($target) || filesize($target) <= 0) {
            @unlink($target);
            throw new UserCmsMcpException('Бэкап БД получился пустым.');
        }
        if (!$this->looksLikeSqlite($target)) {
            @unlink($target);
            throw new UserCmsMcpException('Созданный файл не похож на SQLite БД.');
        }
        @chmod($target, 0644);
        clearstatcache(true, $target);
        return basename($target);
    }

    private function looksLikeSqlite($path)
    {
        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return false;
        }
        $head = fread($fh, 16);
        fclose($fh);
        return $head === "SQLite format 3\0";
    }

    private function toolBackupsList(array $args)
    {
        $filter = $this->optionalString($args, 'type', 'all');
        if (!in_array($filter, array('all', 'db', 'full', 'no_uploads'), true)) {
            throw new UserCmsMcpException('type должен быть all, db, full или no_uploads.');
        }
        $items = array();
        if (is_dir($this->backupDir)) {
            $names = @scandir($this->backupDir);
            if (is_array($names)) {
                foreach ($names as $name) {
                    if ($name === '.' || $name === '..' || $name === '.gitignore') {
                        continue;
                    }
                    $path = $this->backupDir . '/' . $name;
                    if (!is_file($path)) {
                        continue;
                    }
                    $type = $this->detectBackupType($name);
                    if ($type === null) {
                        continue;
                    }
                    if ($filter !== 'all' && $type !== $filter) {
                        continue;
                    }
                    $items[] = array(
                        'filename' => $name,
                        'type' => $type,
                        'size' => filesize($path),
                        'mtime' => filemtime($path),
                        'mtime_iso' => $this->fileMtimeIso(filemtime($path)),
                    );
                }
            }
        }
        usort($items, function ($a, $b) {
            if ($a['mtime'] === $b['mtime']) {
                return strcmp($b['filename'], $a['filename']);
            }
            return $a['mtime'] < $b['mtime'] ? 1 : -1;
        });
        return array(
            'dir' => 'temp/backups',
            'count' => count($items),
            'files' => $items,
        );
    }

    private function detectBackupType($name)
    {
        $lower = strtolower($name);
        if (preg_match('/\.sqlite$/', $lower)) {
            return 'db';
        }
        if (preg_match('/-no-uploads\.zip$/', $lower)) {
            return 'no_uploads';
        }
        if (preg_match('/-full\.zip$/', $lower)) {
            return 'full';
        }
        if (preg_match('/\.zip$/', $lower)) {
            return 'full';
        }
        return null;
    }

    private function toolBackupCreate(array $args)
    {
        $type = $this->requireString($args, 'type');
        if (!in_array($type, array('db', 'full', 'no_uploads'), true)) {
            throw new UserCmsMcpException('type должен быть db, full или no_uploads.');
        }
        if ($type === 'db') {
            $filename = $this->createDbBackup();
            $size = filesize($this->backupDir . '/' . $filename);
            return array(
                'type' => 'db',
                'filename' => $filename,
                'size' => $size,
                'dir' => 'temp/backups',
            );
        }

        $filename = $this->createZipBackup($type);
        $size = filesize($this->backupDir . '/' . $filename);
        return array(
            'type' => $type,
            'filename' => $filename,
            'size' => $size,
            'dir' => 'temp/backups',
        );
    }

    private function createZipBackup($type)
    {
        if (!class_exists('ZipArchive')) {
            throw new UserCmsMcpException('Расширение ZipArchive не установлено; невозможен zip-бэкап.');
        }
        $this->ensureBackupDir();

        // Останавливаем WAL и закрываем соединение, чтобы db.sqlite в архиве был полным.
        if (is_file($this->dbPath())) {
            try {
                $pdo = $this->pdo();
                $pdo->exec('PRAGMA wal_checkpoint(TRUNCATE)');
            } catch (Throwable $e) {
                // продолжаем: даже если checkpoint не удался, копируем как есть
            }
            $this->closeDb();
        }

        $this->ensureDir($this->root . '/temp');
        $tmp = @tempnam($this->root . '/temp', 'mcpzip-');
        if ($tmp === false) {
            throw new UserCmsMcpException('Не удалось создать временный файл архива.');
        }
        $suffix = $type === 'no_uploads' ? 'no-uploads' : 'full';
        $target = $this->uniqueFilePath($this->backupDir, 'backup-' . date('Y-m-d-H-i-s'), '-' . $suffix . '.zip');

        $zip = new ZipArchive();
        $openResult = $zip->open($tmp, ZipArchive::OVERWRITE);
        if ($openResult !== true) {
            @unlink($tmp);
            throw new UserCmsMcpException('Не удалось открыть zip-архив для записи (код ' . $openResult . ').');
        }

        $added = 0;
        $skipped = array('temp');
        if ($type === 'no_uploads') {
            $skipped[] = 'uploads';
        }
        $skipped[] = 'db.sqlite-wal';
        $skipped[] = 'db.sqlite-shm';
        $skipped[] = 'db.sqlite-journal';

        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($this->root, FilesystemIterator::SKIP_DOTS)
            );
            foreach ($iterator as $fileInfo) {
                /** @var SplFileInfo $fileInfo */
                $full = str_replace('\\', '/', $fileInfo->getPathname());
                $relative = ltrim(substr($full, strlen($this->root)), '/');
                if ($relative === '') {
                    continue;
                }
                $lower = strtolower($relative);
                if ($lower === 'temp' || strpos($lower, 'temp/') === 0) {
                    continue;
                }
                if ($type === 'no_uploads' && ($lower === 'uploads' || strpos($lower, 'uploads/') === 0)) {
                    continue;
                }
                if (in_array($lower, array('db.sqlite-wal', 'db.sqlite-shm', 'db.sqlite-journal'), true)) {
                    continue;
                }
                if ($fileInfo->isLink()) {
                    continue;
                }
                if ($fileInfo->isDir()) {
                    continue;
                }
                if (!$fileInfo->isFile()) {
                    continue;
                }
                if (!$fileInfo->isReadable()) {
                    throw new UserCmsMcpException('Нет доступа для чтения файла: ' . $relative);
                }
                if (!$zip->addFile($full, $relative)) {
                    throw new UserCmsMcpException('Не удалось добавить файл в архив: ' . $relative);
                }
                $added++;
            }
            if ($added === 0) {
                throw new UserCmsMcpException('Не найдено файлов для резервной копии.');
            }
            if (!$zip->close()) {
                throw new UserCmsMcpException('Не удалось закрыть zip-архив.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($tmp);
            throw $e;
        }

        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            throw new UserCmsMcpException('Не удалось сохранить архив в temp/backups.');
        }
        @chmod($target, 0644);
        return basename($target);
    }

    private function toolBackupRestore(array $args)
    {
        $type = $this->requireString($args, 'type');
        if (!in_array($type, array('db', 'full', 'no_uploads'), true)) {
            throw new UserCmsMcpException('type должен быть db, full или no_uploads.');
        }
        $confirm = $this->optionalBool($args, 'confirm', false);
        if (!$confirm) {
            throw new UserCmsMcpException('Восстановление отменено: передайте confirm=true.');
        }
        if (!is_dir($this->backupDir)) {
            throw new UserCmsMcpException('Каталог temp/backups не найден.');
        }

        $filename = $this->optionalString($args, 'filename', null);
        $source = $this->resolveBackupForRestore($type, $filename);
        $entryPlan = null;

        if ($type === 'db') {
            if (!$this->looksLikeSqlite($source['path'])) {
                throw new UserCmsMcpException('Файл не является корректной SQLite БД: ' . $source['filename']);
            }
        } else {
            $entryPlan = $this->planZipRestore($source['path'], $type);
        }

        // Safety-бэкап всегда, даже если автобэкап уже делался.
        $safety = $this->createDbBackup();
        $this->markAutoBackupDone($safety, 'backup_restore');

        if ($type === 'db') {
            $this->restoreDbFromFile($source['path'], $safety);
            return array(
                'type' => 'db',
                'restored' => true,
                'filename' => $source['filename'],
                'safety_backup' => $safety,
                'note' => 'Восстановлена только БД. Файлы сайта не изменялись.',
            );
        }

        $this->restoreZipEntries($source['path'], $entryPlan);
        $restoredDb = false;
        foreach ($entryPlan['extracted'] as $entry) {
            if (strtolower($entry['name']) === 'db.sqlite') {
                $restoredDb = true;
                break;
            }
        }
        if ($restoredDb) {
            $this->verifyDbQuickCheck($safety);
        }
        $this->clearPhpCacheAfterRestore();
        return array(
            'type' => $type,
            'restored' => true,
            'filename' => $source['filename'],
            'safety_backup' => $safety,
            'extracted' => $entryPlan['extracted'],
            'extracted_count' => count($entryPlan['extracted']),
            'skipped' => $entryPlan['skipped'],
            'note' => 'Файлы распакованы поверх текущих. temp/, mcp.php, mcp_pass.php и WAL/SHM-файлы БД пропущены. '
                . 'Если менялись PHP-файлы, при отключённой проверке timestamp может потребоваться перезапуск PHP/opcache.',
        );
    }

    private function resolveBackupForRestore($type, $filename)
    {
        $filtered = array();
        $names = @scandir($this->backupDir);
        if (!is_array($names)) {
            throw new UserCmsMcpException('Не удалось прочитать temp/backups.');
        }
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $this->backupDir . '/' . $name;
            if (!is_file($path)) {
                continue;
            }
            $detected = $this->detectBackupType($name);
            if ($detected === null || $detected !== $type) {
                continue;
            }
            $filtered[] = array(
                'filename' => $name,
                'path' => $path,
                'mtime' => filemtime($path),
            );
        }

        if ($filename !== null) {
            $filename = basename(str_replace('\\', '/', $filename));
            $found = null;
            foreach ($filtered as $item) {
                if ($item['filename'] === $filename) {
                    $found = $item;
                    break;
                }
            }
            if ($found === null) {
                throw new UserCmsMcpException(
                    'Файл ' . $filename . ' не найден в temp/backups или не соответствует типу ' . $type . '.'
                );
            }
            return $found;
        }

        if (empty($filtered)) {
            throw new UserCmsMcpException('В temp/backups нет файлов типа ' . $type . '.');
        }
        usort($filtered, function ($a, $b) {
            if ($a['mtime'] === $b['mtime']) {
                return strcmp($b['filename'], $a['filename']);
            }
            return $a['mtime'] < $b['mtime'] ? 1 : -1;
        });
        return $filtered[0];
    }

    private function normalizeZipEntryName($name)
    {
        $name = str_replace('\\', '/', (string) $name);
        while (strpos($name, './') === 0) {
            $name = substr($name, 2);
        }
        if ($name === '' || $name === '.') {
            return '';
        }
        if (strpos($name, "\0") !== false) {
            throw new UserCmsMcpException('Архив содержит недопустимый путь (NUL).');
        }
        if ($name[0] === '/' || preg_match('/^[A-Za-z]:/', $name)) {
            throw new UserCmsMcpException('Архив содержит абсолютный путь: ' . $name);
        }
        $parts = explode('/', $name);
        foreach ($parts as $part) {
            if ($part === '..') {
                throw new UserCmsMcpException('Архив содержит недопустимый путь (..): ' . $name);
            }
        }
        return $name;
    }

    /**
     * Проверяет все записи архива до восстановления и составляет план распаковки.
     */
    private function planZipRestore($zipPath, $type)
    {
        if (!class_exists('ZipArchive')) {
            throw new UserCmsMcpException('Расширение ZipArchive не установлено; невозможно восстановление zip.');
        }
        $zip = new ZipArchive();
        $opened = $zip->open($zipPath);
        if ($opened !== true) {
            throw new UserCmsMcpException('Не удалось открыть архив (код ' . $opened . ').');
        }

        $extracted = array();
        $skipped = array();
        $seen = array();
        try {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $this->normalizeZipEntryName($zip->getNameIndex($i));
                if ($name === '') {
                    continue;
                }
                if (substr($name, -1) === '/') {
                    continue;
                }
                $lower = strtolower($name);
                if (strpos($lower, 'temp/') === 0 || $lower === 'temp') {
                    $skipped[] = $name;
                    continue;
                }
                if ($lower === 'mcp.php' || $lower === 'mcp_pass.php') {
                    $skipped[] = $name;
                    continue;
                }
                if (in_array($lower, array('db.sqlite-wal', 'db.sqlite-shm', 'db.sqlite-journal'), true)) {
                    $skipped[] = $name;
                    continue;
                }
                if ($lower === 'db.sqlite') {
                    $stream = $zip->getStream($zip->getNameIndex($i));
                    if ($stream === false) {
                        throw new UserCmsMcpException('Не удалось прочитать db.sqlite из архива.');
                    }
                    $head = fread($stream, 16);
                    fclose($stream);
                    if ($head !== "SQLite format 3\0") {
                        throw new UserCmsMcpException('db.sqlite внутри архива не является корректной SQLite БД.');
                    }
                }
                if ($type === 'no_uploads' && (strpos($lower, 'uploads/') === 0 || $lower === 'uploads')) {
                    $skipped[] = $name;
                    continue;
                }
                if (isset($seen[$lower])) {
                    throw new UserCmsMcpException('Архив содержит дублирующийся путь: ' . $name);
                }
                $seen[$lower] = true;
                $extracted[] = array('index' => $i, 'name' => $name);
            }
        } finally {
            $zip->close();
        }

        if (empty($extracted)) {
            throw new UserCmsMcpException('В архиве нет файлов для восстановления.');
        }
        return array('extracted' => $extracted, 'skipped' => $skipped);
    }

    private function restoreDbFromFile($sourcePath, $safetyBackup)
    {
        $this->closeDb();
        $tmp = $this->dbPath() . '.mcp-restore-' . $this->randomHex(4) . '.tmp';
        if (!@copy($sourcePath, $tmp)) {
            throw new UserCmsMcpException('Не удалось подготовить временную копию БД.');
        }
        $this->removeSqliteSidecars();

        $moved = @rename($tmp, $this->dbPath());
        if (!$moved) {
            if (!@copy($tmp, $this->dbPath())) {
                @unlink($tmp);
                throw new UserCmsMcpException(
                    'Не удалось заменить db.sqlite. Доступен safety-бэкап: ' . $safetyBackup
                );
            }
            @unlink($tmp);
        }
        $this->removeSqliteSidecars();
        clearstatcache(true, $this->dbPath());
        $this->configCache = null;
        $this->pagesContext = null;

        $this->verifyDbQuickCheck($safetyBackup);
    }

    private function verifyDbQuickCheck($safetyBackup)
    {
        try {
            $pdo = $this->pdo();
            $check = $pdo->query('PRAGMA quick_check')->fetch(PDO::FETCH_NUM);
            if (!is_array($check) || !isset($check[0]) || strtolower((string) $check[0]) !== 'ok') {
                throw new UserCmsMcpException('SQLite quick_check не прошёл после восстановления.');
            }
        } catch (Throwable $e) {
            throw new UserCmsMcpException(
                'БД восстановлена, но проверка не прошла: ' . $e->getMessage()
                . '. Safety-бэкап: ' . $safetyBackup
            );
        }
    }

    private function removeSqliteSidecars()
    {
        foreach (array('-wal', '-shm', '-journal') as $suffix) {
            $file = $this->dbPath() . $suffix;
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    private function restoreZipEntries($zipPath, array $plan)
    {
        if (!class_exists('ZipArchive')) {
            throw new UserCmsMcpException('Расширение ZipArchive не установлено; невозможно восстановление zip.');
        }
        $zip = new ZipArchive();
        $opened = $zip->open($zipPath);
        if ($opened !== true) {
            throw new UserCmsMcpException('Не удалось открыть архив (код ' . $opened . ').');
        }

        $this->closeDb();
        $rootReal = realpath($this->root);
        if ($rootReal === false) {
            $zip->close();
            throw new UserCmsMcpException('Не удалось определить корень сайта.');
        }
        $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/');

        try {
            foreach ($plan['extracted'] as $entry) {
                $name = $entry['name'];
                $dest = $this->root . '/' . ltrim($name, '/');
                $destDir = dirname($dest);
                if (!is_dir($destDir)) {
                    $this->ensureDir($destDir);
                }
                $destDirReal = realpath($destDir);
                if ($destDirReal === false) {
                    throw new UserCmsMcpException('Не удалось определить каталог для файла: ' . $name);
                }
                $destDirReal = rtrim(str_replace('\\', '/', $destDirReal), '/');
                if (strcasecmp($destDirReal, $rootReal) !== 0 && strpos($destDirReal . '/', $rootReal . '/') !== 0) {
                    throw new UserCmsMcpException('Путь выходит за пределы сайта: ' . $name);
                }
                if (is_link($dest)) {
                    throw new UserCmsMcpException('Цель восстановления является символической ссылкой: ' . $name);
                }
                if (is_dir($dest)) {
                    throw new UserCmsMcpException('Цель восстановления является каталогом: ' . $name);
                }
                $in = $zip->getStream($zip->getNameIndex($entry['index']));
                if ($in === false) {
                    throw new UserCmsMcpException('Не удалось прочитать файл из архива: ' . $name);
                }
                $out = @fopen($dest, 'wb');
                if ($out === false) {
                    fclose($in);
                    throw new UserCmsMcpException('Не удалось открыть для записи: ' . $name);
                }
                while (!feof($in)) {
                    $chunk = fread($in, 8192);
                    if ($chunk === false) {
                        fclose($in);
                        fclose($out);
                        throw new UserCmsMcpException('Ошибка чтения из архива: ' . $name);
                    }
                    if ($chunk !== '' && fwrite($out, $chunk) === false) {
                        fclose($in);
                        fclose($out);
                        throw new UserCmsMcpException('Ошибка записи файла: ' . $name);
                    }
                }
                fclose($in);
                fclose($out);
                @chmod($dest, 0644);
            }
        } finally {
            $zip->close();
        }

        $this->removeSqliteSidecars();
        clearstatcache();
        $this->configCache = null;
        $this->pagesContext = null;
    }

    private function clearPhpCacheAfterRestore()
    {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
    }

    // ---------------------------------------------------------------------
    // Pages
    // ---------------------------------------------------------------------

    private function loadPagesContext()
    {
        if ($this->pagesContext !== null) {
            return $this->pagesContext;
        }
        $rows = $this->fetchAll('SELECT * FROM main ORDER BY id ASC');
        $byId = array();
        $children = array();
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $byId[$id] = $row;
            $parent = (int) $row['parent_id'];
            if (!isset($children[$parent])) {
                $children[$parent] = 0;
            }
            $children[$parent]++;
        }
        $pathMemo = array();
        $handlerMemo = array();
        $paths = array();
        $handlers = array();
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            $paths[$id] = $this->resolvePagePath($id, $byId, $pathMemo);
            $handlers[$id] = $this->resolvePageHandler($id, $byId, $handlerMemo);
        }

        $this->pagesContext = array(
            'rows' => $rows,
            'byId' => $byId,
            'paths' => $paths,
            'handlers' => $handlers,
            'children' => $children,
        );
        return $this->pagesContext;
    }

    private function resolvePagePath($id, array &$byId, array &$memo, array $stack = array())
    {
        if (isset($memo[$id])) {
            return $memo[$id];
        }
        if (!isset($byId[$id]) || isset($stack[$id])) {
            return '';
        }
        $stack[$id] = true;
        $row = $byId[$id];
        $slug = trim((string) $row['url'], '/');
        $parent = (int) $row['parent_id'];

        if ($parent <= 0 || $parent === $id || !isset($byId[$parent])) {
            $path = ($slug === '') ? '/' : '/' . $slug;
        } else {
            $base = $this->resolvePagePath($parent, $byId, $memo, $stack);
            if ($base === '') {
                $base = '/';
            }
            if ($slug === '') {
                $path = $base;
            } else {
                $path = rtrim($base, '/') . '/' . $slug;
            }
        }
        $path = preg_replace('#/+#', '/', $path);
        if ($path === '') {
            $path = '/';
        }
        $memo[$id] = $path;
        return $path;
    }

    private function resolvePageHandler($id, array &$byId, array &$memo, array $stack = array())
    {
        if (isset($memo[$id])) {
            return $memo[$id];
        }
        if (!isset($byId[$id]) || isset($stack[$id])) {
            return array('handler' => 'pages', 'root_id' => null);
        }
        $stack[$id] = true;
        $row = $byId[$id];
        $component = trim((string) $row['component']);
        if ($component !== '' && $component !== 'pages') {
            $result = array('handler' => $component, 'root_id' => $id);
            $memo[$id] = $result;
            return $result;
        }
        $parent = (int) $row['parent_id'];
        if ($parent > 0 && $parent !== $id && isset($byId[$parent])) {
            $result = $this->resolvePageHandler($parent, $byId, $memo, $stack);
            $memo[$id] = $result;
            return $result;
        }
        $result = array('handler' => 'pages', 'root_id' => null);
        $memo[$id] = $result;
        return $result;
    }

    private function absolutePageUrl($path)
    {
        $site = $this->siteUrl();
        if ($site === '') {
            return $path;
        }
        return $site . ($path === '/' ? '/' : $path);
    }

    private function pageFields()
    {
        return array(
            'id', 'page_id', 'parent_id', 'name', 'title', 'keywords', 'description',
            'slug', 'path', 'url', 'component', 'handler', 'managed_by_component',
            'component_root_url', 'instructions_available', 'view', 'theme_view',
            'date_add', 'date_edit', 'children_count', 'text',
        );
    }

    private function buildPageData(array $row, array $ctx, $text = null, $withText = false)
    {
        $id = (int) $row['id'];
        $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
        $handlerInfo = isset($ctx['handlers'][$id])
            ? $ctx['handlers'][$id]
            : array('handler' => 'pages', 'root_id' => null);
        $handler = $handlerInfo['handler'];
        $rootId = $handlerInfo['root_id'];
        $meta = $handler === 'pages' ? array('instructions_available' => false) : $this->getComponentMeta($handler, false);

        $data = array(
            'id' => $id,
            'page_id' => isset($row['page_id']) && $row['page_id'] !== null ? (int) $row['page_id'] : null,
            'parent_id' => (int) $row['parent_id'],
            'name' => (string) $row['name'],
            'title' => (string) $row['title'],
            'keywords' => (string) $row['keywords'],
            'description' => (string) $row['description'],
            'slug' => (string) $row['url'],
            'path' => $path,
            'url' => $this->absolutePageUrl($path),
            'component' => (string) $row['component'],
            'handler' => $handler,
            'managed_by_component' => $handler !== 'pages',
            'component_root_url' => $rootId !== null && isset($ctx['paths'][$rootId])
                ? $this->absolutePageUrl($ctx['paths'][$rootId])
                : null,
            'instructions_available' => !empty($meta['instructions_available']),
            'view' => isset($row['view']) ? (string) $row['view'] : '',
            'theme_view' => isset($row['theme_view']) ? (string) $row['theme_view'] : '',
            'date_add' => isset($row['date_add']) ? $this->fileMtimeIso($row['date_add']) : null,
            'date_edit' => isset($row['date_edit']) ? $this->fileMtimeIso($row['date_edit']) : null,
            'children_count' => isset($ctx['children'][$id]) ? (int) $ctx['children'][$id] : 0,
        );
        if ($withText) {
            if ($text === null && array_key_exists('text', $row)) {
                $text = $row['text'];
            }
            $data['text'] = $text;
        }
        return $data;
    }

    private function filterPageData(array $data, array $fields)
    {
        $out = array();
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $out[$field] = $data[$field];
            } else {
                $out[$field] = null;
            }
        }
        return $out;
    }

    private function toolPagesList(array $args)
    {
        $ctx = $this->loadPagesContext();

        $fieldsProvided = array_key_exists('fields', $args) && $args['fields'] !== null;
        $defaultFields = array('id', 'name', 'title', 'slug', 'path', 'url', 'component', 'handler', 'parent_id', 'date_edit');
        if ($fieldsProvided) {
            if (!is_array($args['fields']) || empty($args['fields'])) {
                throw new UserCmsMcpException('fields должен быть непустым массивом имён полей.');
            }
            $fields = array();
            $allowed = $this->pageFields();
            foreach ($args['fields'] as $field) {
                if (!is_string($field) || !in_array($field, $allowed, true)) {
                    throw new UserCmsMcpException(
                        'Неизвестное поле: ' . (is_scalar($field) ? (string) $field : '?')
                        . '. Доступны: ' . implode(', ', $allowed)
                    );
                }
                if (!in_array($field, $fields, true)) {
                    $fields[] = $field;
                }
            }
        } else {
            $fields = $defaultFields;
        }

        $includeContent = $this->optionalBool($args, 'include_content', false);
        if ($includeContent && !in_array('text', $fields, true)) {
            $fields[] = 'text';
        }
        $includeComponents = array_key_exists('include_components', $args)
            ? $this->optionalBool($args, 'include_components', true)
            : !$fieldsProvided;
        $includeInstructions = $this->optionalBool($args, 'include_instructions', false);
        if ($includeInstructions) {
            $includeComponents = true;
        }

        $filterComponent = $this->optionalString($args, 'component', null);
        $filterHandler = $this->optionalString($args, 'handler', null);
        $filterParent = $this->optionalInt($args, 'parent_id', null);
        $search = $this->optionalString($args, 'search', null);
        if ($search !== null) {
            $search = trim($search);
        }
        $order = $this->optionalString($args, 'order', 'path');
        if (!in_array($order, array('path', 'id', 'date_edit', 'name'), true)) {
            throw new UserCmsMcpException('order должен быть path, id, date_edit или name.');
        }

        $filtered = array();
        foreach ($ctx['rows'] as $row) {
            $id = (int) $row['id'];
            if ($filterComponent !== null && (string) $row['component'] !== $filterComponent) {
                continue;
            }
            if ($filterHandler !== null && $ctx['handlers'][$id]['handler'] !== $filterHandler) {
                continue;
            }
            if ($filterParent !== null && (int) $row['parent_id'] !== $filterParent) {
                continue;
            }
            if ($search !== null && $search !== '') {
                $haystack = implode(' ', array(
                    (string) $row['name'],
                    (string) $row['title'],
                    (string) $row['url'],
                    isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '',
                    (string) $row['description'],
                ));
                if (!$this->textContains($haystack, $search)) {
                    continue;
                }
            }
            $filtered[] = $row;
        }

        usort($filtered, function ($a, $b) use ($order, $ctx) {
            $idA = (int) $a['id'];
            $idB = (int) $b['id'];
            if ($order === 'id') {
                return $idA === $idB ? 0 : ($idA < $idB ? -1 : 1);
            }
            if ($order === 'date_edit') {
                $va = isset($a['date_edit']) ? (int) $a['date_edit'] : 0;
                $vb = isset($b['date_edit']) ? (int) $b['date_edit'] : 0;
                if ($va === $vb) {
                    return $idB <=> $idA;
                }
                return $va < $vb ? 1 : -1;
            }
            if ($order === 'name') {
                $va = function_exists('mb_strtolower') ? mb_strtolower((string) $a['name'], 'UTF-8') : strtolower((string) $a['name']);
                $vb = function_exists('mb_strtolower') ? mb_strtolower((string) $b['name'], 'UTF-8') : strtolower((string) $b['name']);
                $cmp = strcmp($va, $vb);
                return $cmp === 0 ? ($idA < $idB ? -1 : 1) : $cmp;
            }
            $pa = isset($ctx['paths'][$idA]) ? $ctx['paths'][$idA] : '';
            $pb = isset($ctx['paths'][$idB]) ? $ctx['paths'][$idB] : '';
            $cmp = strcmp($pa, $pb);
            if ($cmp === 0) {
                return $idA === $idB ? 0 : ($idA < $idB ? -1 : 1);
            }
            return $cmp;
        });

        $limit = $this->optionalInt($args, 'limit', MCP_DEFAULT_PAGE_LIMIT);
        if ($limit === null || $limit < 1) {
            throw new UserCmsMcpException('limit должен быть положительным целым.');
        }
        if ($limit > MCP_MAX_PAGE_LIMIT) {
            $limit = MCP_MAX_PAGE_LIMIT;
        }
        $offset = $this->optionalInt($args, 'offset', 0);
        if ($offset === null || $offset < 0) {
            throw new UserCmsMcpException('offset не может быть отрицательным.');
        }

        $needText = in_array('text', $fields, true);
        $textMap = array();
        if ($needText) {
            foreach ($this->fetchAll('SELECT main_id, text FROM pages') as $p) {
                $textMap[(int) $p['main_id']] = $p['text'];
            }
        }
        $pageRows = array_slice($filtered, $offset, $limit);
        $pages = array();
        foreach ($pageRows as $row) {
            $id = (int) $row['id'];
            $text = array_key_exists($id, $textMap) ? $textMap[$id] : null;
            $data = $this->buildPageData($row, $ctx, $text, $needText);
            $pages[] = $this->filterPageData($data, $fields);
        }

        $result = array(
            'site_url' => $this->siteUrl(),
            'total' => count($filtered),
            'count' => count($pages),
            'offset' => $offset,
            'limit' => $limit,
            'fields' => $fields,
            'pages' => $pages,
        );

        if ($includeComponents) {
            $components = array();
            foreach ($ctx['rows'] as $row) {
                $id = (int) $row['id'];
                $handler = $ctx['handlers'][$id]['handler'];
                if (!isset($components[$handler])) {
                    $meta = $this->getComponentMeta($handler, $includeInstructions);
                    $components[$handler] = array(
                        'handler' => $handler,
                        'title' => isset($meta['title']) ? $meta['title'] : $handler,
                        'global' => $handler === 'pages',
                        'framework' => !empty($meta['framework']),
                        'structure_hint' => isset($meta['structure_hint']) ? $meta['structure_hint'] : '',
                        'instructions_available' => !empty($meta['instructions_available']),
                        'instructions_source' => isset($meta['instructions_source']) ? $meta['instructions_source'] : null,
                        'entry_points' => array(),
                    );
                    if ($includeInstructions) {
                        $components[$handler]['instructions'] = isset($meta['instructions']) ? $meta['instructions'] : null;
                        $components[$handler]['instructions_truncated'] = !empty($meta['instructions_truncated']);
                    }
                }
                if ($ctx['handlers'][$id]['root_id'] === $id) {
                    $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '';
                    $components[$handler]['entry_points'][] = array(
                        'id' => $id,
                        'path' => $path,
                        'url' => $this->absolutePageUrl($path),
                        'name' => (string) $row['name'],
                    );
                }
            }
            ksort($components);
            $result['components'] = $components;
            $result['structure_notes'] = array(
                'URL = site_url + path. path строится по цепочке parent_id + поле main.url (slug).',
                'handler — компонент, который реально обслуживает URL. Если строка pages лежит под компонентом (например /news/foo), handler=news; её title/text могут не использоваться компонентом.',
                'Строки с component != pages — точки входа компонентов. Для изменения их контента вызывайте component_info и работайте с таблицами компонента, а не с main/pages.',
                'Для контента компонента без инструкции mcp.md ориентируйтесь на controller/model компонента и таблицы из component_info.',
            );
        }

        return $result;
    }

    private function toolPagesGet(array $args)
    {
        $row = $this->locatePage($args, $includeText = true);
        $ctx = $this->loadPagesContext();
        $includeContent = $this->optionalBool($args, 'include_content', true);
        $data = $this->buildPageData($row, $ctx, isset($row['text']) ? $row['text'] : null, $includeContent);
        if (!$includeContent) {
            unset($data['text']);
        }
        if ($this->optionalBool($args, 'include_price', true)) {
            $data['price'] = $this->mcpPricePayload(isset($row['price']) ? $row['price'] : '');
        }
        if ($this->optionalBool($args, 'include_faq', true)) {
            if ($this->mcpFaqColumnAvailable()) {
                $data['faq'] = $this->mcpFaqPayload(isset($row['faq']) ? $row['faq'] : '');
            } else {
                $data['faq'] = array(
                    'has_faq' => false,
                    'items_count' => 0,
                    'rows' => array(),
                    'raw' => '',
                    'issues' => array(),
                );
            }
        }
        $result = array('page' => $data);
        if ($data['handler'] !== 'pages') {
            $result['warnings'] = array(
                'Страница находится в зоне компонента ' . $data['handler'] . '. Если это обычная pages-страница под /' .
                $data['handler'] . '/, её title/text могут не использоваться компонентом. Вызовите component_info.',
            );
        }
        return $result;
    }

    private function locatePage(array $args, $withText = false)
    {
        $hasId = array_key_exists('id', $args) && $args['id'] !== null;
        $hasPath = array_key_exists('path', $args) && $args['path'] !== null && $args['path'] !== '';
        if (!$hasId && !$hasPath) {
            throw new UserCmsMcpException('Укажите id или path страницы.');
        }
        if ($hasId && $hasPath) {
            throw new UserCmsMcpException('Укажите что-то одно: id или path.');
        }

        if ($hasId) {
            $id = $this->optionalInt($args, 'id', null);
            if ($id === null || $id < 1) {
                throw new UserCmsMcpException('id должен быть положительным целым.');
            }
            $row = $this->fetchPageRow($id, $withText);
            if ($row === null) {
                throw new UserCmsMcpException('Страница с id=' . $id . ' не найдена.');
            }
            return $row;
        }

        $path = $this->normalizePageInputPath($this->requireString($args, 'path'));
        $ctx = $this->loadPagesContext();
        $found = null;
        foreach ($ctx['paths'] as $id => $existingPath) {
            if ($existingPath === $path) {
                $found = (int) $id;
                break;
            }
        }
        if ($found === null) {
            // Мягкий fallback: иногда агент присылает URL с завершающим слешем или в другом регистре.
            foreach ($ctx['paths'] as $id => $existingPath) {
                if (strcasecmp($existingPath, $path) === 0) {
                    $found = (int) $id;
                    break;
                }
            }
        }
        if ($found === null) {
            throw new UserCmsMcpException('Страница с path=' . $path . ' не найдена. Используйте pages_list.');
        }
        $row = $this->fetchPageRow($found, $withText);
        if ($row === null) {
            throw new UserCmsMcpException('Страница с path=' . $path . ' не найдена.');
        }
        return $row;
    }

    private function fetchPageRow($id, $withText = true)
    {
        if ($withText) {
            $priceSelect = $this->mcpPriceColumnAvailable() ? 'p.price' : "'' AS price";
            $faqSelect = $this->mcpFaqColumnAvailable() ? 'p.faq' : "'' AS faq";
            return $this->fetchOne(
                'SELECT m.*, p.text, ' . $priceSelect . ', ' . $faqSelect . ', p.id AS page_id FROM main m LEFT JOIN pages p ON p.main_id = m.id WHERE m.id = ? LIMIT 1',
                array((int) $id)
            );
        }
        return $this->fetchOne('SELECT * FROM main WHERE id = ? LIMIT 1', array((int) $id));
    }

    private function normalizePageInputPath($input)
    {
        $raw = trim((string) $input);
        if ($raw === '') {
            return '/';
        }
        if (preg_match('#^https?://#i', $raw)) {
            $path = parse_url($raw, PHP_URL_PATH);
            if ($path === false || $path === null) {
                throw new UserCmsMcpException('Не удалось разобрать URL: ' . $input);
            }
            $raw = (string) $path;
            $sitePath = parse_url($this->siteUrl(), PHP_URL_PATH);
            if (is_string($sitePath) && $sitePath !== '' && $sitePath !== '/') {
                $sitePath = rtrim($sitePath, '/');
                if (strpos($raw, $sitePath . '/') === 0) {
                    $raw = substr($raw, strlen($sitePath));
                } elseif ($raw === $sitePath) {
                    $raw = '/';
                }
            }
        }
        $raw = rawurldecode($raw);
        $raw = preg_replace('#/+#', '/', $raw);
        if ($raw === '' || $raw === '/') {
            return '/';
        }
        $raw = '/' . ltrim($raw, '/');
        return rtrim($raw, '/');
    }

    private function translit($text)
    {
        $upper = array(
            'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Е' => 'E', 'Ё' => 'Yo', 'Ж' => 'Zh',
            'З' => 'Z', 'И' => 'I', 'Й' => 'Y', 'К' => 'K', 'Л' => 'L', 'М' => 'M', 'Н' => 'N', 'О' => 'O',
            'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'У' => 'U', 'Ф' => 'F', 'Х' => 'Kh', 'Ц' => 'Ts',
            'Ч' => 'Ch', 'Ш' => 'Sh', 'Щ' => 'Shch', 'Ъ' => '', 'Ы' => 'Y', 'Ь' => '', 'Э' => 'E', 'Ю' => 'Yu',
            'Я' => 'Ya', 'Ї' => 'I', 'Є' => 'Ie', 'І' => 'I', 'Ґ' => 'G',
        );
        $lower = array(
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'zh',
            'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o',
            'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'kh', 'ц' => 'ts',
            'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '', 'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu',
            'я' => 'ya', 'ї' => 'i', 'є' => 'ie', 'і' => 'i', 'ґ' => 'g',
        );
        return strtr((string) $text, array_merge($upper, $lower));
    }

    private function makeSlug($text, $strict = false)
    {
        $text = $this->translit((string) $text);
        $text = strtolower($text);
        $text = str_replace(array('   ', '  ', ' '), '-', $text);
        $text = preg_replace('/[^a-z0-9._-]/u', '', $text);
        $text = trim((string) $text, "-");
        if ($text === '' && $strict) {
            throw new UserCmsMcpException('URL после нормализации пуст; задайте латинский slug.');
        }
        return $text;
    }

    private function validateViewName($value, $field)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return 'index';
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $value) || strpos($value, '..') !== false) {
            throw new UserCmsMcpException('Недопустимое имя шаблона в ' . $field . ': ' . $value);
        }
        return $value;
    }

    private function slugExists($slug, $exceptId = null)
    {
        if ($exceptId !== null) {
            $row = $this->fetchOne('SELECT id FROM main WHERE url = ? AND id <> ? LIMIT 1', array($slug, (int) $exceptId));
        } else {
            $row = $this->fetchOne('SELECT id FROM main WHERE url = ? LIMIT 1', array($slug));
        }
        return $row !== null;
    }

    private function uniqueSlug($base, $exceptId = null)
    {
        $slug = $base;
        if (!$this->slugExists($slug, $exceptId)) {
            return $slug;
        }
        for ($i = 2; $i <= 10000; $i++) {
            $candidate = $base . '-' . $i;
            if (!$this->slugExists($candidate, $exceptId)) {
                return $candidate;
            }
        }
        throw new UserCmsMcpException('Не удалось подобрать уникальный slug для ' . $base);
    }

    private function getParentPath($path)
    {
        $trimmed = trim($path, '/');
        if ($trimmed === '') {
            return '/';
        }
        $parts = explode('/', $trimmed);
        array_pop($parts);
        return empty($parts) ? '/' : '/' . implode('/', $parts);
    }

    private function findPageByNormalizedPath($path)
    {
        $ctx = $this->loadPagesContext();
        foreach ($ctx['paths'] as $id => $existingPath) {
            if ($existingPath === $path) {
                return (int) $id;
            }
        }
        return null;
    }

    private function validateParentId($parentId, $currentId, $forCreate)
    {
        if ($parentId === null) {
            $parentId = 0;
        }
        if ($parentId < 0) {
            throw new UserCmsMcpException('parent_id не может быть отрицательным.');
        }
        if ($parentId === 0) {
            return 0;
        }
        if ($parentId === 1) {
            throw new UserCmsMcpException('id=1 — корневая страница. Для верхнего уровня используйте parent_id=0.');
        }
        $parent = $this->fetchOne('SELECT * FROM main WHERE id = ? LIMIT 1', array((int) $parentId));
        if ($parent === null) {
            throw new UserCmsMcpException('Родитель с id=' . $parentId . ' не найден.');
        }
        $ctx = $this->loadPagesContext();
        $handlerInfo = $ctx['handlers'][$parentId];
        if ($forCreate && $handlerInfo['handler'] !== 'pages') {
            throw new UserCmsMcpException(
                'Родитель /' . ltrim($ctx['paths'][$parentId], '/') . ' обслуживается компонентом '
                . $handlerInfo['handler'] . '. Создавать pages внутри компонента нельзя; используйте компонент.'
            );
        }
        if ($currentId !== null) {
            if ($parentId === (int) $currentId) {
                throw new UserCmsMcpException('Страница не может быть родителем самой себе.');
            }
            $currentPath = isset($ctx['paths'][(int) $currentId]) ? $ctx['paths'][(int) $currentId] : '/';
            $parentPath = isset($ctx['paths'][$parentId]) ? $ctx['paths'][$parentId] : '/';
            if ($currentPath !== '/' && ($parentPath === $currentPath || strpos($parentPath, rtrim($currentPath, '/') . '/') === 0)) {
                throw new UserCmsMcpException('Нельзя перенести страницу внутрь её потомка.');
            }
        }
        return (int) $parentId;
    }

    private function toolPagesCreate(array $args)
    {
        $name = $this->requireString($args, 'name');
        $name = trim($name);
        if ($name === '') {
            throw new UserCmsMcpException('name не может быть пустым.');
        }
        if (strlen($name) > 1000) {
            throw new UserCmsMcpException('name слишком длинный.');
        }

        $slugArg = $this->optionalString($args, 'slug', null);
        $pathArg = $this->optionalString($args, 'path', null);
        $parentProvided = array_key_exists('parent_id', $args) && $args['parent_id'] !== null;
        $parentId = $this->optionalInt($args, 'parent_id', 0);
        if ($pathArg !== null && $pathArg !== '') {
            if (($slugArg !== null && $slugArg !== '') || $parentProvided) {
                throw new UserCmsMcpException('path взаимоисключим с slug и parent_id.');
            }
            $path = $this->normalizePageInputPath($pathArg);
            if ($path === '/') {
                throw new UserCmsMcpException('Корневая страница / уже существует.');
            }
            $parentPath = $this->getParentPath($path);
            $parentId = $parentPath === '/' ? 0 : $this->findPageByNormalizedPath($parentPath);
            if ($parentPath !== '/' && $parentId === null) {
                throw new UserCmsMcpException(
                    'Родитель ' . $parentPath . ' не найден. Сначала создайте родительские страницы.'
                );
            }
            $slugBaseRaw = basename($path);
            $slugBase = $this->makeSlug($slugBaseRaw, true);
            $autoSlug = false;
            $parentId = $this->validateParentId($parentId, null, true);
        } elseif ($slugArg !== null && trim($slugArg) !== '') {
            $slugBase = $this->makeSlug($slugArg, true);
            $autoSlug = false;
            $parentId = $this->validateParentId($parentId, null, true);
        } else {
            $slugBase = $this->makeSlug($name, false);
            if ($slugBase === '') {
                $slugBase = 'page';
            }
            $autoSlug = true;
            $parentId = $this->validateParentId($parentId, null, true);
        }

        if ($pathArg !== null && $pathArg !== '' && $parentId === 0 && $parentPath !== '/') {
            // этот случай уже обработан выше
            throw new UserCmsMcpException('Не удалось определить родителя для path.');
        }

        if (strlen($slugBase) > 255) {
            $slugBase = substr($slugBase, 0, 255);
        }
        if ($autoSlug) {
            $slug = $this->uniqueSlug($slugBase, null);
        } else {
            if ($this->slugExists($slugBase, null)) {
                throw new UserCmsMcpException(
                    'URL "' . $slugBase . '" уже занят. URL в UserCMS уникален глобально по main.url; выберите другой slug.'
                );
            }
            $slug = $slugBase;
        }

        $title = $this->optionalString($args, 'title', null);
        $keywords = $this->optionalString($args, 'keywords', null);
        $description = $this->optionalString($args, 'description', null);
        if ($title === null || trim($title) === '') {
            $title = $name;
        }
        if ($keywords === null || trim($keywords) === '') {
            $keywords = $name;
        }
        if ($description === null || trim($description) === '') {
            $description = $name;
        }
        $text = $this->optionalString($args, 'text', '');
        $view = $this->validateViewName($this->optionalString($args, 'view', 'index'), 'view');
        $themeView = $this->validateViewName($this->optionalString($args, 'theme_view', 'index'), 'theme_view');

        $faqRaw = null;
        if (array_key_exists('faq', $args) && $args['faq'] !== null) {
            $this->mcpFaqRequireColumn();
            $faqRows = $this->mcpFaqRowsFromArg($args['faq']);
            $faqData = helper_faq::normalize($faqRows);
            $faqIssues = helper_faq::issues($faqData);
            if (count($faqIssues) > 0) {
                throw new UserCmsMcpException('FAQ не сохранён — ' . $this->mcpFaqIssueMessage($faqIssues));
            }
            $faqRaw = helper_faq::encode($faqData);
        }

        $now = time();
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO main (name, title, keywords, description, component, url, view, theme_view, date_add, date_edit, parent_id)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute(array(
                $name, $title, $keywords, $description, 'pages', $slug, $view, $themeView, $now, $now, (int) $parentId,
            ));
            $id = (int) $pdo->lastInsertId();
            if ($faqRaw !== null) {
                $stmt = $pdo->prepare('INSERT INTO pages (main_id, text, faq) VALUES (?, ?, ?)');
                $stmt->execute(array($id, $text, $faqRaw));
            } else {
                $stmt = $pdo->prepare('INSERT INTO pages (main_id, text) VALUES (?, ?)');
                $stmt->execute(array($id, $text));
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось создать страницу: ' . $e->getMessage());
        }

        $this->pagesContext = null;
        $row = $this->fetchPageRow($id, true);
        $ctx = $this->loadPagesContext();
        $data = $this->buildPageData($row, $ctx, isset($row['text']) ? $row['text'] : '', true);
        return array(
            'created' => true,
            'id' => $id,
            'page' => $data,
        );
    }

    private function toolPagesUpdate(array $args)
    {
        $row = $this->locatePage($args, true);
        $id = (int) $row['id'];
        if ((string) $row['component'] !== 'pages') {
            throw new UserCmsMcpException(
                'Строка main с id=' . $id . ' имеет component=' . $row['component']
                . '; это точка входа компонента, а не pages-страница. Используйте component_info.'
            );
        }
        $ctx = $this->loadPagesContext();
        $warnings = array();
        if ($ctx['handlers'][$id]['handler'] !== 'pages') {
            $warnings[] = 'Страница лежит внутри зоны компонента ' . $ctx['handlers'][$id]['handler']
                . '; её title/text могут не использоваться компонентом. Проверьте component_info.';
        }

        $updates = array();
        $textUpdate = null;
        $faqUpdate = null;
        $hasAny = false;

        if (array_key_exists('name', $args)) {
            $name = $this->optionalString($args, 'name', null);
            if ($name === null || trim($name) === '') {
                throw new UserCmsMcpException('name не может быть пустым.');
            }
            $updates['name'] = trim($name);
            $hasAny = true;
        }
        foreach (array('title', 'keywords', 'description') as $field) {
            if (array_key_exists($field, $args)) {
                $value = $this->optionalString($args, $field, null);
                if ($value === null) {
                    $value = '';
                }
                $updates[$field] = $value;
                $hasAny = true;
            }
        }
        if (array_key_exists('view', $args)) {
            $updates['view'] = $this->validateViewName($this->optionalString($args, 'view', 'index'), 'view');
            $hasAny = true;
        }
        if (array_key_exists('theme_view', $args)) {
            $updates['theme_view'] = $this->validateViewName($this->optionalString($args, 'theme_view', 'index'), 'theme_view');
            $hasAny = true;
        }
        if (array_key_exists('text', $args)) {
            $textUpdate = $this->optionalString($args, 'text', '');
            if ($textUpdate === null) {
                $textUpdate = '';
            }
            $hasAny = true;
        }
        if (array_key_exists('faq', $args)) {
            $this->mcpFaqRequireColumn();
            $faqRows = $this->mcpFaqRowsFromArg($args['faq']);
            $faqData = helper_faq::normalize($faqRows);
            $faqIssues = helper_faq::issues($faqData);
            if (count($faqIssues) > 0) {
                throw new UserCmsMcpException('FAQ не сохранён — ' . $this->mcpFaqIssueMessage($faqIssues));
            }
            $faqUpdate = helper_faq::encode($faqData);
            $hasAny = true;
        }

        $slugArg = $this->optionalString($args, 'slug', null);
        $newPathArg = $this->optionalString($args, 'new_path', null);
        $parentProvided = array_key_exists('parent_id', $args) && $args['parent_id'] !== null;
        if ($slugArg !== null && $newPathArg !== null) {
            throw new UserCmsMcpException('slug и new_path взаимоисключимы.');
        }
        if ($newPathArg !== null && $parentProvided) {
            throw new UserCmsMcpException('new_path и parent_id взаимоисключимы.');
        }

        $currentSlug = (string) $row['url'];
        $currentParent = (int) $row['parent_id'];
        $newSlug = $currentSlug;
        $newParent = $currentParent;
        $urlChanged = false;

        if ($id === 1) {
            if ($slugArg !== null || ($newPathArg !== null && $this->normalizePageInputPath($newPathArg) !== '/') || ($parentProvided && (int) $args['parent_id'] !== 0)) {
                throw new UserCmsMcpException('URL корневой страницы (id=1) изменять нельзя.');
            }
        } else {
            if ($newPathArg !== null) {
                $targetPath = $this->normalizePageInputPath($newPathArg);
                if ($targetPath === '/') {
                    throw new UserCmsMcpException('Корневой URL / занят. Укажите новый путь вида /about/team.');
                }
                $targetParentPath = $this->getParentPath($targetPath);
                $targetParent = $targetParentPath === '/' ? 0 : $this->findPageByNormalizedPath($targetParentPath);
                if ($targetParentPath !== '/' && $targetParent === null) {
                    throw new UserCmsMcpException('Родитель ' . $targetParentPath . ' не найден.');
                }
                $newParent = $this->validateParentId($targetParent, $id, false);
                $newSlug = $this->makeSlug(basename($targetPath), true);
                $urlChanged = true;
            } elseif ($slugArg !== null || $parentProvided) {
                if ($slugArg !== null) {
                    $newSlug = $this->makeSlug($slugArg, true);
                }
                if ($parentProvided) {
                    $newParent = $this->validateParentId($this->optionalInt($args, 'parent_id', 0), $id, false);
                }
                $urlChanged = true;
            }
        }

        if ($urlChanged) {
            $existing = $this->fetchOne(
                'SELECT id FROM main WHERE url = ? AND id <> ? LIMIT 1',
                array($newSlug, $id)
            );
            if ($existing !== null) {
                throw new UserCmsMcpException('URL "' . $newSlug . '" уже занят другой страницей.');
            }
            $updates['url'] = $newSlug;
            $updates['parent_id'] = $newParent;
            $hasAny = true;
        }

        if (!$hasAny) {
            throw new UserCmsMcpException('Нет полей для изменения.');
        }

        $updates['date_edit'] = time();
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $set = array();
            $params = array();
            foreach ($updates as $field => $value) {
                $set[] = $field . ' = ?';
                $params[] = $value;
            }
            $params[] = $id;
            $stmt = $pdo->prepare('UPDATE main SET ' . implode(', ', $set) . ' WHERE id = ?');
            $stmt->execute($params);

            if ($textUpdate !== null || $faqUpdate !== null) {
                $existingPage = $this->fetchOne('SELECT id FROM pages WHERE main_id = ? LIMIT 1', array($id));
                if ($existingPage !== null) {
                    $pageSet = array();
                    $pageParams = array();
                    if ($textUpdate !== null) {
                        $pageSet[] = 'text = ?';
                        $pageParams[] = $textUpdate;
                    }
                    if ($faqUpdate !== null) {
                        $pageSet[] = 'faq = ?';
                        $pageParams[] = $faqUpdate;
                    }
                    $pageParams[] = $id;
                    $stmt = $pdo->prepare('UPDATE pages SET ' . implode(', ', $pageSet) . ' WHERE main_id = ?');
                    $stmt->execute($pageParams);
                } else {
                    $stmt = $pdo->prepare('INSERT INTO pages (main_id, text, faq) VALUES (?, ?, ?)');
                    $stmt->execute(array($id, $textUpdate === null ? '' : $textUpdate, $faqUpdate === null ? '[]' : $faqUpdate));
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось изменить страницу: ' . $e->getMessage());
        }

        $this->pagesContext = null;
        $row = $this->fetchPageRow($id, true);
        $ctx = $this->loadPagesContext();
        $data = $this->buildPageData($row, $ctx, isset($row['text']) ? $row['text'] : null, true);
        $result = array(
            'updated' => true,
            'id' => $id,
            'page' => $data,
        );
        if (!empty($warnings)) {
            $result['warnings'] = $warnings;
        }
        return $result;
    }

    // ---------------------------------------------------------------------
    // Components
    // ---------------------------------------------------------------------

    private function findComponentDirs($component)
    {
        $dirs = array();
        $custom = $this->root . '/modules/components/' . $component;
        $core = $this->root . '/user_cms/modules/components/' . $component;
        if (is_dir($custom)) {
            $dirs[] = $custom;
        }
        if (is_dir($core) && $custom !== $core) {
            $dirs[] = $core;
        }
        return $dirs;
    }

    private function readFileLimited($path, $maxBytes, &$truncated = false)
    {
        $truncated = false;
        if (!is_file($path) || is_link($path)) {
            return null;
        }
        $size = @filesize($path);
        if ($size !== false && $size > $maxBytes) {
            $truncated = true;
        }
        $data = @file_get_contents($path, false, null, 0, $maxBytes);
        if ($data === false) {
            return null;
        }
        if (!$truncated && strlen($data) > $maxBytes) {
            $data = substr($data, 0, $maxBytes);
            $truncated = true;
        }
        return $data;
    }

    private function getComponentInstructions($dirs)
    {
        $candidates = array(
            'mcp.md',
            'back_end/mcp.md',
            'front_end/mcp.md',
            'AGENTS.md',
            'AI.md',
            'README.md',
            'back_end/README.md',
            'front_end/README.md',
        );
        foreach ($dirs as $dir) {
            foreach ($candidates as $candidate) {
                $file = $dir . '/' . $candidate;
                if (is_file($file) && !is_link($file) && is_readable($file)) {
                    $truncated = false;
                    $content = $this->readFileLimited($file, MCP_MAX_INSTRUCTIONS_BYTES, $truncated);
                    if ($content !== null) {
                        return array(
                            'source' => $this->relativePath($file),
                            'content' => $content,
                            'truncated' => $truncated,
                        );
                    }
                }
            }
        }
        return null;
    }

    private function getComponentMeta($component, $includeInstructions = false)
    {
        $component = trim((string) $component);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $component)) {
            return array(
                'handler' => $component,
                'title' => $component,
                'framework' => false,
                'structure_hint' => 'Имя компонента не похоже на стандартное; проверьте main.component.',
                'module_found' => false,
                'module_dir' => null,
                'module_dirs' => array(),
                'instructions_available' => false,
                'instructions_source' => null,
                'instructions' => null,
                'instructions_truncated' => false,
                'has_module_ini' => false,
            );
        }

        if (!isset($this->componentMetaCache[$component])) {
            $dirs = $this->findComponentDirs($component);
            $moduleDir = empty($dirs) ? null : $dirs[0];
            $title = $component;
            $structureHint = 'Структура данных компонента может не совпадать с main/pages. '
                . 'Изучите controller/model модуля и таблицы из component_info; не меняйте main.title/text, '
                . 'если только компонент явно не читает их.';
            $framework = false;

            switch ($component) {
                case 'pages':
                    $title = 'Страницы сайта';
                    $framework = true;
                    $structureHint = 'Обычные страницы: main + pages. Путь строится по parent_id; '
                        . 'main.url хранит только сегмент (slug). Для /news/foo, если /news — компонент news, '
                        . 'handler будет news, а не pages.';
                    break;
                case 'news':
                    $title = 'Новости';
                    $structureHint = 'Компонент новостей обычно хранит записи и категории в таблице news '
                        . '(url, header, title, keywords, description, text, parent_id, is_category и др.), '
                        . 'а main содержит только точку входа /news. Заголовок записи — news.header; '
                        . 'URL записи вложенный (компонент строит его от категории). '
                        . 'Перед правкой/созданием изучите таблицу news и контроллер news.';
                    break;
                case 'blog':
                    $title = 'Блог';
                    $structureHint = 'SEO-контент-платформа: main — точка входа /blog; таблицы blog_posts, blog_categories, blog_tags, blog_authors, blog_series, blog_revisions и связи. '
                        . 'Статья хранит slug, title, excerpt, content, status (draft/review/scheduled/published/archived), published_at, SEO- и OG-поля, canonical/robots. '
                        . 'Для управления используйте инструменты blog_*, а для импорта — blog_import.';
                    break;
                case 'gallery':
                    $title = 'Галерея';
                    $structureHint = 'Галерея использует таблицы gallery_categories и gallery_items; '
                        . 'main содержит только точку входа. Заголовки категорий — gallery_categories.title/name, '
                        . 'файлы лежат в uploads/modules/gallery.';
                    break;
                case 'sitemap':
                    $title = 'Sitemap (HTML-карта сайта)';
                    $structureHint = 'Компонент выводит HTML-карту по main. Это не XML-фид; '
                        . 'XML-карта — компонент sitemap_xml.';
                    break;
                case 'sitemap_xml':
                    $title = 'Sitemap XML';
                    $structureHint = 'Карта сайта создаётся и обновляется только из админки компонента sitemap_xml '
                        . '(кнопка на странице) или через MCP sitemap_generate. В корень сайта пишутся sitemap.xml '
                        . 'и sitemap_feeds.xml, строки Sitemap: в robots.txt обновляются автоматически. '
                        . 'Публичный /sitemap2.xml отключён (404), строки main с component=sitemap_xml удаляются миграцией.';
                    break;
            }

            foreach ($dirs as $dir) {
                $ini = $dir . '/back_end/component.ini';
                if (is_file($ini)) {
                    $parsed = @parse_ini_file($ini, false);
                    if (is_array($parsed)) {
                        if (!empty($parsed['name']) && $component !== 'pages') {
                            $title = (string) $parsed['name'];
                        }
                    }
                    break;
                }
            }

            $instructions = $this->getComponentInstructions($dirs);
            $this->componentMetaCache[$component] = array(
                'handler' => $component,
                'title' => $title,
                'framework' => $framework,
                'structure_hint' => $structureHint,
                'module_found' => !empty($dirs),
                'module_dir' => $moduleDir === null ? null : $this->relativePath($moduleDir),
                'module_dirs' => array_map(array($this, 'relativePath'), $dirs),
                'instructions_available' => $instructions !== null,
                'instructions_source' => $instructions !== null ? $instructions['source'] : null,
                'instructions' => $instructions !== null ? $instructions['content'] : null,
                'instructions_truncated' => $instructions !== null ? $instructions['truncated'] : false,
                'has_module_ini' => $this->componentHasIni($dirs),
            );
        }

        $meta = $this->componentMetaCache[$component];
        if (!$includeInstructions) {
            unset($meta['instructions']);
        }
        return $meta;
    }

    private function componentHasIni(array $dirs)
    {
        foreach ($dirs as $dir) {
            if (is_file($dir . '/back_end/component.ini')) {
                return true;
            }
        }
        return false;
    }

    private function getControllerFiles($dirs)
    {
        $files = array();
        foreach ($dirs as $dir) {
            $found = @glob($dir . '/controller_component*.php');
            if (is_array($found)) {
                foreach ($found as $file) {
                    $files[] = $this->relativePath($file);
                }
            }
            $found = @glob($dir . '/back_end/controller_component*.php');
            if (is_array($found)) {
                foreach ($found as $file) {
                    $files[] = $this->relativePath($file);
                }
            }
        }
        sort($files);
        return array_values(array_unique($files));
    }

    private function getComponentTables($component)
    {
        $all = $this->fetchAll("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
        $matched = array();
        $prefix = $component . '_';
        foreach ($all as $row) {
            $name = (string) $row['name'];
            if ($name === 'main') {
                $matched[] = $name;
                continue;
            }
            if ($name === $component || strpos($name, $prefix) === 0) {
                $matched[] = $name;
            }
        }
        if ($component === 'pages' && in_array('pages', $matched, true) === false) {
            $matched[] = 'pages';
        }
        $matched = array_values(array_unique($matched));

        $tables = array();
        foreach ($matched as $name) {
            if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
                continue;
            }
            $columns = array();
            $info = $this->fetchAll('PRAGMA table_info("' . $name . '")');
            foreach ($info as $col) {
                $columns[] = array(
                    'name' => (string) $col['name'],
                    'type' => (string) $col['type'],
                    'notnull' => !empty($col['notnull']),
                    'default' => isset($col['dflt_value']) ? $col['dflt_value'] : null,
                    'pk' => !empty($col['pk']),
                );
            }
            $count = 0;
            try {
                $countRow = $this->fetchOne('SELECT COUNT(*) AS c FROM "' . $name . '"');
                $count = $countRow !== null ? (int) $countRow['c'] : 0;
            } catch (Throwable $e) {
                $count = 0;
            }
            $tables[] = array(
                'name' => $name,
                'row_count' => $count,
                'columns' => $columns,
            );
        }
        return $tables;
    }

    // ---------------------------------------------------------------------
    // Управление новостями и блогом
    // ---------------------------------------------------------------------

    private function newsModel()
    {
        $base = $this->root . '/user_cms/modules/model.php';
        $model = $this->root . '/user_cms/modules/components/news/back_end/model_component_core_news.php';
        if (!is_file($base) || !is_file($model)) {
            throw new UserCmsMcpException('Компонент news не найден');
        }
        require_once $base;
        require_once $model;
        return new model_component_core_news($this->pdo());
    }

    private function blogStore()
    {
        $file = $this->root . '/user_cms/modules/components/blog/model_blog_store.php';
        if (!is_file($file)) {
            throw new UserCmsMcpException('Компонент blog не найден');
        }
        require_once $file;
        $store = new model_blog_store($this->pdo());
        $store->ensure_installed();
        return $store;
    }

    private function intArg(array $args, $key, $default = 0)
    {
        return isset($args[$key]) && $args[$key] !== '' ? (int) $args[$key] : (int) $default;
    }

    /**
     * Публичный путь новости: get_full_url() модели возвращает путь внутри
     * компонента без его сегмента, поэтому добавляем URL страницы компонента.
     */
    private function newsPublicUrl($model, $id)
    {
        $page = $this->fetchOne("SELECT url FROM main WHERE component = 'news' ORDER BY id ASC LIMIT 1");
        $base = $page && trim((string) $page['url']) !== '' ? '/' . trim((string) $page['url'], '/') : '/news';
        return $base . $model->get_full_url((int) $id);
    }

    private function toolNewsList(array $args)
    {
        $model = $this->newsModel();
        $filters = array(
            'parent_id' => isset($args['parent_id']) && $args['parent_id'] !== '' ? (int) $args['parent_id'] : null,
            'is_category' => isset($args['is_category']) ? (!empty($args['is_category']) ? 1 : 0) : null,
            'published' => isset($args['published']) ? (string) $args['published'] : 'all',
            'query' => isset($args['query']) ? (string) $args['query'] : '',
            'order' => isset($args['order']) ? (string) $args['order'] : 'date_publish',
        );
        if ($filters['parent_id'] === null) {
            unset($filters['parent_id']);
        }
        if ($filters['is_category'] === null) {
            unset($filters['is_category']);
        }
        $limit = max(1, min(500, $this->intArg($args, 'limit', 50)));
        $offset = max(0, $this->intArg($args, 'offset', 0));
        $rows = $model->admin_list($filters, $limit, $offset);
        $total = $model->admin_count($filters);
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = $this->newsPublicUrl($model, $row['id']);
            $rows[$i]['published'] = (int) $row['date_publish'] <= time();
            $rows[$i]['published_at'] = date('c', (int) $row['date_publish']);
            unset($rows[$i]['text']);
        }
        return array('total' => $total, 'limit' => $limit, 'offset' => $offset, 'items' => $rows);
    }

    private function toolNewsGet(array $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $model = $this->newsModel();
        $row = $id > 0 ? $model->get($id) : null;
        if (!$row) {
            throw new UserCmsMcpException('Запись news не найдена: ' . $id);
        }
        $row['url'] = $this->newsPublicUrl($model, $id);
        $row['published'] = (int) $row['date_publish'] <= time();
        $row['published_at'] = date('c', (int) $row['date_publish']);
        return array('item' => $row);
    }

    private function toolNewsSave(array $args)
    {
        $model = $this->newsModel();
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        unset($args['id']);
        $savedId = $model->save_item($args, $id);
        $row = $model->get($savedId);
        if ($row) {
            $row['url'] = $this->newsPublicUrl($model, $savedId);
        }
        return array('ok' => true, 'id' => $savedId, 'item' => $row);
    }

    private function toolNewsDelete(array $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $model = $this->newsModel();
        $row = $id > 0 ? $model->get($id) : null;
        if (!$row) {
            throw new UserCmsMcpException('Запись news не найдена: ' . $id);
        }
        if ((int) $row['is_category'] === 1) {
            $child = $this->pdo()->prepare('SELECT COUNT(*) FROM news WHERE parent_id = ?');
            $child->execute(array($id));
            if ((int) $child->fetchColumn() > 0) {
                throw new UserCmsMcpException('Категория содержит вложенные записи; сначала удалите или перенесите их');
            }
        }
        $model->delete_article($id);
        return array('ok' => true, 'deleted_id' => $id);
    }

    private function toolNewsImport(array $args)
    {
        if (empty($args['items']) || !is_array($args['items'])) {
            throw new UserCmsMcpException('Поле items должно быть непустым массивом');
        }
        $model = $this->newsModel();
        $report = $model->import_items($args['items'], array(
            'upsert' => !isset($args['upsert']) || !empty($args['upsert']),
            'dry_run' => !empty($args['dry_run']),
            'limit' => isset($args['limit']) ? (int) $args['limit'] : 500,
        ));
        foreach ($report['ids'] as $i => $id) {
            $report['ids'][$i] = array('id' => (int) $id, 'url' => $this->newsPublicUrl($model, (int) $id));
        }
        return $report;
    }

    private function toolBlogList(array $args)
    {
        $store = $this->blogStore();
        $filters = array();
        if (!empty($args['status'])) {
            $filters['status'] = (string) $args['status'];
        }
        if (!empty($args['category_id'])) {
            $filters['category_id'] = (int) $args['category_id'];
        }
        if (!empty($args['author_id'])) {
            $filters['author_id'] = (int) $args['author_id'];
        }
        if (!empty($args['search'])) {
            $filters['search'] = (string) $args['search'];
        }
        $limit = max(1, min(200, $this->intArg($args, 'limit', 50)));
        $offset = max(0, $this->intArg($args, 'offset', 0));
        $rows = $store->list_admin_posts($filters, $limit, $offset);
        $total = $store->count_admin_posts($filters);
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = $store->post_url($row);
        }
        return array('total' => $total, 'limit' => $limit, 'offset' => $offset, 'items' => $rows);
    }

    private function toolBlogGet(array $args)
    {
        $store = $this->blogStore();
        $post = null;
        if (!empty($args['id'])) {
            $post = $store->get_post((int) $args['id']);
        } elseif (!empty($args['slug'])) {
            $post = $store->find_by_slug((string) $args['slug']);
            if ($post) {
                $post = $store->get_post((int) $post['id']);
            }
        } else {
            throw new UserCmsMcpException('Укажите id или slug статьи');
        }
        if (!$post) {
            throw new UserCmsMcpException('Статья блога не найдена');
        }
        $post['url'] = $store->post_url($post);
        $post['related'] = $store->get_related($post, 5);
        return array('item' => $post);
    }

    private function toolBlogSave(array $args)
    {
        $store = $this->blogStore();
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        unset($args['id']);
        $note = isset($args['note']) ? (string) $args['note'] : '';
        unset($args['note']);
        if (isset($args['header']) && !isset($args['title'])) {
            $args['title'] = $args['header'];
        }
        unset($args['header']);
        if (empty($args['category_id']) && !empty($args['category'])) {
            $args['category_id'] = $store->resolve_reference('category', $args['category']);
        }
        if (empty($args['author_id']) && !empty($args['author'])) {
            $args['author_id'] = $store->resolve_reference('author', $args['author']);
        }
        if (empty($args['series_id']) && !empty($args['series'])) {
            $args['series_id'] = $store->resolve_reference('series', $args['series']);
        }
        if (isset($args['tags'])) {
            $args['tags'] = $store->normalize_tag_input($args['tags']);
        }
        if (isset($args['published_at'])) {
            $args['published_at'] = $store->parse_time($args['published_at']);
        }
        $savedId = $store->save_post($args, $id, $note);
        $post = $store->get_post($savedId);
        if ($post) {
            $post['url'] = $store->post_url($post);
        }
        return array('ok' => true, 'id' => $savedId, 'item' => $post);
    }

    private function toolBlogDelete(array $args)
    {
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $store = $this->blogStore();
        if ($id <= 0 || !$store->get_post($id)) {
            throw new UserCmsMcpException('Статья блога не найдена: ' . $id);
        }
        $store->delete_post($id);
        return array('ok' => true, 'deleted_id' => $id);
    }

    private function toolBlogImport(array $args)
    {
        if (empty($args['items']) || !is_array($args['items'])) {
            throw new UserCmsMcpException('Поле items должно быть непустым массивом');
        }
        $store = $this->blogStore();
        return $store->import_posts($args['items'], array(
            'status' => isset($args['status']) ? (string) $args['status'] : 'draft',
            'upsert' => !isset($args['upsert']) || !empty($args['upsert']),
            'dry_run' => !empty($args['dry_run']),
            'limit' => isset($args['limit']) ? (int) $args['limit'] : 500,
        ));
    }

    private function toolBlogTaxonomyList(array $args)
    {
        $type = isset($args['type']) ? (string) $args['type'] : 'category';
        $store = $this->blogStore();
        $map = array(
            'category' => 'get_categories',
            'tag' => 'get_tags',
            'author' => 'get_authors',
            'series' => 'get_series_list',
        );
        if (!isset($map[$type])) {
            throw new UserCmsMcpException('Неизвестный тип справочника: ' . $type);
        }
        $items = $store->{$map[$type]}();
        return array('type' => $type, 'count' => count($items), 'items' => $items);
    }

    private function toolBlogTaxonomySave(array $args)
    {
        $type = isset($args['type']) ? (string) $args['type'] : '';
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $store = $this->blogStore();
        $data = $args;
        unset($data['type'], $data['id']);
        if ($type === 'category') {
            if (!isset($data['name']) && isset($data['title'])) {
                $data['name'] = $data['title'];
            }
            $savedId = $store->save_category($data, $id);
            return array('ok' => true, 'type' => $type, 'id' => $savedId, 'item' => $store->get_category($savedId));
        }
        if ($type === 'tag') {
            $savedId = $store->save_tag($data, $id);
            $stmt = $this->pdo()->prepare('SELECT * FROM blog_tags WHERE id = ?');
            $stmt->execute(array($savedId));
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            return array('ok' => true, 'type' => $type, 'id' => $savedId, 'item' => $item ? $item : null);
        }
        if ($type === 'author') {
            $savedId = $store->save_author($data, $id);
            return array('ok' => true, 'type' => $type, 'id' => $savedId, 'item' => $store->find_author_by_id($savedId));
        }
        if ($type === 'series') {
            $savedId = $store->save_series($data, $id);
            $item = $store->find_series_by_id($savedId);
            if ($item) {
                $item['posts_count'] = 0;
            }
            return array('ok' => true, 'type' => $type, 'id' => $savedId, 'item' => $item);
        }
        throw new UserCmsMcpException('Неизвестный тип справочника: ' . $type);
    }

    private function toolBlogTaxonomyDelete(array $args)
    {
        $type = isset($args['type']) ? (string) $args['type'] : '';
        $id = isset($args['id']) ? (int) $args['id'] : 0;
        $store = $this->blogStore();
        if ($id <= 0) {
            throw new UserCmsMcpException('Некорректный id');
        }
        if ($type === 'category') {
            $store->delete_category($id);
        } elseif ($type === 'tag') {
            $store->delete_tag($id);
        } elseif ($type === 'author') {
            $store->delete_author($id);
        } elseif ($type === 'series') {
            $store->delete_series($id);
        } else {
            throw new UserCmsMcpException('Неизвестный тип справочника: ' . $type);
        }
        return array('ok' => true, 'type' => $type, 'deleted_id' => $id);
    }

    private function toolComponentInfo(array $args)
    {
        $component = $this->requireString($args, 'component');
        $component = trim($component);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $component)) {
            throw new UserCmsMcpException('Недопустимое имя компонента: ' . $component);
        }
        $includeInstructions = $this->optionalBool($args, 'include_instructions', true);
        $meta = $this->getComponentMeta($component, $includeInstructions);
        $dirs = $this->findComponentDirs($component);
        $tables = $this->getComponentTables($component);

        $activeRows = $this->fetchAll('SELECT * FROM main WHERE component = ? ORDER BY id ASC', array($component));
        $ctx = $this->loadPagesContext();
        $entryPoints = array();
        foreach ($activeRows as $row) {
            $id = (int) $row['id'];
            $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '';
            $entryPoints[] = array(
                'id' => $id,
                'name' => (string) $row['name'],
                'path' => $path,
                'url' => $this->absolutePageUrl($path),
                'parent_id' => (int) $row['parent_id'],
            );
        }

        if (!$meta['module_found'] && empty($entryPoints) && count($tables) <= 1) {
            throw new UserCmsMcpException('Компонент "' . $component . '" не найден ни в модулях, ни в main, ни в таблицах БД.');
        }

        $result = array(
            'component' => $meta,
            'controller_files' => $this->getControllerFiles($dirs),
            'active_entry_points' => $entryPoints,
            'tables' => $tables,
            'note' => 'Структуру компонента определяет его controller/model. '
                . 'Колонки и количество строк в tables даны для ориентира; перед записью изучите код компонента '
                . 'или инструкцию mcp.md. main — общая таблица точек входа, не всегда хранит контент компонента.',
        );
        if (!$includeInstructions) {
            $result['component']['instructions_available'] = !empty($meta['instructions_available']);
        }
        return $result;
    }

    // ---------------------------------------------------------------------
    // Site info / text files
    // ---------------------------------------------------------------------

    private function getUserCmsVersion()
    {
        $file = $this->root . '/user_cms/user_cms_core.php';
        if (!is_file($file)) {
            return null;
        }
        $head = @file_get_contents($file, false, null, 0, 8192);
        if ($head !== false && preg_match('/USER_CMS_VERSION[\'"]\s*,\s*[\'"]([^\'"]+)[\'"]/', $head, $m)) {
            return $m[1];
        }
        return null;
    }

    private function getPageTemplates()
    {
        $dirs = $this->findComponentDirs('pages');
        $names = array();
        foreach ($dirs as $dir) {
            $found = @glob($dir . '/front_end/views/*.tpl');
            if (is_array($found)) {
                foreach ($found as $file) {
                    $names[] = basename($file);
                }
            }
            if (!empty($names)) {
                break;
            }
        }
        sort($names);
        return array_values(array_unique($names));
    }

    private function toolSiteInfo()
    {
        $config = $this->getConfig();
        $dbPath = $this->dbPath();
        $db = array(
            'path' => 'db.sqlite',
            'exists' => is_file($dbPath),
            'size' => is_file($dbPath) ? filesize($dbPath) : null,
            'writable' => is_file($dbPath) ? $this->canWriteFile($dbPath) : null,
        );
        if (is_file($dbPath)) {
            try {
                $row = $this->fetchOne('SELECT sqlite_version() AS v');
                $db['sqlite_version'] = $row !== null ? $row['v'] : null;
            } catch (Throwable $e) {
                $db['sqlite_version'] = null;
            }
        }

        $backupFiles = 0;
        if (is_dir($this->backupDir)) {
            $names = @scandir($this->backupDir);
            if (is_array($names)) {
                foreach ($names as $name) {
                    if ($name === '.' || $name === '..' || $name === '.gitignore') {
                        continue;
                    }
                    if (is_file($this->backupDir . '/' . $name) && $this->detectBackupType($name) !== null) {
                        $backupFiles++;
                    }
                }
            }
        }

        $php = array(
            'version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'pdo_sqlite' => extension_loaded('pdo_sqlite'),
            'sqlite3' => extension_loaded('sqlite3'),
            'ziparchive' => class_exists('ZipArchive'),
            'mbstring' => extension_loaded('mbstring'),
            'opcache_reset' => function_exists('opcache_reset'),
        );

        return array(
            'site' => array(
                'name' => isset($config['site_name']) ? (string) $config['site_name'] : null,
                'url' => $this->siteUrl(),
                'theme' => isset($config['site_theme']) ? (string) $config['site_theme'] : null,
                'timezone' => isset($config['timezone']) ? (string) $config['timezone'] : null,
                'maintenance' => isset($config['maintenance']) ? $config['maintenance'] : null,
                'usercms_version' => $this->getUserCmsVersion(),
            ),
            'php' => $php,
            'database' => $db,
            'backups' => array(
                'dir' => 'temp/backups',
                'exists' => is_dir($this->backupDir),
                'writable' => is_dir($this->backupDir) ? $this->canWriteDir($this->backupDir) : null,
                'files_count' => $backupFiles,
                'auto_backup' => 'Перед первым изменением в MCP-сессии создаётся db-ГГГГ-ММ-ДД-ЧЧ-ММ-СС.sqlite. '
                    . 'Без Mcp-Session-Id — перед каждым изменением.',
            ),
            'pages' => array(
                'component_views' => $this->getPageTemplates(),
                'known_handlers' => array('pages', 'news', 'blog', 'gallery', 'sitemap', 'sitemap_xml'),
                'instructions_convention' => 'Положите mcp.md (или README.md) в корень компонента либо в back_end/front_end. '
                    . 'Он будет доступен через pages_list(include_instructions=true) и component_info.',
            ),
            'text_files' => array(
                'allowed_configured' => MCP_TEXT_FILES,
                'discover_root_extensions' => array('txt', 'xml', 'json'),
                'discover_well_known' => true,
            ),
            'mcp' => array(
                'server' => self::SERVER_NAME,
                'version' => self::SERVER_VERSION,
                'max_body_bytes' => MCP_MAX_BODY_BYTES,
                'max_read_bytes' => MCP_MAX_READ_BYTES,
                'page_limit_default' => MCP_DEFAULT_PAGE_LIMIT,
                'page_limit_max' => MCP_MAX_PAGE_LIMIT,
                'auth' => 'Authorization: Bearer <пароль>, X-MCP-Password или X-API-Key',
            ),
            'server_time' => date('c'),
        );
    }

    private function normalizeTextFileName($name)
    {
        $name = trim((string) $name);
        $name = str_replace('\\', '/', $name);
        if ($name === '' || $name[0] === '/' || preg_match('/^[A-Za-z]:/', $name)) {
            throw new UserCmsMcpException('Недопустимое имя файла: ' . $name);
        }
        $parts = explode('/', $name);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new UserCmsMcpException('Недопустимое имя файла (пустые сегменты/..): ' . $name);
            }
        }
        if (strpos($name, "\0") !== false) {
            throw new UserCmsMcpException('Недопустимое имя файла.');
        }
        return $name;
    }

    private function isTextFileAllowed($name)
    {
        $lower = strtolower($name);
        foreach (MCP_TEXT_FILES as $allowed) {
            if (strtolower(str_replace('\\', '/', trim((string) $allowed, '/'))) === $lower) {
                return true;
            }
        }
        if ($lower === '.htaccess') {
            return true;
        }
        $parts = explode('/', $lower);
        if (count($parts) === 1) {
            return (bool) preg_match('/^[a-z0-9][a-z0-9._-]*\.(txt|xml|json)$/i', $lower);
        }
        if (count($parts) === 2 && $parts[0] === '.well-known') {
            return (bool) preg_match('/^[a-z0-9][a-z0-9._-]*\.(txt|json)$/i', $parts[1]);
        }
        return false;
    }

    private function textFileAbsolutePath($name)
    {
        $path = $this->root . '/' . $name;
        if (is_link($path)) {
            throw new UserCmsMcpException('Символические ссылки для текстовых файлов запрещены: ' . $name);
        }
        $parent = realpath(dirname($path));
        $rootReal = realpath($this->root);
        if ($parent !== false && $rootReal !== false) {
            $parent = rtrim(str_replace('\\', '/', $parent), '/');
            $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/');
            if (strcasecmp($parent, $rootReal) !== 0 && strpos(strtolower($parent . '/'), strtolower($rootReal . '/')) !== 0) {
                throw new UserCmsMcpException('Путь выходит за пределы сайта: ' . $name);
            }
        }
        return $path;
    }

    private function discoverTextFiles()
    {
        $found = array();
        $names = @scandir($this->root);
        if (is_array($names)) {
            foreach ($names as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $path = $this->root . '/' . $name;
                if (!is_file($path) || is_link($path)) {
                    continue;
                }
                if ($this->isTextFileAllowed($name)) {
                    $found[strtolower($name)] = $name;
                }
            }
        }
        $wellKnown = $this->root . '/.well-known';
        if (is_dir($wellKnown) && !is_link($wellKnown)) {
            $names = @scandir($wellKnown);
            if (is_array($names)) {
                foreach ($names as $name) {
                    if ($name === '.' || $name === '..') {
                        continue;
                    }
                    $path = $wellKnown . '/' . $name;
                    if (!is_file($path) || is_link($path)) {
                        continue;
                    }
                    $relative = '.well-known/' . $name;
                    if ($this->isTextFileAllowed($relative)) {
                        $found[strtolower($relative)] = $relative;
                    }
                }
            }
        }
        foreach (MCP_TEXT_FILES as $allowed) {
            $allowed = ltrim(str_replace('\\', '/', trim((string) $allowed)), '/');
            if ($allowed !== '' && $this->isTextFileAllowed($allowed) && !isset($found[strtolower($allowed)])) {
                $found[strtolower($allowed)] = $allowed;
            }
        }
        ksort($found);
        return array_values($found);
    }

    private function toolTextFilesList(array $args)
    {
        $files = array();
        foreach ($this->discoverTextFiles() as $name) {
            $path = $this->root . '/' . $name;
            $exists = is_file($path);
            $size = $exists ? filesize($path) : null;
            $mtime = $exists ? filemtime($path) : null;
            $files[] = array(
                'name' => $name,
                'exists' => $exists,
                'size' => $size,
                'mtime' => $mtime,
                'mtime_iso' => $this->fileMtimeIso($mtime),
                'allowed' => true,
            );
        }
        return array(
            'root' => '.',
            'configured' => array_values(MCP_TEXT_FILES),
            'files' => $files,
            'note' => 'Доступны только разрешённые текстовые файлы. PHP, config.ini, db.sqlite и файлы модулей запрещены.',
        );
    }

    private function toolTextFilesGet(array $args)
    {
        $name = $this->normalizeTextFileName($this->requireString($args, 'name'));
        if (!$this->isTextFileAllowed($name)) {
            throw new UserCmsMcpException(
                'Файл ' . $name . ' не входит в список разрешённых. Разрешены: '
                . implode(', ', MCP_TEXT_FILES) . ', а также .txt/.xml/.json в корне и .well-known/*.txt|json.'
            );
        }
        $path = $this->textFileAbsolutePath($name);
        if (!is_file($path)) {
            return array(
                'name' => $name,
                'exists' => false,
                'size' => null,
                'mtime' => null,
                'mtime_iso' => null,
                'sha256' => null,
                'content' => null,
            );
        }
        $truncated = false;
        $content = $this->readFileLimited($path, MCP_MAX_READ_BYTES, $truncated);
        if ($content === null) {
            throw new UserCmsMcpException('Не удалось прочитать файл: ' . $name);
        }
        return array(
            'name' => $name,
            'exists' => true,
            'size' => filesize($path),
            'mtime' => filemtime($path),
            'mtime_iso' => $this->fileMtimeIso(filemtime($path)),
            'sha256' => hash('sha256', $content),
            'truncated' => $truncated,
            'content' => $content,
        );
    }

    private function toolTextFilesUpdate(array $args)
    {
        $name = $this->normalizeTextFileName($this->requireString($args, 'name'));
        if (!$this->isTextFileAllowed($name)) {
            throw new UserCmsMcpException(
                'Файл ' . $name . ' не входит в список разрешённых. Разрешены: '
                . implode(', ', MCP_TEXT_FILES) . ', а также .txt/.xml/.json в корне и .well-known/*.txt|json.'
            );
        }
        $content = $this->requireString($args, 'content');
        $create = $this->optionalBool($args, 'create', true);
        $expected = $this->optionalString($args, 'expected_sha256', null);
        if ($expected !== null) {
            $expected = strtolower(trim($expected));
            if (!preg_match('/^[a-f0-9]{64}$/', $expected)) {
                throw new UserCmsMcpException('expected_sha256 должен быть 64-символьным hex SHA-256.');
            }
        }

        $path = $this->textFileAbsolutePath($name);
        $exists = is_file($path);
        if (!$exists && !$create) {
            throw new UserCmsMcpException('Файл ' . $name . ' не существует, а create=false.');
        }
        $created = false;
        $changed = true;
        $currentSha = null;
        $currentContent = null;
        if ($exists) {
            $truncated = false;
            $currentContent = $this->readFileLimited($path, MCP_MAX_READ_BYTES, $truncated);
            if ($currentContent === null) {
                throw new UserCmsMcpException('Не удалось прочитать текущий файл: ' . $name);
            }
            $currentSha = hash('sha256', $currentContent);
            if ($expected !== null && !hash_equals($expected, $currentSha)) {
                throw new UserCmsMcpException(
                    'Файл ' . $name . ' изменился: ожидался sha256=' . $expected . ', сейчас ' . $currentSha . '. '
                    . 'Перечитайте файл через text_files_get и повторите.'
                );
            }
            if (!$truncated && $currentContent === $content) {
                $changed = false;
            }
        } elseif ($expected !== null) {
            throw new UserCmsMcpException('Файл ' . $name . ' не существует, а expected_sha256 передан.');
        }

        if ($changed) {
            $dir = dirname($path);
            if (!is_dir($dir)) {
                $this->ensureDir($dir);
            }
            $tmp = @tempnam($dir, '.mcp-text-');
            if ($tmp === false) {
                throw new UserCmsMcpException('Не удалось создать временный файл рядом с ' . $name);
            }
            if (@file_put_contents($tmp, $content, LOCK_EX) === false) {
                @unlink($tmp);
                throw new UserCmsMcpException('Не удалось записать временный файл для ' . $name);
            }
            if (@rename($tmp, $path) === false) {
                if (@copy($tmp, $path) === false) {
                    @unlink($tmp);
                    throw new UserCmsMcpException('Не удалось записать файл ' . $name);
                }
                @unlink($tmp);
            }
            @chmod($path, 0644);
            $created = !$exists;
        }

        clearstatcache(true, $path);
        $size = filesize($path);
        $mtime = filemtime($path);
        return array(
            'name' => $name,
            'changed' => $changed,
            'created' => $created,
            'size' => $size,
            'mtime' => $mtime,
            'mtime_iso' => $this->fileMtimeIso($mtime),
            'sha256' => hash('sha256', $content),
        );
    }

    // ---------------------------------------------------------------------
    // Sitemap
    // ---------------------------------------------------------------------

    private function sitemapModel()
    {
        $file = $this->root . '/user_cms/modules/components/sitemap_xml/back_end/model_component_core_sitemap_xml.php';
        if (!is_file($file)) {
            throw new UserCmsMcpException('Не найдена back_end-модель компонента sitemap_xml. Обновите UserCMS.');
        }
        if (!class_exists('model_component_core_sitemap_xml', false)) {
            require_once $file;
        }
        return new model_component_core_sitemap_xml($this->pdo(), $this->siteUrl());
    }

    private function sitemapFileInfo($name, $includeXml)
    {
        $path = $this->root . '/' . $name;
        $exists = is_file($path) && !is_link($path);
        $info = array(
            'path' => $name,
            'exists' => $exists,
        );
        if ($exists) {
            $truncated = false;
            $content = $this->readFileLimited($path, MCP_MAX_READ_BYTES, $truncated);
            $info['size'] = filesize($path);
            $info['mtime'] = filemtime($path);
            $info['mtime_iso'] = $this->fileMtimeIso(filemtime($path));
            $info['sha256'] = $content !== null ? hash('sha256', $content) : null;
            $info['truncated'] = $truncated;
            if ($includeXml) {
                $info['content'] = $content;
            }
        }
        return $info;
    }

    private function toolSitemapGet(array $args)
    {
        $includeXml = $this->optionalBool($args, 'include_xml', true);
        $includeUrls = $this->optionalBool($args, 'include_urls', true);

        $model = $this->sitemapModel();
        $preview = $model->preview();

        $urls = array();
        foreach ($preview['pages'] as $p) {
            if (isset($p['url'])) {
                $urls[] = (string) $p['url'];
            }
        }
        $feedUrls = array();
        foreach ($preview['feeds'] as $f) {
            $feedUrls[] = is_array($f) ? (string) $f['url'] : (string) $f;
        }

        $static = $this->sitemapFileInfo('sitemap.xml', $includeXml);
        $feedsFile = $this->sitemapFileInfo('sitemap_feeds.xml', $includeXml);

        $ctx = $this->loadPagesContext();
        $staleEntries = array();
        foreach ($ctx['rows'] as $row) {
            if ((string) $row['component'] === 'sitemap_xml') {
                $id = (int) $row['id'];
                $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
                $staleEntries[] = array(
                    'id' => $id,
                    'name' => (string) $row['name'],
                    'url_component_value' => (string) $row['url'],
                    'path' => $path,
                    'url' => $this->absolutePageUrl($path),
                );
            }
        }

        $previewInfo = array(
            'page_count' => count($preview['pages']),
            'feed_count' => count($preview['feeds']),
            'news_count' => isset($preview['news']) ? count($preview['news']) : 0,
            'blog_count' => isset($preview['blog']) ? count($preview['blog']) : 0,
        );
        if ($includeXml) {
            $previewInfo['sitemap_xml'] = $preview['sitemap_xml'];
            $previewInfo['feeds_xml'] = $preview['feeds_xml'];
            if (isset($preview['news_xml'])) $previewInfo['news_xml'] = $preview['news_xml'];
            if (isset($preview['blog_xml'])) $previewInfo['blog_xml'] = $preview['blog_xml'];
            if (isset($preview['rss_news'])) $previewInfo['rss_news_xml'] = $preview['rss_news'];
            if (isset($preview['rss_blog'])) $previewInfo['rss_blog_xml'] = $preview['rss_blog'];
        }
        if ($includeUrls) {
            $previewInfo['urls'] = $urls;
            $previewInfo['feeds'] = $feedUrls;
        }

        $extraFiles = array();
        foreach (array('sitemap_news.xml', 'sitemap_blog.xml', 'rss_news.xml', 'rss_blog.xml') as $extraName) {
            $extraFiles[$extraName] = $this->sitemapFileInfo($extraName, $includeXml);
        }

        $warnings = array();
        if (!empty($staleEntries)) {
            $warnings[] = 'В main остались строки компонента sitemap_xml (' . count($staleEntries)
                . '). Публичный /sitemap2.xml отключён и отдаёт 404; примените миграцию или удалите эти строки.';
        }
        if (!$static['exists'] && !$feedsFile['exists']) {
            $warnings[] = 'Файлы карты ещё не созданы. Вызовите sitemap_generate или кнопку в админке sitemap_xml.';
        } elseif (!$static['exists']) {
            $warnings[] = 'Файл sitemap.xml отсутствует; вызовите sitemap_generate или кнопку в админке.';
        } elseif (!$feedsFile['exists']) {
            $warnings[] = 'Файл sitemap_feeds.xml отсутствует. Он создаётся только при наличии фидов; это нормально, если фидов нет.';
        }
        if ($static['exists'] && !empty($static['truncated'])) {
            $warnings[] = 'sitemap.xml больше лимита чтения файла MCP и возвращён не полностью.';
        }
        if ($feedsFile['exists'] && !empty($feedsFile['truncated'])) {
            $warnings[] = 'sitemap_feeds.xml больше лимита чтения файла MCP и возвращён не полностью.';
        }

        return array(
            'site_url' => $this->siteUrl(),
            'effective' => $static['exists'] ? 'static' : 'none',
            'static_file' => $static,
            'feeds_file' => $feedsFile,
            'extra_files' => $extraFiles,
            'preview' => $previewInfo,
            'stale_entry_points' => $staleEntries,
            'warnings' => $warnings,
            'note' => 'sitemap.xml, sitemap_news.xml, sitemap_blog.xml, RSS-ленты и sitemap_feeds.xml создаются только из админки компонента sitemap_xml '
                . 'или инструментом sitemap_generate; ссылки Sitemap: в robots.txt обновляются при генерации. '
                . 'Публичный /sitemap2.xml отключён и отдаёт 404. Предпросмотр в ответе — это XML по текущей БД, '
                . 'файлы он не меняет.',
        );
    }

    private function toolSitemapGenerate(array $args)
    {
        $model = $this->sitemapModel();
        $result = $model->generate();
        $files = $model->get_files_status();

        $errors = array();
        if (!$result['sitemap']['written']) {
            $errors[] = 'sitemap.xml: ' . ($result['sitemap']['error'] !== '' ? $result['sitemap']['error'] : 'не записан');
        }
        if (!$result['feeds']['written'] && $result['feeds']['error'] !== '') {
            $errors[] = 'sitemap_feeds.xml: ' . $result['feeds']['error'];
        }
        $extraLabels = array(
            'news' => 'sitemap_news.xml',
            'blog' => 'sitemap_blog.xml',
            'rss_news' => 'rss_news.xml',
            'rss_blog' => 'rss_blog.xml',
        );
        foreach ($extraLabels as $key => $label) {
            if (!$result[$key]['written'] && $result[$key]['error'] !== '') {
                $errors[] = $label . ': ' . $result[$key]['error'];
            }
        }
        if (!empty($result['robots']['error'])) {
            $errors[] = 'robots.txt: ' . $result['robots']['error'];
        }

        return array(
            'ok' => empty($errors),
            'result' => $result,
            'files' => $files,
            'errors' => $errors,
            'note' => 'Операция та же, что кнопка в админке компонента sitemap_xml. '
                . 'Публичный /sitemap2.xml отключён и отдаёт 404.',
        );
    }

    // ---------------------------------------------------------------------
    // Arbitrary file tools and SQL
    // ---------------------------------------------------------------------

    private function normalizeAnyFilePath($input)
    {
        if (!is_string($input)) {
            throw new UserCmsMcpException('Параметр path должен быть строкой.');
        }
        $relative = trim($input);
        $relative = str_replace('\\', '/', $relative);
        $relative = preg_replace('#/+#', '/', $relative);
        $relative = ltrim((string) $relative, '/');
        if ($relative === '') {
            throw new UserCmsMcpException('Путь к файлу пуст.');
        }
        if (strpos($relative, "\0") !== false || preg_match('/[\x00-\x1F\x7F]/', $relative)) {
            throw new UserCmsMcpException('Путь содержит недопустимые управляющие символы.');
        }
        if (preg_match('/^[A-Za-z]:/', $relative) || preg_match('#^[a-z][a-z0-9+.-]*://#i', $relative)) {
            throw new UserCmsMcpException('Укажите путь относительно корня сайта, без диска и схемы URL.');
        }
        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..') {
                throw new UserCmsMcpException('Недопустимый путь (пустые сегменты или ..): ' . $input);
            }
            if (strpos($part, ':') !== false) {
                throw new UserCmsMcpException('Двоеточие в пути не допускается: ' . $input);
            }
        }
        return implode('/', $parts);
    }

    private function isProtectedSiteFile($relative, $forDelete)
    {
        $lower = strtolower($relative);
        $list = $forDelete ? MCP_FILE_PROTECTED_DELETE : MCP_FILE_PROTECTED_WRITE;
        foreach ($list as $item) {
            if ($lower === strtolower((string) $item)) {
                return true;
            }
        }
        return false;
    }

    private function ensureNoPathSymlinks($relative)
    {
        $current = $this->root;
        foreach (explode('/', $relative) as $part) {
            $current .= '/' . $part;
            if (is_link($current)) {
                throw new UserCmsMcpException('Символические ссылки запрещены: ' . $relative);
            }
        }
    }

    private function siteFileAbsolutePath($relative, $mustExist = false, $forWrite = false)
    {
        $relative = $this->normalizeAnyFilePath($relative);
        $this->ensureNoPathSymlinks($relative);
        $absolute = $this->root . '/' . $relative;

        if (file_exists($absolute)) {
            $real = @realpath($absolute);
            $rootReal = @realpath($this->root);
            if ($real !== false && $rootReal !== false) {
                $real = rtrim(str_replace('\\', '/', $real), '/');
                $rootReal = rtrim(str_replace('\\', '/', $rootReal), '/');
                if (strcasecmp($real, $rootReal) !== 0
                    && strpos(strtolower($real . '/'), strtolower($rootReal . '/')) !== 0
                ) {
                    throw new UserCmsMcpException('Путь выходит за пределы сайта: ' . $relative);
                }
            }
            if (is_dir($absolute)) {
                throw new UserCmsMcpException('Это каталог, а не файл: ' . $relative);
            }
        } elseif ($mustExist) {
            throw new UserCmsMcpException('Файл не найден: ' . $relative);
        }

        if ($mustExist && !is_file($absolute)) {
            throw new UserCmsMcpException('Файл не найден: ' . $relative);
        }
        if ($forWrite && $this->isProtectedSiteFile($relative, false)) {
            throw new UserCmsMcpException('Файл защищён от записи через файловые инструменты: ' . $relative
                . '. Для БД используйте backup_restore.');
        }
        return $absolute;
    }

    private function looksLikeUtf8Text($data, $allowCutTail = false)
    {
        if (strpos($data, "\0") !== false) {
            return false;
        }
        if (@preg_match('//u', $data) === 1) {
            return true;
        }
        if ($allowCutTail) {
            $length = strlen($data);
            $max = min(3, $length);
            for ($i = 1; $i <= $max; $i++) {
                if (@preg_match('//u', substr($data, 0, $length - $i)) === 1) {
                    return true;
                }
            }
        }
        return false;
    }

    private function readFileSlice($absolute, $offset, $limit)
    {
        $size = @filesize($absolute);
        if ($size === false) {
            throw new UserCmsMcpException('Не удалось определить размер файла: ' . $this->relativePath($absolute));
        }
        if ($offset > $size) {
            return array('data' => '', 'read_bytes' => 0, 'truncated' => false);
        }
        $handle = @fopen($absolute, 'rb');
        if ($handle === false) {
            throw new UserCmsMcpException('Не удалось открыть файл: ' . $this->relativePath($absolute));
        }
        if ($offset > 0 && @fseek($handle, $offset) !== 0) {
            fclose($handle);
            throw new UserCmsMcpException('Не удалось установить смещение в файле.');
        }
        $remaining = min($limit, $size - $offset);
        $data = '';
        while (strlen($data) < $remaining && !feof($handle)) {
            $chunk = @fread($handle, min(8192, $remaining - strlen($data)));
            if ($chunk === false) {
                fclose($handle);
                throw new UserCmsMcpException('Ошибка чтения файла.');
            }
            if ($chunk === '') {
                break;
            }
            $data .= $chunk;
        }
        fclose($handle);
        return array(
            'data' => $data,
            'read_bytes' => strlen($data),
            'truncated' => ($offset + strlen($data)) < $size,
        );
    }

    private function readFileContentFromArgs(array $args, $maxBytes)
    {
        $hasText = array_key_exists('content', $args) && $args['content'] !== null;
        $hasBase64 = array_key_exists('content_base64', $args) && $args['content_base64'] !== null;
        if ($hasText === $hasBase64) {
            throw new UserCmsMcpException('Передайте ровно одно: content (текст) или content_base64 (base64).');
        }
        if ($hasText) {
            if (!is_string($args['content'])) {
                throw new UserCmsMcpException('Параметр content должен быть строкой.');
            }
            $data = $args['content'];
        } else {
            if (!is_string($args['content_base64'])) {
                throw new UserCmsMcpException('Параметр content_base64 должен быть строкой.');
            }
            $clean = preg_replace('/\s+/', '', $args['content_base64']);
            $decoded = @base64_decode($clean, true);
            if ($decoded === false) {
                throw new UserCmsMcpException('content_base64 не является корректным base64.');
            }
            $data = $decoded;
        }
        if (strlen($data) > $maxBytes) {
            throw new UserCmsMcpException('Содержимое больше допустимого размера (' . $maxBytes . ' байт).');
        }
        return $data;
    }

    private function ensureFileParents($relative)
    {
        $parts = explode('/', $relative);
        array_pop($parts);
        $current = $this->root;
        foreach ($parts as $part) {
            $current .= '/' . $part;
            if (is_link($current)) {
                throw new UserCmsMcpException('Символические ссылки запрещены: ' . $relative);
            }
            if (file_exists($current)) {
                if (!is_dir($current)) {
                    throw new UserCmsMcpException('Родительский путь является файлом: ' . $this->relativePath($current));
                }
                continue;
            }
            if (!@mkdir($current, 0755) && !is_dir($current)) {
                throw new UserCmsMcpException('Не удалось создать каталог: ' . $this->relativePath($current));
            }
        }
    }

    private function writeSiteFile($relative, $data, $mustExist, $overwrite, $createDirs)
    {
        $relative = $this->normalizeAnyFilePath($relative);
        $absolute = $this->siteFileAbsolutePath($relative, $mustExist, true);
        $exists = is_file($absolute);
        if ($mustExist && !$exists) {
            throw new UserCmsMcpException('Файл не найден: ' . $relative);
        }
        if (!$mustExist && $exists && !$overwrite) {
            throw new UserCmsMcpException('Файл уже существует: ' . $relative . '. Укажите overwrite=true или используйте file_update.');
        }

        $parent = dirname($absolute);
        if (!is_dir($parent)) {
            if (!$createDirs) {
                throw new UserCmsMcpException('Каталог не существует: ' . $this->relativePath($parent)
                    . '. Укажите create_dirs=true.');
            }
            $this->ensureFileParents($relative);
            $absolute = $this->siteFileAbsolutePath($relative, $mustExist, true);
        }

        $oldMode = $exists ? (@fileperms($absolute) & 0777) : 0644;
        $temp = @tempnam($parent, '.mcp-file-');
        if ($temp === false) {
            throw new UserCmsMcpException('Не удалось создать временный файл в каталоге.');
        }
        if (@file_put_contents($temp, $data, LOCK_EX) === false) {
            @unlink($temp);
            throw new UserCmsMcpException('Не удалось записать файл.');
        }
        if ($oldMode) {
            @chmod($temp, $oldMode);
        }
        if (!@rename($temp, $absolute)) {
            @unlink($temp);
            throw new UserCmsMcpException('Не удалось заменить файл: ' . $relative);
        }
        clearstatcache(true, $absolute);
        $mtime = @filemtime($absolute);
        return array(
            'path' => $relative,
            'size' => strlen($data),
            'sha256' => hash('sha256', $data),
            'mtime' => $mtime,
            'mtime_iso' => $this->fileMtimeIso($mtime),
        );
    }

    private function toolFileRead(array $args)
    {
        $relative = $this->normalizeAnyFilePath($this->requireString($args, 'path'));
        $encoding = $this->optionalString($args, 'encoding', 'text');
        if (!in_array($encoding, array('text', 'base64'), true)) {
            throw new UserCmsMcpException('encoding должен быть text или base64.');
        }
        $offset = $this->optionalInt($args, 'offset', 0);
        if ($offset < 0) {
            throw new UserCmsMcpException('offset не может быть отрицательным.');
        }
        $limit = $this->optionalInt($args, 'limit', MCP_FILE_READ_DEFAULT_BYTES);
        if ($limit === null || $limit < 1) {
            throw new UserCmsMcpException('limit должен быть положительным целым.');
        }
        $limit = min($limit, MCP_MAX_READ_BYTES);
        $absolute = $this->siteFileAbsolutePath($relative, true, false);
        $slice = $this->readFileSlice($absolute, $offset, $limit);
        $size = @filesize($absolute);
        $sha = @hash_file('sha256', $absolute);
        if ($sha === false) {
            throw new UserCmsMcpException('Не удалось посчитать SHA-256 файла.');
        }
        $isUtf8 = $this->looksLikeUtf8Text($slice['data'], $slice['truncated']);
        if ($encoding === 'text' && !$isUtf8) {
            throw new UserCmsMcpException('Файл бинарный или не в UTF-8. Используйте encoding=base64.');
        }
        $mtime = @filemtime($absolute);
        $result = array(
            'path' => $relative,
            'encoding' => $encoding,
            'size' => $size,
            'offset' => $offset,
            'read_bytes' => $slice['read_bytes'],
            'truncated' => $slice['truncated'],
            'sha256' => $sha,
            'mtime' => $mtime,
            'mtime_iso' => $this->fileMtimeIso($mtime),
        );
        if ($encoding === 'text') {
            $result['content'] = $slice['data'];
        } else {
            $result['content_base64'] = base64_encode($slice['data']);
        }
        return $result;
    }

    private function toolFileCreate(array $args)
    {
        $relative = $this->normalizeAnyFilePath($this->requireString($args, 'path'));
        $data = $this->readFileContentFromArgs($args, MCP_MAX_FILE_WRITE_BYTES);
        $overwrite = $this->optionalBool($args, 'overwrite', false);
        $createDirs = $this->optionalBool($args, 'create_dirs', false);
        $info = $this->writeSiteFile($relative, $data, false, $overwrite, $createDirs);
        $info['created'] = true;
        return $info;
    }

    private function toolFileUpdate(array $args)
    {
        $relative = $this->normalizeAnyFilePath($this->requireString($args, 'path'));
        $data = $this->readFileContentFromArgs($args, MCP_MAX_FILE_WRITE_BYTES);
        $absolute = $this->siteFileAbsolutePath($relative, true, true);
        $expected = $this->optionalString($args, 'expected_sha256', null);
        if ($expected !== null && $expected !== '') {
            $current = @hash_file('sha256', $absolute);
            if ($current === false || !hash_equals(strtolower($current), strtolower(trim($expected)))) {
                throw new UserCmsMcpException('Файл изменился: expected_sha256 не совпадает. Перечитайте файл через file_read.');
            }
        }
        $info = $this->writeSiteFile($relative, $data, true, true, false);
        $info['updated'] = true;
        return $info;
    }

    private function toolFileDelete(array $args)
    {
        $relative = $this->normalizeAnyFilePath($this->requireString($args, 'path'));
        if ($this->optionalBool($args, 'confirm', false) !== true) {
            throw new UserCmsMcpException('Удаление файла требует confirm=true.');
        }
        if ($this->isProtectedSiteFile($relative, true)) {
            throw new UserCmsMcpException('Файл защищён от удаления через MCP: ' . $relative . '.');
        }
        $absolute = $this->siteFileAbsolutePath($relative, true, false);
        if (is_link($absolute)) {
            throw new UserCmsMcpException('Символические ссылки запрещены: ' . $relative);
        }
        $size = @filesize($absolute);
        $sha = @hash_file('sha256', $absolute);
        if (!@unlink($absolute)) {
            throw new UserCmsMcpException('Не удалось удалить файл: ' . $relative);
        }
        return array(
            'deleted' => true,
            'path' => $relative,
            'size' => $size,
            'sha256' => $sha,
        );
    }

    private function normalizeSqlStatement($sql)
    {
        $sql = trim((string) $sql);
        if ($sql === '') {
            throw new UserCmsMcpException('SQL-запрос пуст.');
        }
        $length = strlen($sql);
        $state = 'normal';
        $quote = '';
        $semicolon = null;
        for ($i = 0; $i < $length; $i++) {
            $ch = $sql[$i];
            $next = ($i + 1 < $length) ? $sql[$i + 1] : '';
            if ($state === 'normal') {
                if ($ch === '-' && $next === '-') {
                    $state = 'line_comment';
                    $i++;
                } elseif ($ch === '/' && $next === '*') {
                    $state = 'block_comment';
                    $i++;
                } elseif ($ch === "'" || $ch === '"' || $ch === '`') {
                    $state = 'quote';
                    $quote = $ch;
                } elseif ($ch === '[') {
                    $state = 'bracket';
                } elseif ($ch === ';') {
                    $semicolon = $i;
                    break;
                }
            } elseif ($state === 'line_comment') {
                if ($ch === "\n") {
                    $state = 'normal';
                }
            } elseif ($state === 'block_comment') {
                if ($ch === '*' && $next === '/') {
                    $state = 'normal';
                    $i++;
                }
            } elseif ($state === 'quote') {
                if ($ch === $quote) {
                    if ($next === $quote) {
                        $i++;
                    } else {
                        $state = 'normal';
                    }
                }
            } elseif ($state === 'bracket') {
                if ($ch === ']') {
                    $state = 'normal';
                }
            }
        }
        if ($semicolon !== null) {
            $tail = trim(substr($sql, $semicolon + 1));
            $tail = trim($tail, ';');
            $tail = trim($tail);
            if ($tail !== '') {
                throw new UserCmsMcpException('Разрешён только один SQL-запрос; несколько инструкций не поддерживаются.');
            }
            $sql = trim(substr($sql, 0, $semicolon));
        }
        if ($sql === '') {
            throw new UserCmsMcpException('SQL-запрос пуст.');
        }
        return $sql;
    }

    private function sqlFirstKeyword($sql)
    {
        $clean = preg_replace('#^\s*(?:(?:--[^\n]*(?:\n|$))|(?:/\*.*?\*/))*\s*#s', '', $sql);
        if (preg_match('/^([A-Za-z]+)/', $clean, $m)) {
            return strtoupper($m[1]);
        }
        return '';
    }

    private function toolSqlQuery(array $args)
    {
        $rawSql = $this->requireString($args, 'sql');
        $mode = strtolower(trim((string) $this->optionalString($args, 'mode', 'read')));
        if (!in_array($mode, array('read', 'write'), true)) {
            throw new UserCmsMcpException('mode должен быть read или write.');
        }
        if ($mode === 'write' && $this->optionalBool($args, 'confirm', false) !== true) {
            throw new UserCmsMcpException('SQL-изменение требует mode=write и confirm=true.');
        }
        $sql = $this->normalizeSqlStatement($rawSql);
        $keyword = $this->sqlFirstKeyword($sql);
        $limit = $this->optionalInt($args, 'limit', MCP_DEFAULT_PAGE_LIMIT);
        if ($limit === null || $limit < 1) {
            $limit = MCP_DEFAULT_PAGE_LIMIT;
        }
        $limit = min($limit, MCP_MAX_PAGE_LIMIT);

        if ($mode === 'read') {
            if (!in_array($keyword, array('SELECT', 'WITH', 'EXPLAIN'), true)) {
                throw new UserCmsMcpException('В режиме read разрешены только SELECT, WITH и EXPLAIN. '
                    . 'Для изменения используйте mode=write и confirm=true.');
            }
        } elseif (in_array($keyword, array('BEGIN', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'RELEASE', 'END'), true)) {
            throw new UserCmsMcpException('Транзакционные команды BEGIN/COMMIT/ROLLBACK/SAVEPOINT через sql_query не поддерживаются.');
        }

        $pdo = $this->pdo();
        $stmt = null;
        $queryOnlyChanged = false;
        try {
            if ($mode === 'read') {
                $pdo->exec('PRAGMA query_only = ON');
                $queryOnlyChanged = true;
            }
            $stmt = $pdo->prepare($sql);
            if ($stmt === false) {
                throw new UserCmsMcpException('Не удалось подготовить SQL-запрос.');
            }
            if (!$stmt->execute()) {
                $info = $stmt->errorInfo();
                throw new UserCmsMcpException('SQL не выполнен: ' . (isset($info[2]) ? $info[2] : 'неизвестная ошибка'));
            }
        } finally {
            if ($queryOnlyChanged) {
                try {
                    $pdo->exec('PRAGMA query_only = OFF');
                } catch (Throwable $ignored) {
                }
            }
        }

        $result = array(
            'mode' => $mode,
            'sql' => $sql,
            'keyword' => $keyword,
        );
        $columns = array();
        if ($stmt->columnCount() > 0) {
            for ($i = 0; $i < $stmt->columnCount(); $i++) {
                $meta = @$stmt->getColumnMeta($i);
                $columns[] = (is_array($meta) && isset($meta['name'])) ? (string) $meta['name'] : ('column_' . $i);
            }
        }
        $rows = array();
        $truncated = false;
        if ($stmt->columnCount() > 0) {
            while (true) {
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row === false) {
                    break;
                }
                if (count($rows) >= $limit) {
                    $truncated = true;
                    break;
                }
                $rows[] = $row;
            }
            if (empty($columns) && !empty($rows)) {
                $columns = array_keys($rows[0]);
            }
            $result['columns'] = $columns;
            $result['rows'] = $rows;
            $result['count'] = count($rows);
            $result['truncated'] = $truncated;
        } else {
            $changes = null;
            try {
                $changes = $pdo->query('SELECT changes()')->fetchColumn();
            } catch (Throwable $ignored) {
            }
            $result['row_count'] = method_exists($stmt, 'rowCount') ? $stmt->rowCount() : null;
            $result['changes'] = $changes === null ? null : (int) $changes;
            $result['insert_id'] = (int) $pdo->lastInsertId();
        }
        return $result;
    }

    // ---------------------------------------------------------------------
    // Page deletion with unique-media cleanup
    // ---------------------------------------------------------------------

    private function collectPageSubtreeIds(array $ctx, $rootId)
    {
        $byParent = array();
        foreach ($ctx['rows'] as $row) {
            $parent = (int) $row['parent_id'];
            if (!isset($byParent[$parent])) {
                $byParent[$parent] = array();
            }
            $byParent[$parent][] = (int) $row['id'];
        }
        $ids = array($rootId);
        $queue = array($rootId);
        $seen = array($rootId => true);
        while (!empty($queue)) {
            $id = array_shift($queue);
            if (!isset($byParent[$id])) {
                continue;
            }
            foreach ($byParent[$id] as $childId) {
                if (isset($seen[$childId])) {
                    continue;
                }
                $seen[$childId] = true;
                $ids[] = $childId;
                $queue[] = $childId;
            }
        }
        return $ids;
    }

    private function assertPageDeletionAllowed(array $row, array $ctx, $recursive)
    {
        $id = (int) $row['id'];
        if ($id === 1) {
            throw new UserCmsMcpException('Главную страницу (id=1) удалять нельзя.');
        }
        if ((string) $row['component'] !== 'pages') {
            throw new UserCmsMcpException('Эта запись обслуживается компонентом ' . (string) $row['component']
                . ', а не страницами pages. Удаление таких записей через pages_delete не поддерживается.');
        }
        if (isset($ctx['handlers'][$id]['handler']) && $ctx['handlers'][$id]['handler'] !== 'pages') {
            throw new UserCmsMcpException('Страница находится в зоне компонента ' . $ctx['handlers'][$id]['handler']
                . '; её удаление может сломать структуру компонента. Сначала изучите component_info.');
        }
        $ids = $this->collectPageSubtreeIds($ctx, $id);
        if (!$recursive && count($ids) > 1) {
            throw new UserCmsMcpException('У страницы есть дочерние страницы (' . (count($ids) - 1)
                . '). Укажите recursive=true, чтобы удалить их вместе с родителем.');
        }
        foreach ($ids as $itemId) {
            if (!isset($ctx['byId'][$itemId])) {
                continue;
            }
            $item = $ctx['byId'][$itemId];
            if ((string) $item['component'] !== 'pages') {
                throw new UserCmsMcpException('Среди дочерних страниц есть запись компонента '
                    . (string) $item['component'] . ' (id=' . $itemId . '). Удаление отменено.');
            }
            if (isset($ctx['handlers'][$itemId]['handler']) && $ctx['handlers'][$itemId]['handler'] !== 'pages') {
                throw new UserCmsMcpException('Среди дочерних страниц есть страница в зоне компонента '
                    . $ctx['handlers'][$itemId]['handler'] . ' (id=' . $itemId . '). Удаление отменено.');
            }
        }
        return $ids;
    }

    private function sqliteQuotedIdentifier($name)
    {
        return '"' . str_replace('"', '""', (string) $name) . '"';
    }

    private function assertNoForeignPageReferences(array $mainIds, array $pageIds)
    {
        $tables = $this->fetchAll("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
        foreach ($tables as $tableRow) {
            $table = (string) $tableRow['name'];
            if ($table === 'main' || $table === 'pages') {
                continue;
            }
            $columns = $this->fetchAll('PRAGMA table_info(' . $this->sqliteQuotedIdentifier($table) . ')');
            $columnNames = array();
            foreach ($columns as $column) {
                $columnNames[] = (string) $column['name'];
            }
            $checks = array(
                'main_id' => $mainIds,
                'page_id' => $pageIds,
            );
            foreach ($checks as $column => $ids) {
                if (empty($ids) || !in_array($column, $columnNames, true)) {
                    continue;
                }
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $sql = 'SELECT COUNT(*) AS c FROM ' . $this->sqliteQuotedIdentifier($table)
                    . ' WHERE ' . $this->sqliteQuotedIdentifier($column) . ' IN (' . $placeholders . ')';
                $count = $this->fetchOne($sql, array_map('intval', $ids));
                if ($count !== null && (int) $count['c'] > 0) {
                    throw new UserCmsMcpException('На удаляемые страницы ссылается таблица ' . $table
                        . ' (' . $column . ', записей: ' . (int) $count['c'] . '). Удаление отменено.');
                }
            }
        }
    }

    private function collectMediaCandidates(array $texts)
    {
        $candidates = array();
        foreach ($texts as $text) {
            if (!is_string($text) || $text === '') {
                continue;
            }
            if (!preg_match_all('#(?<![A-Za-z0-9._-])/?uploads/[A-Za-z0-9._%+\-/]+#i', $text, $matches)) {
                continue;
            }
            foreach ($matches[0] as $matched) {
                $matched = ltrim($matched, '/');
                $matched = rawurldecode($matched);
                $matched = str_replace('\\', '/', $matched);
                $matched = rtrim($matched, ".,;:!?)'\"");
                if (stripos($matched, 'uploads/') !== 0) {
                    continue;
                }
                try {
                    $relative = $this->normalizeAnyFilePath($matched);
                } catch (UserCmsMcpException $e) {
                    continue;
                }
                if (stripos($relative, 'uploads/') === 0) {
                    $candidates[$relative] = true;
                }
            }
        }
        return array_keys($candidates);
    }

    private function mediaReferenceVariants($relative)
    {
        $base = basename($relative);
        $variants = array(
            $relative,
            $base,
            str_replace('/', '\\', $relative),
            rawurlencode($relative),
            rawurlencode($base),
            urlencode($relative),
            urlencode($base),
        );
        $unique = array();
        foreach ($variants as $variant) {
            if ($variant !== '') {
                $unique[$variant] = true;
            }
        }
        return array_keys($unique);
    }

    private function textHasMediaReference($text, array $variants)
    {
        foreach ($variants as $variant) {
            if (stripos($text, $variant) !== false) {
                return true;
            }
            if (preg_match('~(?<![A-Za-z0-9._-])' . preg_quote($variant, '~') . '(?![A-Za-z0-9._-])~i', $text)) {
                return true;
            }
        }
        return false;
    }

    private function streamFileHasMediaReference($absolute, array $variants)
    {
        $handle = @fopen($absolute, 'rb');
        if ($handle === false) {
            return true; // Не смогли проверить — файл трогать нельзя.
        }
        $tail = '';
        $maxVariant = 0;
        foreach ($variants as $variant) {
            $maxVariant = max($maxVariant, strlen($variant));
        }
        $found = false;
        while (!feof($handle)) {
            $chunk = fread($handle, 1024 * 1024);
            if ($chunk === false) {
                $found = true;
                break;
            }
            $buffer = $tail . $chunk;
            foreach ($variants as $variant) {
                if (stripos($buffer, $variant) !== false) {
                    $found = true;
                    break 2;
                }
            }
            $tail = $maxVariant > 0 ? substr($buffer, -$maxVariant) : '';
        }
        fclose($handle);
        return $found;
    }

    private function collectReferenceTexts(array $targetIds, array &$largeFiles)
    {
        $texts = array();
        $tables = $this->fetchAll("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
        foreach ($tables as $tableRow) {
            $table = (string) $tableRow['name'];
            $quoted = $this->sqliteQuotedIdentifier($table);
            $rows = $this->fetchAll('SELECT * FROM ' . $quoted);
            foreach ($rows as $row) {
                if ($table === 'main' && isset($row['id']) && in_array((int) $row['id'], $targetIds, true)) {
                    continue;
                }
                if ($table === 'pages' && isset($row['main_id']) && in_array((int) $row['main_id'], $targetIds, true)) {
                    continue;
                }
                foreach ($row as $value) {
                    if (is_string($value) && $value !== '') {
                        $texts[] = $value;
                    }
                }
            }
        }

        $skipDirs = array('uploads', 'temp', '.git', 'node_modules', 'vendor', 'cache');
        $extensions = array(
            'php', 'tpl', 'html', 'htm', 'js', 'css', 'json', 'xml', 'txt', 'md', 'ini', 'yml', 'yaml', 'conf', 'sql',
        );
        $stack = array($this->root);
        while (!empty($stack)) {
            $dir = array_pop($stack);
            $names = @scandir($dir);
            if (!is_array($names)) {
                continue;
            }
            foreach ($names as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                $path = $dir . '/' . $name;
                if (is_link($path)) {
                    continue;
                }
                if (is_dir($path)) {
                    if (in_array($name, $skipDirs, true)) {
                        continue;
                    }
                    $stack[] = $path;
                    continue;
                }
                if (!is_file($path)) {
                    continue;
                }
                $extension = strtolower((string) pathinfo($name, PATHINFO_EXTENSION));
                if (!in_array($extension, $extensions, true) && $name !== '.htaccess') {
                    continue;
                }
                $size = @filesize($path);
                if ($size === false) {
                    continue;
                }
                if ($size > 2 * 1024 * 1024) {
                    $largeFiles[] = $path;
                    continue;
                }
                $content = @file_get_contents($path);
                if ($content !== false) {
                    $texts[] = $content;
                }
            }
        }
        return $texts;
    }

    private function mediaReferencedOutsideDeletedPages($relative, array $referenceTexts, array $largeFiles)
    {
        $variants = $this->mediaReferenceVariants($relative);
        foreach ($referenceTexts as $text) {
            if ($this->textHasMediaReference($text, $variants)) {
                return true;
            }
        }
        foreach ($largeFiles as $absolute) {
            if ($this->streamFileHasMediaReference($absolute, $variants)) {
                return true;
            }
        }
        return false;
    }

    private function toolPagesDelete(array $args)
    {
        $row = $this->locatePage($args, true);
        if ($this->optionalBool($args, 'confirm', false) !== true) {
            throw new UserCmsMcpException('Удаление страницы требует confirm=true.');
        }
        $recursive = $this->optionalBool($args, 'recursive', false);
        $ctx = $this->loadPagesContext();
        $targetIds = $this->assertPageDeletionAllowed($row, $ctx, $recursive);

        $pageIds = array();
        $placeholders = implode(',', array_fill(0, count($targetIds), '?'));
        $pageRows = $this->fetchAll(
            'SELECT id, main_id, text FROM pages WHERE main_id IN (' . $placeholders . ')',
            array_map('intval', $targetIds)
        );
        $texts = array();
        foreach ($pageRows as $pageRow) {
            $pageIds[] = (int) $pageRow['id'];
            if (isset($pageRow['text'])) {
                $texts[] = (string) $pageRow['text'];
            }
        }
        foreach ($targetIds as $targetId) {
            if (!isset($ctx['byId'][$targetId])) {
                continue;
            }
            foreach (array('name', 'title', 'keywords', 'description') as $field) {
                if (isset($ctx['byId'][$targetId][$field])) {
                    $texts[] = (string) $ctx['byId'][$targetId][$field];
                }
            }
        }
        $this->assertNoForeignPageReferences($targetIds, $pageIds);

        $candidates = $this->collectMediaCandidates($texts);
        $largeFiles = array();
        $referenceTexts = $this->collectReferenceTexts($targetIds, $largeFiles);
        $mediaToDelete = array();
        $mediaKept = array();
        $mediaMissing = array();
        $deletedBytes = 0;
        foreach ($candidates as $candidate) {
            try {
                $absolute = $this->siteFileAbsolutePath($candidate, true, false);
            } catch (UserCmsMcpException $e) {
                $mediaMissing[] = array('path' => $candidate, 'reason' => 'файл не найден или недоступен');
                continue;
            }
            if (!is_file($absolute)) {
                $mediaMissing[] = array('path' => $candidate, 'reason' => 'файл не найден');
                continue;
            }
            if ($this->mediaReferencedOutsideDeletedPages($candidate, $referenceTexts, $largeFiles)) {
                $mediaKept[] = array(
                    'path' => $candidate,
                    'reason' => 'используется вне удаляемых страниц (другая страница, запись БД или файл темы)',
                );
                continue;
            }
            $size = @filesize($absolute);
            $mediaToDelete[] = array(
                'path' => $candidate,
                'absolute' => $absolute,
                'size' => $size === false ? 0 : $size,
            );
        }

        $pdo = $this->pdo();
        $deletedPages = array();
        foreach ($targetIds as $targetId) {
            $data = $ctx['byId'][$targetId];
            $deletedPages[] = array(
                'id' => $targetId,
                'path' => isset($ctx['paths'][$targetId]) ? $ctx['paths'][$targetId] : null,
                'name' => isset($data['name']) ? $data['name'] : null,
                'component' => isset($data['component']) ? $data['component'] : null,
            );
        }
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('DELETE FROM pages WHERE main_id IN (' . $placeholders . ')');
            $stmt->execute(array_map('intval', $targetIds));
            $stmt = $pdo->prepare('DELETE FROM main WHERE id IN (' . $placeholders . ')');
            $stmt->execute(array_map('intval', $targetIds));
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось удалить страницы из БД: ' . $e->getMessage());
        }
        $this->pagesContext = null;

        $fileDeleteErrors = array();
        $mediaDeleted = array();
        foreach ($mediaToDelete as $item) {
            if (@unlink($item['absolute'])) {
                $mediaDeleted[] = array('path' => $item['path'], 'size' => $item['size']);
                $deletedBytes += $item['size'];
            } else {
                $fileDeleteErrors[] = array('path' => $item['path'], 'reason' => 'не удалось удалить файл');
            }
        }

        $warnings = array();
        foreach ($fileDeleteErrors as $error) {
            $warnings[] = 'Не удалён файл ' . $error['path'] . ': ' . $error['reason'];
        }
        $menuRefs = array();
        foreach ($targetIds as $targetId) {
            $items = $this->fetchAll(
                'SELECT id, menu_id, name, url FROM menus_items WHERE url = ? OR url LIKE ?',
                array('%' . $targetId, '%' . $targetId . '%')
            );
            foreach ($items as $item) {
                if (trim((string) $item['url']) === '%' . $targetId
                    || preg_match('/^%' . (int) $targetId . '(?:[?#].*)?$/', trim((string) $item['url']))
                ) {
                    $menuRefs[] = array(
                        'item_id' => (int) $item['id'],
                        'menu_id' => (int) $item['menu_id'],
                        'name' => $item['name'],
                        'url' => $item['url'],
                        'deleted_page_id' => $targetId,
                    );
                }
            }
        }
        if (!empty($menuRefs)) {
            $warnings[] = 'В меню остались ссылки на удалённые страницы. Исправьте их через menu_item_update.';
        }

        return array(
            'deleted' => true,
            'pages' => $deletedPages,
            'pages_count' => count($deletedPages),
            'media' => array(
                'deleted' => $mediaDeleted,
                'kept' => $mediaKept,
                'missing' => $mediaMissing,
                'errors' => $fileDeleteErrors,
                'deleted_count' => count($mediaDeleted),
                'freed_bytes' => $deletedBytes,
            ),
            'menu_references' => $menuRefs,
            'warnings' => $warnings,
        );
    }

    // ---------------------------------------------------------------------
    // Prices (pages.price)
    // ---------------------------------------------------------------------

    private function mcpPriceColumnAvailable()
    {
        if ($this->priceColumnAvailable !== null) {
            return $this->priceColumnAvailable;
        }
        $this->priceColumnAvailable = false;
        try {
            foreach ($this->fetchAll('PRAGMA table_info(pages)') as $column) {
                if (isset($column['name']) && $column['name'] === 'price') {
                    $this->priceColumnAvailable = true;
                    break;
                }
            }
        } catch (Throwable $e) {
            $this->priceColumnAvailable = false;
        }
        return $this->priceColumnAvailable;
    }

    private function mcpPriceRequireColumn()
    {
        if (!$this->mcpPriceColumnAvailable()) {
            throw new UserCmsMcpException('В таблице pages нет столбца price. Установите обновление CMS (миграция 20261217_pages_price.sql).');
        }
    }

    private function mcpPriceHelper()
    {
        if (!class_exists('helper_price')) {
            $candidates = array(
                $this->root . '/user_cms/modules/helpers/helper_price.php',
                $this->root . '/modules/helpers/helper_price.php',
            );
            foreach ($candidates as $file) {
                if (is_file($file)) {
                    require_once $file;
                    break;
                }
            }
        }
        if (!class_exists('helper_price')) {
            throw new UserCmsMcpException('Не найден helper_price.php. Установите обновление CMS с поддержкой цен.');
        }
    }

    private function mcpPricePayload($raw)
    {
        $this->mcpPriceHelper();
        $raw = is_string($raw) ? trim($raw) : '';
        $data = helper_price::decode($raw);
        $count = count($data['rows']);
        return array(
            'has_price' => $count > 0,
            'raw' => $count > 0 ? helper_price::encode($data) : '',
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'rows_count' => $count,
            'issues' => helper_price::issues($data),
        );
    }

    private function mcpPriceMergeColumns(array $baseColumns, $input)
    {
        $allowed = array('name', 'extra', 'old_price', 'price');
        $titles = array();
        foreach ($baseColumns as $column) {
            if (isset($column['key'])) {
                $titles[$column['key']] = isset($column['title']) ? $column['title'] : '';
            }
        }
        if ($input === null) {
            $result = array();
            foreach ($allowed as $key) {
                if (isset($titles[$key])) {
                    $result[] = array('key' => $key, 'title' => $titles[$key]);
                }
            }
            return $result;
        }
        if (!is_array($input)) {
            throw new UserCmsMcpException('Параметр columns должен быть объектом или массивом.');
        }
        if ($this->isSequentialArray($input)) {
            foreach ($input as $index => $item) {
                if (!is_array($item) || !isset($item['key']) || !is_string($item['key'])) {
                    throw new UserCmsMcpException('columns[' . $index . '] должен быть объектом {"key":"...","title":"..."}.');
                }
                $key = $item['key'];
                if (!in_array($key, $allowed, true)) {
                    throw new UserCmsMcpException('columns[' . $index . ']: неизвестный ключ "' . $key . '". Допустимы name, extra, old_price, price.');
                }
                if (array_key_exists('title', $item) && $item['title'] !== null && !is_scalar($item['title'])) {
                    throw new UserCmsMcpException('columns[' . $index . '].title должен быть строкой.');
                }
                $titles[$key] = isset($item['title']) ? trim((string) $item['title']) : '';
            }
        } else {
            foreach ($input as $key => $title) {
                $key = (string) $key;
                if (!in_array($key, $allowed, true)) {
                    throw new UserCmsMcpException('columns: неизвестный ключ "' . $key . '". Допустимы name, extra, old_price, price.');
                }
                if ($title !== null && !is_scalar($title)) {
                    throw new UserCmsMcpException('columns.' . $key . ' должен быть строкой.');
                }
                $titles[$key] = trim((string) $title);
            }
        }
        $result = array();
        foreach ($allowed as $key) {
            $result[] = array('key' => $key, 'title' => isset($titles[$key]) ? $titles[$key] : '');
        }
        return $result;
    }

    private function mcpPriceRowsFromArg($rows)
    {
        if (!is_array($rows)) {
            throw new UserCmsMcpException('Параметр rows должен быть массивом объектов.');
        }
        $allowed = array('name', 'extra', 'old_price', 'price');
        $normalizedRows = array();
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new UserCmsMcpException('rows[' . $index . '] должен быть объектом.');
            }
            $out = array();
            foreach ($row as $key => $value) {
                $key = (string) $key;
                if (!in_array($key, $allowed, true)) {
                    throw new UserCmsMcpException('rows[' . $index . ']: неизвестное поле "' . $key . '". Допустимы name, extra, old_price, price.');
                }
                if ($value !== null && !is_scalar($value)) {
                    throw new UserCmsMcpException('rows[' . $index . '].' . $key . ' должен быть строкой или числом.');
                }
                $out[$key] = $value === null ? '' : (string) $value;
            }
            $normalizedRows[] = $out;
        }
        return $normalizedRows;
    }

    private function mcpPriceIssueMessage(array $issues)
    {
        $parts = array();
        foreach ($issues as $issue) {
            $parts[] = 'строка ' . $issue['line'] . ': ' . $issue['message'];
        }
        return implode('; ', $parts);
    }

    private function mcpPriceValidateRaw($raw)
    {
        if (!is_string($raw)) {
            throw new UserCmsMcpException('Параметр raw должен быть JSON-строкой.');
        }
        $trim = trim($raw);
        if ($trim !== '') {
            $decoded = json_decode($trim, true);
            if (!is_array($decoded)) {
                throw new UserCmsMcpException('raw должен быть корректным JSON-объектом ({"columns":[...],"rows":[...]}) или пустой строкой.');
            }
        }
        return $trim;
    }

    private function toolPricesList(array $args)
    {
        $this->mcpPriceRequireColumn();
        $this->mcpPriceHelper();
        $includeEmpty = $this->optionalBool($args, 'include_empty', false);
        $search = $this->optionalString($args, 'search', null);
        $search = $search === null ? '' : trim($search);
        $limit = $this->optionalInt($args, 'limit', MCP_DEFAULT_PAGE_LIMIT);
        if ($limit === null || $limit < 1) {
            throw new UserCmsMcpException('limit должен быть положительным целым.');
        }
        if ($limit > MCP_MAX_PAGE_LIMIT) {
            $limit = MCP_MAX_PAGE_LIMIT;
        }
        $offset = $this->optionalInt($args, 'offset', 0);
        if ($offset === null || $offset < 0) {
            throw new UserCmsMcpException('offset не может быть отрицательным.');
        }
        $ctx = $this->loadPagesContext();
        $priceMap = array();
        foreach ($this->fetchAll('SELECT main_id, price FROM pages') as $p) {
            $priceMap[(int) $p['main_id']] = isset($p['price']) ? (string) $p['price'] : '';
        }
        $items = array();
        foreach ($ctx['rows'] as $row) {
            $id = (int) $row['id'];
            $raw = isset($priceMap[$id]) ? trim($priceMap[$id]) : '';
            $data = helper_price::decode($raw);
            $countRows = count($data['rows']);
            if ($countRows === 0 && !$includeEmpty) {
                continue;
            }
            $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
            $name = isset($row['name']) ? (string) $row['name'] : '';
            $url = $this->absolutePageUrl($path);
            if ($search !== '') {
                $matched = $this->textContains($name, $search)
                    || $this->textContains($path, $search)
                    || $this->textContains($url, $search);
                if (!$matched) {
                    continue;
                }
            }
            $items[] = array(
                'id' => $id,
                'name' => $name,
                'path' => $path,
                'url' => $url,
                'has_price' => $countRows > 0,
                'rows_count' => $countRows,
                'columns' => $data['columns'],
                'rows' => $data['rows'],
                'raw' => $raw,
                'issues' => helper_price::issues($data),
            );
        }
        usort($items, function ($a, $b) {
            $cmp = strcmp($a['path'], $b['path']);
            if ($cmp === 0) {
                return $a['id'] === $b['id'] ? 0 : ($a['id'] < $b['id'] ? -1 : 1);
            }
            return $cmp;
        });
        $total = count($items);
        $items = array_slice($items, $offset, $limit);
        return array(
            'site_url' => $this->siteUrl(),
            'total' => $total,
            'count' => count($items),
            'offset' => $offset,
            'limit' => $limit,
            'prices' => $items,
        );
    }

    private function toolPriceGet(array $args)
    {
        $this->mcpPriceRequireColumn();
        $this->mcpPriceHelper();
        $row = $this->locatePage($args, true);
        $id = (int) $row['id'];
        $ctx = $this->loadPagesContext();
        $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
        $raw = isset($row['price']) ? trim((string) $row['price']) : '';
        $data = helper_price::decode($raw);
        $countRows = count($data['rows']);
        return array(
            'page' => array(
                'id' => $id,
                'name' => isset($row['name']) ? (string) $row['name'] : '',
                'path' => $path,
                'url' => $this->absolutePageUrl($path),
            ),
            'has_price' => $countRows > 0,
            'rows_count' => $countRows,
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'raw' => $raw,
            'issues' => helper_price::issues($data),
        );
    }

    private function toolPriceSet(array $args)
    {
        $this->mcpPriceRequireColumn();
        $this->mcpPriceHelper();
        $row = $this->locatePage($args, true);
        $id = (int) $row['id'];
        $hasRows = array_key_exists('rows', $args) && $args['rows'] !== null;
        $hasRaw = array_key_exists('raw', $args) && $args['raw'] !== null;
        if (!$hasRows && !$hasRaw) {
            throw new UserCmsMcpException('Укажите rows (массив строк) или raw (JSON-строка прайса).');
        }
        if ($hasRows && $hasRaw) {
            throw new UserCmsMcpException('Параметры rows и raw взаимоисключимы.');
        }
        $hasColumns = array_key_exists('columns', $args);
        $columnsArg = $hasColumns ? $args['columns'] : null;
        $current = helper_price::decode(isset($row['price']) ? $row['price'] : '');
        if ($hasRaw) {
            $rawTrim = $this->mcpPriceValidateRaw($args['raw']);
            $data = helper_price::normalize($rawTrim);
            if ($hasColumns) {
                $columns = $this->mcpPriceMergeColumns($data['columns'], $columnsArg);
                $data = helper_price::normalize(array('columns' => $columns, 'rows' => $data['rows']));
            }
        } else {
            $rows = $this->mcpPriceRowsFromArg($args['rows']);
            $columns = $this->mcpPriceMergeColumns($current['columns'], $columnsArg);
            $data = helper_price::normalize(array('columns' => $columns, 'rows' => $rows));
        }
        $issues = helper_price::issues($data);
        if (count($issues) > 0) {
            throw new UserCmsMcpException('Прайс не сохранён — ' . $this->mcpPriceIssueMessage($issues));
        }
        $encoded = helper_price::encode($data);
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $existing = $this->fetchOne('SELECT id FROM pages WHERE main_id = ? LIMIT 1', array($id));
            if ($existing !== null) {
                $stmt = $pdo->prepare('UPDATE pages SET price = ? WHERE main_id = ?');
                $stmt->execute(array($encoded, $id));
            } else {
                $stmt = $pdo->prepare('INSERT INTO pages (main_id, text, price) VALUES (?, ?, ?)');
                $stmt->execute(array($id, '', $encoded));
            }
            $stmt = $pdo->prepare('UPDATE main SET date_edit = ? WHERE id = ?');
            $stmt->execute(array(time(), $id));
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось сохранить прайс: ' . $e->getMessage());
        }
        $ctx = $this->loadPagesContext();
        $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
        return array(
            'updated' => true,
            'page' => array(
                'id' => $id,
                'name' => isset($row['name']) ? (string) $row['name'] : '',
                'path' => $path,
                'url' => $this->absolutePageUrl($path),
            ),
            'has_price' => count($data['rows']) > 0,
            'rows_count' => count($data['rows']),
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'raw' => $encoded,
            'issues' => array(),
        );
    }

    // ---------------------------------------------------------------------
    // FAQ (pages.faq)
    // ---------------------------------------------------------------------

    private function mcpFaqColumnAvailable()
    {
        if ($this->faqColumnAvailable !== null) {
            return $this->faqColumnAvailable;
        }
        $this->faqColumnAvailable = false;
        try {
            foreach ($this->fetchAll('PRAGMA table_info(pages)') as $column) {
                if (isset($column['name']) && $column['name'] === 'faq') {
                    $this->faqColumnAvailable = true;
                    break;
                }
            }
        } catch (Throwable $e) {
            $this->faqColumnAvailable = false;
        }
        return $this->faqColumnAvailable;
    }

    private function mcpFaqRequireColumn()
    {
        if (!$this->mcpFaqColumnAvailable()) {
            throw new UserCmsMcpException('В таблице pages нет столбца faq. Установите обновление CMS (миграция 20261217_pages_faq.sql).');
        }
        $this->mcpFaqHelper();
    }

    private function mcpFaqHelper()
    {
        if (!class_exists('helper_faq')) {
            $candidates = array(
                $this->root . '/user_cms/modules/helpers/helper_faq.php',
                $this->root . '/modules/helpers/helper_faq.php',
            );
            foreach ($candidates as $file) {
                if (is_file($file)) {
                    require_once $file;
                    break;
                }
            }
        }
        if (!class_exists('helper_faq')) {
            throw new UserCmsMcpException('Не найден helper_faq.php. Установите обновление CMS с поддержкой FAQ.');
        }
    }

    private function mcpFaqPayload($raw)
    {
        $this->mcpFaqHelper();
        $raw = is_string($raw) ? trim($raw) : '';
        $items = helper_faq::decode($raw);
        $count = count($items);
        return array(
            'has_faq' => $count > 0,
            'items_count' => $count,
            'rows' => $items,
            'raw' => $count > 0 ? helper_faq::encode($items) : '',
            'issues' => helper_faq::issues($items),
        );
    }

    private function mcpFaqIssueMessage(array $issues)
    {
        $parts = array();
        foreach ($issues as $issue) {
            $parts[] = 'строка ' . $issue['line'] . ': ' . $issue['message'];
        }
        return implode('; ', $parts);
    }

    private function mcpFaqRowsFromArg($rows)
    {
        if (!is_array($rows)) {
            throw new UserCmsMcpException('Параметр rows должен быть массивом объектов {question, answer}.');
        }
        $allowed = array('question', 'answer');
        $normalized = array();
        foreach ($rows as $index => $row) {
            if (!is_array($row)) {
                throw new UserCmsMcpException('rows[' . $index . '] должен быть объектом {question, answer}.');
            }
            $out = array();
            foreach ($row as $key => $value) {
                $key = (string) $key;
                if (!in_array($key, $allowed, true)) {
                    throw new UserCmsMcpException(
                        'rows[' . $index . ']: неизвестное поле "' . $key . '". Допустимы question и answer.'
                    );
                }
                if ($value !== null && !is_scalar($value)) {
                    throw new UserCmsMcpException('rows[' . $index . '].' . $key . ' должен быть строкой.');
                }
                $out[$key] = $value === null ? '' : (string) $value;
            }
            $normalized[] = $out;
        }
        return $normalized;
    }

    private function mcpFaqRawRows($raw)
    {
        if (!is_string($raw)) {
            throw new UserCmsMcpException('Параметр raw должен быть JSON-строкой.');
        }
        $trim = trim($raw);
        if ($trim === '') {
            return array();
        }
        $decoded = json_decode($trim, true);
        if (!is_array($decoded)) {
            throw new UserCmsMcpException('raw должен быть корректным JSON-массивом [{"question":"...","answer":"..."}] или пустой строкой.');
        }
        if (!$this->isSequentialArray($decoded) && isset($decoded['items']) && is_array($decoded['items'])) {
            $decoded = $decoded['items'];
        }
        if (!$this->isSequentialArray($decoded)) {
            throw new UserCmsMcpException('raw должен быть JSON-массивом [{"question":"...","answer":"..."}].');
        }
        return $this->mcpFaqRowsFromArg($decoded);
    }

    private function mcpFaqShortcodes($id)
    {
        $id = (int) $id;
        return array(
            'accordion_current' => '{plugin:faq=0}',
            'accordion_page' => '{plugin:faq=' . $id . '}',
            'list_current' => '{plugin:faq=0|list}',
            'list_page' => '{plugin:faq=' . $id . '|list}',
        );
    }

    private function toolFaqsList(array $args)
    {
        $this->mcpFaqRequireColumn();
        $includeEmpty = $this->optionalBool($args, 'include_empty', false);
        $search = $this->optionalString($args, 'search', null);
        $search = $search === null ? '' : trim($search);
        $limit = $this->optionalInt($args, 'limit', MCP_DEFAULT_PAGE_LIMIT);
        if ($limit === null || $limit < 1) {
            throw new UserCmsMcpException('limit должен быть положительным целым.');
        }
        if ($limit > MCP_MAX_PAGE_LIMIT) {
            $limit = MCP_MAX_PAGE_LIMIT;
        }
        $offset = $this->optionalInt($args, 'offset', 0);
        if ($offset === null || $offset < 0) {
            throw new UserCmsMcpException('offset не может быть отрицательным.');
        }
        $ctx = $this->loadPagesContext();
        $faqMap = array();
        foreach ($this->fetchAll('SELECT main_id, faq FROM pages') as $p) {
            $faqMap[(int) $p['main_id']] = isset($p['faq']) ? (string) $p['faq'] : '';
        }
        $items = array();
        foreach ($ctx['rows'] as $row) {
            $id = (int) $row['id'];
            $raw = isset($faqMap[$id]) ? trim($faqMap[$id]) : '';
            $data = helper_faq::decode($raw);
            $countRows = count($data);
            if ($countRows === 0 && !$includeEmpty) {
                continue;
            }
            $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
            $name = isset($row['name']) ? (string) $row['name'] : '';
            $url = $this->absolutePageUrl($path);
            if ($search !== '') {
                $matched = $this->textContains($name, $search)
                    || $this->textContains($path, $search)
                    || $this->textContains($url, $search);
                if (!$matched) {
                    continue;
                }
            }
            $items[] = array(
                'id' => $id,
                'name' => $name,
                'path' => $path,
                'url' => $url,
                'has_faq' => $countRows > 0,
                'rows_count' => $countRows,
                'rows' => $data,
                'raw' => $countRows > 0 ? helper_faq::encode($data) : '',
                'issues' => helper_faq::issues($data),
            );
        }
        usort($items, function ($a, $b) {
            $cmp = strcmp($a['path'], $b['path']);
            if ($cmp === 0) {
                return $a['id'] === $b['id'] ? 0 : ($a['id'] < $b['id'] ? -1 : 1);
            }
            return $cmp;
        });
        $total = count($items);
        $items = array_slice($items, $offset, $limit);
        return array(
            'site_url' => $this->siteUrl(),
            'total' => $total,
            'count' => count($items),
            'offset' => $offset,
            'limit' => $limit,
            'faqs' => $items,
        );
    }

    private function toolFaqGet(array $args)
    {
        $this->mcpFaqRequireColumn();
        $row = $this->locatePage($args, true);
        $id = (int) $row['id'];
        $ctx = $this->loadPagesContext();
        $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
        $raw = isset($row['faq']) ? trim((string) $row['faq']) : '';
        $payload = $this->mcpFaqPayload($raw);
        return array(
            'page' => array(
                'id' => $id,
                'name' => isset($row['name']) ? (string) $row['name'] : '',
                'path' => $path,
                'url' => $this->absolutePageUrl($path),
            ),
            'shortcodes' => $this->mcpFaqShortcodes($id),
            'has_faq' => $payload['has_faq'],
            'items_count' => $payload['items_count'],
            'rows' => $payload['rows'],
            'raw' => $payload['raw'],
            'issues' => $payload['issues'],
        );
    }

    private function toolFaqSet(array $args)
    {
        $this->mcpFaqRequireColumn();
        $row = $this->locatePage($args, true);
        $id = (int) $row['id'];
        $hasRows = array_key_exists('rows', $args) && $args['rows'] !== null;
        $hasRaw = array_key_exists('raw', $args) && $args['raw'] !== null;
        if (!$hasRows && !$hasRaw) {
            throw new UserCmsMcpException('Укажите rows (массив строк) или raw (JSON-строка FAQ).');
        }
        if ($hasRows && $hasRaw) {
            throw new UserCmsMcpException('Параметры rows и raw взаимоисключимы.');
        }
        if ($hasRaw) {
            $rows = $this->mcpFaqRawRows($args['raw']);
        } else {
            $rows = $this->mcpFaqRowsFromArg($args['rows']);
        }
        $data = helper_faq::normalize($rows);
        $issues = helper_faq::issues($data);
        if (count($issues) > 0) {
            throw new UserCmsMcpException('FAQ не сохранён — ' . $this->mcpFaqIssueMessage($issues));
        }
        $encoded = helper_faq::encode($data);
        $pdo = $this->pdo();
        $pdo->beginTransaction();
        try {
            $existing = $this->fetchOne('SELECT id FROM pages WHERE main_id = ? LIMIT 1', array($id));
            if ($existing !== null) {
                $stmt = $pdo->prepare('UPDATE pages SET faq = ? WHERE main_id = ?');
                $stmt->execute(array($encoded, $id));
            } else {
                $stmt = $pdo->prepare('INSERT INTO pages (main_id, text, faq) VALUES (?, ?, ?)');
                $stmt->execute(array($id, '', $encoded));
            }
            $stmt = $pdo->prepare('UPDATE main SET date_edit = ? WHERE id = ?');
            $stmt->execute(array(time(), $id));
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось сохранить FAQ: ' . $e->getMessage());
        }
        $ctx = $this->loadPagesContext();
        $path = isset($ctx['paths'][$id]) ? $ctx['paths'][$id] : '/';
        return array(
            'updated' => true,
            'page' => array(
                'id' => $id,
                'name' => isset($row['name']) ? (string) $row['name'] : '',
                'path' => $path,
                'url' => $this->absolutePageUrl($path),
            ),
            'shortcodes' => $this->mcpFaqShortcodes($id),
            'has_faq' => count($data) > 0,
            'items_count' => count($data),
            'rows' => $data,
            'raw' => $encoded,
            'issues' => array(),
        );
    }

    // ---------------------------------------------------------------------
    // redirect_301 addon
    // ---------------------------------------------------------------------

    private function parseRedirectRules($params)
    {
        $rules = array();
        $raw = (string) $params;
        if ($raw === '') {
            return $rules;
        }
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        if (!is_array($lines)) {
            return $rules;
        }
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $parts = explode('|', $line);
            $old = trim($parts[0]);
            $new = isset($parts[1]) ? trim($parts[1]) : '';
            $rules[] = array(
                'line' => $index + 1,
                'raw' => $line,
                'old' => $old,
                'new' => $new,
                'valid' => ($old !== '' && $new !== ''),
                'extra_parts' => count($parts) > 2,
            );
        }
        return $rules;
    }

    private function redirectModuleRow()
    {
        return $this->fetchOne(
            'SELECT id, name, type, dir, version FROM installed_modules
             WHERE type = ? AND dir = ? ORDER BY id ASC LIMIT 1',
            array('addon', 'redirect_301')
        );
    }

    private function redirectActiveRows()
    {
        return $this->fetchAll(
            'SELECT id, name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit
             FROM activated_modules
             WHERE type = ? AND module_dir = ? AND back_end = 0
             ORDER BY sort ASC, id ASC',
            array('addon', 'redirect_301')
        );
    }

    private function normalizeRedirectPath($value, $label)
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new UserCmsMcpException('Параметр ' . $label . ' не должен быть пустым.');
        }
        if (strpos($value, "\0") !== false || preg_match('/[\r\n|]/', $value)) {
            throw new UserCmsMcpException('Параметр ' . $label . ' не должен содержать переводы строк, NULL или символ |.');
        }
        if ($value[0] !== '/') {
            throw new UserCmsMcpException('Параметр ' . $label . ' должен начинаться с /.');
        }
        return $value;
    }

    private function toolRedirectsList(array $args)
    {
        $module = $this->redirectModuleRow();
        $rows = $this->redirectActiveRows();
        $admin = $this->fetchOne(
            'SELECT COUNT(*) AS c FROM activated_modules
             WHERE type = ? AND module_dir = ? AND back_end <> 0',
            array('addon', 'redirect_301')
        );
        $adminCount = $admin ? (int) $admin['c'] : 0;
        $activated = array();
        $allRules = array();
        $warnings = array();
        foreach ($rows as $row) {
            $parsed = $this->parseRedirectRules($row['params']);
            $activated[] = array(
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'position' => $row['position'],
                'sort' => (int) $row['sort'],
                'module_id' => (int) $row['module_id'],
                'params' => $row['params'],
                'rules' => $parsed,
                'rules_count' => count($parsed),
            );
            foreach ($parsed as $rule) {
                $rule['activated_id'] = (int) $row['id'];
                $allRules[] = $rule;
                if (!$rule['valid']) {
                    $warnings[] = 'Строка ' . $rule['line'] . ' в activated_modules#' . (int) $row['id']
                        . ' не является правилом old|new и игнорируется: ' . $rule['raw'];
                } elseif ($rule['extra_parts']) {
                    $warnings[] = 'Строка ' . $rule['line'] . ' содержит лишние части после второго |; '
                        . 'встроенный аддон использует только первый путь после |.';
                }
            }
        }
        if (count($rows) > 1) {
            $warnings[] = 'Активно несколько frontend-строк redirect_301. Встроенный аддон применит все строки по порядку; '
                . 'merge не сможет выбрать одну из них. Оставьте одну активную строку.';
        }
        if (!$module) {
            $warnings[] = 'Аддон redirect_301 не найден в installed_modules (type=addon, dir=redirect_301).';
        } elseif (empty($rows) && $adminCount === 0) {
            $warnings[] = 'Аддон redirect_301 установлен, но не активирован.';
        }
        return array(
            'installed' => $module !== null,
            'module' => $module,
            'active' => !empty($rows),
            'activated' => $activated,
            'rules' => $allRules,
            'admin_rows_count' => $adminCount,
            'warnings' => array_values(array_unique($warnings)),
            'notes' => array(
                'Сравнение в redirect_301 идёт по точному request_uri без нормализации, wildcard и учёта завершающего /.',
                'Правила хранятся в activated_modules.params строками old|new; пустые строки игнорируются.',
            ),
        );
    }

    private function toolRedirectMerge(array $args)
    {
        $old = $this->normalizeRedirectPath($this->requireString($args, 'old_path'), 'old_path');
        $new = $this->normalizeRedirectPath($this->requireString($args, 'new_path'), 'new_path');
        if ($old === $new) {
            throw new UserCmsMcpException('old_path и new_path не должны совпадать.');
        }
        $overwrite = $this->optionalBool($args, 'overwrite', false);
        $activate = $this->optionalBool($args, 'activate', true);
        $module = $this->redirectModuleRow();
        if (!$module) {
            throw new UserCmsMcpException('Аддон redirect_301 не установлен в installed_modules. '
                . 'Установите встроенный аддон и повторите.');
        }
        $rows = $this->redirectActiveRows();
        if (count($rows) > 1) {
            throw new UserCmsMcpException('Активно несколько frontend-строк redirect_301. '
                . 'Оставьте одну активную строку, иначе непонятно, какую params изменять.');
        }
        if (empty($rows) && !$activate) {
            throw new UserCmsMcpException('Аддон redirect_301 не активирован. Передайте activate=true или активируйте его в менеджере модулей.');
        }

        $pdo = $this->pdo();
        $blockCreated = false;
        $rowId = 0;
        $paramsBefore = '';
        $pdo->beginTransaction();
        try {
            if (empty($rows)) {
                $stmt = $pdo->prepare(
                    'INSERT INTO activated_modules
                        (name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute(array(
                    isset($module['name']) ? $module['name'] : '301 редирект',
                    'addon',
                    'before',
                    0,
                    1,
                    (int) $module['id'],
                    'redirect_301',
                    '',
                    '',
                    time(),
                ));
                $rowId = (int) $pdo->lastInsertId();
                $blockCreated = true;
                $paramsBefore = '';
            } else {
                $rowId = (int) $rows[0]['id'];
                $paramsBefore = (string) $rows[0]['params'];
            }

            $normalized = str_replace(array("\r\n", "\r"), "\n", $paramsBefore);
            $lines = ($normalized === '') ? array() : explode("\n", $normalized);
            $newLines = array();
            $foundSame = false;
            $removedConflicts = 0;
            $skippedDuplicates = 0;
            foreach ($lines as $line) {
                $parts = explode('|', $line);
                $lineOld = trim($parts[0]);
                $lineNew = isset($parts[1]) ? trim($parts[1]) : '';
                if (count($parts) < 2 || $lineOld !== $old) {
                    $newLines[] = $line;
                    continue;
                }
                if ($lineNew === $new) {
                    if (!$foundSame) {
                        $newLines[] = $line;
                        $foundSame = true;
                    } else {
                        $skippedDuplicates++;
                    }
                    continue;
                }
                if (!$overwrite) {
                    throw new UserCmsMcpException('Для ' . $old . ' уже есть правило на ' . $lineNew
                        . '. Передайте overwrite=true, чтобы заменить его.');
                }
                $removedConflicts++;
            }
            while (!empty($newLines) && trim($newLines[count($newLines) - 1]) === '') {
                array_pop($newLines);
            }
            if (!$foundSame) {
                $newLines[] = $old . '|' . $new;
            }
            $paramsAfter = implode("\n", $newLines);
            $changed = ($paramsAfter !== $paramsBefore);
            if ($changed) {
                $stmt = $pdo->prepare('UPDATE activated_modules SET params = ?, date_edit = ? WHERE id = ?');
                $stmt->execute(array($paramsAfter, time(), $rowId));
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof UserCmsMcpException) {
                throw $e;
            }
            throw new UserCmsMcpException('Не удалось изменить redirect_301: ' . $e->getMessage());
        }

        $rules = $this->parseRedirectRules($paramsAfter);
        if ($blockCreated) {
            $action = 'activated';
        } elseif ($removedConflicts > 0) {
            $action = 'replaced';
        } elseif (!$foundSame) {
            $action = 'added';
        } elseif ($skippedDuplicates > 0) {
            $action = 'deduplicated';
        } else {
            $action = 'unchanged';
        }
        return array(
            'changed' => ($blockCreated || $changed),
            'action' => $action,
            'activated_id' => $rowId,
            'addon_activated' => $blockCreated,
            'rule' => array('old' => $old, 'new' => $new),
            'overwritten' => $removedConflicts,
            'duplicates_removed' => $skippedDuplicates,
            'rules' => $rules,
            'notes' => array(
                'Правило применяется только при точном совпадении request_uri с ' . $old . '.',
                'Проверьте результат через redirects_list и тестовый запрос с Host, отличным от текущего, если нужно.',
            ),
        );
    }

    // ---------------------------------------------------------------------
    // Backups purge
    // ---------------------------------------------------------------------

    private function toolBackupsPurge(array $args)
    {
        if ($this->optionalBool($args, 'confirm', false) !== true) {
            throw new UserCmsMcpException('Удаление старых бэкапов требует confirm=true.');
        }
        $keep = $this->optionalInt($args, 'keep', 1);
        if ($keep === null) {
            $keep = 1;
        }
        if ($keep < 0) {
            throw new UserCmsMcpException('keep должен быть не меньше 0.');
        }
        $keepFilename = trim((string) $this->optionalString($args, 'keep_filename', ''));
        if ($keepFilename !== '') {
            if (basename($keepFilename) !== $keepFilename || strpos($keepFilename, '\\') !== false
                || strpos($keepFilename, '/') !== false || $keepFilename === '.' || $keepFilename === '..'
            ) {
                throw new UserCmsMcpException('keep_filename должен быть именем файла из temp/backups без пути.');
            }
        }

        $list = $this->toolBackupsList(array('type' => 'all'));
        $files = $list['files'];
        if ($keepFilename !== '') {
            $found = false;
            foreach ($files as $file) {
                if ($file['filename'] === $keepFilename) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                throw new UserCmsMcpException('Файл ' . $keepFilename . ' не найден среди распознанных бэкапов в temp/backups.');
            }
        }

        $deleted = array();
        $kept = array();
        $freed = 0;
        $errors = array();
        foreach ($files as $index => $file) {
            $filename = $file['filename'];
            if ($keepFilename !== '' && $filename === $keepFilename) {
                $kept[] = array(
                    'filename' => $filename,
                    'type' => $file['type'],
                    'size' => $file['size'],
                    'reason' => 'keep_filename',
                );
                continue;
            }
            if ($index < $keep) {
                $kept[] = array(
                    'filename' => $filename,
                    'type' => $file['type'],
                    'size' => $file['size'],
                    'reason' => 'keep=' . $keep,
                );
                continue;
            }
            $path = $this->backupDir . '/' . $filename;
            if (!is_file($path) || is_link($path)) {
                $errors[] = array('filename' => $filename, 'reason' => 'файл недоступен или является ссылкой');
                continue;
            }
            if (@unlink($path)) {
                $deleted[] = array(
                    'filename' => $filename,
                    'type' => $file['type'],
                    'size' => $file['size'],
                );
                $freed += (int) $file['size'];
            } else {
                $errors[] = array('filename' => $filename, 'reason' => 'не удалось удалить (права доступа?)');
            }
        }
        $warnings = array();
        if (!empty($errors)) {
            $warnings[] = 'Часть файлов не удалена; подробности в errors.';
        }
        return array(
            'backup_dir' => 'temp/backups',
            'deleted' => $deleted,
            'kept' => $kept,
            'deleted_count' => count($deleted),
            'kept_count' => count($kept),
            'freed_bytes' => $freed,
            'errors' => $errors,
            'warnings' => $warnings,
        );
    }

    // ---------------------------------------------------------------------
    // Site menus (menus_manager + static theme *.tpl)
    // ---------------------------------------------------------------------

    private function collectTplFiles($dir)
    {
        $files = array();
        try {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                if (strtolower((string) $file->getExtension()) !== 'tpl') {
                    continue;
                }
                $files[] = str_replace('\\', '/', $file->getPathname());
            }
        } catch (Throwable $e) {
            return $files;
        }
        sort($files, SORT_STRING);
        return $files;
    }

    private function extractMenuPositionsFromTemplate($content)
    {
        $positions = array();
        if (preg_match_all('/\[position\s*=\s*([^\]\r\n]+)\]/i', (string) $content, $matches)) {
            foreach ($matches[1] as $position) {
                $position = trim($position);
                if ($position !== '') {
                    $positions[$position] = true;
                }
            }
        }
        return array_keys($positions);
    }

    private function extractTemplateAnchors($content)
    {
        $anchors = array();
        if (!preg_match_all('/<a\b([^>]*)>(.*?)<\/a>/is', (string) $content, $matches, PREG_SET_ORDER)) {
            return $anchors;
        }
        foreach ($matches as $match) {
            $attributes = $match[1];
            $href = '';
            if (preg_match('/\bhref\s*=\s*"([^"]*)"/is', $attributes, $hm)) {
                $href = $hm[1];
            } elseif (preg_match("/\bhref\s*=\s*'([^']*)'/is", $attributes, $hm)) {
                $href = $hm[1];
            } elseif (preg_match('/\bhref\s*=\s*([^\s>]+)/is', $attributes, $hm)) {
                $href = $hm[1];
            }
            $text = strip_tags($match[2]);
            $href = trim(html_entity_decode($href, ENT_QUOTES, 'UTF-8'));
            $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES, 'UTF-8')));
            $anchors[] = array('href' => $href, 'text' => (string) $text);
            if (count($anchors) >= 100) {
                break;
            }
        }
        return $anchors;
    }

    private function looksLikeStaticMenuTemplate($relative, $content, $anchorsCount)
    {
        $base = strtolower(basename($relative));
        $path = strtolower(str_replace('\\', '/', $relative));
        if (strpos($base, 'menu') !== false || strpos($base, 'nav') !== false) {
            return true;
        }
        if (strpos($path, 'inc/') !== false && $anchorsCount > 0) {
            return true;
        }
        if (stripos($content, '<nav') !== false) {
            return true;
        }
        if (preg_match('/\b(?:class|id)\s*=\s*["\'][^"\']*(?:menu|nav)/i', $content)) {
            return true;
        }
        if ($anchorsCount >= 2 && preg_match('/<ul\b/i', $content)) {
            return true;
        }
        return false;
    }

    private function menuThemeInfo()
    {
        $result = array(
            'name' => '',
            'exists' => false,
            'dirs' => array(),
            'tpl_count' => 0,
            'positions' => array(),
            'templates' => array(),
            'static_menu_candidates' => array(),
            'warnings' => array(),
        );
        $config = $this->getConfig();
        $theme = isset($config['site_theme']) ? trim((string) $config['site_theme']) : '';
        if ($theme === '' && isset($config['theme'])) {
            $theme = trim((string) $config['theme']);
        }
        if ($theme === '') {
            $theme = 'default';
        }
        $result['name'] = $theme;
        if ($theme === '.' || $theme === '..' || strpos($theme, '/') !== false || strpos($theme, '\\') !== false) {
            $result['warnings'][] = 'site_theme в config.ini содержит недопустимое имя темы.';
            return $result;
        }
        $candidates = array(
            array('path' => $this->root . '/themes/' . $theme, 'label' => 'themes/' . $theme),
            array('path' => $this->root . '/user_cms/themes/' . $theme, 'label' => 'user_cms/themes/' . $theme),
        );
        $dirs = array();
        foreach ($candidates as $candidate) {
            if (is_dir($candidate['path'])) {
                $dirs[] = $candidate;
                $result['dirs'][] = $candidate['label'];
            }
        }
        if (empty($dirs)) {
            $result['warnings'][] = 'Активная тема "' . $theme . '" не найдена в themes/ и user_cms/themes/.';
            return $result;
        }
        $result['exists'] = true;
        $seen = array();
        $positions = array();
        foreach ($dirs as $dir) {
            $prefix = rtrim(str_replace('\\', '/', $dir['path']), '/') . '/';
            foreach ($this->collectTplFiles($dir['path']) as $file) {
                $relative = substr($file, strlen($prefix));
                if (!is_string($relative) || $relative === '') {
                    continue;
                }
                $key = strtolower($relative);
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $content = @file_get_contents($file);
                if ($content === false) {
                    $result['warnings'][] = 'Не удалось прочитать шаблон темы: ' . $this->relativePath($file);
                    continue;
                }
                $tplPositions = $this->extractMenuPositionsFromTemplate($content);
                $anchors = $this->extractTemplateAnchors($content);
                $candidate = $this->looksLikeStaticMenuTemplate($relative, $content, count($anchors));
                $entry = array(
                    'file' => $this->relativePath($file),
                    'theme_path' => $relative,
                    'theme_dir' => $dir['label'],
                    'positions' => $tplPositions,
                    'anchors_count' => count($anchors),
                    'static_menu_candidate' => $candidate,
                );
                if ($candidate) {
                    $entry['anchors'] = $anchors;
                    $result['static_menu_candidates'][] = array(
                        'file' => $entry['file'],
                        'theme_path' => $relative,
                        'anchors_count' => count($anchors),
                        'positions' => $tplPositions,
                    );
                } elseif (!empty($anchors)) {
                    $entry['anchor_samples'] = array_slice($anchors, 0, 3);
                }
                $result['templates'][] = $entry;
                foreach ($tplPositions as $position) {
                    $positions[$position] = true;
                }
            }
        }
        $result['tpl_count'] = count($result['templates']);
        $result['positions'] = array_keys($positions);
        sort($result['positions']);
        if ($result['tpl_count'] === 0) {
            $result['warnings'][] = 'В найденных каталогах темы нет .tpl-шаблонов.';
        }
        return $result;
    }

    private function menuBlockRows()
    {
        return $this->fetchAll(
            'SELECT id, name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit
             FROM activated_modules
             WHERE type = ? AND module_dir = ?
             ORDER BY back_end ASC, sort ASC, id ASC',
            array('block', 'menu')
        );
    }

    private function menuIdFromBlockParams($params)
    {
        if (!is_string($params)) {
            return 0;
        }
        $params = trim($params);
        if ($params === '') {
            return 0;
        }
        if (preg_match('/^\d+$/', $params)) {
            return (int) $params;
        }
        $value = @unserialize($params, array('allowed_classes' => false));
        if (is_int($value)) {
            return $value > 0 ? $value : 0;
        }
        if (is_string($value) && preg_match('/^\d+$/', $value)) {
            return (int) $value;
        }
        if (is_array($value)) {
            if (isset($value['menu_id']) && is_numeric($value['menu_id'])) {
                return max(0, (int) $value['menu_id']);
            }
            $first = reset($value);
            if (is_int($first) || (is_string($first) && preg_match('/^\d+$/', $first))) {
                return max(0, (int) $first);
            }
        }
        return 0;
    }

    private function normalizeMenuItemRow(array $row)
    {
        return array(
            'id' => (int) $row['id'],
            'parent_id' => (int) $row['parent_id'],
            'menu_id' => (int) $row['menu_id'],
            'name' => (string) $row['name'],
            'url' => (string) $row['url'],
            'sort' => (int) $row['sort'],
            'class' => ($row['class'] === null) ? '' : (string) $row['class'],
        );
    }

    private function buildMenuTree(array $rows)
    {
        $byParent = array();
        $all = array();
        foreach ($rows as $row) {
            $item = $this->normalizeMenuItemRow($row);
            $all[$item['id']] = $item;
            $byParent[$item['parent_id']][] = $item;
        }
        $seen = array();
        $build = function ($parentId) use (&$build, &$byParent, &$seen) {
            $result = array();
            if (!isset($byParent[$parentId])) {
                return $result;
            }
            foreach ($byParent[$parentId] as $item) {
                if (isset($seen[$item['id']])) {
                    continue;
                }
                $seen[$item['id']] = true;
                $item['children'] = $build($item['id']);
                $result[] = $item;
            }
            return $result;
        };
        $tree = $build(0);
        $orphans = array();
        foreach ($all as $id => $item) {
            if (!isset($seen[$id])) {
                $item['children'] = array();
                $orphans[] = $item;
            }
        }
        return array('tree' => $tree, 'orphans' => $orphans, 'count' => count($all));
    }

    private function menuBlockPresentation(array $row, array $menuIndex, $theme)
    {
        $menuId = $this->menuIdFromBlockParams(isset($row['params']) ? $row['params'] : '');
        $menuExists = ($menuId > 0 && isset($menuIndex[$menuId]));
        $backEnd = (int) $row['back_end'];
        $positionInTheme = null;
        $effective = null;
        if ($theme !== null && $backEnd === 0) {
            $position = (string) $row['position'];
            $positionInTheme = in_array($position, $theme['positions'], true);
            $effective = ($menuExists && $positionInTheme);
        }
        return array(
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'position' => (string) $row['position'],
            'back_end' => $backEnd,
            'sort' => (int) $row['sort'],
            'menu_id' => $menuId,
            'menu_exists' => $menuExists,
            'position_in_theme' => $positionInTheme,
            'effective' => $effective,
        );
    }

    private function collectMenuSiteInfo($includeTheme, $includeItems)
    {
        $menuRows = $this->fetchAll('SELECT id, name, class FROM menus ORDER BY id ASC');
        $menus = array();
        $menuIndex = array();
        foreach ($menuRows as $row) {
            $menu = array(
                'id' => (int) $row['id'],
                'name' => (string) $row['name'],
                'class' => ($row['class'] === null) ? '' : (string) $row['class'],
                'items_count' => 0,
                'used_in_frontend' => false,
                'used_in_backend' => false,
            );
            $menuIndex[$menu['id']] = count($menus);
            $menus[] = $menu;
        }
        if ($includeItems) {
            $itemRows = $this->fetchAll('SELECT * FROM menus_items ORDER BY menu_id ASC, sort ASC, id ASC');
            $grouped = array();
            foreach ($itemRows as $itemRow) {
                $grouped[(int) $itemRow['menu_id']][] = $itemRow;
            }
            foreach ($menus as $i => $menu) {
                $rows = isset($grouped[$menu['id']]) ? $grouped[$menu['id']] : array();
                $built = $this->buildMenuTree($rows);
                $menus[$i]['items'] = $built['tree'];
                $menus[$i]['items_count'] = $built['count'];
                if (!empty($built['orphans'])) {
                    $menus[$i]['orphan_items'] = $built['orphans'];
                }
            }
        } else {
            $counts = $this->fetchAll('SELECT menu_id, COUNT(*) AS c FROM menus_items GROUP BY menu_id');
            foreach ($counts as $countRow) {
                $id = (int) $countRow['menu_id'];
                if (isset($menuIndex[$id])) {
                    $menus[$menuIndex[$id]]['items_count'] = (int) $countRow['c'];
                }
            }
        }

        $theme = $includeTheme ? $this->menuThemeInfo() : null;
        $blocks = array();
        $frontendBlocks = array();
        foreach ($this->menuBlockRows() as $row) {
            $block = $this->menuBlockPresentation($row, $menuIndex, $theme);
            $blocks[] = $block;
            if ($block['back_end'] === 0) {
                $frontendBlocks[] = $block;
                if ($block['menu_exists']) {
                    $menus[$menuIndex[$block['menu_id']]]['used_in_frontend'] = true;
                }
            } elseif ($block['menu_exists']) {
                $menus[$menuIndex[$block['menu_id']]]['used_in_backend'] = true;
            }
        }

        $warnings = array();
        if ($theme !== null) {
            foreach ($theme['warnings'] as $warning) {
                $warnings[] = $warning;
            }
        }
        if (empty($frontendBlocks)) {
            $warnings[] = 'В activated_modules нет frontend-блоков menu (type=block, module_dir=menu, back_end=0). '
                . 'Меню из БД само по себе не выводится на сайте.';
        }
        foreach ($frontendBlocks as $block) {
            if (!$block['menu_exists']) {
                $warnings[] = 'Блок menu #' . $block['id'] . ' (position=' . $block['position']
                    . ') ссылается на отсутствующее меню id=' . $block['menu_id'] . '.';
            }
        }
        foreach ($menus as $menu) {
            if (!$menu['used_in_frontend'] && !$menu['used_in_backend']) {
                $warnings[] = 'Меню "' . $menu['name'] . '" (id=' . $menu['id'] . ') не подключено ни к одному frontend-блоку menu. '
                    . 'Возможно, на сайте используется статическое меню в теме.';
            }
        }
        if ($theme !== null) {
            if (!$theme['exists']) {
                $warnings[] = 'Активная тема "' . $theme['name'] . '" не найдена; проверить позиции меню и статические шаблоны невозможно.';
            } else {
                if (empty($theme['positions'])) {
                    $warnings[] = 'В .tpl активной темы не найдено ни одной позиции [position=...]. '
                        . 'Блоки меню из БД не будут выведены.';
                }
                if (!empty($theme['static_menu_candidates'])) {
                    $files = array();
                    foreach ($theme['static_menu_candidates'] as $candidate) {
                        $files[] = $candidate['file'] . ' (' . $candidate['anchors_count'] . ' ссылок)';
                    }
                    $warnings[] = 'В теме найдены файлы, похожие на статические меню: '
                        . implode(', ', array_slice($files, 0, 12))
                        . (count($files) > 12 ? ' и ещё ' . (count($files) - 12) : '')
                        . '. Если меню из БД не отображается на сайте, проверьте эти tpl и index.tpl: '
                        . 'вшитое меню в теме может фактически заменять меню из menus_manager.';
                }
                foreach ($frontendBlocks as $block) {
                    if ($block['menu_exists'] && $block['effective'] === false) {
                        $warnings[] = 'Блок menu #' . $block['id'] . ' (position=' . $block['position']
                            . ') не выводится: в tpl активной темы нет [position=' . $block['position'] . '].';
                    }
                }
                if (!empty($frontendBlocks) && !in_array(true, array_column($frontendBlocks, 'effective'), true)) {
                    $warnings[] = 'Ни один frontend-блок menu не активен в текущей теме: меню из БД не выводится. '
                        . 'Проверьте позиции в tpl и статические меню.';
                }
            }
        }
        return array(
            'menus' => $menus,
            'blocks' => $blocks,
            'theme' => $theme,
            'warnings' => array_values(array_unique($warnings)),
            'notes' => array(
                'Меню из БД выводятся только frontend-блоком activated_modules (type=block, module_dir=menu) '
                    . 'в позиции [position=...] из tpl активной темы.',
                'Второй тип меню — статические ссылки прямо в *.tpl темы (корень темы и inc/). '
                    . 'Их нужно смотреть через theme.templates/static_menu_candidates и редактировать через file_read/file_update.',
            ),
        );
    }

    private function requireMenuRow($menuId)
    {
        $menuId = (int) $menuId;
        if ($menuId <= 0) {
            throw new UserCmsMcpException('menu_id должен быть положительным целым числом.');
        }
        $row = $this->fetchOne('SELECT id, name, class FROM menus WHERE id = ? LIMIT 1', array($menuId));
        if (!$row) {
            throw new UserCmsMcpException('Меню с id=' . $menuId . ' не найдено.');
        }
        return $row;
    }

    private function requireMenuItemRow($itemId)
    {
        $itemId = (int) $itemId;
        if ($itemId <= 0) {
            throw new UserCmsMcpException('item_id должен быть положительным целым числом.');
        }
        $row = $this->fetchOne('SELECT * FROM menus_items WHERE id = ? LIMIT 1', array($itemId));
        if (!$row) {
            throw new UserCmsMcpException('Пункт меню с id=' . $itemId . ' не найден.');
        }
        return $row;
    }

    private function assertMenuEditable($menuId)
    {
        $menuId = (int) $menuId;
        foreach ($this->menuBlockRows() as $row) {
            if ((int) $row['back_end'] === 1 && $this->menuIdFromBlockParams($row['params']) === $menuId) {
                throw new UserCmsMcpException('Меню id=' . $menuId . ' используется в back_end/admin-блоке menu #'
                    . (int) $row['id'] . ' (position=' . $row['position'] . '). '
                    . 'Управлять им через MCP запрещено, чтобы не сломать меню админки.');
            }
        }
    }

    private function menuNextSort($menuId, $parentId)
    {
        $row = $this->fetchOne(
            'SELECT COALESCE(MAX(CAST(sort AS INTEGER)), 0) + 1 AS next_sort
             FROM menus_items WHERE menu_id = ? AND parent_id = ?',
            array((int) $menuId, (int) $parentId)
        );
        $next = ($row && isset($row['next_sort'])) ? (int) $row['next_sort'] : 1;
        return $next > 0 ? $next : 1;
    }

    private function validateMenuText($value, $label)
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new UserCmsMcpException($label . ' не должен быть пустым.');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new UserCmsMcpException($label . ' не должен содержать управляющие символы и переводы строк.');
        }
        return $value;
    }

    private function validateMenuUrl($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new UserCmsMcpException('url не должен быть пустым.');
        }
        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new UserCmsMcpException('url не должен содержать управляющие символы и переводы строк.');
        }
        if ($value[0] === '%' && !preg_match('/^%\d+$/', $value)) {
            throw new UserCmsMcpException('Ссылка вида %id должна содержать только ID страницы, например %123.');
        }
        return $value;
    }

    private function normalizeMenuCssClass($value)
    {
        $value = trim((string) $value);
        if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
            throw new UserCmsMcpException('class не должен содержать управляющие символы и переводы строк.');
        }
        return $value;
    }

    private function menuItemSubtreeIds($menuId, $rootId)
    {
        $rows = $this->fetchAll(
            'SELECT id, parent_id FROM menus_items WHERE menu_id = ?',
            array((int) $menuId)
        );
        $children = array();
        foreach ($rows as $row) {
            $children[(int) $row['parent_id']][] = (int) $row['id'];
        }
        $ids = array();
        $queue = array((int) $rootId);
        $seen = array((int) $rootId => true);
        while (!empty($queue)) {
            $id = array_shift($queue);
            $ids[] = $id;
            if (!isset($children[$id])) {
                continue;
            }
            foreach ($children[$id] as $childId) {
                if (!isset($seen[$childId])) {
                    $seen[$childId] = true;
                    $queue[] = $childId;
                }
            }
        }
        return $ids;
    }

    private function toolMenusList(array $args)
    {
        $includeItems = $this->optionalBool($args, 'include_items', false);
        $includeTheme = $this->optionalBool($args, 'include_theme', true);
        $ctx = $this->collectMenuSiteInfo($includeTheme, $includeItems);
        return array(
            'menus' => $ctx['menus'],
            'blocks' => $ctx['blocks'],
            'theme' => $ctx['theme'],
            'warnings' => $ctx['warnings'],
            'notes' => $ctx['notes'],
        );
    }

    private function toolMenuGet(array $args)
    {
        $menuId = $this->optionalInt($args, 'menu_id', null);
        if ($menuId === null) {
            throw new UserCmsMcpException('Параметр menu_id обязателен.');
        }
        $menuId = (int) $menuId;
        $ctx = $this->collectMenuSiteInfo(true, false);
        $menu = null;
        foreach ($ctx['menus'] as $item) {
            if ($item['id'] === $menuId) {
                $menu = $item;
                break;
            }
        }
        if ($menu === null) {
            throw new UserCmsMcpException('Меню с id=' . $menuId . ' не найдено.');
        }
        $rows = $this->fetchAll(
            'SELECT * FROM menus_items WHERE menu_id = ? ORDER BY sort ASC, id ASC',
            array($menuId)
        );
        $built = $this->buildMenuTree($rows);
        $menu['items_count'] = $built['count'];
        $blocks = array();
        foreach ($ctx['blocks'] as $block) {
            if ($block['menu_id'] === $menuId) {
                $blocks[] = $block;
            }
        }
        return array(
            'menu' => $menu,
            'items' => $built['tree'],
            'orphan_items' => $built['orphans'],
            'blocks' => $blocks,
            'theme' => $ctx['theme'],
            'warnings' => $ctx['warnings'],
            'notes' => $ctx['notes'],
        );
    }

    private function toolMenuCreate(array $args)
    {
        $name = $this->validateMenuText($this->requireString($args, 'name'), 'name');
        $class = $this->normalizeMenuCssClass((string) $this->optionalString($args, 'class', ''));
        $position = trim((string) $this->optionalString($args, 'position', ''));
        if (preg_match('/[\x00-\x1F\x7F]/', $position)) {
            throw new UserCmsMcpException('position не должен содержать управляющие символы.');
        }
        $activateBlock = $this->optionalBool($args, 'activate_block', true);
        $themeInfo = null;
        $module = null;
        $warnings = array();
        if ($activateBlock && $position !== '') {
            $themeInfo = $this->menuThemeInfo();
            if (!$themeInfo['exists']) {
                throw new UserCmsMcpException('Активная тема "' . $themeInfo['name'] . '" не найдена; нельзя проверить position.');
            }
            if (!in_array($position, $themeInfo['positions'], true)) {
                throw new UserCmsMcpException('Позиция "' . $position . '" не найдена в tpl активной темы. Доступные позиции: '
                    . (empty($themeInfo['positions']) ? 'нет' : implode(', ', $themeInfo['positions'])) . '.');
            }
            $module = $this->fetchOne(
                'SELECT id, name, type, dir FROM installed_modules WHERE type = ? AND dir = ? ORDER BY id ASC LIMIT 1',
                array('block', 'menu')
            );
            if (!$module) {
                throw new UserCmsMcpException('Блок menu не установлен в installed_modules (type=block, dir=menu). '
                    . 'Создать меню без блока можно с activate_block=false.');
            }
        } elseif ($activateBlock && $position === '') {
            $warnings[] = 'position не указана — меню создано без блока вывода в теме.';
        } elseif (!$activateBlock && $position !== '') {
            $warnings[] = 'activate_block=false — блок вывода не создан, position проигнорирована.';
        }

        $pdo = $this->pdo();
        $pdo->beginTransaction();
        $menuId = 0;
        $blockId = 0;
        try {
            $stmt = $pdo->prepare('INSERT INTO menus (name, class) VALUES (?, ?)');
            $stmt->execute(array($name, $class));
            $menuId = (int) $pdo->lastInsertId();
            if ($module !== null) {
                $sortRow = $this->fetchOne(
                    'SELECT COALESCE(MAX(CAST(sort AS INTEGER)), 0) + 1 AS next_sort
                     FROM activated_modules
                     WHERE type = ? AND module_dir = ? AND back_end = 0 AND position = ?',
                    array('block', 'menu', $position)
                );
                $sort = ($sortRow && isset($sortRow['next_sort'])) ? (int) $sortRow['next_sort'] : 1;
                if ($sort < 1) {
                    $sort = 1;
                }
                $stmt = $pdo->prepare(
                    'INSERT INTO activated_modules
                        (name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute(array(
                    $name,
                    'block',
                    $position,
                    0,
                    $sort,
                    (int) $module['id'],
                    'menu',
                    serialize((string) $menuId),
                    '',
                    time(),
                ));
                $blockId = (int) $pdo->lastInsertId();
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof UserCmsMcpException) {
                throw $e;
            }
            throw new UserCmsMcpException('Не удалось создать меню: ' . $e->getMessage());
        }

        $menuRow = $this->requireMenuRow($menuId);
        $block = null;
        if ($blockId > 0) {
            $blockRow = $this->fetchOne(
                'SELECT id, name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit
                 FROM activated_modules WHERE id = ? LIMIT 1',
                array($blockId)
            );
            if ($blockRow) {
                $block = $this->menuBlockPresentation($blockRow, array($menuId => 0), $themeInfo);
            }
        }
        if ($themeInfo !== null && !empty($themeInfo['static_menu_candidates'])) {
            $warnings[] = 'В теме есть статические меню; проверьте menus_list, чтобы понять, не заменяют ли они меню из БД.';
        }
        return array(
            'menu' => array(
                'id' => (int) $menuRow['id'],
                'name' => (string) $menuRow['name'],
                'class' => ($menuRow['class'] === null) ? '' : (string) $menuRow['class'],
            ),
            'block_created' => $block !== null,
            'block' => $block,
            'warnings' => $warnings,
        );
    }

    private function toolMenuUpdate(array $args)
    {
        $menuId = $this->optionalInt($args, 'menu_id', null);
        if ($menuId === null) {
            throw new UserCmsMcpException('Параметр menu_id обязателен.');
        }
        $menuId = (int) $menuId;
        $row = $this->requireMenuRow($menuId);
        $this->assertMenuEditable($menuId);
        $hasName = array_key_exists('name', $args) && $args['name'] !== null;
        $hasClass = array_key_exists('class', $args) && $args['class'] !== null;
        $hasPosition = array_key_exists('position', $args) && $args['position'] !== null;
        $detachBlock = $this->optionalBool($args, 'detach_block', false);
        if (!$hasName && !$hasClass && !$hasPosition && !$detachBlock) {
            throw new UserCmsMcpException('Нужно передать name, class, position или detach_block=true.');
        }
        if ($hasPosition && $detachBlock) {
            throw new UserCmsMcpException('Нельзя одновременно передавать position и detach_block=true.');
        }
        $name = (string) $row['name'];
        $class = ($row['class'] === null) ? '' : (string) $row['class'];
        if ($hasName) {
            $name = $this->validateMenuText($this->requireString($args, 'name'), 'name');
        }
        if ($hasClass) {
            $class = $this->normalizeMenuCssClass((string) $this->optionalString($args, 'class', ''));
        }

        $themeInfo = null;
        $module = null;
        $position = '';
        if ($hasPosition) {
            $position = $this->validateMenuText($this->requireString($args, 'position'), 'position');
            $themeInfo = $this->menuThemeInfo();
            if (!$themeInfo['exists']) {
                throw new UserCmsMcpException('Активная тема "' . $themeInfo['name'] . '" не найдена; нельзя проверить position.');
            }
            if (!in_array($position, $themeInfo['positions'], true)) {
                throw new UserCmsMcpException('Позиция "' . $position . '" не найдена в tpl активной темы. Доступные позиции: '
                    . (empty($themeInfo['positions']) ? 'нет' : implode(', ', $themeInfo['positions'])) . '.');
            }
        }

        $frontend = array();
        foreach ($this->menuBlockRows() as $blockRow) {
            if ((int) $blockRow['back_end'] === 0 && $this->menuIdFromBlockParams($blockRow['params']) === $menuId) {
                $frontend[] = (int) $blockRow['id'];
            }
        }
        if ($hasPosition && count($frontend) > 1) {
            throw new UserCmsMcpException('Меню id=' . $menuId . ' выводится несколькими frontend-блоками menu #'
                . implode(', #', $frontend) . '. Переместить можно только единственный блок; '
                . 'сначала удалите лишние блоки.');
        }
        if ($hasPosition && empty($frontend)) {
            $module = $this->fetchOne(
                'SELECT id, name, type, dir FROM installed_modules WHERE type = ? AND dir = ? ORDER BY id ASC LIMIT 1',
                array('block', 'menu')
            );
            if (!$module) {
                throw new UserCmsMcpException('Блок menu не установлен в installed_modules (type=block, dir=menu); '
                    . 'создать frontend-блок для меню невозможно.');
            }
        }

        $warnings = array();
        if ($detachBlock && empty($frontend)) {
            $warnings[] = 'У меню не было frontend-блоков menu; удалять нечего.';
        }
        if ($themeInfo !== null && !empty($themeInfo['static_menu_candidates'])) {
            $warnings[] = 'В теме есть статические меню; проверьте menus_list, чтобы понять, не заменяют ли они меню из БД.';
        }

        $pdo = $this->pdo();
        $blockId = 0;
        $blocksDeleted = 0;
        $blockCreated = false;
        $pdo->beginTransaction();
        try {
            if ($hasName || $hasClass) {
                $stmt = $pdo->prepare('UPDATE menus SET name = ?, class = ? WHERE id = ?');
                $stmt->execute(array($name, $class, $menuId));
            }
            if ($detachBlock && !empty($frontend)) {
                $placeholders = implode(',', array_fill(0, count($frontend), '?'));
                $stmt = $pdo->prepare('DELETE FROM activated_modules WHERE id IN (' . $placeholders . ') AND back_end = 0');
                $stmt->execute($frontend);
                $blocksDeleted = $stmt->rowCount();
            }
            if ($hasPosition) {
                if (!empty($frontend)) {
                    $blockId = $frontend[0];
                    if ($hasName) {
                        $stmt = $pdo->prepare('UPDATE activated_modules SET position = ?, name = ?, date_edit = ? WHERE id = ? AND back_end = 0');
                        $stmt->execute(array($position, $name, time(), $blockId));
                    } else {
                        $stmt = $pdo->prepare('UPDATE activated_modules SET position = ?, date_edit = ? WHERE id = ? AND back_end = 0');
                        $stmt->execute(array($position, time(), $blockId));
                    }
                } else {
                    $sortRow = $this->fetchOne(
                        'SELECT COALESCE(MAX(CAST(sort AS INTEGER)), 0) + 1 AS next_sort
                         FROM activated_modules
                         WHERE type = ? AND module_dir = ? AND back_end = 0 AND position = ?',
                        array('block', 'menu', $position)
                    );
                    $sort = ($sortRow && isset($sortRow['next_sort'])) ? (int) $sortRow['next_sort'] : 1;
                    if ($sort < 1) {
                        $sort = 1;
                    }
                    $stmt = $pdo->prepare(
                        'INSERT INTO activated_modules
                            (name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $stmt->execute(array(
                        $name,
                        'block',
                        $position,
                        0,
                        $sort,
                        (int) $module['id'],
                        'menu',
                        serialize((string) $menuId),
                        '',
                        time(),
                    ));
                    $blockId = (int) $pdo->lastInsertId();
                    $blockCreated = true;
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof UserCmsMcpException) {
                throw $e;
            }
            throw new UserCmsMcpException('Не удалось изменить меню: ' . $e->getMessage());
        }

        $menuRow = $this->requireMenuRow($menuId);
        $block = null;
        if ($blockId > 0) {
            $blockRow = $this->fetchOne(
                'SELECT id, name, type, position, back_end, sort, module_id, module_dir, params, sections, date_edit
                 FROM activated_modules WHERE id = ? LIMIT 1',
                array($blockId)
            );
            if ($blockRow) {
                $block = $this->menuBlockPresentation($blockRow, array($menuId => 0), $themeInfo);
            }
        }
        return array(
            'updated' => true,
            'menu' => array(
                'id' => (int) $menuRow['id'],
                'name' => (string) $menuRow['name'],
                'class' => ($menuRow['class'] === null) ? '' : (string) $menuRow['class'],
            ),
            'block_created' => $blockCreated,
            'block' => $block,
            'blocks_deleted' => $blocksDeleted,
            'warnings' => $warnings,
        );
    }

    private function toolMenuDelete(array $args)
    {
        $menuId = $this->optionalInt($args, 'menu_id', null);
        if ($menuId === null) {
            throw new UserCmsMcpException('Параметр menu_id обязателен.');
        }
        if ($this->optionalBool($args, 'confirm', false) !== true) {
            throw new UserCmsMcpException('Удаление меню требует confirm=true.');
        }
        $deleteBlocks = $this->optionalBool($args, 'delete_blocks', false);
        $menuId = (int) $menuId;
        $row = $this->requireMenuRow($menuId);
        $this->assertMenuEditable($menuId);
        $frontend = array();
        foreach ($this->menuBlockRows() as $blockRow) {
            if ((int) $blockRow['back_end'] === 0 && $this->menuIdFromBlockParams($blockRow['params']) === $menuId) {
                $frontend[] = (int) $blockRow['id'];
            }
        }
        if (!empty($frontend) && !$deleteBlocks) {
            throw new UserCmsMcpException('На меню ссылаются frontend-блоки menu #' . implode(', #', $frontend)
                . '. Передайте delete_blocks=true, чтобы удалить их вместе с меню, или удалите меню из темы/блока вручную.');
        }

        $pdo = $this->pdo();
        $blocksDeleted = 0;
        $itemsDeleted = 0;
        $pdo->beginTransaction();
        try {
            if (!empty($frontend)) {
                $placeholders = implode(',', array_fill(0, count($frontend), '?'));
                $stmt = $pdo->prepare('DELETE FROM activated_modules WHERE id IN (' . $placeholders . ') AND back_end = 0');
                $stmt->execute($frontend);
                $blocksDeleted = $stmt->rowCount();
            }
            $stmt = $pdo->prepare('DELETE FROM menus_items WHERE menu_id = ?');
            $stmt->execute(array($menuId));
            $itemsDeleted = $stmt->rowCount();
            $stmt = $pdo->prepare('DELETE FROM menus WHERE id = ?');
            $stmt->execute(array($menuId));
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось удалить меню: ' . $e->getMessage());
        }
        return array(
            'deleted' => true,
            'menu' => array('id' => $menuId, 'name' => (string) $row['name']),
            'items_deleted' => (int) $itemsDeleted,
            'blocks_deleted' => (int) $blocksDeleted,
        );
    }

    private function toolMenuItemCreate(array $args)
    {
        $menuId = $this->optionalInt($args, 'menu_id', null);
        if ($menuId === null) {
            throw new UserCmsMcpException('Параметр menu_id обязателен.');
        }
        $menuId = (int) $menuId;
        $this->requireMenuRow($menuId);
        $this->assertMenuEditable($menuId);
        $name = $this->validateMenuText($this->requireString($args, 'name'), 'name');
        $url = $this->validateMenuUrl($this->requireString($args, 'url'));
        $parentId = $this->optionalInt($args, 'parent_id', 0);
        if ($parentId === null || $parentId < 0) {
            throw new UserCmsMcpException('parent_id должен быть неотрицательным целым числом (0 — корень).');
        }
        if ($parentId > 0) {
            $parent = $this->fetchOne(
                'SELECT id FROM menus_items WHERE id = ? AND menu_id = ? LIMIT 1',
                array($parentId, $menuId)
            );
            if (!$parent) {
                throw new UserCmsMcpException('Родительский пункт id=' . $parentId . ' не найден в меню id=' . $menuId . '.');
            }
        }
        $sort = $this->optionalInt($args, 'sort', null);
        if ($sort === null) {
            $sort = $this->menuNextSort($menuId, $parentId);
        }
        $class = $this->normalizeMenuCssClass((string) $this->optionalString($args, 'class', ''));
        $stmt = $this->pdo()->prepare(
            'INSERT INTO menus_items (parent_id, menu_id, name, url, sort, class) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute(array($parentId, $menuId, $name, $url, (string) $sort, $class));
        $itemId = (int) $this->pdo()->lastInsertId();
        $row = $this->fetchOne('SELECT * FROM menus_items WHERE id = ? LIMIT 1', array($itemId));
        return array(
            'created' => true,
            'item' => $this->normalizeMenuItemRow($row),
        );
    }

    private function toolMenuItemUpdate(array $args)
    {
        $itemId = $this->optionalInt($args, 'item_id', null);
        if ($itemId === null) {
            throw new UserCmsMcpException('Параметр item_id обязателен.');
        }
        $item = $this->requireMenuItemRow((int) $itemId);
        $itemId = (int) $item['id'];
        $sourceMenuId = (int) $item['menu_id'];
        $this->assertMenuEditable($sourceMenuId);
        $targetMenuId = $this->optionalInt($args, 'menu_id', $sourceMenuId);
        if ($targetMenuId === null || $targetMenuId <= 0) {
            throw new UserCmsMcpException('menu_id должен быть положительным целым числом.');
        }
        $targetMenuId = (int) $targetMenuId;
        if ($targetMenuId !== $sourceMenuId) {
            $this->requireMenuRow($targetMenuId);
            $this->assertMenuEditable($targetMenuId);
        }
        $hasParent = array_key_exists('parent_id', $args) && $args['parent_id'] !== null;
        if ($hasParent) {
            $parentId = $this->optionalInt($args, 'parent_id', 0);
        } else {
            $parentId = ($targetMenuId !== $sourceMenuId) ? 0 : (int) $item['parent_id'];
        }
        if ($parentId === null || $parentId < 0) {
            throw new UserCmsMcpException('parent_id должен быть неотрицательным целым числом (0 — корень).');
        }
        if ($parentId > 0) {
            $parent = $this->fetchOne(
                'SELECT id FROM menus_items WHERE id = ? AND menu_id = ? LIMIT 1',
                array($parentId, $targetMenuId)
            );
            if (!$parent) {
                throw new UserCmsMcpException('Родительский пункт id=' . $parentId . ' не найден в меню id=' . $targetMenuId . '.');
            }
        }
        $subtreeIds = $this->menuItemSubtreeIds($sourceMenuId, $itemId);
        if ($parentId === $itemId || in_array($parentId, $subtreeIds, true)) {
            throw new UserCmsMcpException('Нельзя сделать родителем сам пункт или его потомка (цикл меню).');
        }
        $hasName = array_key_exists('name', $args) && $args['name'] !== null;
        $hasUrl = array_key_exists('url', $args) && $args['url'] !== null;
        $hasSort = array_key_exists('sort', $args) && $args['sort'] !== null;
        $hasClass = array_key_exists('class', $args) && $args['class'] !== null;
        $name = $hasName ? $this->validateMenuText($this->requireString($args, 'name'), 'name') : (string) $item['name'];
        $url = $hasUrl ? $this->validateMenuUrl($this->requireString($args, 'url')) : (string) $item['url'];
        $parentChanged = ($parentId !== (int) $item['parent_id']);
        if ($hasSort) {
            $sort = $this->optionalInt($args, 'sort', 0);
        } elseif ($targetMenuId !== $sourceMenuId || $parentChanged) {
            $sort = $this->menuNextSort($targetMenuId, $parentId);
        } else {
            $sort = (int) $item['sort'];
        }
        $class = $hasClass
            ? $this->normalizeMenuCssClass((string) $this->optionalString($args, 'class', ''))
            : (($item['class'] === null) ? '' : (string) $item['class']);

        $pdo = $this->pdo();
        $descendantsMoved = 0;
        $pdo->beginTransaction();
        try {
            if ($targetMenuId !== $sourceMenuId) {
                $descendants = array_values(array_diff($subtreeIds, array($itemId)));
                if (!empty($descendants)) {
                    $placeholders = implode(',', array_fill(0, count($descendants), '?'));
                    $params = array_merge(array($targetMenuId), $descendants);
                    $stmt = $pdo->prepare('UPDATE menus_items SET menu_id = ? WHERE id IN (' . $placeholders . ')');
                    $stmt->execute($params);
                    $descendantsMoved = $stmt->rowCount();
                }
            }
            $stmt = $pdo->prepare(
                'UPDATE menus_items SET menu_id = ?, parent_id = ?, name = ?, url = ?, sort = ?, class = ? WHERE id = ?'
            );
            $stmt->execute(array($targetMenuId, $parentId, $name, $url, (string) $sort, $class, $itemId));
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw new UserCmsMcpException('Не удалось изменить пункт меню: ' . $e->getMessage());
        }
        $row = $this->fetchOne('SELECT * FROM menus_items WHERE id = ? LIMIT 1', array($itemId));
        return array(
            'updated' => true,
            'item' => $this->normalizeMenuItemRow($row),
            'moved_to_menu_id' => $targetMenuId,
            'descendants_moved' => (int) $descendantsMoved,
            'sort_reassigned' => (!$hasSort && ($targetMenuId !== $sourceMenuId || $parentChanged)),
        );
    }

    private function toolMenuItemDelete(array $args)
    {
        $itemId = $this->optionalInt($args, 'item_id', null);
        if ($itemId === null) {
            throw new UserCmsMcpException('Параметр item_id обязателен.');
        }
        if ($this->optionalBool($args, 'confirm', false) !== true) {
            throw new UserCmsMcpException('Удаление пункта меню требует confirm=true.');
        }
        $item = $this->requireMenuItemRow((int) $itemId);
        $menuId = (int) $item['menu_id'];
        $this->assertMenuEditable($menuId);
        $ids = $this->menuItemSubtreeIds($menuId, (int) $item['id']);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->pdo()->prepare('DELETE FROM menus_items WHERE id IN (' . $placeholders . ')');
        $stmt->execute($ids);
        return array(
            'deleted' => true,
            'item' => $this->normalizeMenuItemRow($item),
            'deleted_count' => (int) $stmt->rowCount(),
        );
    }
}

$GLOBALS['usercms_mcp_server'] = new UserCmsMcpServer(MCP_ROOT_DIR);
$GLOBALS['usercms_mcp_server']->handleHttp();
