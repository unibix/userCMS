<?php

/**
 * Быстрый доступ к админке из публичной части.
 *
 * Внизу по центру страницы выводится небольшая панель:
 *   - «Редактировать» — переход к редактированию текущей страницы/компонента;
 *   - «Админка» — переход в /admin;
 *   - ручка для перетаскивания панели (позиция запоминается в localStorage).
 *
 * Видимость:
 *   - администратор авторизован сейчас -> вся панель;
 *   - администратор не авторизован, но в этом браузере ранее входил в админку
 *     (долгоживущая кука) -> только «Админка» и ручка;
 *   - в остальных случаях -> ничего.
 */
class controller_block_core_admin_quick extends block
{
    const COOKIE_NAME = 'uqa_seen';
    const COOKIE_TTL = 34560000; // 400 дней — практический максимум для cookie в браузерах
    const VERSION = '1.0.0';

    /**
     * @param array $block данные активированного блока
     * @return array
     */
    public function action_index($block = array())
    {
        $this->page['html'] = '';
        $this->page['head'] = '';
        $this->page['body_end'] = '';

        // Модуль предназначен только для публичной части.
        if (defined('END_NAME') && END_NAME === 'back_end') {
            return $this->page;
        }

        $logged_in = $this->is_admin_logged_in();

        // Если в браузере авторизован обычный пользователь, панель не показываем
        // даже при наличии старой куки администратора: это не администратор
        // и не анонимный посетитель.
        if (!$logged_in && !empty($_SESSION['auth'])) {
            return $this->page;
        }

        if ($logged_in) {
            // Кука продлевается при каждом визите авторизованного администратора.
            $this->set_seen_cookie();
        }

        $remembered = !$logged_in
            && isset($_COOKIE[self::COOKIE_NAME])
            && $_COOKIE[self::COOKIE_NAME] === '1';

        if (!$logged_in && !$remembered) {
            return $this->page;
        }

        // Защита от повторного вывода, если блок случайно активирован дважды.
        if (defined('ADMIN_QUICK_PANEL_RENDERED')) {
            return $this->page;
        }
        define('ADMIN_QUICK_PANEL_RENDERED', true);

        $base_url = rtrim(SITE_URL, '/');
        $assets_url = $base_url . '/user_cms/modules/blocks/admin_quick/assets';

        $this->data['logged_in'] = $logged_in;
        $this->data['admin_url'] = $base_url . '/admin';
        $this->data['edit_url'] = $logged_in ? $this->get_edit_url() : '';
        $this->data['storage_key'] = md5($base_url);

        // Стили и скрипт панели не должны мешать загрузке сайта: выводим их
        // в конце body (шорткод [body_end]). Панель к этому моменту уже в DOM,
        // поэтому скрипт можно подключать с async, а CSS — без блокировки первой отрисовки.
        $this->page['body_end']  = "\t\t<!-- START admin_quick -->\n";
        $this->page['body_end'] .= $this->add_css_file(
                $assets_url . '/admin_quick.css?v=' . self::VERSION
            );
        $this->page['body_end'] .= $this->add_js_async_file(
            htmlspecialchars($assets_url . '/admin_quick.js?v=' . self::VERSION, ENT_QUOTES, 'UTF-8')
        );
        $this->page['body_end'] .= "\t\t<!-- END admin_quick -->\n";
        $this->page['html'] = $this->load_view('index');

        return $this->page;
    }

    /**
     * Администратор авторизован сейчас: сессия + активный пользователь с доступом.
     *
     * @return bool
     */
    protected function is_admin_logged_in()
    {
        if (!isset($_SESSION) || !is_array($_SESSION)) {
            return false;
        }
        if (empty($_SESSION['auth']) || (int)$_SESSION['auth'] < 1) {
            return false;
        }
        if (empty($_SESSION['login'])) {
            return false;
        }
        // В старых сессиях поле access могло отсутствовать. Если оно есть — проверяем.
        if (isset($_SESSION['access']) && (int)$_SESSION['access'] < 1) {
            return false;
        }

        $row = $this->dbh->row(
            "SELECT id FROM users WHERE login = '"
            . $this->dbh->escape((string)$_SESSION['login'])
            . "' AND active > 0 AND access_level >= 1 LIMIT 1"
        );

        return (bool)$row;
    }

    /**
     * Долгоживущая кука «в этом браузере админ уже входил».
     * HttpOnly, SameSite=Lax, путь сайта, Secure для HTTPS.
     */
    protected function set_seen_cookie()
    {
        if (!headers_sent()) {
            $expires = time() + self::COOKIE_TTL;
            $path = $this->get_cookie_path();
            $secure = $this->is_https();

            if (PHP_VERSION_ID >= 70300) {
                setcookie(self::COOKIE_NAME, '1', array(
                    'expires' => $expires,
                    'path' => $path,
                    'secure' => $secure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ));
            } else {
                // PHP 5.4–7.2: без SameSite (он появился в setcookie() только в 7.3).
                setcookie(self::COOKIE_NAME, '1', $expires, $path, '', $secure, true);
            }
        }

        // Чтобы кука была видна в этом же запросе.
        $_COOKIE[self::COOKIE_NAME] = '1';
    }

    /**
     * Путь для cookie: корень сайта или каталог, в котором установлен UserCMS.
     *
     * @return string
     */
    protected function get_cookie_path()
    {
        $path = parse_url((string)SITE_URL, PHP_URL_PATH);
        if (!is_string($path) || $path === '' || $path === '/') {
            return '/';
        }

        return '/' . trim($path, '/');
    }

    /**
     * @return bool
     */
    protected function is_https()
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        if (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443) {
            return true;
        }

        return strtolower((string)parse_url((string)SITE_URL, PHP_URL_SCHEME)) === 'https';
    }

    /**
     * Ссылка на редактирование текущей страницы.
     * Для страниц — /admin/pages/edit/<id>, для компонентов — /admin/<component>.
     *
     * @return string
     */
    protected function get_edit_url()
    {
        $base_url = rtrim(SITE_URL, '/');
        $row = $this->get_current_page();

        if ($row) {
            $component = isset($row['component']) ? (string)$row['component'] : '';
            if ($component !== '' && $component !== 'pages') {
                return $base_url . '/admin/' . rawurlencode($component);
            }
            if (!empty($row['id'])) {
                return $base_url . '/admin/pages/edit/' . (int)$row['id'];
            }
        }

        return $base_url . '/admin/pages';
    }

    /**
     * Запись main для текущей открытой страницы.
     *
     * Главная: url = '/'. Для страниц идём по цепочке родитель → потомок,
     * чтобы не путать одинаковые короткие адреса вложенных страниц.
     * Для компонентов возвращается запись верхнего уровня.
     *
     * @return array|null
     */
    protected function get_current_page()
    {
        $component = isset($this->url['our_component_name'])
            ? (string)$this->url['our_component_name']
            : '';
        $actions = isset($this->url['actions']) && is_array($this->url['actions'])
            ? $this->url['actions']
            : array();

        if ($component === '') {
            $row = $this->dbh->row(
                "SELECT * FROM main WHERE component = 'pages' AND parent_id = 0 AND url = '/' LIMIT 1"
            );
            return $row ? $row : null;
        }

        $row = $this->dbh->row(
            "SELECT * FROM main WHERE parent_id = 0 AND url = '"
            . $this->dbh->escape($component) . "' LIMIT 1"
        );
        if (!$row) {
            return null;
        }

        if (!isset($row['component']) || $row['component'] !== 'pages') {
            return $row;
        }

        // /vacancies и /vacancies/index открывают одну и ту же страницу.
        $first_action = isset($actions[0]) ? (string)$actions[0] : 'index';
        if ($first_action === 'index' || count($actions) === 0) {
            return $row;
        }

        $current = $row;
        foreach ($actions as $action) {
            $action = (string)$action;
            if ($action === '') {
                continue;
            }
            $child = $this->dbh->row(
                "SELECT * FROM main WHERE component = 'pages' AND parent_id = "
                . (int)$current['id'] . " AND url = '"
                . $this->dbh->escape($action) . "' LIMIT 1"
            );
            if (!$child) {
                return null;
            }
            $current = $child;
        }

        return $current;
    }
}
