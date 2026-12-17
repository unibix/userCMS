<?php
/*
 * sitemap_xml — модель компонента.
 *
 * Генерирует физические файлы карты в корне сайта (ROOT_DIR):
 *   - sitemap.xml        — страницы сайта (<urlset>, <loc> + <lastmod>)
 *   - sitemap_feeds.xml  — фиды/карты компонентов (<sitemapindex>), создаётся только если фиды есть
 * и проверяет/добавляет ссылки Sitemap: в robots.txt.
 *
 * Генерация выполняется только из админки компонента (back_end) и через MCP-инструмент
 * sitemap_generate. Публичный запрос /sitemap2.xml больше не генерирует карту и отдаёт 404.
 */

class model_component_core_sitemap_xml {

	public $dbh;
	public $root_dir;
	public $site_url;

	/**
	 * @param PDO|object $dbh
	 * @param string|null $site_url явный URL сайта (нужен при вызове из MCP без SITE_URL)
	 */
	function __construct($dbh, $site_url = null){
		$this->dbh = $dbh;
		$this->root_dir = defined('ROOT_DIR') ? ROOT_DIR : (defined('MCP_ROOT_DIR') ? MCP_ROOT_DIR : dirname(__DIR__, 4));
		if ($site_url !== null && $site_url !== '') {
			$this->site_url = rtrim((string)$site_url, '/');
		} elseif (defined('SITE_URL')) {
			$this->site_url = rtrim(SITE_URL, '/');
		} elseif (isset($_SERVER['HTTP_HOST'])) {
			$this->site_url = 'http://' . $_SERVER['HTTP_HOST'];
		} else {
			$this->site_url = '';
		}
	}

	/* ---------- страницы сайта ---------- */

	/**
	 * Дерево страниц из main: url + lastmod (unix timestamp).
	 * Исключает служебные имена карт и старую точку входа sitemap_xml,
	 * чтобы карта не ссылалась сама на себя.
	 */
	public function get_pages($parent_id = 0, $parent_url = '/', $level = 0){
		$retval = array();
		$base = rtrim($this->site_url, '/');

		$sql = "SELECT * FROM main
				WHERE parent_id = '" . (int)$parent_id . "'
					AND component != 'sitemap_xml'
					AND url NOT IN ('sitemap.xml', 'sitemap2.xml', 'sitemap_feeds.xml', 'sitemap-feeds.xml', 'sitemap-feeds')
					AND url NOT LIKE 'sitemap-feeds-%'
				ORDER BY id ASC";

		$results = $this->dbh->query($sql);

		foreach($results as $result){
			$lastmod = !empty($result['date_edit']) ? $result['date_edit'] : $result['date_add'];
			if ($result['url'] != '/') {
				$retval[] = array(
					'url'     => $base . $parent_url . $result['url'],
					'lastmod' => $lastmod,
				);
				$children = $this->get_pages($result['id'], $parent_url . $result['url'] . '/', $level + 1);
				if (!empty($children)) {
					$retval = array_merge($retval, $children);
				}
			} else {
				$retval[] = array('url' => $base, 'lastmod' => $lastmod);
			}
		}

		return $retval;
	}

	/**
	 * Фиды/карты компонентов для sitemap_feeds.xml:
	 * 1) константа SITEMAP_FEEDS (массив URL) — задаётся в mcp.php/config при необходимости;
	 * 2) точки входа компонентов (main.component != 'pages') — разделы вроде /news/, /gallery/.
	 * Если фидов нет — sitemap_feeds.xml удаляется, а ссылка в robots.txt не добавляется.
	 */
	public function get_feeds(){
		$feeds = array();
		$base = rtrim($this->site_url, '/');

		if (defined('SITEMAP_FEEDS') && is_array(SITEMAP_FEEDS)) {
			foreach (SITEMAP_FEEDS as $f) {
				$u = (string) $f;
				if ($u !== '' && !in_array($u, $feeds, true)) $feeds[] = $u;
			}
		}

		$rows = $this->dbh->query("SELECT url, date_edit, date_add FROM main
			WHERE component != 'pages'
				AND component != 'sitemap_xml'
				AND url != ''
				AND url != '/'
				AND url NOT IN ('sitemap.xml', 'sitemap2.xml', 'sitemap_feeds.xml', 'sitemap-feeds.xml', 'sitemap-feeds')
				AND url NOT LIKE 'sitemap-feeds-%'
			ORDER BY id ASC");
		foreach ($rows as $row) {
			$u = $base . '/' . $row['url'];
			$exists = false;
			foreach ($feeds as $f) {
				$fu = is_array($f) ? (string)$f['url'] : (string)$f;
				if ($fu === $u) { $exists = true; break; }
			}
			if (!$exists) {
				$feeds[] = array('url' => $u, 'lastmod' => (!empty($row['date_edit']) ? $row['date_edit'] : $row['date_add']));
			}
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

	/* ---------- предпросмотр и генерация ---------- */

	/**
	 * Предпросмотр XML без записи файлов (используется MCP sitemap_get).
	 */
	public function preview(){
		$pages = $this->get_pages();
		$feeds = $this->get_feeds();
		return array(
			'pages' => $pages,
			'feeds' => $feeds,
			'sitemap_xml' => $this->build_sitemap_xml($pages),
			'feeds_xml' => !empty($feeds) ? $this->build_feeds_xml($feeds) : '',
		);
	}

	/**
	 * Пишет sitemap.xml и (если есть фиды) sitemap_feeds.xml в корень сайта,
	 * затем проверяет/вписывает ссылки Sitemap: в robots.txt.
	 * Возвращает отчёт для админки/журнала/MCP.
	 */
	public function generate(){
		$result = array(
			'sitemap' => array('file' => 'sitemap.xml', 'written' => false, 'count' => 0, 'error' => ''),
			'feeds'   => array('file' => 'sitemap_feeds.xml', 'written' => false, 'removed' => false, 'count' => 0, 'error' => ''),
			'robots'  => array('updated' => false, 'error' => ''),
			'site_url' => $this->site_url,
			'root_dir' => $this->root_dir,
		);

		$pages = $this->get_pages();
		$xml = $this->build_sitemap_xml($pages);
		$result['sitemap']['count'] = count($pages);
		$result['sitemap']['written'] = $this->write_file('sitemap.xml', $xml);
		if (!$result['sitemap']['written']) $result['sitemap']['error'] = 'Нет прав на запись в корень сайта';

		$feeds = $this->get_feeds();
		$feeds_written = false;
		if (!empty($feeds)) {
			$feeds_file = 'sitemap_feeds.xml';
			$fx = $this->build_feeds_xml($feeds);
			$result['feeds']['file'] = $feeds_file;
			$result['feeds']['count'] = count($feeds);
			$result['feeds']['written'] = $this->write_file($feeds_file, $fx);
			$feeds_written = $result['feeds']['written'];
			if (!$result['feeds']['written']) $result['feeds']['error'] = 'Нет прав на запись в корень сайта';
		} else {
			// Фидов нет — убираем устаревший файл, чтобы он не оставался доступным.
			$stale = $this->root_dir . '/sitemap_feeds.xml';
			if (file_exists($stale)) {
				if (@unlink($stale)) {
					$result['feeds']['removed'] = true;
				} else {
					$result['feeds']['error'] = 'Не удалось удалить устаревший sitemap_feeds.xml';
				}
			}
		}

		$result['robots'] = $this->ensure_robots_sitemap($feeds, $feeds_written);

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
		if (!is_dir($dir)) return false;
		$tmp = $dir . '/.' . $name . '.tmp';
		if (@file_put_contents($tmp, $content, LOCK_EX) === false) return false;
		if (!@rename($tmp, $path)) { @unlink($tmp); return false; }
		return true;
	}

	/**
	 * Проверяет robots.txt в корне сайта:
	 * - оставляет все строки, кроме начинающихся с "Sitemap:" (и закомментированных "#Sitemap:");
	 * - дописывает актуальные Sitemap: <site_url>/sitemap.xml и, если sitemap_feeds.xml записан,
	 *   Sitemap: <site_url>/sitemap_feeds.xml.
	 * Если файла нет — создаёт его с шапкой User-agent: * и ссылками.
	 * Возвращает ['updated' => bool, 'error' => string].
	 */
	protected function ensure_robots_sitemap(array $feeds, $feeds_written = null){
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

		$add_feeds = ($feeds_written === null) ? !empty($feeds) : (bool)$feeds_written;
		$sitemap_url = rtrim($this->site_url, '/') . '/sitemap.xml';
		$add = array('Sitemap: ' . $sitemap_url);
		if ($add_feeds) {
			$feeds_url = rtrim($this->site_url, '/') . '/sitemap_feeds.xml';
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

		// Не полагаемся на is_writable(): на Windows он может вернуть false для доступного файла.
		// Пробуем записать и сообщаем об ошибке, только если запись действительно не удалась.
		$out['updated'] = (@file_put_contents($robots_path, $final, LOCK_EX) !== false);
		if (!$out['updated']) {
			$out['error'] = (file_exists($robots_path) && !is_writable($robots_path))
				? 'robots.txt не доступен для записи'
				: 'Не удалось записать robots.txt';
		}
		return $out;
	}

	/**
	 * Состояние файлов для админки: sitemap.xml и sitemap_feeds.xml в корне сайта.
	 */
	public function get_files_status(){
		$status = array();
		foreach (array('sitemap.xml', 'sitemap_feeds.xml') as $name) {
			$path = $this->root_dir . '/' . $name;
			$exists = is_file($path);
			$status[$name] = array(
				'file' => $name,
				'exists' => $exists,
				'size' => $exists ? filesize($path) : 0,
				'mtime' => $exists ? filemtime($path) : 0,
			);
		}
		return $status;
	}
}
