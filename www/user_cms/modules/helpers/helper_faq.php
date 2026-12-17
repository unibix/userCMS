<?php
/*
 * helper_faq — вопросы и ответы страницы (FAQ).
 *
 * Хранятся в pages.faq в виде JSON-массива:
 * [{"question":"...","answer":"..."}]
 *
 * Пустые строки (в том числе состоящие только из пробелов) отбрасываются.
 * Строка, в которой заполнен только вопрос или только ответ, сохраняется
 * при нормализации для показа ошибок, но не проходит проверку valid().
 */
class helper_faq {

	const MSG_QUESTION_REQUIRED = 'Заполните вопрос';
	const MSG_ANSWER_REQUIRED = 'Заполните ответ';
	const FORMATS = array('accordion', 'list');

	/**
	 * Приводит JSON-строку или массив к списку строк.
	 * Пустые строки удаляются, частично заполненные сохраняются для валидации.
	 */
	public static function normalize($data) {
		if (is_string($data)) {
			$data = trim($data);
			if ($data === '') {
				return array();
			}
			$decoded = json_decode($data, true);
			$data = is_array($decoded) ? $decoded : array();
		}
		if (!is_array($data)) {
			return array();
		}
		// Допускаем обёртку {"items":[...]}, если она пришла из старого API.
		if (isset($data['items']) && is_array($data['items']) && !isset($data[0])) {
			$data = $data['items'];
		}

		$rows = array();
		foreach ($data as $item) {
			if (!is_array($item)) {
				continue;
			}
			$q = isset($item['question']) ? $item['question'] : (isset($item['q']) ? $item['q'] : '');
			$a = isset($item['answer']) ? $item['answer'] : (isset($item['a']) ? $item['a'] : '');
			$q = is_scalar($q) ? trim((string)$q) : '';
			$a = is_scalar($a) ? trim((string)$a) : '';
			if ($q === '' && $a === '') {
				continue;
			}
			$rows[] = array('question' => $q, 'answer' => $a);
		}
		return $rows;
	}

	public static function decode($raw) {
		return self::normalize($raw);
	}

	/**
	 * Канонический JSON для pages.faq. Для пустого списка возвращает "[]".
	 */
	public static function encode($data) {
		$rows = self::normalize($data);
		$json = json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		return $json === false ? '[]' : $json;
	}

	/**
	 * Только полностью заполненные пары вопрос/ответ.
	 */
	public static function valid($data) {
		$rows = array();
		foreach (self::normalize($data) as $row) {
			if ($row['question'] !== '' && $row['answer'] !== '') {
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Ошибки по строкам: row (0-based), line (с 1), field, message.
	 */
	public static function issues($data) {
		$issues = array();
		foreach (self::normalize($data) as $index => $row) {
			$line = $index + 1;
			if ($row['question'] === '') {
				$issues[] = array(
					'row' => $index,
					'line' => $line,
					'field' => 'question',
					'message' => self::MSG_QUESTION_REQUIRED,
				);
			}
			if ($row['answer'] === '') {
				$issues[] = array(
					'row' => $index,
					'line' => $line,
					'field' => 'answer',
					'message' => self::MSG_ANSWER_REQUIRED,
				);
			}
		}
		return $issues;
	}

	/**
	 * Карта ошибок: array(rowIndex => array(field => message)).
	 */
	public static function issues_map($data) {
		$map = array();
		foreach (self::issues($data) as $issue) {
			if (!isset($map[$issue['row']])) {
				$map[$issue['row']] = array();
			}
			$map[$issue['row']][$issue['field']] = $issue['message'];
		}
		return $map;
	}

	public static function normalize_format($format) {
		$format = strtolower(trim((string)$format));
		return in_array($format, self::FORMATS, true) ? $format : 'accordion';
	}

	/**
	 * Шорткод вывода: {plugin:faq=0} — текущая страница,
	 * {plugin:faq=77|list} — FAQ страницы main.id = 77 в формате списка.
	 */
	public static function shortcode($target_id = 0, $format = 'accordion') {
		$target_id = max(0, (int)$target_id);
		$format = self::normalize_format($format);
		$param = (string)$target_id;
		if ($format !== 'accordion') {
			$param .= '|' . $format;
		}
		return '{plugin:faq=' . $param . '}';
	}

	/**
	 * JSON-LD FAQPage. $url — абсолютный URL страницы, на которой выводится блок.
	 */
	public static function build_schema($data, $url = '', $name = '') {
		$items = self::valid($data);
		if (!count($items)) {
			return null;
		}
		$url = trim((string)$url);
		$name = trim((string)$name);
		$node = array('@type' => 'FAQPage');
		if ($url !== '') {
			$node['@id'] = $url . '#faq';
			$node['url'] = $url;
		}
		$node['name'] = $name !== '' ? $name : 'Частые вопросы';
		$node['inLanguage'] = defined('SITE_LANG') ? SITE_LANG : 'ru';
		$node['mainEntity'] = array();
		foreach ($items as $item) {
			$node['mainEntity'][] = array(
				'@type' => 'Question',
				'name' => $item['question'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text' => $item['answer'],
				),
			);
		}
		return $node;
	}
}
