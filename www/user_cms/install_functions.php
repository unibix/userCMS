<?php

/**
 * Служебные функции установщика UserCMS.
 *
 * Файл остаётся в user_cms/ после установки и может использоваться
 * для повторной генерации демонстрационных изображений.
 */

/**
 * Карта демонстрационных изображений.
 *
 * Ключ — путь относительно папки uploads, значение — массив:
 * ширина, высота и номер цветовой схемы.
 */
function install_demo_images_map()
{
    $images = array();

    for ($i = 1; $i <= 5; $i++) {
        $images['modules/news/demo-news-' . $i . '.jpg'] = array(1200, 800, 10 + $i);
        $images['modules/news/mini/demo-news-' . $i . '.jpg'] = array(400, 267, 10 + $i);
    }

    for ($i = 1; $i <= 15; $i++) {
        $images['modules/blog/demo-blog-' . $i . '.jpg'] = array(1200, 675, 20 + $i);
    }

    for ($i = 1; $i <= 6; $i++) {
        $images['modules/gallery/demo-gallery/' . $i . '.jpg'] = array(900, 675, 40 + $i);
        $images['modules/gallery/demo-gallery/mini/' . $i . '.jpg'] = array(300, 225, 40 + $i);
    }

    for ($i = 1; $i <= 3; $i++) {
        $images['modules/cube_slider/' . $i . '.jpg'] = array(1400, 480, 60 + $i);
    }

    return $images;
}

/**
 * Генерирует демонстрационные изображения в папке uploads.
 *
 * @param string $uploads_dir абсолютный путь к папке uploads
 * @return int количество созданных файлов
 * @throws RuntimeException если GD недоступен или файл не удалось записать
 */
function install_generate_demo_images($uploads_dir)
{
    if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
        throw new RuntimeException('Расширение GD не загружено, невозможно создать демонстрационные изображения.');
    }

    $uploads_dir = rtrim($uploads_dir, '/\\');
    if (!is_dir($uploads_dir)) {
        throw new RuntimeException('Папка uploads не найдена: ' . $uploads_dir);
    }

    $palettes = array(
        array(array(37, 99, 235), array(14, 165, 233)),
        array(array(124, 58, 237), array(236, 72, 153)),
        array(array(5, 150, 105), array(132, 204, 22)),
        array(array(234, 88, 12), array(245, 158, 11)),
        array(array(15, 118, 110), array(56, 189, 248)),
        array(array(190, 24, 93), array(251, 146, 60)),
    );

    $created = 0;

    foreach (install_demo_images_map() as $relative_path => $spec) {
        list($width, $height, $style) = $spec;

        $path = $uploads_dir . '/' . str_replace('/', DIRECTORY_SEPARATOR, $relative_path);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Не удалось создать папку: ' . $dir);
        }

        $palette = $palettes[$style % count($palettes)];
        $from = $palette[0];
        $to = $palette[1];

        $im = imagecreatetruecolor($width, $height);
        if (!$im) {
            throw new RuntimeException('Не удалось создать изображение: ' . $relative_path);
        }

        // Вертикальный градиент
        for ($y = 0; $y < $height; $y++) {
            $t = $height > 1 ? $y / ($height - 1) : 0;
            $r = (int) round($from[0] + ($to[0] - $from[0]) * $t);
            $g = (int) round($from[1] + ($to[1] - $from[1]) * $t);
            $b = (int) round($from[2] + ($to[2] - $from[2]) * $t);
            $color = imagecolorallocate($im, $r, $g, $b);
            imageline($im, 0, $y, $width, $y, $color);
        }

        // Полупрозрачные круги
        for ($k = 0; $k < 4; $k++) {
            $cx = (int) round($width * ((($style * 17 + $k * 29) % 90) + 5) / 100);
            $cy = (int) round($height * ((($style * 31 + $k * 43) % 80) + 10) / 100);
            $radius = (int) round($width * (0.10 + 0.05 * $k));
            $alpha = 100 - $k * 14;
            $circle = imagecolorallocatealpha($im, 255, 255, 255, $alpha);
            imagefilledellipse($im, $cx, $cy, $radius * 2, $radius * 2, $circle);
        }

        // Подпись DEMO
        $font = $width >= 900 ? 5 : 3;
        $text = 'DEMO';
        $text_width = imagefontwidth($font) * strlen($text);
        $text_height = imagefontheight($font);
        $tx = $width - $text_width - 18;
        $ty = $height - $text_height - 14;
        $shadow = imagecolorallocatealpha($im, 0, 0, 0, 80);
        $white = imagecolorallocate($im, 255, 255, 255);
        imagestring($im, $font, $tx + 1, $ty + 1, $text, $shadow);
        imagestring($im, $font, $tx, $ty, $text, $white);

        $saved = imagejpeg($im, $path, 82);
        imagedestroy($im);

        if (!$saved) {
            throw new RuntimeException('Не удалось сохранить изображение: ' . $path);
        }

        $created++;
    }

    return $created;
}

/**
 * Записывает пароль MCP в mcp.php.
 *
 * Пустой пароль означает «не менять» (MCP остаётся отключённым
 * на свежей установке, где MCP_PASSWORD пуст).
 *
 * @param string $mcp_file абсолютный путь к mcp.php
 * @param string $password пароль из формы установки
 * @return string пустая строка при успехе, иначе текст ошибки
 */
function install_update_mcp_password($mcp_file, $password)
{
    $password = trim((string) $password);

    if ($password === '') {
        return '';
    }

    if (strlen($password) > 200) {
        return 'Пароль MCP слишком длинный: максимум 200 символов.';
    }

    if (preg_match('/[\r\n\x00]/', $password)) {
        return 'Пароль MCP не должен содержать переводы строк и нулевые байты.';
    }

    if (!is_file($mcp_file)) {
        return 'Файл mcp.php не найден, пароль MCP не сохранён.';
    }

    $source = file_get_contents($mcp_file);
    if ($source === false) {
        return 'Не удалось прочитать mcp.php, пароль MCP не сохранён.';
    }

    $escaped = str_replace(array('\\', "'"), array('\\\\', "\\'"), $password);
    $pattern = "/(define\\s*\\(\\s*'MCP_PASSWORD'\\s*,\\s*')((?:[^'\\\\]|\\\\.)*)('\\s*\\)\\s*;)/";

    $updated = preg_replace_callback($pattern, function ($matches) use ($escaped) {
        return $matches[1] . $escaped . $matches[3];
    }, $source, 1, $count);

    if ($updated === null || $count !== 1) {
        return 'В mcp.php не найдена настройка MCP_PASSWORD, пароль MCP не сохранён.';
    }

    if (file_put_contents($mcp_file, $updated) === false) {
        return 'Не удалось записать пароль MCP в mcp.php.';
    }

    return '';
}
