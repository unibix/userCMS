<?php
/**
 * Генератор структурированных данных Schema.org (JSON-LD) и SEO-метатегов.
 *
 * Профиль организации хранится в таблице site_profile (строка id=1).
 * Если таблицы/строки нет, значения берутся из config.ini (SITE_NAME, SITE_PHONE и т.д.),
 * чтобы разметка работала и на существующих сайтах после обновления файлов.
 */
class helper_schema {

	const ROBOTS_DEFAULT = 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1';

	protected $profile = array();
	protected $config = array();
	protected $site_url = '';

	public function __construct($profile = array(), $config = array()) {
		$this->profile = is_array($profile) ? $profile : array();
		$this->config = is_array($config) ? $config : array();
		if (!empty($this->config['site_url'])) {
			$this->site_url = rtrim((string)$this->config['site_url'], '/');
		} elseif (defined('SITE_URL')) {
			$this->site_url = rtrim(SITE_URL, '/');
		}
	}

	public function set_profile($profile) {
		$this->profile = is_array($profile) ? $profile : array();
	}

	/* ---------------------------------------------------------------
	 * Вспомогательные методы
	 * --------------------------------------------------------------- */

	protected function value($key, $default = '') {
		if (isset($this->profile[$key])) {
			$value = trim((string)$this->profile[$key]);
			if ($value !== '') {
				return $value;
			}
		}
		return $default;
	}

	protected function config_value($key, $default = '') {
		if (isset($this->config[$key]) && trim((string)$this->config[$key]) !== '') {
			return trim((string)$this->config[$key]);
		}
		return $default;
	}

	public function site_url() {
		return $this->site_url;
	}

	public function abs_url($path) {
		$path = trim((string)$path);
		if ($path === '') {
			return '';
		}
		if (preg_match('#^https?://#i', $path)) {
			return $path;
		}
		if (strpos($path, '//') === 0) {
			return (strpos($this->site_url, 'https://') === 0 ? 'https:' : 'http:') . $path;
		}
		if ($path[0] !== '/') {
			$path = '/' . $path;
		}
		return $this->site_url . $path;
	}

	public function organization_type() {
		$type = $this->value('org_type', 'Organization');
		$allowed = array('Organization', 'LocalBusiness', 'Store', 'OnlineStore', 'ProfessionalService', 'Corporation', 'Person');
		if ($type === 'none' || $type === '') {
			return '';
		}
		return in_array($type, $allowed, true) ? $type : 'Organization';
	}

	public function organization_id() {
		$type = $this->organization_type();
		if ($type === '' || $this->site_url === '') {
			return '';
		}
		return $this->site_url . ($type === 'Person' ? '/#person' : '/#organization');
	}

	public function website_id() {
		return $this->site_url !== '' ? $this->site_url . '/#website' : '';
	}

	protected function resolve_logo() {
		$logo = $this->value('logo');
		if ($logo === '') {
			$theme = $this->config_value('site_theme');
			if ($theme !== '') {
				$candidates = array(
					'/user_cms/themes/' . $theme . '/images/logo.png',
					'/themes/' . $theme . '/images/logo.png',
				);
				foreach ($candidates as $candidate) {
					if (defined('ROOT_DIR') && is_file(ROOT_DIR . $candidate)) {
						$logo = $candidate;
						break;
					}
				}
			}
		}
		return $logo !== '' ? $this->abs_url($logo) : '';
	}

	protected function postal_address() {
		$street = $this->value('street');
		$house = $this->value('house');
		$street_address = '';
		if ($street !== '' && $house !== '') {
			$street_address = $street . ', ' . $house;
		} elseif ($street !== '') {
			$street_address = $street;
		} elseif ($house !== '') {
			$street_address = $house;
		}
		if ($street_address === '') {
			$legacy = $this->config_value('site_address');
			if ($legacy !== '') {
				$street_address = $legacy;
			}
		}

		$node = array('@type' => 'PostalAddress');
		if ($street_address !== '') {
			$node['streetAddress'] = $street_address;
		}
		$map = array(
			'locality'    => 'addressLocality',
			'region'      => 'addressRegion',
			'postal_code' => 'postalCode',
			'country'     => 'addressCountry',
		);
		foreach ($map as $key => $prop) {
			$value = $this->value($key);
			if ($value !== '') {
				$node[$prop] = $value;
			}
		}
		return count($node) > 1 ? $node : null;
	}

	protected function parse_days($spec) {
		$order = array('Mo' => 'Monday', 'Tu' => 'Tuesday', 'We' => 'Wednesday', 'Th' => 'Thursday', 'Fr' => 'Friday', 'Sa' => 'Saturday', 'Su' => 'Sunday');
		$codes = array_keys($order);
		$days = array();
		$parts = explode(',', $spec);
		foreach ($parts as $part) {
			$part = trim($part);
			if ($part === '') {
				continue;
			}
			if (strpos($part, '-') !== false) {
				$range = array_map('trim', explode('-', $part, 2));
				if (count($range) !== 2 || !isset($order[$range[0]]) || !isset($order[$range[1]])) {
					return null;
				}
				$start = array_search($range[0], $codes, true);
				$end = array_search($range[1], $codes, true);
				if ($start === false || $end === false || $start > $end) {
					return null;
				}
				for ($i = $start; $i <= $end; $i++) {
					$days[] = $order[$codes[$i]];
				}
			} else {
				if (!isset($order[$part])) {
					return null;
				}
				$days[] = $order[$part];
			}
		}
		$days = array_values(array_unique($days));
		return count($days) ? $days : null;
	}

	protected function opening_hours_nodes($raw) {
		$raw = trim((string)$raw);
		if ($raw === '') {
			return null;
		}
		$lines = preg_split('/[\r\n;]+/', $raw);
		$result = array();
		foreach ($lines as $line) {
			$line = trim($line);
			if ($line === '') {
				continue;
			}
			if (!preg_match('/^([A-Za-z,\-\s]+?)\s+(\d{1,2}:\d{2})\s*-\s*(\d{1,2}:\d{2})$/', $line, $m)) {
				return null;
			}
			$days = $this->parse_days($m[1]);
			if (!$days) {
				return null;
			}
			$result[] = array(
				'@type'    => 'OpeningHoursSpecification',
				'dayOfWeek' => $days,
				'opens'    => $m[2],
				'closes'   => $m[3],
			);
		}
		return count($result) ? $result : null;
	}

	protected function same_as_list() {
		$raw = $this->value('same_as');
		if ($raw === '') {
			return array();
		}
		$items = array();
		$decoded = json_decode($raw, true);
		if (is_array($decoded)) {
			$items = $decoded;
		} else {
			$items = preg_split('/[\r\n,\s]+/', $raw);
		}
		$urls = array();
		foreach ($items as $item) {
			$item = trim((string)$item);
			if (preg_match('#^https?://#i', $item)) {
				$urls[] = $item;
			}
		}
		return array_values(array_unique($urls));
	}

	/* ---------------------------------------------------------------
	 * Узлы Schema.org
	 * --------------------------------------------------------------- */

	public function organization_node() {
		$type = $this->organization_type();
		$name = $this->value('name', $this->config_value('site_name'));
		if ($type === '' || $name === '' || $this->site_url === '') {
			return null;
		}

		$node = array(
			'@type' => $type,
			'@id'   => $this->organization_id(),
			'name'  => $name,
			'url'   => $this->site_url . '/',
		);

		$legal_name = $this->value('legal_name');
		if ($legal_name !== '') {
			$node['legalName'] = $legal_name;
		}

		$description = $this->value('description', $this->config_value('site_slogan'));
		if ($description !== '') {
			$node['description'] = $description;
		}

		$phone = $this->value('phone', $this->config_value('site_phone'));
		if ($phone !== '') {
			$node['telephone'] = $phone;
		}

		$email = $this->value('email', $this->config_value('site_email'));
		if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$node['email'] = $email;
		}

		$logo = $this->resolve_logo();
		if ($logo !== '') {
			$logo_id = $this->site_url . '/#logo';
			$node['logo'] = array(
				'@type'      => 'ImageObject',
				'@id'        => $logo_id,
				'url'        => $logo,
				'contentUrl' => $logo,
			);
			$node['image'] = array('@id' => $logo_id);
		}

		$address = $this->postal_address();
		if ($address) {
			$node['address'] = $address;
		}

		$lat = $this->value('lat');
		$lng = $this->value('lng');
		if ($lat !== '' && $lng !== '' && is_numeric($lat) && is_numeric($lng)) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float)$lat,
				'longitude' => (float)$lng,
			);
		}

		$opening_raw = $this->value('opening_hours');
		if ($opening_raw !== '') {
			$hours = $this->opening_hours_nodes($opening_raw);
			if ($hours) {
				$node['openingHoursSpecification'] = $hours;
			} else {
				$node['openingHours'] = $opening_raw;
			}
		}

		$price_range = $this->value('price_range');
		if ($price_range !== '') {
			$node['priceRange'] = $price_range;
		}

		$same_as = $this->same_as_list();
		if (count($same_as)) {
			$node['sameAs'] = $same_as;
		}

		$tax_id = $this->value('tax_id');
		if ($tax_id !== '') {
			$node['taxID'] = $tax_id;
		}

		$registration = $this->value('registration_number');
		if ($registration !== '') {
			$node['identifier'] = $registration;
		}

		$contact = array('@type' => 'ContactPoint', 'contactType' => 'customer service');
		if ($phone !== '') {
			$contact['telephone'] = $phone;
		}
		if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$contact['email'] = $email;
		}
		if (count($contact) > 2) {
			$node['contactPoint'] = array($contact);
		}

		return $node;
	}

	public function website_node() {
		$name = $this->value('name', $this->config_value('site_name'));
		if ($name === '' || $this->site_url === '') {
			return null;
		}
		$node = array(
			'@type' => 'WebSite',
			'@id'   => $this->website_id(),
			'url'   => $this->site_url . '/',
			'name'  => $name,
		);
		$description = $this->value('description', $this->config_value('site_slogan'));
		if ($description !== '') {
			$node['description'] = $description;
		}
		$language = $this->value('language', 'ru');
		$node['inLanguage'] = str_replace('_', '-', $language);
		$org_id = $this->organization_id();
		if ($org_id !== '') {
			$node['publisher'] = array('@id' => $org_id);
		}
		return $node;
	}

	/**
	 * @param array  $items      пункты вида [['name' => ..., 'href' => ...], ...]
	 * @param string $page_url   абсолютный или относительный URL текущей страницы
	 */
	public function breadcrumb_node($items, $page_url = '') {
		if (!is_array($items) || !count($items)) {
			return null;
		}
		$list = array();
		$position = 1;
		$last_index = count($items) - 1;
		foreach ($items as $index => $item) {
			$name = isset($item['name']) ? trim(strip_tags((string)$item['name'])) : '';
			if ($name === '') {
				continue;
			}
			$href = isset($item['href']) ? trim((string)$item['href']) : '';
			if (($href === '' || $href === '/') && $index === $last_index && $page_url !== '') {
				$href = $page_url;
			}
			if ($href === '') {
				$href = $this->site_url . '/';
			}
			$list[] = array(
				'@type'    => 'ListItem',
				'position' => $position,
				'name'     => $name,
				'item'     => $this->abs_url($href),
			);
			$position++;
		}
		if (!count($list)) {
			return null;
		}
		$base = $page_url !== '' ? $this->abs_url($page_url) : $this->site_url . '/';
		return array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $base . '#breadcrumb',
			'itemListElement' => $list,
		);
	}

	/* ---------------------------------------------------------------
	 * Вывод
	 * --------------------------------------------------------------- */

		public function page_schema_types() {
		return array('WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Article', 'NewsArticle', 'BlogPosting', 'Product', 'Service', 'FAQPage', 'HowTo', 'Event', 'Recipe', 'ItemList');
	}

	protected function normalize_image_field($value) {
		if (is_string($value)) {
			return trim($value) === '' ? '' : $this->abs_url($value);
		}
		if (is_array($value)) {
			if (isset($value[0])) {
				$out = array();
				foreach ($value as $item) {
					$out[] = $this->normalize_image_field($item);
				}
				return $out;
			}
			$out = array();
			foreach ($value as $k => $v) {
				if (in_array($k, array('url', 'contentUrl', 'thumbnailUrl'), true) && is_string($v)) {
					$out[$k] = $this->abs_url($v);
				} elseif (is_array($v)) {
					$out[$k] = $this->normalize_image_field($v);
				} else {
					$out[$k] = $v;
				}
			}
			return $out;
		}
		return $value;
	}

	protected function normalize_schema_url($value) {
		$value = trim((string)$value);
		if ($value === '') {
			return '';
		}
		if (preg_match('#^https?://#i', $value)) {
			return $value;
		}
		if (strpos($value, 'schema.org/') !== false) {
			return $value;
		}
		return 'https://schema.org/' . ltrim($value, '/');
	}

	protected function normalize_offer($offer, $url = '') {
		if (!is_array($offer)) {
			return $offer;
		}
		if (empty($offer['@type'])) {
			$offer['@type'] = 'Offer';
		}
		if (empty($offer['url']) && $url !== '') {
			$offer['url'] = $url;
		}
		if (isset($offer['url']) && is_string($offer['url'])) {
			$offer['url'] = $this->abs_url($offer['url']);
		}
		if (isset($offer['availability']) && is_string($offer['availability'])) {
			$offer['availability'] = $this->normalize_schema_url($offer['availability']);
		} elseif (empty($offer['availability'])) {
			$offer['availability'] = 'https://schema.org/InStock';
		}
		if (isset($offer['itemCondition']) && is_string($offer['itemCondition'])) {
			$offer['itemCondition'] = $this->normalize_schema_url($offer['itemCondition']);
		}
		if (isset($offer['image'])) {
			$offer['image'] = $this->normalize_image_field($offer['image']);
		}
		return $offer;
	}

	protected function normalize_offers($offers, $url = '') {
		if (!is_array($offers)) {
			return $offers;
		}
		if (isset($offers[0]) && is_array($offers[0])) {
			foreach ($offers as $i => $offer) {
				$offers[$i] = $this->normalize_offer($offer, $url);
			}
			return $offers;
		}
		if (isset($offers['@type']) && strpos((string)$offers['@type'], 'AggregateOffer') !== false) {
			if (isset($offers['url']) && is_string($offers['url'])) {
				$offers['url'] = $this->abs_url($offers['url']);
			}
			return $offers;
		}
		return $this->normalize_offer($offers, $url);
	}

	public function normalize_faq($faq) {
		$out = array();
		if (!is_array($faq)) {
			return $out;
		}
		foreach ($faq as $item) {
			if (!is_array($item)) {
				continue;
			}
			$q = isset($item['question']) ? $item['question'] : (isset($item['q']) ? $item['q'] : '');
			$a = isset($item['answer']) ? $item['answer'] : (isset($item['a']) ? $item['a'] : '');
			$q = trim(strip_tags((string)$q));
			$a = trim(strip_tags((string)$a));
			if ($q === '' || $a === '') {
				continue;
			}
			$out[] = array('question' => $q, 'answer' => $a);
		}
		return $out;
	}

	public function faq_node($faq, $context = array()) {
		$items = $this->normalize_faq($faq);
		if (!count($items)) {
			return null;
		}
		$url = isset($context['url']) ? $this->abs_url($context['url']) : '';
		$node = array(
			'@type' => 'FAQPage',
			'name' => !empty($context['title']) ? trim(strip_tags((string)$context['title'])) : 'FAQ',
			'inLanguage' => defined('SITE_LANG') ? SITE_LANG : $this->value('language', 'ru'),
			'mainEntity' => array(),
		);
		if ($url !== '') {
			$node['@id'] = $url . '#faq';
		}
		foreach ($items as $item) {
			$node['mainEntity'][] = array(
				'@type' => 'Question',
				'name' => $item['question'],
				'acceptedAnswer' => array('@type' => 'Answer', 'text' => $item['answer']),
			);
		}
		return $node;
	}

	public function faq_html($faq, $heading = 'Частые вопросы') {
		$items = $this->normalize_faq($faq);
		if (!count($items)) {
			return '';
		}
		$html = '<section class="faq" aria-labelledby="faq-heading">' . "\n";
		$html .= '<h2 id="faq-heading">' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</h2>' . "\n";
		foreach ($items as $item) {
			$q = htmlspecialchars($item['question'], ENT_QUOTES, 'UTF-8');
			$a = htmlspecialchars($item['answer'], ENT_QUOTES, 'UTF-8');
			$a = preg_replace('/\r\n|\r|\n/', '<br>', $a);
			$html .= '<div class="faq-item">' . "\n";
			$html .= '<h3>' . $q . '</h3>' . "\n";
			$html .= '<div class="faq-answer">' . $a . '</div>' . "\n";
			$html .= '</div>' . "\n";
		}
		$html .= '</section>' . "\n";
		return $html;
	}

	public function build_page_node($type, $data = array(), $context = array()) {
		$type = trim((string)$type);
		if ($type === '' || $type === 'none') {
			return null;
		}
		if (!in_array($type, $this->page_schema_types(), true)) {
			$type = 'WebPage';
		}
		$data = is_array($data) ? $data : array();
		if ($type === 'FAQPage') {
			return isset($data['faq']) ? $this->faq_node($data['faq'], $context) : null;
		}
		$url = isset($context['url']) ? $this->abs_url($context['url']) : '';
		$title = isset($context['title']) ? trim(strip_tags((string)$context['title'])) : '';
		$description = isset($context['description']) ? trim(strip_tags((string)$context['description'])) : '';
		$image = isset($context['image']) && trim((string)$context['image']) !== '' ? $this->normalize_image_field($context['image']) : '';
		$lang = defined('SITE_LANG') ? SITE_LANG : $this->value('language', 'ru');
		$article_types = array('Article', 'NewsArticle', 'BlogPosting');
		$node = array('@type' => $type);
		if ($url !== '') {
			$node['@id'] = $url . '#' . strtolower($type);
		}
		if (in_array($type, $article_types, true)) {
			$headline = isset($data['headline']) ? trim(strip_tags((string)$data['headline'])) : (isset($data['name']) ? trim(strip_tags((string)$data['name'])) : $title);
			if ($headline !== '') {
				$node['headline'] = $headline;
				$node['name'] = $headline;
			}
			if (empty($data['datePublished'])) {
				$node['datePublished'] = isset($context['published_time']) ? $context['published_time'] : '';
			}
			if (empty($data['dateModified'])) {
				$node['dateModified'] = isset($context['modified_time']) ? $context['modified_time'] : (isset($context['published_time']) ? $context['published_time'] : '');
			}
		} else {
			$name = isset($data['name']) ? trim(strip_tags((string)$data['name'])) : $title;
			if ($name !== '') {
				$node['name'] = $name;
			}
		}
		if ($url !== '') {
			$node['url'] = $url;
		}
		if ($description !== '' && empty($data['description'])) {
			$node['description'] = $description;
		}
		if ($image !== '' && !isset($data['image'])) {
			$node['image'] = $image;
		}
		if ($lang !== '') {
			$node['inLanguage'] = $lang;
		}
		$node['isPartOf'] = array('@id' => $this->website_id());

		$skip = array('@context', '@type', '@id', 'faq', 'isPartOf');
		foreach ($data as $key => $value) {
			if (in_array($key, $skip, true)) {
				continue;
			}
			if ($value === '' || $value === null) {
				continue;
			}
			if (is_array($value) && !count($value)) {
				continue;
			}
			if ($key === 'image' || $key === 'logo' || $key === 'photo') {
				$node[$key] = $this->normalize_image_field($value);
				continue;
			}
			if ($key === 'offers') {
				$node['offers'] = $this->normalize_offers($value, $url);
				continue;
			}
			if ($key === 'brand' && is_string($value)) {
				$node['brand'] = array('@type' => 'Brand', 'name' => $value);
				continue;
			}
			if ($key === 'author' && is_string($value)) {
				$node['author'] = array('@type' => 'Person', 'name' => $value);
				continue;
			}
			if ($key === 'availability' || $key === 'itemCondition') {
				$node[$key] = $this->normalize_schema_url($value);
				continue;
			}
			$node[$key] = $value;
		}
		foreach (array('datePublished', 'dateModified') as $date_key) {
			if (isset($node[$date_key]) && $node[$date_key] === '') {
				unset($node[$date_key]);
			}
		}
		return $node;
	}
	public function render_json_ld($nodes) {
		$graph = array();
		$seen = array();
		foreach ((array)$nodes as $node) {
			if (!is_array($node) || !count($node)) {
				continue;
			}
			$items = isset($node['@graph']) && is_array($node['@graph']) ? $node['@graph'] : array($node);
			foreach ($items as $item) {
				if (!is_array($item) || !count($item)) {
					continue;
				}
				if (!empty($item['@id'])) {
					$id = (string)$item['@id'];
					if (isset($seen[$id])) {
						continue;
					}
					$seen[$id] = true;
				}
				$graph[] = $item;
			}
		}
		if (!count($graph)) {
			return '';
		}
		$data = array('@context' => 'https://schema.org', '@graph' => $graph);
		$json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
		if ($json === false) {
			return '';
		}
		return '<script type="application/ld+json">' . $json . '</script>';
	}

	/**
	 * @param array $data description, keywords, robots, canonical, title, site_name, locale, type,
	 *                    image, image_alt, image_width, image_height, image_type,
	 *                    published_time, modified_time, article_author, article_section, article_tags,
	 *                    twitter_site, twitter_creator, verification, price_amount, price_currency,
	 *                    availability, condition, url
	 */
	public function render_meta($data = array()) {
		$esc = function ($value) {
			return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
		};
		$lines = array();

		if (!empty($data['description'])) {
			$lines[] = '<meta name="description" content="' . $esc($data['description']) . '">';
		}
		if (!empty($data['keywords'])) {
			$lines[] = '<meta name="keywords" content="' . $esc($data['keywords']) . '">';
		}
		if (!empty($data['robots'])) {
			$lines[] = '<meta name="robots" content="' . $esc($data['robots']) . '">';
		}
		if (!empty($data['canonical'])) {
			$lines[] = '<link rel="canonical" href="' . $esc($data['canonical']) . '">';
		}

		$type = !empty($data['type']) ? (string)$data['type'] : 'website';
		$url = !empty($data['url']) ? (string)$data['url'] : (!empty($data['canonical']) ? (string)$data['canonical'] : '');

		$og = array();
		$og['og:locale'] = !empty($data['locale']) ? $data['locale'] : 'ru_RU';
		$og['og:type'] = $type;
		if (!empty($data['site_name'])) {
			$og['og:site_name'] = $data['site_name'];
		}
		if (!empty($data['title'])) {
			$og['og:title'] = $data['title'];
		}
		if (!empty($data['description'])) {
			$og['og:description'] = $data['description'];
		}
		if ($url !== '') {
			$og['og:url'] = $url;
		}
		if (!empty($data['image'])) {
			$og['og:image'] = $data['image'];
			if (!empty($data['image_width'])) {
				$og['og:image:width'] = (string)(int)$data['image_width'];
			}
			if (!empty($data['image_height'])) {
				$og['og:image:height'] = (string)(int)$data['image_height'];
			}
			if (!empty($data['image_type'])) {
				$og['og:image:type'] = $data['image_type'];
			}
			if (!empty($data['image_alt'])) {
				$og['og:image:alt'] = $data['image_alt'];
			}
		}
		foreach ($og as $property => $content) {
			$lines[] = '<meta property="' . $esc($property) . '" content="' . $esc($content) . '">';
		}

		if ($type === 'article' || $type === 'news') {
			if (!empty($data['published_time'])) {
				$lines[] = '<meta property="article:published_time" content="' . $esc($data['published_time']) . '">';
			}
			if (!empty($data['modified_time'])) {
				$lines[] = '<meta property="article:modified_time" content="' . $esc($data['modified_time']) . '">';
			}
			if (!empty($data['article_author'])) {
				$lines[] = '<meta property="article:author" content="' . $esc($data['article_author']) . '">';
			}
			if (!empty($data['article_section'])) {
				$lines[] = '<meta property="article:section" content="' . $esc($data['article_section']) . '">';
			}
			if (!empty($data['article_tags'])) {
				$tags = is_array($data['article_tags']) ? $data['article_tags'] : explode(',', (string)$data['article_tags']);
				foreach ($tags as $tag) {
					$tag = trim((string)$tag);
					if ($tag !== '') {
						$lines[] = '<meta property="article:tag" content="' . $esc($tag) . '">';
					}
				}
			}
		}

		if ($type === 'product') {
			if (!empty($data['price_amount'])) {
				$lines[] = '<meta property="product:price:amount" content="' . $esc($data['price_amount']) . '">';
			}
			if (!empty($data['price_currency'])) {
				$lines[] = '<meta property="product:price:currency" content="' . $esc($data['price_currency']) . '">';
			}
			if (!empty($data['availability'])) {
				$lines[] = '<meta property="product:availability" content="' . $esc($data['availability']) . '">';
			}
			if (!empty($data['condition'])) {
				$lines[] = '<meta property="product:condition" content="' . $esc($data['condition']) . '">';
			}
		}

		$card = !empty($data['image']) ? 'summary_large_image' : 'summary';
		$twitter = array('twitter:card' => $card);
		if (!empty($data['title'])) {
			$twitter['twitter:title'] = $data['title'];
		}
		if (!empty($data['description'])) {
			$twitter['twitter:description'] = $data['description'];
		}
		if (!empty($data['image'])) {
			$twitter['twitter:image'] = $data['image'];
			if (!empty($data['image_alt'])) {
				$twitter['twitter:image:alt'] = $data['image_alt'];
			}
		}
		if (!empty($data['twitter_site'])) {
			$twitter['twitter:site'] = $data['twitter_site'];
		}
		if (!empty($data['twitter_creator'])) {
			$twitter['twitter:creator'] = $data['twitter_creator'];
		}
		foreach ($twitter as $name => $content) {
			$lines[] = '<meta name="' . $esc($name) . '" content="' . $esc($content) . '">';
		}

		if (!empty($data['verification']) && is_array($data['verification'])) {
			foreach ($data['verification'] as $name => $content) {
				if (trim((string)$content) !== '') {
					$lines[] = '<meta name="' . $esc($name) . '" content="' . $esc($content) . '">';
				}
			}
		}

		return implode("\n\t\t", $lines);
	}
}
