<?php
/**
 * Шорткоды темы: разбор шаблонов, проверка обязательных вставок
 * и HTML-бейджи для менеджера тем.
 *
 * ВАЖНО: бейджи выводят квадратные скобки HTML-сущностями (&#91; &#93;),
 * потому что ядро после рендера страницы делает str_replace для
 * [head], [body_end] и [component] по всему HTML-ответу.
 */

if (!class_exists('helper_theme_shortcodes')) {
	/**
	 * Класс-обёртка: load_helper() в ядре подключает хелпер и создаёт
	 * экземпляр класса helper_<имя>. Вся логика — в функциях ниже.
	 */
	class helper_theme_shortcodes {
	}
}

if (!function_exists('theme_shortcodes_scan')) {
	/**
	 * Ищет в содержимом шаблона обязательные шорткоды и [block=name].
	 *
	 * @param string $content
	 * @return array{head: bool, body_end: bool, component: bool, blocks: array}
	 */
	function theme_shortcodes_scan($content) {
		$content = (string)$content;
		$blocks = array();

		if (preg_match_all('/\[block\s*=\s*([^\]]+)\]/u', $content, $matches)) {
			foreach ($matches[1] as $block) {
				$block = trim($block);
				if ($block !== '' && !in_array($block, $blocks, true)) {
					$blocks[] = $block;
				}
			}
		}

		return array(
			'head' => strpos($content, '[head]') !== false,
			'body_end' => strpos($content, '[body_end]') !== false,
			'component' => strpos($content, '[component]') !== false,
			'blocks' => $blocks,
		);
	}
}

if (!function_exists('theme_shortcodes_escape_brackets')) {
	/**
	 * Экранирует HTML и заменяет квадратные скобки на сущности,
	 * чтобы ядро не подменило текст-пример шорткода при str_replace.
	 *
	 * @param string $text
	 * @return string HTML
	 */
	function theme_shortcodes_escape_brackets($text) {
		$text = htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		return str_replace(array('[', ']'), array('&#91;', '&#93;'), $text);
	}
}

if (!function_exists('theme_shortcodes_missing_root')) {
	/**
	 * Список отсутствующих обязательных шорткодов корневого шаблона.
	 *
	 * @param array $scan результат theme_shortcodes_scan()
	 * @return array
	 */
	function theme_shortcodes_missing_root($scan) {
		$missing = array();
		foreach (array('head', 'body_end', 'component') as $code) {
			if (empty($scan[$code])) {
				$missing[] = $code;
			}
		}
		return $missing;
	}
}

if (!function_exists('theme_shortcodes_warning_html')) {
	/**
	 * HTML-безопасный текст предупреждения об отсутствующих шорткодах.
	 *
	 * @param string $file имя файла (например, index.tpl)
	 * @param array $missing список имён шорткодов
	 * @return string HTML (уже экранирован) или пустая строка
	 */
	function theme_shortcodes_warning_html($file, $missing) {
		if (empty($missing)) {
			return '';
		}
		$labels = array();
		foreach ($missing as $code) {
			$labels[] = theme_shortcodes_escape_brackets('[' . $code . ']');
		}
		return 'В файле ' . theme_shortcodes_escape_brackets($file)
			. ' не хватает обязательных шорткодов: ' . implode(', ', $labels) . '.';
	}
}

if (!function_exists('theme_shortcodes_badge')) {
	/**
	 * HTML-бейдж шорткода.
	 *
	 * @param string $label например [head]
	 * @param string $state ok | missing | warning
	 * @return string
	 */
	function theme_shortcodes_badge($label, $state = 'ok') {
		$icons = array(
			'ok' => '&#10003;',
			'missing' => '&#10007;',
			'warning' => '&#9888;',
		);
		$classes = array(
			'ok' => 'ok',
			'missing' => 'missing',
			'warning' => 'warning',
		);
		$state = isset($classes[$state]) ? $state : 'ok';
		$icon = isset($icons[$state]) ? $icons[$state] : '';

		return '<span class="shortcode shortcode-' . $classes[$state] . '">'
			. theme_shortcodes_escape_brackets($label)
			. ($icon !== '' ? ' ' . $icon : '')
			. '</span>';
	}
}

if (!function_exists('theme_shortcodes_root_html')) {
	/**
	 * Бейджи для корневого *.tpl: [head], [body_end], [component].
	 * Отсутствие [head]/[body_end] — красный крестик,
	 * отсутствие [component] — жёлтое предупреждение.
	 *
	 * @param array $scan
	 * @return string
	 */
	function theme_shortcodes_root_html($scan) {
		$html = '';
		$states = array(
			'head' => 'missing',
			'body_end' => 'missing',
			'component' => 'warning',
		);

		foreach ($states as $code => $missing_state) {
			$found = !empty($scan[$code]);
			$html .= theme_shortcodes_badge('[' . $code . ']', $found ? 'ok' : $missing_state) . ' ';
		}

		return trim($html);
	}
}

if (!function_exists('theme_shortcodes_blocks_html')) {
	/**
	 * Бейджи только для найденных [block=name] (для *.tpl в подпапках).
	 *
	 * @param array $scan
	 * @return string
	 */
	function theme_shortcodes_blocks_html($scan) {
		if (empty($scan['blocks'])) {
			return '';
		}
		$parts = array();
		foreach ($scan['blocks'] as $block) {
			$parts[] = theme_shortcodes_badge('[block=' . $block . ']', 'ok');
		}
		return implode(' ', $parts);
	}
}
