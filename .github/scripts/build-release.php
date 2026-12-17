<?php
/**
 * Сборка релизных артефактов User CMS.
 *
 * Запуск:
 *   php .github/scripts/build-release.php v2.9.2
 *   php .github/scripts/build-release.php v2.9.2 --prev-ref=v2.9.1
 *   php .github/scripts/build-release.php v2.9.2 --prev-manifest=build/manifest.json
 *
 * Что создаётся в --out (по умолчанию ./dist):
 *   usercms-vX.Y.Z.zip               — полный архив для установки и обновления (относительно корня сайта)
 *   manifest.json                    — манифест обновляемых файлов (sha256, размеры, миграции)
 *   delta-vX.Y.Z-from-vA.B.C.zip     — только изменённые обновляемые файлы относительно прошлого релиза (если известен)
 *
 * Полный архив дополнительно содержит install.php, config.ini и пустые рабочие каталоги
 * (uploads, themes, temp), чтобы его можно было распаковать на чистый сайт и запустить
 * установщик. В манифест, список preserve_always и delta эти файлы и каталоги не входят:
 * обновлятор их не трогает.
 *
 * Скрипт требует расширение ZipArchive (php-zip).
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Только для CLI\n");
    exit(1);
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');

function build_fail($message) {
    fwrite(STDERR, 'Ошибка: ' . $message . "\n");
    exit(1);
}

function build_arg($name, $default = null) {
    global $argv;
    foreach ($argv as $arg) {
        if (strpos($arg, '--' . $name . '=') === 0) {
            return substr($arg, strlen('--' . $name . '='));
        }
    }
    return $default;
}

function build_flag($name) {
    global $argv;
    return in_array('--' . $name, $argv, true);
}

function build_rmdir($dir) {
    if (!is_dir($dir)) {
        return;
    }
    $items = scandir($dir);
    foreach ($items as $item) {
        if ($item === '.' || $item === '..') {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            build_rmdir($path);
        } else {
            @unlink($path);
        }
    }
    @rmdir($dir);
}

/**
 * Пути, которые не входят в манифест обновляемых файлов и delta-архив:
 * данные конкретной установки, установщик и служебные файлы.
 *
 * install.php и config.ini при этом попадают в полный архив (см. build_collect_install_files),
 * чтобы новый сайт можно было установить из релиза.
 */
function build_is_excluded($relative) {
    $relative = ltrim(str_replace('\\', '/', $relative), '/');
    if ($relative === '') {
        return true;
    }
    $exact = array(
        'config.ini',
        'db.sqlite',
        'install.php',
        'mcp_pass.php',
        'user_cms/install.php_',
    );
    if (in_array($relative, $exact, true)) {
        return true;
    }
    foreach (array('uploads/', 'temp/', 'themes/') as $prefix) {
        if (strpos($relative, $prefix) === 0) {
            return true;
        }
    }
    $base = basename($relative);
    if ($base === '.DS_Store' || $base === 'Thumbs.db') {
        return true;
    }
    if ($relative !== '.htaccess' && $base !== '' && $base[0] === '.') {
        return true;
    }
    return false;
}

/**
 * Файлы, которые нужны только для установки на чистый сайт.
 * Они входят в полный архив, но не в манифест, preserve_always и delta.
 */
function build_collect_install_files($wwwDir) {
    $wwwDir = rtrim(str_replace('\\', '/', $wwwDir), '/');
    $files = array();
    foreach (array('config.ini', 'install.php') as $relative) {
        $absolute = $wwwDir . '/' . $relative;
        if (!is_file($absolute)) {
            build_fail('В полном архиве для установки отсутствует файл: ' . $relative);
        }
        $files[$relative] = array(
            'abs' => $absolute,
            'sha256' => hash_file('sha256', $absolute),
            'size' => (int)filesize($absolute),
        );
    }
    ksort($files, SORT_STRING);
    return $files;
}

/**
 * Рабочие каталоги для установки на чистый сайт. Пустые каталоги в git не хранятся,
 * поэтому добавляем их в полный архив явно. В манифест и delta они не входят.
 */
function build_collect_install_dirs($wwwDir) {
    $wwwDir = rtrim(str_replace('\\', '/', $wwwDir), '/');
    $dirs = array();
    foreach (array(
        'uploads',
        'uploads/files',
        'uploads/images',
        'uploads/modules',
        'themes',
        'temp',
        'temp/backups',
        'temp/logs',
    ) as $relative) {
        if (!is_dir($wwwDir . '/' . $relative)) {
            build_fail('В полном архиве для установки отсутствует каталог: ' . $relative);
        }
        $dirs[] = $relative;
    }
    return $dirs;
}

function build_normalize_relative($path) {
    $path = str_replace('\\', '/', $path);
    $path = preg_replace('#/+#', '/', $path);
    return ltrim($path, '/');
}

/**
 * Возвращает список относительных путей (относительно www) + абсолютные пути.
 */
function build_collect_files($wwwDir) {
    $wwwDir = rtrim(str_replace('\\', '/', $wwwDir), '/');
    $files = array();
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($wwwDir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($iterator as $fileInfo) {
        /** @var SplFileInfo $fileInfo */
        if (!$fileInfo->isFile()) {
            continue;
        }
        $absolute = str_replace('\\', '/', $fileInfo->getPathname());
        if (strpos($absolute, $wwwDir . '/') !== 0) {
            build_fail('Файл вне каталога www: ' . $absolute);
        }
        $relative = build_normalize_relative(substr($absolute, strlen($wwwDir) + 1));
        if (build_is_excluded($relative)) {
            continue;
        }
        $files[$relative] = array(
            'abs' => $absolute,
            'sha256' => hash_file('sha256', $absolute),
            'size' => (int)$fileInfo->getSize(),
        );
    }
    ksort($files, SORT_STRING);
    return $files;
}

/**
 * Собирает zip из переданных файлов (relative => ['abs' => ...]).
 */
function build_zip($files, $zipPath, $dirs = array()) {
    if (file_exists($zipPath)) {
        unlink($zipPath);
    }
    $zip = new ZipArchive();
    $opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($opened !== true) {
        build_fail('Не удалось создать архив ' . $zipPath . ' (код ' . $opened . ')');
    }
    foreach ($dirs as $dir) {
        $dir = trim(str_replace('\\', '/', $dir), '/');
        if ($dir === '') {
            continue;
        }
        if (!$zip->addEmptyDir($dir)) {
            $zip->close();
            build_fail('Не удалось добавить в архив каталог: ' . $dir);
        }
    }
    foreach ($files as $relative => $info) {
        if (!$zip->addFile($info['abs'], $relative)) {
            $zip->close();
            build_fail('Не удалось добавить в архив: ' . $relative);
        }
    }
    if (!$zip->close()) {
        build_fail('Не удалось записать архив ' . $zipPath);
    }
    return array(
        'name' => basename($zipPath),
        'sha256' => hash_file('sha256', $zipPath),
        'size' => (int)filesize($zipPath),
    );
}

/**
 * Достаёт карту старых файлов (sha256/size) из предыдущего манифеста.
 */
function build_prev_files_from_manifest_file($manifestFile) {
    if (!is_file($manifestFile)) {
        build_fail('Файл предыдущего манифеста не найден: ' . $manifestFile);
    }
    $data = json_decode(file_get_contents($manifestFile), true);
    if (!is_array($data) || !isset($data['files']) || !is_array($data['files'])) {
        build_fail('Некорректный предыдущий манифест: ' . $manifestFile);
    }
    $files = array();
    foreach ($data['files'] as $path => $info) {
        $files[build_normalize_relative($path)] = array(
            'sha256' => isset($info['sha256']) ? (string)$info['sha256'] : '',
            'size' => isset($info['size']) ? (int)$info['size'] : 0,
        );
    }
    return array(
        'files' => $files,
        'version' => isset($data['version']) ? (string)$data['version'] : '',
    );
}

/**
 * Достаёт карту файлов предыдущего релиза из git-тега/коммита:
 * git archive <ref> www => zip => sha256 каждого файла (с теми же исключениями).
 */
function build_prev_files_from_git_ref($rootDir, $ref) {
    if (!function_exists('exec')) {
        build_fail('Для --prev-ref нужна функция exec() и git');
    }
    $tmpZip = sys_get_temp_dir() . '/usercms-prev-' . getmypid() . '-' . mt_rand(1000, 9999) . '.zip';
    $cmd = 'git -C ' . escapeshellarg($rootDir) . ' archive --format=zip -o ' . escapeshellarg($tmpZip) . ' ' . escapeshellarg($ref) . ' www 2>&1';
    $output = array();
    $code = 0;
    exec($cmd, $output, $code);
    if ($code !== 0 || !is_file($tmpZip)) {
        build_fail('git archive ' . $ref . ' завершился ошибкой: ' . implode(' ', $output));
    }
    $zip = new ZipArchive();
    if ($zip->open($tmpZip) !== true) {
        @unlink($tmpZip);
        build_fail('Не удалось открыть архив предыдущего релиза из git');
    }
    $files = array();
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', $zip->getNameIndex($i));
        if (substr($name, 0, 4) !== 'www/') {
            continue;
        }
        $relative = build_normalize_relative(substr($name, 4));
        if ($relative === '' || substr($relative, -1) === '/' || build_is_excluded($relative)) {
            continue;
        }
        $content = $zip->getFromIndex($i);
        if ($content === false) {
            $zip->close();
            @unlink($tmpZip);
            build_fail('Не удалось прочитать из архива предыдущего релиза: ' . $name);
        }
        $files[$relative] = array(
            'sha256' => hash('sha256', $content),
            'size' => strlen($content),
        );
    }
    $zip->close();
    @unlink($tmpZip);
    return array(
        'files' => $files,
        'version' => ltrim($ref, 'v'),
    );
}

// ---------------------------------------------------------------------------

$tag = build_arg('tag');
if ($tag === null) {
    foreach (array_slice($argv, 1) as $arg) {
        if ($arg !== '' && $arg[0] !== '-') {
            $tag = $arg;
            break;
        }
    }
}
if ($tag === null || $tag === '') {
    build_fail('Не указан тег/версия. Пример: php .github/scripts/build-release.php v2.9.2');
}

$rootDir = build_arg('root', dirname(__DIR__, 2));
$rootDir = rtrim(str_replace('\\', '/', $rootDir), '/');
$wwwDir = $rootDir . '/www';
$outDir = build_arg('out', $rootDir . '/dist');
$outDir = rtrim(str_replace('\\', '/', $outDir), '/');

$tagNormalized = ltrim($tag, 'v');
if (!preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', $tagNormalized)) {
    build_fail('Некорректный формат версии/тега: ' . $tag);
}
$version = $tagNormalized;
$manifestTag = (strpos($tag, 'v') === 0) ? $tag : 'v' . $version;

if (!is_dir($wwwDir)) {
    build_fail('Каталог www не найден: ' . $wwwDir);
}

// Версия и сборка движка
$coreFile = $wwwDir . '/user_cms/user_cms_core.php';
$editionFile = $wwwDir . '/user_cms/user_cms_core_edition.php';
if (!is_file($coreFile) || !is_file($editionFile)) {
    build_fail('Не найдены файлы ядра в ' . $wwwDir . '/user_cms');
}
$coreSource = file_get_contents($coreFile);
if (!preg_match("/define\s*\(\s*'USER_CMS_VERSION'\s*,\s*'([^']+)'\s*\)/", $coreSource, $m)) {
    build_fail('Не удалось определить USER_CMS_VERSION в user_cms_core.php');
}
$sourceVersion = $m[1];
$editionSource = file_get_contents($editionFile);
if (!preg_match("/define\s*\(\s*'USER_CMS_EDITION'\s*,\s*'([^']+)'\s*\)/", $editionSource, $me)) {
    build_fail('Не удалось определить USER_CMS_EDITION в user_cms_core_edition.php');
}
$edition = $me[1];

if (!build_flag('no-version-check') && $sourceVersion !== $version) {
    build_fail('Версия в user_cms_core.php (' . $sourceVersion . ') не совпадает с тегом (' . $version . '). Обновите USER_CMS_VERSION или передайте --no-version-check для локальной сборки.');
}

// Список обновляемых файлов
$files = build_collect_files($wwwDir);
if (!count($files)) {
    build_fail('Не найдено ни одного файла для релиза');
}
// Файлы и каталоги установщика: только в полном архиве, не в манифесте и не в delta
$installFiles = build_collect_install_files($wwwDir);
$installDirs = build_collect_install_dirs($wwwDir);

$preserve = array('.htaccess', 'robots.txt', 'modules/core.php');
$preserve = array_values(array_filter($preserve, function ($path) use ($files) {
    return isset($files[$path]);
}));

// Файлы, которые всегда остаются локальными (если уже есть) и никогда не
// перезаписываются обновлением. Если файла нет, он добавляется из архива.
$preserveAlways = array(
    '.htaccess',
    'robots.txt',
    'modules/core.php',
    'user_cms/user_cms_core_edition.php',
    'favicon.ico',
    'user_cms/modules/components/update/back_end/component.ini',
    'llms.txt',
    'llms-full.txt',
    'sitemap.xml',
    'sitemap_feeds.xml',
    'sitemap_news.xml',
    'sitemap_blog.xml',
    'rss_news.xml',
    'rss_blog.xml',
    'mcp_pass.php',
    'config.ini',
    'db.sqlite',
    'install.php',
    'user_cms/install.php_',
);

// Миграции: www/user_cms/migrations/*.sql
$migrations = array();
$migrationsDir = $wwwDir . '/user_cms/migrations';
if (is_dir($migrationsDir)) {
    $items = scandir($migrationsDir);
    $sqlFiles = array();
    foreach ($items as $item) {
        if ($item[0] === '.' || substr($item, -4) !== '.sql') {
            continue;
        }
        $relative = 'user_cms/migrations/' . $item;
        if (!isset($files[$relative])) {
            continue;
        }
        $sqlFiles[] = $item;
    }
    sort($sqlFiles, SORT_STRING);
    foreach ($sqlFiles as $item) {
        $id = substr($item, 0, -4);
        if (!preg_match('/^[A-Za-z0-9_.-]+$/', $id)) {
            build_fail('Недопустимое имя файла миграции: ' . $item);
        }
        $migrations[] = array(
            'id' => $id,
            'file' => 'user_cms/migrations/' . $item,
        );
    }
}

// Подготовка каталога вывода
if (!is_dir($outDir)) {
    if (!mkdir($outDir, 0777, true) && !is_dir($outDir)) {
        build_fail('Не удалось создать каталог ' . $outDir);
    }
}

// Нормализуем карту файлов под манифест. install.php и config.ini
// попадают только в полный архив, но не в манифест и не в delta.
$manifestFiles = array();
$zipFiles = array();
foreach ($files as $relative => $info) {
    $manifestFiles[$relative] = array(
        'sha256' => $info['sha256'],
        'size' => $info['size'],
    );
    $zipFiles[$relative] = $info;
}
foreach ($installFiles as $relative => $info) {
    $zipFiles[$relative] = $info;
}

$archiveName = 'usercms-v' . $version . '.zip';
$archivePath = $outDir . '/' . $archiveName;
$archiveInfo = build_zip($zipFiles, $archivePath, $installDirs);

// Delta относительно предыдущего релиза
$delta = null;
$prev = null;
$prevManifestFile = build_arg('prev-manifest');
$prevRef = build_arg('prev-ref');
if ($prevManifestFile !== null) {
    $prev = build_prev_files_from_manifest_file($prevManifestFile);
} elseif ($prevRef !== null) {
    $prev = build_prev_files_from_git_ref($rootDir, $prevRef);
}
if ($prev !== null) {
    $deltaFiles = array();
    foreach ($files as $relative => $info) {
        if (!isset($prev['files'][$relative]) || $prev['files'][$relative]['sha256'] !== $info['sha256']) {
            $deltaFiles[$relative] = $info;
        }
    }
    if (count($deltaFiles) > 0 && $prev['version'] !== '') {
        $deltaName = 'delta-v' . $version . '-from-v' . ltrim($prev['version'], 'v') . '.zip';
        $deltaZipPath = $outDir . '/' . $deltaName;
        $deltaZipInfo = build_zip($deltaFiles, $deltaZipPath);
        $delta = array(
            'from_version' => ltrim($prev['version'], 'v'),
            'name' => $deltaZipInfo['name'],
            'sha256' => $deltaZipInfo['sha256'],
            'size' => $deltaZipInfo['size'],
        );
    }
}

$manifest = array(
    'schema' => 1,
    'product' => 'usercms',
    'version' => $version,
    'tag' => $manifestTag,
    'edition' => $edition,
    'min_php' => '7.4',
    'released_at' => gmdate('c'),
    'archive' => array(
        'name' => $archiveInfo['name'],
        'sha256' => $archiveInfo['sha256'],
        'size' => $archiveInfo['size'],
    ),
    'files' => $manifestFiles,
    'preserve_if_modified' => $preserve,
    'preserve_always' => $preserveAlways,
    'migrations' => $migrations,
);

$changelogFile = build_arg('changelog-file');
if ($changelogFile !== null) {
    if (!is_file($changelogFile)) {
        build_fail('Файл changelog не найден: ' . $changelogFile);
    }
    $changelog = trim((string)file_get_contents($changelogFile));
    if ($changelog !== '') {
        $manifest['changelog'] = $changelog;
    }
}

if ($delta !== null) {
    $manifest['delta'] = $delta;
}

$manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
if ($manifestJson === false) {
    build_fail('Не удалось сериализовать манифест: ' . json_last_error_msg());
}
$manifestPath = $outDir . '/manifest.json';
if (file_put_contents($manifestPath, $manifestJson . "\n") === false) {
    build_fail('Не удалось записать ' . $manifestPath);
}

echo "Готово\n";
echo "Версия: " . $version . " (" . $edition . ")\n";
echo "Файлов: " . count($manifestFiles) . "\n";
echo "Архив: " . $archivePath . " (" . $archiveInfo['size'] . " байт, sha256 " . $archiveInfo['sha256'] . ")\n";
if ($delta !== null) {
    echo "Delta: " . $outDir . '/' . $delta['name'] . " (" . $delta['size'] . " байт, from " . $delta['from_version'] . ")\n";
} else {
    echo "Delta: нет\n";
}
echo "Манифест: " . $manifestPath . "\n";
if (count($migrations)) {
    echo "Миграции: " . count($migrations) . "\n";
}
