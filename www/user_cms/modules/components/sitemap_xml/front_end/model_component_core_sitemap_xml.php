<?php
/*
 * sitemap_xml — модель компонента.
 *
 * Генерирует физические файлы карты в корне сайта (ROOT_DIR):
 *   - sitemap.xml              — страницы сайта (<urlset>, <loc> + <lastmod>)
 *   - sitemap-feeds-<дата>.xml — фиды/карты компонентов (<sitemapindex>), создаётся только если фиды есть
 * и проверяет/добавляет ссылки Sitemap: в robots.txt.
 *
 * Обращение к компоненту больше НЕ отдаёт XML на лету — только пишет файлы.
 */

class model_component_core_sitemap_xml {

	public $dbh;
	public $root_dir;
	public $site_url;

	function __construct($dbh){
		$this->dbh = $dbh;
		$this->root_dir = defined('ROOT_DIR') ? ROOT_DIR : (defined('MCP_ROOT_DIR') ? MCP_ROOT_DIR : dirname(__DIR__, 4));
		$this->site_url = defined('SITE_URL') ? SITE_URL : (isset($_SERVER['HTTP_HOST']) ? 'http://' . $_SERVER['HTTP_HOST'] : '');
	}

	/* ---------- страницы сайта ---------- */

	/**
	 * Дерево страниц из main: url + lastmod (unix timestamp).
	 * Исключает служебные имена карт, чтобы карта не ссылалась сама на себя.
	 */
	public function get_pages($parent_id = 0, $parent_url = '/', $level = 0){
		static $retval = array();
		if ($parent_id == 0) $retval = array();

		$sql = "SELECT * FROM main
				WHERE parent_id = '" . (int)$parent_id . "'
					AND url NOT IN ('sitemap.xml', 'sitemap2.xml', 'sitemap-feeds.xml', 'sitemap-feeds')
				ORDER BY id ASC";

		$results = $this->dbh->query($sql);

		foreach($results as $result){
			$lastmod = !empty($result['date_edit']) ? $result['date_edit'] : $result['date_add'];
			if ($result['url'] != '/') {
				$retval[] = array(
					'url'     => SITE_URL . $parent_url . $result['url'],
					'lastmod' => $lastmod,
				);
				$this->get_pages($result['id'], $parent_url . $result['url'] . '/', $level + 1);
			} else {
				$retval[] = array('url' => SITE_URL, 'lastmod' => $lastmod);
			}
		}

		return $retval;
	}

	/**
	 * Фиды/карты компонентов для sitemap-feeds-<дата>.xml:
	 * 1) константа SITEMAP_FEEDS (массив URL) — задаётся в mcp.php/config при необходимости;
	 * 2) точки входа компонентов (main.component != 'pages') — разделы вроде /news/, /gallery/.
	 * Если фидов нет — sitemap-feeds.xml не создаётся и ссылка в robots.txt не добавляется.
	 */
	public function get_feeds(){
		$feeds = array();

		if (defined('SITEMAP_FEEDS') && is_array(SITEMAP_FEEDS)) {
			foreach (SITEMAP_FEEDS as $f) {
				$u = (string) $f;
				if ($u !== '' && !in_array($u, $feeds, true)) $feeds[] = $u;
			}
		}

		$rows = $this->dbh->query("SELECT url, date_edit, date_add FROM main WHERE component != 'pages' AND url != '' AND url != '/' ORDER BY id ASC");
		foreach ($rows as $row) {
			$u = SITE_URL . '/' . $row['url'];
			if (!in_array($u, $feeds, true)) $feeds[] = array('url' => $u, 'lastmod' => (!empty($row['date_edit']) ? $row['date_edit'] : $row['date_add']));
		}

		// нормализуем: строки превращаем в массив url+lastmod
		$out = array();
		foreach ($feeds as $f) {
			if (is_string($f)) $out[] = array('url' => $f, 'lastmod' => 0);
			elseif (is_array($f)) $out[] = $f;
		}
		return $out;
	}

	public function lastmod_w3c($ts){
		$ts = (int)$ts;
		if ($ts <= 0) return '';
		return date('c', $ts);
	}

	/* ---------- генерация ---------- */

	/**
	 * Пишет sitemap.xml и (если есть фиды) sitemap-feeds-<дата>.xml в корень сайта,
	 * затем проверяет/вписывает ссылки Sitemap: в robots.txt.
	 * Возвращает отчёт для админки/журнала.
	 */
	public function generate(){
		$result = array(
			'sitemap' => array('file' => 'sitemap.xml', 'written' => false, 'count' => 0, 'error' => ''),
			'feeds'   => array('file' => '', 'written' => false, 'count' => 0, 'error' => ''),
			'robots'  => array('updated' => false, 'error' => ''),
		);

		$pages = $this->get_pages();
		$xml = $this->build_sitemap_xml($pages);
		$result['sitemap']['count'] = count($pages);
		$result['sitemap']['written'] = $this->write_file('sitemap.xml', $xml);
		if (!$result['sitemap']['written']) $result['sitemap']['error'] = 'Нет прав на запись в корень сайта';

		$feeds = $this->get_feeds();
		if (!empty($feeds)) {
			$feeds_file = 'sitemap-feeds-' . date('Y-m-d') . '.xml';
			$fx = $this->build_feeds_xml($feeds);
			$result['feeds']['file'] = $feeds_file;
			$result['feeds']['count'] = count($feeds);
			$result['feeds']['written'] = $this->write_file($feeds_file, $fx);
			if (!$result['feeds']['written']) $result['feeds']['error'] = 'Нет прав на запись в корень сайта';
		}

		$result['robots'] = $this->ensure_robots_sitemap($feeds);

		return $result;
	}

	protected function build_sitemap_xml(array $pages){
		$dom = new DOMDocument('1.0', 'UTF-8');
		$dom->formatOutput = true;
		$urlset = $dom->createElement('urlset');
		$urlset->setAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
		$urlset->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
		$urlset->setAttribute('xsi:schemaLocation', 'http://www.sitemaps.org/schemas/sitemap/0.9 http://www.sitemaps.org/schemas/sitemap/0.9/sitemap.xsd');
		$dom->appendChild($urlset);

		$seen = array();
		foreach ($pages as $p) {
			$loc = (string)$p['url'];
			if (isset($seen[$loc])) continue;
			$seen[$loc] = true;
			$url = $dom->createElement('url');
			$locEl = $dom->createElement('loc', $loc);
			$url->appendChild($locEl);
			$lm = $this->lastmod_w3c(isset($p['lastmod']) ? $p['lastmod'] : 0);
			if ($lm !== '') {
				$lmEl = $dom->createElement('lastmod', $lm);
				$url->appendChild($lmEl);
			}
			$urlset->appendChild($url);
		}

		return $dom->saveXML();
	}

	protected function build_feeds_xml(array $feeds){
		$dom = new DOMDocument('1.0', 'UTF-8');
		$dom->formatOutput = true;
		$sm = $dom->createElement('sitemapindex');
		$sm->setAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
		$dom->appendChild($sm);

		$seen = array();
		foreach ($feeds as $f) {
			$loc = is_array($f) ? (string)$f['url'] : (string)$f;
			if ($loc === '' || isset($seen[$loc])) continue;
			$seen[$loc] = true;
			$s = $dom->createElement('sitemap');
			$s->appendChild($dom->createElement('loc', $loc));
			$lm = is_array($f) ? $this->lastmod_w3c(isset($f['lastmod']) ? $f['lastmod'] : 0) : '';
			if ($lm !== '') $s->appendChild($dom->createElement('lastmod', $lm));
			$sm->appendChild($s);
		}

		return $dom->saveXML();
	}

	protected function write_file($name, $content){
		$path = $this->root_dir . '/' . $name;
		$dir = dirname($path);
		if (!is_dir($dir) || !is_writable($dir)) return false;
		$tmp = $dir . '/.' . $name . '.tmp';
		if (file_put_contents($tmp, $content, LOCK_EX) === false) return false;
		return @rename($tmp, $path);
	}

	/**
	 * Проверяет robots.txt в корне сайта:
	 * - оставляет все строки, кроме начинающихся с "Sitemap:" (и закомментированных "#Sitemap:");
	 * - дописывает актуальные Sitemap: <site_url>/sitemap.xml и, если есть фиды, Sitemap: <site_url>/sitemap-feeds-<дата>.xml.
	 * Если файла нет — создаёт его с шапкой User-agent: * и ссылками.
	 * Возвращает ['updated' => bool, 'error' => string].
	 */
	protected function ensure_robots_sitemap(array $feeds){
		$robots_path = $this->root_dir . '/robots.txt';
		$out = array('updated' => false, 'error' => '');

		$current = '';
		if (file_exists($robots_path)) {
			$current = @file_get_contents($robots_path);
			if ($current === false) {
				$out['error'] = 'robots.txt существует, но не читается';
				return $out;
			}
		}

		$lines = $current === '' ? array() : preg_split('/\R/', $current);
		$kept = array();
		foreach ($lines as $line) {
			$trim = ltrim($line);
			if (strncmp($trim, 'Sitemap:', 8) === 0) continue;      // активная строка — заменим
			if (strncmp($trim, '#Sitemap:', 9) === 0) continue;    // закомментированная — заменим
			$kept[] = $line;
		}

		$sitemap_url = rtrim($this->site_url, '/') . '/sitemap.xml';
		$add = array('Sitemap: ' . $sitemap_url);
		if (!empty($feeds)) {
			$feeds_url = rtrim($this->site_url, '/') . '/sitemap-feeds-' . date('Y-m-d') . '.xml';
			$add[] = 'Sitemap: ' . $feeds_url;
		}

		if (empty($kept) && $current === '') {
			array_unshift($add, 'User-agent: *', '');
		}

		$final = implode("\n", array_merge($kept, $add));
		if (substr($final, -1) !== "\n") $final .= "\n";

		if ($final === $current) {
			$out['updated'] = true; // уже актуально — перезапись не нужна
			return $out;
		}

		if (!is_writable($robots_path) && file_exists($robots_path)) {
			$out['error'] = 'robots.txt не доступен для записи';
			return $out;
		}
		$out['updated'] = (@file_put_contents($robots_path, $final, LOCK_EX) !== false);
		if (!$out['updated']) $out['error'] = 'Не удалось записать robots.txt';
		return $out;
	}
}