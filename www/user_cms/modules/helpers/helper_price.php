<?php
/*
 * helper_price — прайс-лист страницы.
 *
 * Данные хранятся в pages.price (JSON):
 * {"columns":[{"key":"name","title":"Наименование"},{"key":"extra","title":""},
 *             {"key":"old_price","title":"Цена без скидки"},{"key":"price","title":"Цена"}],
 *  "rows":[{"name":"","extra":"","old_price":"","price":""}]}
 *
 * Ключи столбцов фиксированы: name, extra, old_price, price.
 * Столбец "price" обязателен для каждой заполненной строки.
 *
 * Значения цены и старой цены — произвольный текст: «1500», «от 1000»,
 * «от 1000 рублей за сеанс», «1000руб», «1000\2000», «1000 $» и т. п.
 * Для валидации и микроразметки из текста извлекаются числа.
 */
class helper_price {

	const MSG_OLD_LOW = 'Цена без скидки ниже цены со скидкой';
	const MSG_OLD_EQUAL = 'Цена без скидки совпадает с ценой со скидкой';
	const MSG_PRICE_REQUIRED = 'Укажите цену';

	const CURRENCY = 'RUB';
	const CURRENCY_SYMBOL = '₽';

	public static function keys() {
		return array('name', 'extra', 'old_price', 'price');
	}

	public static function default_titles() {
		return array(
			'name' => 'Наименование',
			'extra' => '',
			'old_price' => 'Цена без скидки',
			'price' => 'Цена',
		);
	}

	public static function fallback_titles() {
		return array(
			'name' => 'Наименование',
			'extra' => 'Дополнительный параметр',
			'old_price' => 'Цена без скидки',
			'price' => 'Цена',
		);
	}

	public static function default_columns() {
		$columns = array();
		$titles = self::default_titles();
		foreach (self::keys() as $key) {
			$columns[] = array('key' => $key, 'title' => $titles[$key]);
		}
		return $columns;
	}

	public static function empty_data() {
		return array('columns' => self::default_columns(), 'rows' => array());
	}

	private static function decode_json($raw) {
		$raw = is_string($raw) ? trim($raw) : '';
		if ($raw === '') {
			return array();
		}
		$decoded = json_decode($raw, true);
		return is_array($decoded) ? $decoded : array();
	}

	/**
	 * Приводит произвольное представление (JSON-строка, массив с columns/headers и rows)
	 * к каноническому виду: columns (4 элемента в фиксированном порядке) + rows (ассоц. по ключам).
	 */
	public static function normalize($data) {
		if (is_string($data)) {
			$data = self::decode_json($data);
		}
		if (!is_array($data)) {
			return self::empty_data();
		}

		$titles = self::default_titles();
		if (isset($data['columns']) && is_array($data['columns'])) {
			foreach ($data['columns'] as $k => $v) {
				if (is_array($v) && isset($v['key'])) {
					$key = (string)$v['key'];
					if (in_array($key, self::keys(), true) && array_key_exists('title', $v)) {
						$titles[$key] = trim((string)$v['title']);
					}
				} elseif (is_string($k) && in_array($k, self::keys(), true)) {
					$titles[$k] = trim((string)$v);
				}
			}
		} elseif (isset($data['headers']) && is_array($data['headers'])) {
			foreach (self::keys() as $key) {
				if (array_key_exists($key, $data['headers'])) {
					$titles[$key] = trim((string)$data['headers'][$key]);
				}
			}
		} elseif (isset($data['titles']) && is_array($data['titles'])) {
			foreach (self::keys() as $key) {
				if (array_key_exists($key, $data['titles'])) {
					$titles[$key] = trim((string)$data['titles'][$key]);
				}
			}
		}

		$rows = array();
		$raw_rows = isset($data['rows']) && is_array($data['rows']) ? $data['rows'] : array();
		foreach ($raw_rows as $raw_row) {
			if (!is_array($raw_row)) {
				continue;
			}
			$row = array();
			$has_value = false;
			foreach (self::keys() as $key) {
				$value = (isset($raw_row[$key]) && is_scalar($raw_row[$key])) ? trim((string)$raw_row[$key]) : '';
				$row[$key] = $value;
				if ($value !== '') {
					$has_value = true;
				}
			}
			if ($has_value) {
				$rows[] = $row;
			}
		}

		$columns = array();
		foreach (self::keys() as $key) {
			$columns[] = array('key' => $key, 'title' => $titles[$key]);
		}

		return array('columns' => $columns, 'rows' => $rows);
	}

	public static function decode($raw) {
		return self::normalize($raw);
	}

	public static function encode($data) {
		$data = self::normalize($data);
		if (!count($data['rows'])) {
			return '';
		}
		$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		return $json === false ? '' : $json;
	}

	public static function parse_number($value) {
		$value = trim((string)$value);
		if ($value === '') {
			return null;
		}
		$value = preg_replace('/[\s\x{00A0}]+/u', '', $value);
		// "2,500" / "2,500.50" — запятая как разделитель тысяч
		if (preg_match('/^-?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/', $value)) {
			return (float)str_replace(',', '', $value);
		}
		if (preg_match('/^-?\d+(?:[.,]\d+)?$/', $value)) {
			return (float)str_replace(',', '.', $value);
		}
		return null;
	}

	/**
	 * Все числа из произвольного текста: «от 1000 рублей за сеанс», «1000руб»,
	 * «1000\2000», «1 500,50 ₽» и т. п. Возвращает массив float.
	 */
	public static function extract_numbers($value) {
		$text = trim((string)$value);
		if ($text === '') {
			return array();
		}
		if (!preg_match_all('/\d+(?:[\s\x{00A0}]\d{3})*(?:[.,]\d+)?/u', $text, $matches)) {
			return array();
		}
		$numbers = array();
		foreach ($matches[0] as $token) {
			$number = self::parse_number($token);
			if ($number !== null) {
				$numbers[] = $number;
			}
		}
		return $numbers;
	}

	/**
	 * Наибольшее число из текста или null. Используется для сравнения
	 * «цены без скидки» и текущей цены (в т. ч. для диапазонов «1000\2000»).
	 */
	public static function max_number($value) {
		$numbers = self::extract_numbers($value);
		return count($numbers) ? max($numbers) : null;
	}

	public static function should_hide_old_price($old_price, $price) {
		$old_price = trim((string)$old_price);
		$price = trim((string)$price);
		if ($old_price === '') {
			return true;
		}
		$old_num = self::max_number($old_price);
		$price_num = self::max_number($price);
		if ($old_num !== null && $price_num !== null) {
			return $old_num <= $price_num;
		}
		return mb_strtolower($old_price, 'UTF-8') === mb_strtolower($price, 'UTF-8');
	}

	/**
	 * Ошибки валидации по строкам. Каждый элемент: row (индекс с 0), line (номер строки с 1),
	 * field (price|old_price), message. Цена и старая цена — произвольный текст, поэтому
	 * проверяется только заполненность цены и корреляция «старая цена выше текущей»
	 * (по наибольшим числам, извлечённым из текста; если чисел нет — по точному совпадению).
	 */
	public static function issues($data) {
		$data = self::normalize($data);
		$issues = array();
		foreach ($data['rows'] as $index => $row) {
			$line = $index + 1;
			$price = trim((string)$row['price']);
			$old_price = trim((string)$row['old_price']);
			if ($price === '') {
				$issues[] = array(
					'row' => $index,
					'line' => $line,
					'field' => 'price',
					'message' => self::MSG_PRICE_REQUIRED,
				);
			}
			if ($old_price !== '') {
				$old_num = self::max_number($old_price);
				$price_num = self::max_number($price);
				if ($old_num !== null && $price_num !== null) {
					if ($old_num <= $price_num) {
						$issues[] = array(
							'row' => $index,
							'line' => $line,
							'field' => 'old_price',
							'message' => $old_num < $price_num ? self::MSG_OLD_LOW : self::MSG_OLD_EQUAL,
						);
					}
				} elseif ($old_num === null && $price_num === null
					&& mb_strtolower($old_price, 'UTF-8') === mb_strtolower($price, 'UTF-8')) {
					$issues[] = array(
						'row' => $index,
						'line' => $line,
						'field' => 'old_price',
						'message' => self::MSG_OLD_EQUAL,
					);
				}
			}
		}
		return $issues;
	}

	/**
	 * Карта ошибок по строкам: array(rowIndex => array(field => message)).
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

	public static function format_money($value) {
		$raw = trim((string)$value);
		$num = self::parse_number($raw);
		if ($num === null) {
			return htmlspecialchars($raw, ENT_QUOTES, 'UTF-8');
		}
		$negative = $num < 0;
		$num = abs($num);
		if (abs($num - round($num)) < 0.0000001) {
			$formatted = number_format($num, 0, ',', ' ');
		} else {
			$formatted = rtrim(rtrim(number_format($num, 2, ',', ' '), '0'), ',');
		}
		if ($negative) {
			$formatted = '-' . $formatted;
		}
		$formatted = str_replace(' ', "\xC2\xA0", $formatted);
		return htmlspecialchars($formatted, ENT_QUOTES, 'UTF-8') . "\xC2\xA0" . self::CURRENCY_SYMBOL;
	}

	/**
	 * Валюта для микроразметки (ISO 4217). Если в тексте указан символ/код/название
	 * валюты, определяется она; иначе — RUB (рубль по умолчанию).
	 */
	public static function detect_currency($value) {
		$text = mb_strtolower(trim((string)$value), 'UTF-8');
		if ($text === '') {
			return self::CURRENCY;
		}
		$patterns = array(
			'USD' => '/(?:\busd\b|us\$|\$|доллар)/iu',
			'EUR' => '/(?:\beur\b|€|евро)/iu',
			'GBP' => '/(?:\bgbp\b|£|фунт)/iu',
			'KZT' => '/(?:\bkzt\b|₸|тенге)/iu',
			'BYN' => '/(?:\bbyn\b|бел(?:орус\w*\s+)?руб)/iu',
			'UAH' => '/(?:\buah\b|₴|гривн)/iu',
			'JPY' => '/(?:\bjpy\b|иен)/iu',
			'CNY' => '/(?:\bcny\b|¥|юан)/iu',
			'RUB' => '/(?:\brub\b|₽|руб)/iu',
		);
		foreach ($patterns as $code => $pattern) {
			if (preg_match($pattern, $text)) {
				return $code;
			}
		}
		return self::CURRENCY;
	}

	/**
	 * Значение для микроразметки: каноническое число (первое найденное в тексте),
	 * а если чисел вовсе нет — текст как есть (Schema.org допускает Text для price).
	 */
	public static function schema_price($value) {
		$num = self::parse_number($value);
		if ($num === null) {
			$numbers = self::extract_numbers($value);
			if (count($numbers)) {
				$num = $numbers[0];
			}
		}
		if ($num === null) {
			return trim((string)$value);
		}
		$formatted = rtrim(rtrim(number_format($num, 2, '.', ''), '0'), '.');
		return $formatted === '' ? '0' : $formatted;
	}

	private static function esc($value) {
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * Готовит данные к выводу плагином: скрывает пустые столбцы,
	 * скрывает «цену без скидки» если она не выше текущей цены,
	 * определяет режим single (одна строка и только столбец «Цена»).
	 */
	public static function prepare($data, $page_name = '', $page_url = '') {
		$data = self::normalize($data);
		$page_name = trim((string)$page_name);
		$page_url = trim((string)$page_url);

		$rows = array();
		foreach ($data['rows'] as $row) {
			if (trim((string)$row['price']) === '') {
				continue;
			}
			$old_price = self::should_hide_old_price($row['old_price'], $row['price'])
				? ''
				: trim((string)$row['old_price']);
			$rows[] = array(
				'name' => trim((string)$row['name']),
				'extra' => trim((string)$row['extra']),
				'old_price' => $old_price,
				'price' => trim((string)$row['price']),
			);
		}

		if (!count($rows)) {
			return array('empty' => true);
		}

		$titles = array();
		foreach ($data['columns'] as $column) {
			$titles[$column['key']] = $column['title'];
		}
		$fallback = self::fallback_titles();

		$visible_keys = array();
		$has_name = false;
		$has_extra = false;
		$has_old = false;
		foreach ($rows as $row) {
			if ($row['name'] !== '') {
				$has_name = true;
			}
			if ($row['extra'] !== '') {
				$has_extra = true;
			}
			if ($row['old_price'] !== '') {
				$has_old = true;
			}
		}
		if ($has_name) {
			$visible_keys[] = 'name';
		}
		if ($has_extra) {
			$visible_keys[] = 'extra';
		}
		if ($has_old) {
			$visible_keys[] = 'old_price';
		}
		$visible_keys[] = 'price';

		$columns = array();
		foreach ($visible_keys as $key) {
			$title = isset($titles[$key]) ? $titles[$key] : $fallback[$key];
			$columns[] = array(
				'key' => $key,
				'title' => $title,
				'label' => $title !== '' ? $title : $fallback[$key],
			);
		}

		$prepared_rows = array();
		foreach ($rows as $row) {
			$prepared_rows[] = array(
				'name' => $row['name'],
				'name_html' => self::esc($row['name']),
				'extra' => $row['extra'],
				'extra_html' => self::esc($row['extra']),
				'old_price' => $row['old_price'],
				'old_price_html' => $row['old_price'] !== '' ? self::format_money($row['old_price']) : '',
				'price' => $row['price'],
				'price_html' => self::format_money($row['price']),
				'price_value' => self::schema_price($row['price']),
				'currency' => self::detect_currency($row['price']),
			);
		}

		$mode = 'table';
		if (count($columns) === 1 && $columns[0]['key'] === 'price' && count($prepared_rows) === 1) {
			$mode = 'single';
		}

		$caption = $page_name !== '' ? 'Цены — ' . $page_name : 'Цены';

		return array(
			'empty' => false,
			'mode' => $mode,
			'columns' => $columns,
			'rows' => $prepared_rows,
			'caption' => $caption,
			'page_name' => $page_name,
			'page_url' => $page_url,
			'currency' => self::CURRENCY,
			'currency_symbol' => self::CURRENCY_SYMBOL,
		);
	}

	/**
	 * JSON-LD OfferCatalog для прайса. Возвращает null для пустого прайса.
	 */
	public static function build_schema($prepared) {
		if (!is_array($prepared) || !empty($prepared['empty'])) {
			return null;
		}
		$url = isset($prepared['page_url']) ? trim((string)$prepared['page_url']) : '';
		$page_name = isset($prepared['page_name']) && $prepared['page_name'] !== '' ? $prepared['page_name'] : 'Услуга';
		$items = array();
		$counter = 0;
		foreach ($prepared['rows'] as $row) {
			$counter++;
			$name = $row['name'] !== '' ? $row['name'] : $page_name;
			$offer = array(
				'@type' => 'Offer',
				'@id' => ($url !== '' ? $url : '#') . '#price-offer-' . $counter,
				'name' => $name,
				'price' => $row['price_value'],
				'priceCurrency' => !empty($row['currency']) ? $row['currency'] : self::CURRENCY,
				'availability' => 'https://schema.org/InStock',
				'itemOffered' => array(
					'@type' => 'Service',
					'name' => $name,
				),
			);
			if ($url !== '') {
				$offer['url'] = $url;
			}
			$items[] = $offer;
		}
		$catalog = array(
			'@type' => 'OfferCatalog',
			'@id' => ($url !== '' ? $url : '#') . '#price-catalog',
			'name' => isset($prepared['caption']) ? $prepared['caption'] : 'Цены',
			'numberOfItems' => count($items),
			'itemListElement' => $items,
		);
		if ($url !== '') {
			$catalog['url'] = $url;
		}
		return $catalog;
	}
}
