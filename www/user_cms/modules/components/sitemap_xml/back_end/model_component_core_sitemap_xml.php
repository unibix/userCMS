<?php
/*
 * sitemap_xml — модель компонента.
 *
 * Генерирует физические файлы в корне сайта (ROOT_DIR):
 *   - sitemap.xml        — страницы сайта (main)
 *   - sitemap_news.xml   — новости и категории (Google News-разметка для свежих новостей)
 *   - sitemap_blog.xml   — статьи, категории, теги, авторы и серии блога
 *   - rss_news.xml       — RSS новостей
 *   - rss_blog.xml       — RSS блога
 *   - sitemap_feeds.xml  — индекс XML-карт (sitemapindex)
 * и проверяет/добавляет ссылки Sitemap: в robots.txt.
 *
 * Генерация выполняется только из админки компонента (back_end) и через MCP-инструмент
 * sitemap_generate.
 */

class model_component_core_sitemap_xml {

	public $dbh;
	public $root_dir;
	public $site_url;
	public $config_site_name = '';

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
		// В MCP константа SITE_NAME не определена: читаем название из config.ini,
		// иначе в news:name и RSS попадает технический host (127.0.0.1).
		$configFile = rtrim((string)$this->root_dir, '/\\') . '/config.ini';
		if (is_file($configFile)) {
			$config = @parse_ini_file($configFile, false);
			if (is_array($config) && isset($config['site_name'])) {
				$this->config_site_name = trim((string)$config['site_name']);
			}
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
					AND url NOT IN ('sitemap.xml', 'sitemap2.xml', 'sitemap_feeds.xml', 'sitemap-feeds.xml', 'sitemap-feeds',
						'sitemap_news.xml', 'sitemap_blog.xml', 'rss_news.xml', 'rss_blog.xml')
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

	/* ---------- новости и блог ---------- */

	/**
	 * Точка входа компонента из main (например, /news).
	 */
	protected function component_base($component, $fallback){
		$stmt = $this->dbh->prepare("SELECT url FROM main WHERE component = ? AND url != '' ORDER BY id ASC LIMIT 1");
		$stmt->execute(array((string)$component));
		$row = $stmt->fetch(PDO::FETCH_ASSOC);
		if (!$row || trim((string)$row['url']) === '') {
			return '/' . trim($fallback, '/');
		}
		return '/' . trim((string)$row['url'], '/');
	}

	protected function table_exists($name){
		try {
			$stmt = $this->dbh->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ?");
			$stmt->execute(array((string)$name));
			return (bool)$stmt->fetchColumn();
		} catch (Exception $e) {
			return false;
		}
	}

	/**
	 * Все строки SELECT-запроса независимо от типа $dbh:
	 * DB (CMS) возвращает из query() массив строк, PDO (MCP) — PDOStatement.
	 */
	protected function fetch_all($sql){
		$result = $this->dbh->query($sql);
		if (is_array($result)) return $result;
		if ($result instanceof PDOStatement) return $result->fetchAll(PDO::FETCH_ASSOC);
		return array();
	}

	/**
	 * Пути для дерева записей (категории/новости/категории блога).
	 * Возвращает map: id => относительный путь от корня компонента.
	 */
	protected function build_relative_paths(array $rows, $id_key = 'id', $parent_key = 'parent_id', $slug_key = 'url'){
		$map = array();
		foreach ($rows as $row) {
			$map[(int)$row[$id_key]] = (string)$row[$slug_key];
		}
		$paths = array();
		foreach ($rows as $row) {
			$id = (int)$row[$id_key];
			$parts = array();
			$cursor = $id;
			$guard = 0;
			while ($cursor > 0 && isset($map[$cursor]) && $guard < 100) {
				array_unshift($parts, $map[$cursor]);
				$parent = 0;
				foreach ($rows as $r) {
					if ((int)$r[$id_key] === $cursor) {
						$parent = isset($r[$parent_key]) ? (int)$r[$parent_key] : 0;
						break;
					}
				}
				$cursor = $parent;
				$guard++;
			}
			$paths[$id] = implode('/', array_filter($parts, function($p){ return $p !== ''; }));
		}
		return $paths;
	}

	public function get_news_entries(){
		if (!$this->table_exists('news')) return array();
		$rows = $this->fetch_all("SELECT id, parent_id, url, header, title, is_category, date_publish, date_create, date_edit FROM news ORDER BY id ASC");
		if (empty($rows)) return array();
		$base = $this->component_base('news', 'news');
		$rel = $this->build_relative_paths($rows);
		$now = time();
		$entries = array();
		foreach ($rows as $row) {
			$id = (int)$row['id'];
			if (empty($row['url']) || !isset($rel[$id]) || $rel[$id] === '') continue;
			$isArticle = empty($row['is_category']);
			$published = isset($row['date_publish']) ? (int)$row['date_publish'] : 0;
			if ($isArticle && ($published <= 0 || $published > $now)) continue;
			$lastmod = !empty($row['date_edit']) ? (int)$row['date_edit'] : (!empty($row['date_create']) ? (int)$row['date_create'] : $published);
			$title = trim((string)$row['header']);
			if ($title === '') $title = trim((string)$row['title']);
			$entries[] = array(
				'url' => rtrim($this->site_url, '/') . $base . '/' . $rel[$id],
				'lastmod' => $lastmod,
				'title' => $title,
				'description' => trim((string)$row['title']) !== $title ? trim((string)$row['title']) : '',
				'published' => $published,
				'is_article' => $isArticle,
				'type' => $isArticle ? 'article' : 'category',
			);
		}
		return $entries;
	}

	public function get_blog_entries(){
		if (!$this->table_exists('blog_posts')) return array();
		$base = $this->component_base('blog', 'blog');
		$now = time();
		$entries = array();
		$posts = $this->fetch_all("SELECT id, slug, title, excerpt, category_id, status, published_at, updated_at, created_at FROM blog_posts WHERE status = 'published' ORDER BY published_at DESC, id DESC");
		$cats = array();
		if ($this->table_exists('blog_categories')) {
			$cats = $this->fetch_all("SELECT id, parent_id, slug, name, updated_at, created_at FROM blog_categories ORDER BY id ASC");
		}
		$catRows = array();
		foreach ($cats as $c) {
			$catRows[] = array('id' => $c['id'], 'parent_id' => $c['parent_id'], 'url' => $c['slug']);
		}
		$catPath = $this->build_relative_paths($catRows);
		$catParent = array();
		$postCounts = array();
		foreach ($cats as $c) {
			$catParent[(int)$c['id']] = (int)$c['parent_id'];
			$postCounts[(int)$c['id']] = 0;
		}
		// Страница категории включает статьи всех дочерних категорий,
		// поэтому пустые категории и ветки не попадают в sitemap.
		foreach ($posts as $post) {
			$published = (int)$post['published_at'];
			if ($published <= 0 || $published > $now) continue;
			$cid = (int)$post['category_id'];
			$seen = array();
			while ($cid > 0 && isset($catParent[$cid]) && !isset($seen[$cid])) {
				$seen[$cid] = true;
				$postCounts[$cid]++;
				$cid = $catParent[$cid];
			}
		}

		foreach ($cats as $c) {
			$id = (int)$c['id'];
			if (!isset($catPath[$id]) || $catPath[$id] === '' || $postCounts[$id] === 0) continue;
			$entries[] = array(
				'url' => rtrim($this->site_url, '/') . $base . '/' . $catPath[$id],
				'lastmod' => !empty($c['updated_at']) ? (int)$c['updated_at'] : (int)$c['created_at'],
				'title' => (string)$c['name'],
				'type' => 'category',
			);
		}

		foreach ($posts as $post) {
			$published = (int)$post['published_at'];
			if ($published <= 0 || $published > $now) continue;
			$catPart = '';
			$cid = (int)$post['category_id'];
			if ($cid > 0 && isset($catPath[$cid]) && $catPath[$cid] !== '') $catPart = '/' . $catPath[$cid];
			$slug = trim((string)$post['slug']);
			if ($slug === '') continue;
			$lastmod = !empty($post['updated_at']) ? (int)$post['updated_at'] : $published;
			$entries[] = array(
				'url' => rtrim($this->site_url, '/') . $base . $catPart . '/' . $slug,
				'lastmod' => $lastmod,
				'title' => (string)$post['title'],
				'description' => (string)$post['excerpt'],
				'published' => $published,
				'is_article' => true,
				'type' => 'article',
			);
		}

		$taxonomies = array(
			array('table' => 'blog_tags', 'prefix' => 'tag', 'title' => 'name'),
			array('table' => 'blog_authors', 'prefix' => 'author', 'title' => 'name'),
			array('table' => 'blog_series', 'prefix' => 'series', 'title' => 'title'),
		);
		foreach ($taxonomies as $tax) {
			if (!$this->table_exists($tax['table'])) continue;
			$hasUpdated = ($tax['table'] !== 'blog_tags');
			$cols = $hasUpdated ? 'updated_at, created_at' : 'created_at';
			$rows = $this->fetch_all("SELECT id, slug, {$tax['title']} AS title, {$cols} FROM {$tax['table']} ORDER BY id ASC");
			$countSql = array(
				'tag' => "SELECT COUNT(DISTINCT p.id) FROM blog_post_tags pt INNER JOIN blog_posts p ON p.id = pt.post_id WHERE pt.tag_id = ? AND p.status = 'published' AND p.published_at <= ?",
				'author' => "SELECT COUNT(*) FROM blog_posts p WHERE p.author_id = ? AND p.status = 'published' AND p.published_at <= ?",
				'series' => "SELECT COUNT(*) FROM blog_posts p WHERE p.series_id = ? AND p.status = 'published' AND p.published_at <= ?",
			);
			$countStmt = $this->dbh->prepare($countSql[$tax['prefix']]);
			foreach ($rows as $row) {
				if (trim((string)$row['slug']) === '') continue;
				// В карту не попадают пустые страницы тегов/авторов/серий.
				$countStmt->execute(array((int)$row['id'], $now));
				if ((int)$countStmt->fetchColumn() === 0) continue;
				$entries[] = array(
					'url' => rtrim($this->site_url, '/') . $base . '/' . $tax['prefix'] . '/' . $row['slug'],
					'lastmod' => !empty($row['updated_at']) ? (int)$row['updated_at'] : (int)$row['created_at'],
					'title' => (string)$row['title'],
					'type' => $tax['prefix'],
				);
			}
		}

		return $entries;
	}

	/* ---------- фиды и предпросмотр ---------- */

	/**
	 * Карты компонентов для sitemap_feeds.xml:
	 * 1) SITEMAP_FEEDS (массив URL) — задаётся в конфиге при необходимости;
	 * 2) sitemap_news.xml / sitemap_blog.xml, если для них есть записи.
	 * Если карт нет — sitemap_feeds.xml удаляется, ссылка в robots.txt не добавляется.
	 */
	public function get_feeds(){
		$feeds = array();
		$base = rtrim($this->site_url, '/');

		if (defined('SITEMAP_FEEDS') && is_array(SITEMAP_FEEDS)) {
			foreach (SITEMAP_FEEDS as $f) {
				$u = is_array($f) ? (string)$f['url'] : (string)$f;
				if ($u !== '' && !in_array($u, $feeds, true)) $feeds[] = $u;
			}
		}

		$news = $this->get_news_entries();
		if (!empty($news)) $feeds[] = $base . '/sitemap_news.xml';
		$blog = $this->get_blog_entries();
		if (!empty($blog)) $feeds[] = $base . '/sitemap_blog.xml';

		$out = array();
		foreach (array_values(array_unique($feeds)) as $u) {
			$out[] = array('url' => $u, 'lastmod' => 0);
		}
		return $out;
	}

	public function lastmod_w3c($ts){
		$ts = (int)$ts;
		if ($ts <= 0) return '';
		return date('c', $ts);
	}

	/**
	 * Предпросмотр XML без записи файлов (используется MCP sitemap_get).
	 */
	public function preview(){
		$pages = $this->get_pages();
		$news = $this->get_news_entries();
		$blog = $this->get_blog_entries();
		$feeds = $this->get_feeds();
		return array(
			'pages' => $pages,
			'news' => $news,
			'blog' => $blog,
			'feeds' => $feeds,
			'sitemap_xml' => $this->build_sitemap_xml($pages),
			'news_xml' => !empty($news) ? $this->build_sitemap_xml($news, true) : '',
			'blog_xml' => !empty($blog) ? $this->build_sitemap_xml($blog) : '',
			'rss_news' => !empty($news) ? $this->build_rss_xml('Новости', 'Последние новости сайта', $this->site_url . '/news/', $this->rss_items($news)) : '',
			'rss_blog' => !empty($blog) ? $this->build_rss_xml('Блог', 'Статьи и материалы блога', $this->site_url . '/blog/', $this->rss_items($blog)) : '',
			'feeds_xml' => !empty($feeds) ? $this->build_feeds_xml($feeds) : '',
		);
	}

	/**
	 * Пишет sitemap.xml, sitemap_news.xml, sitemap_blog.xml, RSS-ленты и индекс карт
	 * в корень сайта, затем проверяет/вписывает ссылки Sitemap: в robots.txt.
	 * Возвращает отчёт для админки/журнала/MCP.
	 */
	public function generate(){
		$result = array(
			'sitemap' => array('file' => 'sitemap.xml', 'written' => false, 'count' => 0, 'error' => ''),
			'feeds'   => array('file' => 'sitemap_feeds.xml', 'written' => false, 'removed' => false, 'count' => 0, 'error' => ''),
			'news' => array('file' => 'sitemap_news.xml', 'written' => false, 'removed' => false, 'count' => 0, 'error' => ''),
			'blog' => array('file' => 'sitemap_blog.xml', 'written' => false, 'removed' => false, 'count' => 0, 'error' => ''),
			'rss_news' => array('file' => 'rss_news.xml', 'written' => false, 'removed' => false, 'count' => 0, 'error' => ''),
			'rss_blog' => array('file' => 'rss_blog.xml', 'written' => false, 'removed' => false, 'count' => 0, 'error' => ''),
			'robots'  => array('updated' => false, 'error' => ''),
			'site_url' => $this->site_url,
			'root_dir' => $this->root_dir,
		);

		$pages = $this->get_pages();
		$xml = $this->build_sitemap_xml($pages);
		$result['sitemap']['count'] = count($pages);
		$result['sitemap']['written'] = $this->write_file('sitemap.xml', $xml);
		if (!$result['sitemap']['written']) $result['sitemap']['error'] = 'Нет прав на запись в корень сайта';

		$news = $this->get_news_entries();
		$blog = $this->get_blog_entries();
		$generated = array();
		if (!empty($news)) {
			$result['news']['count'] = count($news);
			$result['news']['written'] = $this->write_file('sitemap_news.xml', $this->build_sitemap_xml($news, true));
			if (!$result['news']['written']) $result['news']['error'] = 'Нет прав на запись в корень сайта';
			$result['rss_news']['count'] = count($news);
			$result['rss_news']['written'] = $this->write_file('rss_news.xml', $this->build_rss_xml('Новости', 'Последние новости сайта', $this->site_url . '/news/', $this->rss_items($news)));
			if (!$result['rss_news']['written']) $result['rss_news']['error'] = 'Нет прав на запись в корень сайта';
			$generated[] = 'sitemap_news.xml';
		} else {
			$this->remove_stale('sitemap_news.xml', $result['news']);
			$this->remove_stale('rss_news.xml', $result['rss_news']);
		}
		if (!empty($blog)) {
			$result['blog']['count'] = count($blog);
			$result['blog']['written'] = $this->write_file('sitemap_blog.xml', $this->build_sitemap_xml($blog));
			if (!$result['blog']['written']) $result['blog']['error'] = 'Нет прав на запись в корень сайта';
			$result['rss_blog']['count'] = count($blog);
			$result['rss_blog']['written'] = $this->write_file('rss_blog.xml', $this->build_rss_xml('Блог', 'Статьи и материалы блога', $this->site_url . '/blog/', $this->rss_items($blog)));
			if (!$result['rss_blog']['written']) $result['rss_blog']['error'] = 'Нет прав на запись в корень сайта';
			$generated[] = 'sitemap_blog.xml';
		} else {
			$this->remove_stale('sitemap_blog.xml', $result['blog']);
			$this->remove_stale('rss_blog.xml', $result['rss_blog']);
		}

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
			$this->remove_stale('sitemap_feeds.xml', $result['feeds']);
		}

		$extra = array();
		if (!empty($news)) $extra[] = 'sitemap_news.xml';
		if (!empty($blog)) $extra[] = 'sitemap_blog.xml';
		$result['robots'] = $this->ensure_robots_sitemap($feeds, $feeds_written, $extra);

		return $result;
	}

	protected function remove_stale($name, array &$info){
		$path = $this->root_dir . '/' . $name;
		if (file_exists($path)) {
			if (@unlink($path)) {
				$info['removed'] = true;
			} else {
				$info['error'] = 'Не удалось удалить устаревший ' . $name;
			}
		}
	}

	protected function build_sitemap_xml(array $pages, $news = false){
		$dom = new DOMDocument('1.0', 'UTF-8');
		$dom->formatOutput = true;
		$urlset = $dom->createElement('urlset');
		$urlset->setAttribute('xmlns', 'http://www.sitemaps.org/schemas/sitemap/0.9');
		if ($news) {
			$urlset->setAttribute('xmlns:news', 'http://www.google.com/schemas/sitemap-news/0.9');
		}
		$dom->appendChild($urlset);

		$seen = array();
		$now = time();
		foreach ($pages as $p) {
			$loc = (string)$p['url'];
			if ($loc === '' || isset($seen[$loc])) continue;
			$seen[$loc] = true;
			$url = $dom->createElement('url');
			$url->appendChild($dom->createElement('loc', $loc));
			$lm = $this->lastmod_w3c(isset($p['lastmod']) ? $p['lastmod'] : 0);
			if ($lm !== '') $url->appendChild($dom->createElement('lastmod', $lm));

			if ($news && !empty($p['is_article'])) {
				$pub = isset($p['published']) ? (int)$p['published'] : 0;
				// Google News учитывает только свежие статьи (не старше 2 суток).
				if ($pub >= ($now - 172800)) {
					$n = $dom->createElement('news:news');
					$np = $dom->createElement('news:publication');
					$np->appendChild($dom->createElement('news:name', $this->site_name()));
					$np->appendChild($dom->createElement('news:language', $this->site_language()));
					$n->appendChild($np);
					$n->appendChild($dom->createElement('news:publication_date', $this->lastmod_w3c($pub)));
					$n->appendChild($dom->createElement('news:title', (string)$p['title']));
					$url->appendChild($n);
				}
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

	protected function site_name(){
		if (defined('SITE_NAME') && SITE_NAME !== '') return (string)SITE_NAME;
		if (defined('SITE_TITLE') && SITE_TITLE !== '') return (string)SITE_TITLE;
		if ($this->config_site_name !== '') return $this->config_site_name;
		$host = parse_url($this->site_url, PHP_URL_HOST);
		return $host ? (string)$host : 'News';
	}

	protected function site_language(){
		if (defined('SITE_LANG') && SITE_LANG !== '') return (string)SITE_LANG;
		return 'ru';
	}

	protected function rss_items(array $entries){
		$items = array();
		foreach ($entries as $e) {
			if (empty($e['is_article'])) continue;
			$items[] = $e;
		}
		usort($items, function($a, $b){
			$pa = isset($a['published']) ? (int)$a['published'] : 0;
			$pb = isset($b['published']) ? (int)$b['published'] : 0;
			if ($pa === $pb) return 0;
			return ($pa > $pb) ? -1 : 1;
		});
		return array_slice($items, 0, 50);
	}

	protected function build_rss_xml($title, $description, $link, array $items){
		$dom = new DOMDocument('1.0', 'UTF-8');
		$dom->formatOutput = true;
		$rss = $dom->createElement('rss');
		$rss->setAttribute('version', '2.0');
		$channel = $dom->createElement('channel');
		$channel->appendChild($dom->createElement('title', $title . ' — ' . $this->site_name()));
		$channel->appendChild($dom->createElement('link', $link));
		$channel->appendChild($dom->createElement('description', $description));
		$channel->appendChild($dom->createElement('language', $this->site_language()));
		$channel->appendChild($dom->createElement('lastBuildDate', date('r')));
		foreach ($items as $it) {
			$item = $dom->createElement('item');
			$item->appendChild($dom->createElement('title', (string)$it['title']));
			$item->appendChild($dom->createElement('link', (string)$it['url']));
			$guid = $dom->createElement('guid', (string)$it['url']);
			$guid->setAttribute('isPermaLink', 'true');
			$item->appendChild($guid);
			$pub = isset($it['published']) ? (int)$it['published'] : 0;
			if ($pub > 0) $item->appendChild($dom->createElement('pubDate', date('r', $pub)));
			$desc = isset($it['description']) ? trim(strip_tags((string)$it['description'])) : '';
			if ($desc !== '') $item->appendChild($dom->createElement('description', $desc));
			$channel->appendChild($item);
		}
		$rss->appendChild($channel);
		$dom->appendChild($rss);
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
	 * - дописывает актуальные Sitemap: для sitemap.xml, sitemap_feeds.xml
	 *   и отдельных карт новостей/блога.
	 * Если файла нет — создаёт его с шапкой User-agent: * и ссылками.
	 * Возвращает ['updated' => bool, 'error' => string].
	 */
	protected function ensure_robots_sitemap(array $feeds, $feeds_written = null, array $extra_sitemaps = array()){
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
		$base = rtrim($this->site_url, '/');
		$names = array('sitemap.xml');
		if ($add_feeds) $names[] = 'sitemap_feeds.xml';
		foreach ($extra_sitemaps as $name) {
			$name = ltrim((string)$name, '/');
			if ($name !== '' && !in_array($name, $names, true)) $names[] = $name;
		}
		$add = array();
		foreach ($names as $name) $add[] = 'Sitemap: ' . $base . '/' . $name;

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
		$out['updated'] = (@file_put_contents($robots_path, $final, LOCK_EX) !== false);
		if (!$out['updated']) {
			$out['error'] = (file_exists($robots_path) && !is_writable($robots_path))
				? 'robots.txt не доступен для записи'
				: 'Не удалось записать robots.txt';
		}
		return $out;
	}

	/**
	 * Состояние файлов карты и RSS в корне сайта для админки/MCP.
	 */
	public function get_files_status(){
		$status = array();
		foreach (array('sitemap.xml', 'sitemap_feeds.xml', 'sitemap_news.xml', 'sitemap_blog.xml', 'rss_news.xml', 'rss_blog.xml') as $name) {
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
