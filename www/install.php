<?php

// installator v 1.4 — PHP 8 совместимая версия

/*
	порядок
    0. если нет файла config.ini то выходим
	1. проверка всех требований (PHP 7.4+, mod_rewrite, SimpleXML, sqlite3, PDO sqlite, zip, mbstring, gd, curl)
	2. проверка на запись папок themes, modules, .htaccess, config.ini, install.php
	3. выдаем форму для заполнения (название сайта, url сайта, логин, пароль админа), подставляем из админки, если там настройки не по умолчанию
	4. меняем конфиг сайта, логин и пароль админа, htaccess (rewrite base)
	5. переносим install.php в user_cms/install.php_
    6. переадресация на сайт

    PHP 8 изменения:
    - убраны вызовы удалённых get_magic_quotes_gpc() / get_magic_quotes_runtime() (PHP 8.0)
    - нижняя граница версии поднята до 7.4 (для PHP 8 — предупреждение вместо фатала)
*/

error_reporting(E_ALL & ~E_DEPRECATED);

if (!file_exists('config.ini')) {
    exit('config.ini not found');
}

require_once __DIR__ . '/user_cms/install_functions.php';

$errors  = array();
$php_modules = get_loaded_extensions();

// PHP 8: функции magic_quotes удалены — проверка заменена на константу (на 8.x всегда false),
// чтобы сам вызов не ронял установщик. Сообщение по делу оставляем только если каким-то чудом включены.
if (PHP_VERSION_ID < 80000) {
    if (function_exists('get_magic_quotes_gpc') && (get_magic_quotes_gpc() || get_magic_quotes_runtime())) {
        $errors[] = 'Директива magic_quotes должна быть отключена';
    }
} else {
    // PHP 8+: magic_quotes физически нет — ничего проверять не нужно
}

// Реальная нижняя граница для работы CMS — 7.4 (на 5.x просто предупреждаем, не блокируем установку старыми серверами)
if (PHP_VERSION_ID < 70400) {
    $errors[] = 'Версия PHP ниже 7.4 (' . PHP_VERSION . '). Рекомендуется PHP 7.4+ (PHP 8 поддерживается).';
}

$need_modules = array('SimpleXML', 'sqlite3', 'PDO', 'curl', 'pdo_sqlite', 'zip', 'gd', 'mbstring');
foreach ($need_modules as $value) {
	if (!in_array($value, $php_modules)) {
	    $errors[] = 'Не установлено расширение php ' . $value . ' <a href="http://usercms.ru/documentation/admininstrator/nastroyka-servera-pered-ustanovkoy" target="_blank">Статья в документации</a>, <a href="http://usercms.ru/forum">топик на форуме</a>';
	}
}

if (function_exists('apache_get_modules')) {
    if (!in_array('mod_rewrite', apache_get_modules())) {
        $errors[] = 'Не установлен модуль Apache mod_rewrite';
    }
}

// В git и zip пустые папки не хранятся. Создаём рабочие каталоги сайта до проверки прав,
// иначе установка из свежего архива может остановиться на "папка не доступна для записи".
foreach (array('uploads', 'uploads/files', 'uploads/images', 'uploads/modules', 'themes', 'temp', 'temp/backups', 'temp/logs') as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
}

$need_writable_files = array('install.php', '.htaccess', 'config.ini');
foreach ($need_writable_files as $value) {
	if (!is_writable($value)) {
        $errors[] = 'Файл ' . $value . ' не доступен для записи';
    }
}

$need_writable_directories = array('uploads', 'modules', 'themes', 'temp');
foreach ($need_writable_directories as $dir) {
	if (!is_writable(rtrim($dir, '/') . '/')) {
		$errors[] = 'Папка ' . $dir . ' не доступна для записи';
	}
}

if (!file_exists('db.sqlite') && !file_exists('install.sql')) {
    $errors[] = 'Невозможно создать базу данных. Отсутствует файл install.sql';
}

// Определяем схему текущего запроса с учётом reverse-proxy (X-Forwarded-Proto), как в ядре
function install_detect_scheme() {
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strcasecmp($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') === 0) {
        return 'https://';
    }
    if (!empty($_SERVER['HTTPS']) && strcasecmp($_SERVER['HTTPS'], 'off') !== 0) {
        return 'https://';
    }
    if (!empty($_SERVER['REQUEST_SCHEME']) && strcasecmp($_SERVER['REQUEST_SCHEME'], 'https') === 0) {
        return 'https://';
    }
    return 'http://';
}

if (count($errors) == 0) {
    if (!file_exists('db.sqlite')) file_put_contents('db.sqlite', '');
    $dbh = new PDO('sqlite:db.sqlite');
    if (file_exists('install.sql')) {
        $dbh->exec(file_get_contents('install.sql'));
        unlink('install.sql');
    }

    if(isset($_POST['demo_data']) && file_exists('install_demo.sql')) {
        // Демо-изображения не входят в дистрибутив: создаём их на лету,
        // чтобы не занимать место, если демоданные не нужны.
        try {
            install_generate_demo_images(__DIR__ . '/uploads');
            $dbh->exec(file_get_contents('install_demo.sql'));
            unlink('install_demo.sql');
        } catch (Throwable $e) {
            $errors[] = 'Не удалось установить демоданные: ' . $e->getMessage();
        }
    }

    $show_form = TRUE;
	$config = parse_ini_file('config.ini');

    if(isset($_POST['site_name']) && empty($errors)) {
        $config['site_name'] = $_POST['site_name'];

        // Протокол берём из реального запроса (с учётом X-Forwarded-Proto), а не угадываем по http://
        $protocol = install_detect_scheme();

        if(mb_stripos($_POST['site_url'], 'https://') !== false) {
            $config['site_url'] = rtrim($_POST['site_url'], '/');
        } elseif(mb_stripos($_POST['site_url'], 'http://') !== false) {
            $config['site_url'] = rtrim($_POST['site_url'], '/');
        } else {
            $config['site_url'] = $protocol . rtrim($_POST['site_url'], '/');
        }

        // Обновляем config.ini
        update_config($config);

        // Обновляем логин и пароль
        $dbh->exec("UPDATE users SET login = " . $dbh->quote($_POST['login']) . ", password = " . $dbh->quote(md5($_POST['password'])) . " WHERE id = '1' ; ");

        $main_page = $dbh->query("SELECT * FROM main WHERE url='/'");
        $main_page = $main_page->fetch(PDO::FETCH_ASSOC);
        if ($main_page['title'] == "Главная страница") {
            $dbh->exec("UPDATE main SET title='".$config['site_name']."' WHERE url='/'");
        }

        // Обновляем htaccess
        update_htaccess();

        // Пароль для MCP (управление сайтом через нейросети) хранится отдельно в mcp_pass.php
        $mcp_error = install_update_mcp_password(
            __DIR__ . '/mcp_pass.php',
            isset($_POST['mcp_password']) ? $_POST['mcp_password'] : ''
        );
        if ($mcp_error !== '') {
            $errors[] = $mcp_error;
        }

        if (empty($errors)) {
            //5. переносим install.php в user_cms/install.php_
            rename("install.php", "user_cms/install" . rand(100000,200000) . ".php_");
            //6. переадресация на сайт
            header('Location: ' . $config['site_url']);
            exit;
        }
    }

    if($show_form) {
        // выводим форму для заполнения
        $config['site_name'] = $config['site_name'];
        // URL по умолчанию собираем с учётом реального протокола (за прокси это https, не угадываем http).
        // Берём каталог установки, а не REQUEST_URI: иначе в site_url попадёт .../install.php.
        $install_dir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME']));
        if ($install_dir === '/' || $install_dir === '.') $install_dir = '';
        $config['site_url'] = rtrim(install_detect_scheme() . $_SERVER['HTTP_HOST'] . $install_dir, '/');
		$config['login'] = (isset($_POST['login'])) ? $_POST['login'] : 'admin';
        $config['password'] = (isset($_POST['password'])) ? $_POST['password'] : 'admin';
        // Пароль MCP не подставляем обратно в форму: поле всегда пустое.
        $config['mcp_password'] = '';
        require('user_cms/themes/default_admin/install.tpl');
    }

} else {
	foreach($errors as $error) {
		echo $error . '<br>';
	}
}

function check_url($url){
	$root_exp = explode(DIRECTORY_SEPARATOR, ROOT_DIR);
	$site_exp = explode('/', $url);
	$i=0;
	$j=0;
	$str = '';
	while (($i<count($root_exp)) && ($j<count($site_exp))) {
		if ($site_exp[$j]==$root_exp[$i]) {
			$str .= $site_exp[$j] . '/';
			$j++;
		}
		$i++;
	}
	return rtrim($str, '/');
}

function update_config($array) {
    if ( file_exists('config.ini') ) {
        $fp = fopen('config.ini', "w");
        foreach ($array as $key => $value) {
            fwrite($fp, $key . "=\"" . $value . "\"\r\n");
        }
        fclose($fp);
    }
    else {
        exit('Error: 1');
    }
}

function update_htaccess() {
    // нужно ли раскомментить RewriteBase
    // сравниваем только host+path, протокол игнорируем (за reverse-proxy схема может отличаться от config.ini)
    $postedUrl = rtrim($_POST['site_url'], '/');
    $host = $_SERVER['HTTP_HOST'];
    if ($postedUrl !== '' && stripos(preg_replace('#^https?://#i', '', $postedUrl), $host) !== 0) {
        if ( file_exists('.htaccess') ) {
            $t = file_get_contents('.htaccess');

            if(mb_stripos($_POST['site_url'], 'https://') !== false) {
                $dir = str_replace(('https://' . $_SERVER['HTTP_HOST']), '', rtrim($_POST['site_url'], '/'));
                $t = str_replace('# RewriteCond %{SERVER_PORT} !^443$', 'RewriteCond %{SERVER_PORT} !^443$', $t);
                $t = str_replace('# RewriteRule .* https://%{SERVER_NAME}%{REQUEST_URI} [R=301,L]', 'RewriteRule .* https://%{SERVER_NAME}%{REQUEST_URI} [R=301,L]', $t);
            } elseif(mb_stripos($_POST['site_url'], 'http://') !== false) {
                $dir = str_replace(('http://' . $_SERVER['HTTP_HOST']), '', rtrim($_POST['site_url'], '/'));
            } else {
                // site_url без схемы — вырезаем только host (схема уже определена install_detect_scheme())
                $dir = str_replace($_SERVER['HTTP_HOST'], '', rtrim($_POST['site_url'], '/'));
            }
            // edit RewriteBase
            $t = str_replace('# RewriteBase /test', 'RewriteBase ' . $dir .'/', $t, $count);
            if(!$count) {
                // При восстановлении бэкапа
                $t = preg_replace('#RewriteBase /(.*)+#', ('RewriteBase ' . $dir .'/'), $t, -1, $count);
            }
            $fp = fopen('.htaccess', "w");
            fwrite($fp, $t);
            fclose($fp);
            if($count==0) {
                exit('Не найдена запись "# RewriteBase /test" (без кавычек) в файле .htaccess. Отройте его самостоятельно и вставьте после RewriteEngine On строку "# RewriteBase /test", а другие RewriteBase удалите и повторите установку.');
            }
            else {
                //chmod('.htaccess', 0400);
            }
        }
        else {
            exit('Error: 2');
        }
    }
    else {
        // не нужно
    }
}