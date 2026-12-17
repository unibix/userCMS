<?php
/**
 * helper_seo — единые правила формирования SEO-полей.
 *
 * Задача помощника — не допускать ситуаций, когда <title>, H1,
 * description и keywords буквально повторяют друг друга. Явные значения
 * автора сохраняются, а «пустые» и совпадающие с заголовком значения
 * заменяются осмысленными фразами.
 */
class helper_seo
{
    public function site_name()
    {
        return defined('SITE_NAME') ? trim((string) SITE_NAME) : '';
    }

    public function clean($value)
    {
        $value = strip_tags((string) $value);
        $value = preg_replace('/\s+/u', ' ', $value);
        return trim($value);
    }

    public function lower($value)
    {
        return function_exists('mb_strtolower') ? mb_strtolower((string) $value, 'UTF-8') : strtolower((string) $value);
    }

    public function same_text($a, $b)
    {
        $a = $this->clean($a);
        $b = $this->clean($b);
        return $a !== '' && $b !== '' && $this->lower($a) === $this->lower($b);
    }

    /**
     * Title страницы. Если автор оставил пустой title или продублировал
     * заголовок H1, добавляем название сайта — это разные сущности.
     */
    public function title($headline, $explicit = '', $suffix = '')
    {
        $headline = $this->clean($headline);
        $explicit = $this->clean($explicit);
        $suffix = $this->clean($suffix);
        $site = $suffix !== '' ? $suffix : $this->site_name();

        if ($explicit !== '' && !$this->same_text($explicit, $headline)) {
            return $explicit;
        }
        if ($headline === '') {
            return $site !== '' ? $site : 'Блог';
        }
        if ($site === '' || (function_exists('mb_stripos') ? mb_stripos($headline, $site) !== false : stripos($headline, $site) !== false)) {
            return $headline;
        }
        return $headline . ' — ' . $site;
    }

    /**
     * Description. Явное описание используется как есть, если оно не
     * повторяет заголовок. Иначе берём переданный текст (анонс/текст),
     * очищаем его и ограничиваем длину.
     */
    public function description($explicit, $fallback, $headline = '', $max = 160)
    {
        $headline = $this->clean($headline);
        $text = $this->clean($explicit);
        if ($text === '' || $this->same_text($text, $headline)) {
            $text = $this->clean($fallback);
        }
        if ($text === '' || $this->same_text($text, $headline)) {
            $site = $this->site_name();
            $text = $headline !== ''
                ? 'Подробности в материале «' . $headline . '»' . ($site !== '' ? ' на сайте ' . $site : '')
                : ($site !== '' ? 'Материалы сайта ' . $site : 'Материалы сайта');
        }
        return $this->cut($text, $max);
    }

    /**
     * Keywords. Если автор ввёл просто заголовок — это не ключевые слова.
     * В таком случае собираем фразу из категории, тегов и тематики.
     */
    public function keywords($explicit, array $parts, $headline = '', $max_items = 10)
    {
        $headline = $this->clean($headline);
        $chunks = array();
        $explicit = $this->clean($explicit);
        if ($explicit !== '' && !$this->same_text($explicit, $headline)) {
            $chunks = preg_split('/\s*,\s*/u', $explicit);
        } else {
            foreach ($parts as $part) {
                $part = $this->clean($part);
                if ($part !== '' && !$this->same_text($part, $headline)) {
                    $chunks[] = $part;
                }
            }
        }
        $result = array();
        foreach ($chunks as $chunk) {
            $chunk = $this->clean($chunk);
            if ($chunk === '') {
                continue;
            }
            $key = $this->lower($chunk);
            if (!isset($result[$key])) {
                $result[$key] = $chunk;
            }
            if (count($result) >= $max_items) {
                break;
            }
        }
        if (empty($result)) {
            $site = $this->site_name();
            $result['blog'] = 'блог';
            $result['articles'] = 'статьи';
            if ($site !== '') {
                $result[$this->lower($site)] = $site;
            }
        }
        return implode(', ', array_values($result));
    }

    public function excerpt_from_html($html, $max = 250)
    {
        $text = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', ' ', (string) $html);
        $text = preg_replace('/<br\s*\/?>/i', ' ', $text);
        $text = preg_replace('/<\/p>/i', ' ', $text);
        return $this->cut($this->clean($text), $max);
    }

    public function cut($text, $max)
    {
        $text = $this->clean($text);
        $max = max(20, (int) $max);
        if (mb_strlen($text, 'UTF-8') <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1, 'UTF-8');
        $space = mb_strrpos($cut, ' ', 0, 'UTF-8');
        if ($space !== false && $space > $max * 0.6) {
            $cut = mb_substr($cut, 0, $space, 'UTF-8');
        }
        return rtrim($cut, " \t\n\r\0\x0B.,;:—-") . '…';
    }

    /**
     * Короткий текст для RSS/соцсетей.
     */
    public function plain($html, $max = 400)
    {
        return $this->cut($this->excerpt_from_html($html, $max), $max);
    }

    public function slug($text, $fallback = 'item')
    {
        $map = array(
            'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e',
            'ж' => 'zh', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
            'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u',
            'ф' => 'f', 'х' => 'h', 'ц' => 'ts', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'shch', 'ъ' => '',
            'ы' => 'y', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'ї' => 'i', 'є' => 'ie',
            'А' => 'A', 'Б' => 'B', 'В' => 'V', 'Г' => 'G', 'Д' => 'D', 'Е' => 'E', 'Ё' => 'E',
            'Ж' => 'ZH', 'З' => 'Z', 'И' => 'I', 'Й' => 'Y', 'К' => 'K', 'Л' => 'L', 'М' => 'M',
            'Н' => 'N', 'О' => 'O', 'П' => 'P', 'Р' => 'R', 'С' => 'S', 'Т' => 'T', 'У' => 'U',
            'Ф' => 'F', 'Х' => 'H', 'Ц' => 'TS', 'Ч' => 'CH', 'Ш' => 'SH', 'Щ' => 'SHCH', 'Ъ' => '',
            'Ы' => 'Y', 'Ь' => '', 'Э' => 'E', 'Ю' => 'YU', 'Я' => 'YA', 'Ї' => 'I', 'Є' => 'IE',
        );
        $text = strtr((string) $text, $map);
        $text = function_exists('mb_strtolower') ? mb_strtolower($text, 'UTF-8') : strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/u', '-', $text);
        $text = trim((string) $text, '-');
        if ($text === '') {
            $text = preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $fallback));
            $text = trim($text, '-');
        }
        return $text !== '' ? $text : 'item';
    }

    public function iso_date($timestamp)
    {
        $timestamp = (int) $timestamp;
        if ($timestamp <= 0) {
            return '';
        }
        return date('c', $timestamp);
    }

    /**
     * Время чтения: 180 слов/мин + 12 секунд на каждое изображение.
     */
    public function reading_time($html)
    {
        $text = $this->clean(preg_replace('/<[^>]+>/', ' ', (string) $html));
        $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text));
        $images = preg_match_all('/<img\b/i', (string) $html);
        $seconds = (int) ceil(($words / 180) * 60 + $images * 12);
        return max(1, (int) ceil($seconds / 60));
    }

    /**
     * Добавляет id к h2/h3 и возвращает оглавление.
     */
    public function toc($html)
    {
        $items = array();
        $index = 0;
        $html = preg_replace_callback('/<(h[23])(\b[^>]*)>(.*?)<\/\1>/is', function ($m) use (&$items, &$index) {
            $text = trim(preg_replace('/\s+/u', ' ', strip_tags($m[3])));
            if ($text === '') {
                return $m[0];
            }
            $id = 'section-' . (++$index);
            $attrs = preg_replace('/\s+id\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $m[2]);
            $items[] = array('id' => $id, 'level' => (int) substr($m[1], 1), 'title' => $text);
            return '<' . $m[1] . $attrs . ' id="' . $id . '">' . $m[3] . '</' . $m[1] . '>';
        }, (string) $html);
        return array('html' => $html, 'items' => $items);
    }

    public function keywords_from($explicit, array $parts, $headline = '')
    {
        $value = $this->keywords($explicit, $parts, $headline);
        if ($value === 'блог, статьи') {
            return 'статьи, публикации';
        }
        return $value;
    }
}
