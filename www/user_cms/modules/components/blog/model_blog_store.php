<?php
/**
 * Общее хранилище блога: публичные выборки, CRUD, импорт и экспорт.
 * Используется публичной/административной моделями и MCP-сервером.
 */
class model_blog_store
{
    /** @var PDO */
    public $dbh;

    public function __construct($dbh)
    {
        $this->dbh = $dbh;
    }

    private function fetch_all($sql, $params = array())
    {
        $stmt = $this->dbh->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function fetch_one($sql, $params = array())
    {
        $stmt = $this->dbh->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? $row : null;
    }

    public function promote_scheduled()
    {
        $stmt = $this->dbh->prepare("UPDATE blog_posts SET status = 'published' WHERE status = 'scheduled' AND published_at > 0 AND published_at <= ?");
        $stmt->execute(array(time()));
    }

    public function find_by_slug($slug)
    {
        return $this->fetch_one("SELECT p.*, a.name AS author_name, a.slug AS author_slug,
                a.position AS author_position, a.bio AS author_bio, a.photo AS author_photo,
                c.name AS category_name, c.slug AS category_slug
            FROM blog_posts p
            LEFT JOIN blog_authors a ON a.id = p.author_id
            LEFT JOIN blog_categories c ON c.id = p.category_id
            WHERE p.slug = ? LIMIT 1", array((string) $slug));
    }

    public function is_public($post)
    {
        if (empty($post) || $post['status'] !== 'published') {
            return false;
        }
        return (int) $post['published_at'] <= time();
    }

    public function get_public_post($slug)
    {
        $post = $this->find_by_slug($slug);
        return $this->is_public($post) ? $post : null;
    }

    public function get_post($id)
    {
        $post = $this->fetch_one("SELECT p.*, a.name AS author_name, a.slug AS author_slug,
                a.position AS author_position, a.bio AS author_bio, a.photo AS author_photo, a.same_as AS author_same_as,
                c.name AS category_name, c.slug AS category_slug
            FROM blog_posts p
            LEFT JOIN blog_authors a ON a.id = p.author_id
            LEFT JOIN blog_categories c ON c.id = p.category_id
            WHERE p.id = ? LIMIT 1", array((int) $id));
        if ($post) {
            $post['tags'] = $this->get_post_tags($id);
        }
        return $post;
    }

    public function get_category($id)
    {
        return $this->fetch_one("SELECT * FROM blog_categories WHERE id = ?", array((int) $id));
    }

    public function find_category($slug)
    {
        return $this->fetch_one("SELECT * FROM blog_categories WHERE slug = ?", array((string) $slug));
    }

    public function get_category_path($id)
    {
        $path = array();
        $id = (int) $id;
        $guard = 0;
        while ($id > 0 && $guard++ < 20) {
            $row = $this->get_category($id);
            if (!$row) {
                break;
            }
            array_unshift($path, $row);
            $id = (int) $row['parent_id'];
        }
        return $path;
    }

    public function category_url($id)
    {
        $path = $this->get_category_path($id);
        $slugs = array();
        foreach ($path as $c) {
            $slugs[] = $c['slug'];
        }
        return '/blog' . (empty($slugs) ? '' : '/' . implode('/', $slugs));
    }

    public function post_url($post)
    {
        $slugs = array();
        foreach ($this->get_category_path(isset($post['category_id']) ? $post['category_id'] : 0) as $c) {
            $slugs[] = $c['slug'];
        }
        $slugs[] = $post['slug'];
        return '/blog/' . implode('/', $slugs);
    }

    public function category_ids_with_children($id)
    {
        $all = $this->fetch_all("SELECT id, parent_id FROM blog_categories");
        $ids = array((int) $id);
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($all as $c) {
                if (in_array((int) $c['parent_id'], $ids, true) && !in_array((int) $c['id'], $ids, true)) {
                    $ids[] = (int) $c['id'];
                    $changed = true;
                }
            }
        }
        return $ids;
    }

    private function build_filter($filters, &$params)
    {
        $where = array("p.status = 'published'", "p.published_at <= :now");
        $params['now'] = time();
        if (!empty($filters['category_id'])) {
            $ids = $this->category_ids_with_children($filters['category_id']);
            $place = array();
            foreach ($ids as $i => $id) {
                $key = 'cid' . $i;
                $place[] = ':' . $key;
                $params[$key] = $id;
            }
            $where[] = 'p.category_id IN (' . implode(',', $place) . ')';
        }
        if (!empty($filters['tag_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM blog_post_tags pt WHERE pt.post_id = p.id AND pt.tag_id = :tag_id)';
            $params['tag_id'] = (int) $filters['tag_id'];
        }
        if (!empty($filters['author_id'])) {
            $where[] = 'p.author_id = :author_id';
            $params['author_id'] = (int) $filters['author_id'];
        }
        if (!empty($filters['series_id'])) {
            $where[] = 'p.series_id = :series_id';
            $params['series_id'] = (int) $filters['series_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(p.title LIKE :search OR p.excerpt LIKE :search OR p.content LIKE :search)';
            $params['search'] = '%' . str_replace(array('%', '_'), array('\\%', '\\_'), $filters['search']) . '%';
        }
        return implode(' AND ', $where);
    }

    public function count_posts($filters = array())
    {
        $params = array();
        $where = $this->build_filter($filters, $params);
        $stmt = $this->dbh->prepare("SELECT COUNT(*) FROM blog_posts p WHERE " . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function list_posts($filters = array(), $limit = 9, $offset = 0)
    {
        $params = array();
        $where = $this->build_filter($filters, $params);
        $limit = max(1, min(100, (int) $limit));
        $offset = max(0, (int) $offset);
        $sql = "SELECT p.*, a.name AS author_name, a.slug AS author_slug,
                c.name AS category_name, c.slug AS category_slug
            FROM blog_posts p
            LEFT JOIN blog_authors a ON a.id = p.author_id
            LEFT JOIN blog_categories c ON c.id = p.category_id
            WHERE " . $where . "
            ORDER BY p.is_featured DESC, p.published_at DESC, p.id DESC
            LIMIT " . $limit . " OFFSET " . $offset;
        $rows = $this->fetch_all($sql, $params);
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = $this->post_url($row);
        }
        return $rows;
    }

    public function get_post_tags($post_id)
    {
        return $this->fetch_all("SELECT t.* FROM blog_tags t
            INNER JOIN blog_post_tags pt ON pt.tag_id = t.id
            WHERE pt.post_id = ? ORDER BY t.name", array((int) $post_id));
    }

    public function find_tag($slug)
    {
        return $this->fetch_one("SELECT * FROM blog_tags WHERE slug = ?", array((string) $slug));
    }

    public function find_author($slug)
    {
        return $this->fetch_one("SELECT * FROM blog_authors WHERE slug = ?", array((string) $slug));
    }

    public function find_series($slug)
    {
        return $this->fetch_one("SELECT * FROM blog_series WHERE slug = ?", array((string) $slug));
    }

    public function get_tags($limit = 100)
    {
        return $this->fetch_all("SELECT t.*, COUNT(pt.post_id) AS posts_count
            FROM blog_tags t
            INNER JOIN blog_post_tags pt ON pt.tag_id = t.id
            INNER JOIN blog_posts p ON p.id = pt.post_id AND p.status = 'published' AND p.published_at <= ?
            GROUP BY t.id ORDER BY posts_count DESC, t.name LIMIT " . max(1, (int) $limit), array(time()));
    }

    /**
     * Все теги для админки, включая ещё не привязанные к статьям.
     */
    public function get_all_tags()
    {
        return $this->fetch_all("SELECT t.*, COUNT(DISTINCT pt.post_id) AS posts_count
            FROM blog_tags t
            LEFT JOIN blog_post_tags pt ON pt.tag_id = t.id
            GROUP BY t.id ORDER BY t.name");
    }

    public function find_tag_by_id($id)
    {
        return $this->fetch_one("SELECT * FROM blog_tags WHERE id = ?", array((int) $id));
    }

    public function get_categories()
    {
        $rows = $this->fetch_all("SELECT c.*, COUNT(p.id) AS posts_count
            FROM blog_categories c
            LEFT JOIN blog_posts p ON p.category_id = c.id AND p.status = 'published' AND p.published_at <= ?
            GROUP BY c.id ORDER BY c.sort, c.name", array(time()));
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = $this->category_url($row['id']);
        }
        return $rows;
    }

    public function get_authors()
    {
        return $this->fetch_all("SELECT a.*, COUNT(p.id) AS posts_count
            FROM blog_authors a
            LEFT JOIN blog_posts p ON p.author_id = a.id AND p.status = 'published' AND p.published_at <= ?
            GROUP BY a.id ORDER BY a.name", array(time()));
    }

    public function get_series_list()
    {
        return $this->fetch_all("SELECT s.*, COUNT(p.id) AS posts_count
            FROM blog_series s
            LEFT JOIN blog_posts p ON p.series_id = s.id AND p.status = 'published' AND p.published_at <= ?
            GROUP BY s.id ORDER BY s.title", array(time()));
    }

    public function get_series_posts($series_id, $exclude_id = 0)
    {
        $rows = $this->fetch_all("SELECT p.*, a.name AS author_name, c.name AS category_name, c.slug AS category_slug
            FROM blog_posts p
            LEFT JOIN blog_authors a ON a.id = p.author_id
            LEFT JOIN blog_categories c ON c.id = p.category_id
            WHERE p.series_id = ? AND p.status = 'published' AND p.published_at <= ? AND p.id <> ?
            ORDER BY p.series_position ASC, p.published_at ASC", array((int) $series_id, time(), (int) $exclude_id));
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = $this->post_url($row);
        }
        return $rows;
    }

    public function get_related($post, $limit = 3)
    {
        $limit = max(1, (int) $limit);
        $result = array();
        $seen = array((int) $post['id'] => true);

        $manual = $this->fetch_all("SELECT p.*, a.name AS author_name, c.name AS category_name, c.slug AS category_slug
            FROM blog_related r
            INNER JOIN blog_posts p ON p.id = r.related_id
            LEFT JOIN blog_authors a ON a.id = p.author_id
            LEFT JOIN blog_categories c ON c.id = p.category_id
            WHERE r.post_id = ? AND p.status = 'published' AND p.published_at <= ?
            ORDER BY r.sort", array((int) $post['id'], time()));
        foreach ($manual as $row) {
            if (!isset($seen[(int) $row['id']])) {
                $row['url'] = $this->post_url($row);
                $result[] = $row;
                $seen[(int) $row['id']] = true;
            }
        }

        if (count($result) < $limit) {
            $tagged = $this->fetch_all("SELECT p.*, a.name AS author_name, c.name AS category_name, c.slug AS category_slug,
                    COUNT(pt.tag_id) AS common_tags
                FROM blog_posts p
                INNER JOIN blog_post_tags pt ON pt.post_id = p.id
                INNER JOIN blog_post_tags mine ON mine.tag_id = pt.tag_id AND mine.post_id = ?
                LEFT JOIN blog_authors a ON a.id = p.author_id
                LEFT JOIN blog_categories c ON c.id = p.category_id
                WHERE p.status = 'published' AND p.published_at <= ? AND p.id <> ?
                GROUP BY p.id ORDER BY common_tags DESC, p.published_at DESC LIMIT 8",
                array((int) $post['id'], time(), (int) $post['id']));
            foreach ($tagged as $row) {
                if (count($result) >= $limit) {
                    break;
                }
                if (!isset($seen[(int) $row['id']])) {
                    $row['url'] = $this->post_url($row);
                    $result[] = $row;
                    $seen[(int) $row['id']] = true;
                }
            }
        }

        if (count($result) < $limit && !empty($post['category_id'])) {
            $same = $this->fetch_all("SELECT p.*, a.name AS author_name, c.name AS category_name, c.slug AS category_slug
                FROM blog_posts p
                LEFT JOIN blog_authors a ON a.id = p.author_id
                LEFT JOIN blog_categories c ON c.id = p.category_id
                WHERE p.category_id = ? AND p.status = 'published' AND p.published_at <= ? AND p.id <> ?
                ORDER BY p.published_at DESC LIMIT 8", array((int) $post['category_id'], time(), (int) $post['id']));
            foreach ($same as $row) {
                if (count($result) >= $limit) {
                    break;
                }
                if (!isset($seen[(int) $row['id']])) {
                    $row['url'] = $this->post_url($row);
                    $result[] = $row;
                    $seen[(int) $row['id']] = true;
                }
            }
        }

        return array_slice($result, 0, $limit);
    }

    public function increment_views($id)
    {
        $stmt = $this->dbh->prepare("UPDATE blog_posts SET views = views + 1 WHERE id = ?");
        $stmt->execute(array((int) $id));
    }

    public function get_sitemap_posts()
    {
        $rows = $this->fetch_all("SELECT p.*, a.name AS author_name, c.name AS category_name, c.slug AS category_slug
            FROM blog_posts p
            LEFT JOIN blog_authors a ON a.id = p.author_id
            LEFT JOIN blog_categories c ON c.id = p.category_id
            WHERE p.status = 'published' AND p.published_at <= ?
            ORDER BY p.published_at DESC", array(time()));
        foreach ($rows as $i => $row) {
            $rows[$i]['url'] = $this->post_url($row);
        }
        return $rows;
    }

    /* ------------------------------------------------------------------
     * Администрирование, импорт и экспорт
     * ------------------------------------------------------------------ */

    public static function slugify($text, $fallback = 'item')
    {
        static $map = null;
        if ($map === null) {
            $map = array(
                'а'=>'a','б'=>'b','в'=>'v','г'=>'g','д'=>'d','е'=>'e','ё'=>'e','ж'=>'zh','з'=>'z','и'=>'i','й'=>'y',
                'к'=>'k','л'=>'l','м'=>'m','н'=>'n','о'=>'o','п'=>'p','р'=>'r','с'=>'s','т'=>'t','у'=>'u','ф'=>'f',
                'х'=>'h','ц'=>'ts','ч'=>'ch','ш'=>'sh','щ'=>'shch','ъ'=>'','ы'=>'y','ь'=>'','э'=>'e','ю'=>'yu','я'=>'ya',
                'А'=>'A','Б'=>'B','В'=>'V','Г'=>'G','Д'=>'D','Е'=>'E','Ё'=>'E','Ж'=>'ZH','З'=>'Z','И'=>'I','Й'=>'Y',
                'К'=>'K','Л'=>'L','М'=>'M','Н'=>'N','О'=>'O','П'=>'P','Р'=>'R','С'=>'S','Т'=>'T','У'=>'U','Ф'=>'F',
                'Х'=>'H','Ц'=>'TS','Ч'=>'CH','Ш'=>'SH','Щ'=>'SHCH','Ъ'=>'','Ы'=>'Y','Ь'=>'','Э'=>'E','Ю'=>'YU','Я'=>'YA',
                'ї'=>'i','є'=>'ie','Ї'=>'I','Є'=>'IE','і'=>'i','І'=>'I',
            );
        }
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

    private function unique_slug($table, $slug, $id = 0)
    {
        $allowed = array('blog_posts', 'blog_categories', 'blog_tags', 'blog_authors', 'blog_series');
        if (!in_array($table, $allowed, true)) {
            throw new InvalidArgumentException('Недопустимая таблица для slug');
        }
        $base = $slug !== '' ? $slug : 'item';
        $slug = $base;
        $suffix = 2;
        while (true) {
            $stmt = $this->dbh->prepare('SELECT id FROM ' . $table . ' WHERE slug = ? AND id <> ? LIMIT 1');
            $stmt->execute(array($slug, (int) $id));
            if (!$stmt->fetchColumn()) {
                return $slug;
            }
            $slug = $base . '-' . $suffix++;
        }
    }

    public function parse_time($value)
    {
        if (is_numeric($value)) {
            return (int) $value;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        if (preg_match('/^\d{2}\.\d{2}\.\d{4}( \d{2}:\d{2})?$/', $value)) {
            $dt = DateTime::createFromFormat('d.m.Y H:i', strlen($value) > 10 ? $value : $value . ' 00:00');
        } else {
            $dt = date_create($value);
        }
        return $dt ? (int) $dt->getTimestamp() : 0;
    }

    private function first_id($table)
    {
        $allowed = array('blog_authors', 'blog_categories');
        if (!in_array($table, $allowed, true)) {
            return 0;
        }
        $row = $this->fetch_one('SELECT id FROM ' . $table . ' ORDER BY id LIMIT 1');
        return $row ? (int) $row['id'] : 0;
    }

    public function get_post_revisions($post_id, $limit = 20)
    {
        return $this->fetch_all('SELECT id, post_id, title, note, changed_by, created_at FROM blog_revisions WHERE post_id = ? ORDER BY id DESC LIMIT ' . max(1, (int) $limit), array((int) $post_id));
    }

    public function get_revision($id)
    {
        $row = $this->fetch_one('SELECT * FROM blog_revisions WHERE id = ?', array((int) $id));
        if ($row) {
            $decoded = json_decode((string) $row['snapshot'], true);
            $row['snapshot'] = is_array($decoded) ? $decoded : array();
        }
        return $row;
    }

    public function delete_revision($id)
    {
        $stmt = $this->dbh->prepare('DELETE FROM blog_revisions WHERE id = ?');
        $stmt->execute(array((int) $id));
        return $stmt->rowCount() > 0;
    }

    public function save_post(array $data, $id = 0, $note = '')
    {
        $id = (int) $id;
        $existing = $id > 0 ? $this->get_post($id) : null;
        if ($id > 0 && !$existing) {
            throw new RuntimeException('Статья не найдена');
        }

        $post = $existing ? $existing : array(
            'id' => 0, 'slug' => '', 'title' => '', 'excerpt' => '', 'content' => '', 'cover' => '',
            'status' => 'draft', 'published_at' => 0, 'created_at' => time(), 'updated_at' => time(),
            'author_id' => $this->first_id('blog_authors'), 'category_id' => $this->first_id('blog_categories'),
            'series_id' => 0, 'series_position' => 0, 'meta_title' => '', 'meta_description' => '',
            'meta_keywords' => '', 'canonical' => '', 'robots' => 'index,follow', 'og_title' => '',
            'og_description' => '', 'og_image' => '', 'views' => 0, 'reading_time' => 0,
            'version' => 1, 'is_featured' => 0, 'created_by' => 0, 'updated_by' => 0,
        );
        $fields = array('slug', 'title', 'excerpt', 'content', 'cover', 'status', 'published_at',
            'author_id', 'category_id', 'series_id', 'series_position', 'meta_title', 'meta_description',
            'meta_keywords', 'canonical', 'robots', 'og_title', 'og_description', 'og_image', 'is_featured');
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $post[$field] = $data[$field];
            }
        }

        $post['title'] = trim((string) $post['title']);
        if ($post['title'] === '') {
            throw new RuntimeException('Заголовок статьи обязателен');
        }
        $post['slug'] = self::slugify((string) $post['slug'] !== '' ? $post['slug'] : $post['title']);
        $post['slug'] = $this->unique_slug('blog_posts', $post['slug'], $id);
        $statuses = array('draft', 'review', 'scheduled', 'published', 'archived');
        if (!in_array((string) $post['status'], $statuses, true)) {
            $post['status'] = 'draft';
        }
        $published = $this->parse_time($post['published_at']);
        if ($post['status'] === 'published' && $published <= 0) {
            $published = time();
        }
        if ($post['status'] === 'scheduled' && $published <= 0) {
            throw new RuntimeException('Для отложенной публикации укажите дату и время');
        }
        $post['published_at'] = $published;
        $post['author_id'] = (int) $post['author_id'];
        $post['category_id'] = (int) $post['category_id'];
        $post['series_id'] = (int) $post['series_id'];
        $post['series_position'] = (int) $post['series_position'];
        $post['is_featured'] = !empty($post['is_featured']) ? 1 : 0;
        foreach (array('meta_title', 'meta_description', 'meta_keywords', 'canonical', 'robots', 'og_title', 'og_description', 'og_image', 'cover', 'excerpt', 'content', 'slug') as $field) {
            $post[$field] = trim((string) $post[$field]);
        }
        if ($post['author_id'] > 0 && !$this->fetch_one('SELECT id FROM blog_authors WHERE id = ?', array($post['author_id']))) {
            throw new RuntimeException('Автор не найден');
        }
        if ($post['category_id'] > 0 && !$this->fetch_one('SELECT id FROM blog_categories WHERE id = ?', array($post['category_id']))) {
            throw new RuntimeException('Категория не найдена');
        }
        if ($post['series_id'] > 0 && !$this->fetch_one('SELECT id FROM blog_series WHERE id = ?', array($post['series_id']))) {
            throw new RuntimeException('Серия не найдена');
        }
        if ($post['reading_time'] <= 0 || array_key_exists('content', $data)) {
            $text = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $post['content'])));
            $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text));
            $post['reading_time'] = max(1, (int) ceil($words / 180));
        }
        $now = time();
        $post['updated_at'] = $now;
        if ($id > 0) {
            $post['version'] = (int) $post['version'] + 1;
        }
        $post['updated_by'] = isset($data['updated_by']) ? (int) $data['updated_by'] : 0;

        $this->dbh->beginTransaction();
        try {
            if ($id > 0) {
                $snapshot = $existing;
                unset($snapshot['url']);
                $stmt = $this->dbh->prepare('INSERT INTO blog_revisions (post_id, title, snapshot, note, changed_by, created_at) VALUES (?, ?, ?, ?, ?, ?)');
                $stmt->execute(array($id, (string) $existing['title'], json_encode($snapshot, JSON_UNESCAPED_UNICODE), (string) $note, (int) $post['updated_by'], $now));
                $stmt = $this->dbh->prepare('UPDATE blog_posts SET slug = ?, title = ?, excerpt = ?, content = ?, cover = ?, status = ?, published_at = ?, updated_at = ?, author_id = ?, category_id = ?, series_id = ?, series_position = ?, meta_title = ?, meta_description = ?, meta_keywords = ?, canonical = ?, robots = ?, og_title = ?, og_description = ?, og_image = ?, reading_time = ?, version = ?, is_featured = ?, updated_by = ? WHERE id = ?');
                $stmt->execute(array($post['slug'], $post['title'], $post['excerpt'], $post['content'], $post['cover'], $post['status'], $post['published_at'], $post['updated_at'], $post['author_id'], $post['category_id'], $post['series_id'], $post['series_position'], $post['meta_title'], $post['meta_description'], $post['meta_keywords'], $post['canonical'], $post['robots'], $post['og_title'], $post['og_description'], $post['og_image'], $post['reading_time'], $post['version'], $post['is_featured'], $post['updated_by'], $id));
            } else {
                $stmt = $this->dbh->prepare('INSERT INTO blog_posts (slug, title, excerpt, content, cover, status, published_at, created_at, updated_at, author_id, category_id, series_id, series_position, meta_title, meta_description, meta_keywords, canonical, robots, og_title, og_description, og_image, reading_time, version, is_featured, created_by, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute(array($post['slug'], $post['title'], $post['excerpt'], $post['content'], $post['cover'], $post['status'], $post['published_at'], $now, $now, $post['author_id'], $post['category_id'], $post['series_id'], $post['series_position'], $post['meta_title'], $post['meta_description'], $post['meta_keywords'], $post['canonical'], $post['robots'], $post['og_title'], $post['og_description'], $post['og_image'], $post['reading_time'], 1, $post['is_featured'], $post['updated_by'], $post['updated_by']));
                $id = (int) $this->dbh->lastInsertId();
            }
            $this->dbh->commit();
        } catch (Exception $e) {
            if ($this->dbh->inTransaction()) {
                $this->dbh->rollBack();
            }
            throw $e;
        }
        // Связи сохраняем отдельными атомарными операциями после основной записи:
        // у PDO SQLite нет вложенных транзакций.
        if (array_key_exists('tags', $data)) {
            $this->set_post_tags($id, $data['tags']);
        }
        if (array_key_exists('related_ids', $data)) {
            $this->set_post_related($id, (array) $data['related_ids']);
        }
        return $id;
    }

    public function delete_post($id)
    {
        $id = (int) $id;
        $stmt = $this->dbh->prepare('DELETE FROM blog_posts WHERE id = ?');
        $stmt->execute(array($id));
        foreach (array('blog_post_tags', 'blog_related', 'blog_revisions') as $table) {
            $stmt = $this->dbh->prepare('DELETE FROM ' . $table . ' WHERE ' . ($table === 'blog_revisions' ? 'post_id' : 'post_id') . ' = ?');
            $stmt->execute(array($id));
        }
        return true;
    }

    public function set_post_tags($post_id, $tags)
    {
        $post_id = (int) $post_id;
        if (is_string($tags)) {
            $tags = preg_split('/\s*,\s*/u', $tags);
        }
        if (!is_array($tags)) {
            $tags = array();
        }
        $ids = array();
        foreach ($tags as $tag) {
            if (is_array($tag)) {
                $id = isset($tag['id']) ? (int) $tag['id'] : 0;
                $name = isset($tag['name']) ? trim((string) $tag['name']) : '';
            } else {
                $name = trim((string) $tag);
                $id = is_numeric($name) ? (int) $name : 0;
                if ($id > 0 && !$this->fetch_one('SELECT id FROM blog_tags WHERE id = ?', array($id))) {
                    // Число может быть названием тега, а не идентификатором.
                    $id = 0;
                }
            }
            if ($id > 0) {
                // Существующий тег по id.
            } elseif ($name !== '') {
                // По имени тег ищем без учёта регистра и НЕ создаём дубликат с суффиксом -2/-3.
                $id = $this->resolve_reference('tag', $name);
            } else {
                continue;
            }
            $ids[$id] = $id;
        }
        $this->dbh->beginTransaction();
        try {
            $stmt = $this->dbh->prepare('DELETE FROM blog_post_tags WHERE post_id = ?');
            $stmt->execute(array($post_id));
            $stmt = $this->dbh->prepare('INSERT OR IGNORE INTO blog_post_tags (post_id, tag_id) VALUES (?, ?)');
            foreach ($ids as $id) {
                $stmt->execute(array($post_id, $id));
            }
            $this->dbh->commit();
        } catch (Exception $e) {
            if ($this->dbh->inTransaction()) {
                $this->dbh->rollBack();
            }
            throw $e;
        }
        return array_values($ids);
    }

    public function set_post_related($post_id, array $ids)
    {
        $post_id = (int) $post_id;
        $this->dbh->beginTransaction();
        try {
            $stmt = $this->dbh->prepare('DELETE FROM blog_related WHERE post_id = ?');
            $stmt->execute(array($post_id));
            $stmt = $this->dbh->prepare('INSERT OR IGNORE INTO blog_related (post_id, related_id, sort) VALUES (?, ?, ?)');
            $sort = 0;
            foreach ($ids as $related_id) {
                $related_id = (int) $related_id;
                if ($related_id <= 0 || $related_id === $post_id) {
                    continue;
                }
                if (!$this->fetch_one('SELECT id FROM blog_posts WHERE id = ?', array($related_id))) {
                    continue;
                }
                $stmt->execute(array($post_id, $related_id, $sort++));
            }
            $this->dbh->commit();
        } catch (Exception $e) {
            if ($this->dbh->inTransaction()) {
                $this->dbh->rollBack();
            }
            throw $e;
        }
    }

    public function list_admin_posts($filters = array(), $limit = 50, $offset = 0)
    {
        $where = array('1=1');
        $params = array();
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'scheduled') {
                $this->promote_scheduled();
            }
            $where[] = 'p.status = :status';
            $params['status'] = (string) $filters['status'];
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['author_id'])) {
            $where[] = 'p.author_id = :author_id';
            $params['author_id'] = (int) $filters['author_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(p.title LIKE :search OR p.slug LIKE :search OR p.excerpt LIKE :search)';
            $params['search'] = '%' . (string) $filters['search'] . '%';
        }
        $sql = 'SELECT p.*, a.name AS author_name, c.name AS category_name FROM blog_posts p LEFT JOIN blog_authors a ON a.id = p.author_id LEFT JOIN blog_categories c ON c.id = p.category_id WHERE ' . implode(' AND ', $where) . ' ORDER BY p.updated_at DESC, p.id DESC LIMIT ' . max(1, min(200, (int) $limit)) . ' OFFSET ' . max(0, (int) $offset);
        $rows = $this->fetch_all($sql, $params);
        foreach ($rows as $i => $row) {
            $rows[$i]['tags'] = $this->get_post_tags($row['id']);
        }
        return $rows;
    }

    public function count_admin_posts($filters = array())
    {
        $where = array('1=1');
        $params = array();
        if (!empty($filters['status'])) {
            $where[] = 'p.status = :status';
            $params['status'] = (string) $filters['status'];
        }
        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = :category_id';
            $params['category_id'] = (int) $filters['category_id'];
        }
        if (!empty($filters['search'])) {
            $where[] = '(p.title LIKE :search OR p.slug LIKE :search OR p.excerpt LIKE :search)';
            $params['search'] = '%' . (string) $filters['search'] . '%';
        }
        $stmt = $this->dbh->prepare('SELECT COUNT(*) FROM blog_posts p WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    public function save_category(array $data, $id = 0)
    {
        $id = (int) $id;
        $existing = $id > 0 ? $this->get_category($id) : null;
        if ($id > 0 && !$existing) {
            throw new RuntimeException('Категория не найдена');
        }
        $row = $existing ? $existing : array('parent_id' => 0, 'slug' => '', 'name' => '', 'description' => '', 'meta_title' => '', 'meta_description' => '', 'sort' => 100, 'created_at' => time());
        $fields = array('parent_id', 'slug', 'name', 'description', 'meta_title', 'meta_description', 'sort');
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = $data[$field];
            }
        }
        $row['name'] = trim((string) $row['name']);
        if ($row['name'] === '') {
            throw new RuntimeException('Название категории обязательно');
        }
        $row['parent_id'] = (int) $row['parent_id'];
        if ($row['parent_id'] === $id && $id > 0) {
            throw new RuntimeException('Категория не может быть родителем самой себе');
        }
        if ($row['parent_id'] > 0 && !$this->fetch_one('SELECT id FROM blog_categories WHERE id = ?', array($row['parent_id']))) {
            throw new RuntimeException('Родительская категория не найдена');
        }
        if ($row['parent_id'] > 0) {
            $chain = array();
            $cursor = (int) $row['parent_id'];
            $guard = 0;
            while ($cursor > 0 && $guard++ < 50) {
                $parent = $this->fetch_one('SELECT id, parent_id FROM blog_categories WHERE id = ?', array($cursor));
                if (!$parent) {
                    break;
                }
                if ((int) $parent['id'] === $id) {
                    throw new RuntimeException('Нельзя переместить категорию внутрь её потомка');
                }
                $cursor = (int) $parent['parent_id'];
            }
        }
        $row['slug'] = self::slugify((string) $row['slug'] !== '' ? $row['slug'] : $row['name']);
        $row['slug'] = $this->unique_slug('blog_categories', $row['slug'], $id);
        $row['sort'] = (int) $row['sort'];
        foreach (array('description', 'meta_title', 'meta_description') as $field) {
            $row[$field] = trim((string) $row[$field]);
        }
        if ($id > 0) {
            $stmt = $this->dbh->prepare('UPDATE blog_categories SET parent_id = ?, slug = ?, name = ?, description = ?, meta_title = ?, meta_description = ?, sort = ?, updated_at = ? WHERE id = ?');
            $stmt->execute(array($row['parent_id'], $row['slug'], $row['name'], $row['description'], $row['meta_title'], $row['meta_description'], $row['sort'], time(), $id));
            return $id;
        }
        $stmt = $this->dbh->prepare('INSERT INTO blog_categories (parent_id, slug, name, description, meta_title, meta_description, sort, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(array($row['parent_id'], $row['slug'], $row['name'], $row['description'], $row['meta_title'], $row['meta_description'], $row['sort'], time(), time()));
        return (int) $this->dbh->lastInsertId();
    }

    public function delete_category($id)
    {
        $id = (int) $id;
        if ($this->fetch_one('SELECT id FROM blog_categories WHERE parent_id = ?', array($id))) {
            throw new RuntimeException('Сначала перенесите дочерние категории');
        }
        if ($this->fetch_one('SELECT id FROM blog_posts WHERE category_id = ?', array($id))) {
            throw new RuntimeException('В категории есть статьи');
        }
        $stmt = $this->dbh->prepare('DELETE FROM blog_categories WHERE id = ?');
        $stmt->execute(array($id));
        return true;
    }

    public function save_tag(array $data, $id = 0)
    {
        $id = (int) $id;
        $existing = $id > 0 ? $this->fetch_one('SELECT * FROM blog_tags WHERE id = ?', array($id)) : null;
        if ($id > 0 && !$existing) {
            throw new RuntimeException('Тег не найден');
        }
        $row = $existing ? $existing : array('slug' => '', 'name' => '', 'created_at' => time());
        foreach (array('slug', 'name') as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = $data[$field];
            }
        }
        $row['name'] = trim((string) $row['name']);
        if ($row['name'] === '') {
            throw new RuntimeException('Название тега обязательно');
        }
        $duplicate = $this->fetch_one('SELECT id FROM blog_tags WHERE LOWER(name) = LOWER(?) AND id <> ? LIMIT 1', array($row['name'], $id));
        if ($duplicate) {
            throw new RuntimeException('Тег с названием «' . $row['name'] . '» уже существует');
        }
        $row['slug'] = self::slugify((string) $row['slug'] !== '' ? $row['slug'] : $row['name']);
        $row['slug'] = $this->unique_slug('blog_tags', $row['slug'], $id);
        if ($id > 0) {
            $stmt = $this->dbh->prepare('UPDATE blog_tags SET slug = ?, name = ? WHERE id = ?');
            $stmt->execute(array($row['slug'], $row['name'], $id));
            return $id;
        }
        $stmt = $this->dbh->prepare('INSERT INTO blog_tags (slug, name, created_at) VALUES (?, ?, ?)');
        $stmt->execute(array($row['slug'], $row['name'], time()));
        return (int) $this->dbh->lastInsertId();
    }

    public function delete_tag($id)
    {
        $id = (int) $id;
        $this->dbh->beginTransaction();
        try {
            $stmt = $this->dbh->prepare('DELETE FROM blog_post_tags WHERE tag_id = ?');
            $stmt->execute(array($id));
            $stmt = $this->dbh->prepare('DELETE FROM blog_tags WHERE id = ?');
            $stmt->execute(array($id));
            $this->dbh->commit();
        } catch (Exception $e) {
            if ($this->dbh->inTransaction()) {
                $this->dbh->rollBack();
            }
            throw $e;
        }
        return true;
    }

    public function save_author(array $data, $id = 0)
    {
        $id = (int) $id;
        $existing = $id > 0 ? $this->find_author_by_id($id) : null;
        if ($id > 0 && !$existing) {
            throw new RuntimeException('Автор не найден');
        }
        $row = $existing ? $existing : array('slug' => '', 'name' => '', 'position' => '', 'bio' => '', 'photo' => '', 'same_as' => '[]', 'meta_title' => '', 'meta_description' => '', 'created_at' => time());
        $fields = array('slug', 'name', 'position', 'bio', 'photo', 'same_as', 'meta_title', 'meta_description');
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = $data[$field];
            }
        }
        $row['name'] = trim((string) $row['name']);
        if ($row['name'] === '') {
            throw new RuntimeException('Имя автора обязательно');
        }
        if (is_array($row['same_as'])) {
            $row['same_as'] = json_encode(array_values(array_filter(array_map('strval', $row['same_as']))), JSON_UNESCAPED_UNICODE);
        }
        $row['slug'] = self::slugify((string) $row['slug'] !== '' ? $row['slug'] : $row['name']);
        $row['slug'] = $this->unique_slug('blog_authors', $row['slug'], $id);
        foreach (array('position', 'bio', 'photo', 'same_as', 'meta_title', 'meta_description') as $field) {
            $row[$field] = trim((string) $row[$field]);
        }
        if ($id > 0) {
            $stmt = $this->dbh->prepare('UPDATE blog_authors SET slug = ?, name = ?, position = ?, bio = ?, photo = ?, same_as = ?, meta_title = ?, meta_description = ?, updated_at = ? WHERE id = ?');
            $stmt->execute(array($row['slug'], $row['name'], $row['position'], $row['bio'], $row['photo'], $row['same_as'], $row['meta_title'], $row['meta_description'], time(), $id));
            return $id;
        }
        $stmt = $this->dbh->prepare('INSERT INTO blog_authors (slug, name, position, bio, photo, same_as, meta_title, meta_description, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $stmt->execute(array($row['slug'], $row['name'], $row['position'], $row['bio'], $row['photo'], $row['same_as'], $row['meta_title'], $row['meta_description'], time(), time()));
        return (int) $this->dbh->lastInsertId();
    }

    public function find_author_by_id($id)
    {
        return $this->fetch_one('SELECT * FROM blog_authors WHERE id = ?', array((int) $id));
    }

    public function delete_author($id)
    {
        if ($this->fetch_one('SELECT id FROM blog_posts WHERE author_id = ?', array((int) $id))) {
            throw new RuntimeException('У автора есть статьи');
        }
        $stmt = $this->dbh->prepare('DELETE FROM blog_authors WHERE id = ?');
        $stmt->execute(array((int) $id));
        return true;
    }

    public function save_series(array $data, $id = 0)
    {
        $id = (int) $id;
        $existing = $id > 0 ? $this->find_series_by_id($id) : null;
        if ($id > 0 && !$existing) {
            throw new RuntimeException('Серия не найдена');
        }
        $row = $existing ? $existing : array('slug' => '', 'title' => '', 'description' => '', 'created_at' => time());
        foreach (array('slug', 'title', 'description') as $field) {
            if (array_key_exists($field, $data)) {
                $row[$field] = $data[$field];
            }
        }
        $row['title'] = trim((string) $row['title']);
        if ($row['title'] === '') {
            throw new RuntimeException('Название серии обязательно');
        }
        $row['slug'] = self::slugify((string) $row['slug'] !== '' ? $row['slug'] : $row['title']);
        $row['slug'] = $this->unique_slug('blog_series', $row['slug'], $id);
        $row['description'] = trim((string) $row['description']);
        if ($id > 0) {
            $stmt = $this->dbh->prepare('UPDATE blog_series SET slug = ?, title = ?, description = ?, updated_at = ? WHERE id = ?');
            $stmt->execute(array($row['slug'], $row['title'], $row['description'], time(), $id));
            return $id;
        }
        $stmt = $this->dbh->prepare('INSERT INTO blog_series (slug, title, description, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute(array($row['slug'], $row['title'], $row['description'], time(), time()));
        return (int) $this->dbh->lastInsertId();
    }

    public function find_series_by_id($id)
    {
        return $this->fetch_one('SELECT * FROM blog_series WHERE id = ?', array((int) $id));
    }

    public function delete_series($id)
    {
        $this->dbh->beginTransaction();
        try {
            $stmt = $this->dbh->prepare('UPDATE blog_posts SET series_id = 0, series_position = 0 WHERE series_id = ?');
            $stmt->execute(array((int) $id));
            $stmt = $this->dbh->prepare('DELETE FROM blog_series WHERE id = ?');
            $stmt->execute(array((int) $id));
            $this->dbh->commit();
        } catch (Exception $e) {
            if ($this->dbh->inTransaction()) {
                $this->dbh->rollBack();
            }
            throw $e;
        }
        return true;
    }

    public function resolve_reference($kind, $value, $create = true)
    {
        $allowed = array(
            'category' => array('blog_categories', 'name', 'save_category'),
            'author' => array('blog_authors', 'name', 'save_author'),
            'series' => array('blog_series', 'title', 'save_series'),
            'tag' => array('blog_tags', 'name', 'save_tag'),
        );
        if (!isset($allowed[$kind])) {
            throw new RuntimeException('Неизвестный тип справочника');
        }
        if (is_numeric($value) && (int) $value > 0) {
            $row = $this->fetch_one('SELECT * FROM ' . $allowed[$kind][0] . ' WHERE id = ?', array((int) $value));
            if (!$row) {
                throw new RuntimeException('Запись справочника не найдена: ' . $kind . ' #' . (int) $value);
            }
            return (int) $row['id'];
        }
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        $slug = self::slugify($value);
        $row = $this->fetch_one('SELECT * FROM ' . $allowed[$kind][0] . ' WHERE slug = ? OR LOWER(' . $allowed[$kind][1] . ') = LOWER(?) LIMIT 1', array($slug, $value));
        if ($row) {
            return (int) $row['id'];
        }
        if (!$create) {
            throw new RuntimeException('Не найдено: ' . $kind . ' «' . $value . '»');
        }
        $method = $allowed[$kind][2];
        $field = $allowed[$kind][1];
        return (int) $this->$method(array($field => $value));
    }

    /**
     * Разбирает CSV с заголовком в первой строке в массив статей.
     * Поддерживаются разделители , ; и табуляция, UTF-8 BOM, кавычки.
     * Поле tags можно передать строкой через | или ,.
     */
    public static function parse_csv($raw)
    {
        $raw = (string) $raw;
        if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
        $raw = str_replace(array("\r\n", "\r"), "\n", $raw);
        if (trim($raw) === '') return array();

        $delimiter = ',';
        $firstLine = strtok($raw, "\n");
        if ($firstLine !== false) {
            $semi = substr_count($firstLine, ';');
            $comma = substr_count($firstLine, ',');
            $tab = substr_count($firstLine, "\t");
            if ($semi > $comma && $semi >= $tab) $delimiter = ';';
            elseif ($tab > $comma) $delimiter = "\t";
        }

        $fp = fopen('php://temp', 'r+');
        if (!$fp) throw new RuntimeException('Не удалось открыть поток для разбора CSV.');
        fwrite($fp, $raw);
        rewind($fp);
        $header = fgetcsv($fp, 0, $delimiter, '"', '\\');
        if (!$header) {
            fclose($fp);
            return array();
        }
        $header = array_map('trim', $header);
        if (in_array('', $header, true)) {
            fclose($fp);
            throw new RuntimeException('CSV: заголовок содержит пустое имя столбца.');
        }
        if (count(array_unique($header)) !== count($header)) {
            fclose($fp);
            throw new RuntimeException('CSV: заголовок содержит повторяющиеся столбцы.');
        }

        $items = array();
        $line = 1;
        while (($row = fgetcsv($fp, 0, $delimiter, '"', '\\')) !== false) {
            $line++;
            if (count($row) === 1 && trim((string) $row[0]) === '') continue;
            if (count($row) !== count($header)) {
                fclose($fp);
                throw new RuntimeException('CSV: в строке ' . $line . ' ' . count($row) . ' значений вместо ' . count($header) . '.');
            }
            $item = array_combine($header, $row);
            if (isset($item['tags'])) {
                $tags = trim((string) $item['tags']);
                $item['tags'] = $tags === '' ? array() : array_values(array_filter(array_map('trim', preg_split('/[|,]+/u', $tags))));
            }
            if (isset($item['related_ids'])) {
                $ids = trim((string) $item['related_ids']);
                $item['related_ids'] = $ids === '' ? array() : array_values(array_filter(array_map('intval', preg_split('/[|,]+/', $ids))));
            }
            $items[] = $item;
        }
        fclose($fp);
        return $items;
    }

    public function export_posts($filters = array())
    {
        $rows = $this->list_admin_posts($filters, 1000, 0);
        $out = array();
        foreach ($rows as $row) {
            $tags = array();
            foreach ($this->get_post_tags($row['id']) as $tag) {
                $tags[] = $tag['name'];
            }
            $related = $this->fetch_all('SELECT related_id FROM blog_related WHERE post_id = ? ORDER BY sort', array((int) $row['id']));
            $row['tags'] = $tags;
            $row['related_ids'] = array_map('intval', array_column($related, 'related_id'));
            $row['url'] = $this->post_url($row);
            $out[] = $row;
        }
        return $out;
    }

    public function import_posts(array $items, array $options = array())
    {
        $dry_run = !empty($options['dry_run']);
        $upsert = isset($options['upsert']) ? (bool) $options['upsert'] : true;
        $default_status = isset($options['status']) ? (string) $options['status'] : 'draft';
        $limit = isset($options['limit']) ? max(1, (int) $options['limit']) : 500;
        $items = array_slice(array_values($items), 0, $limit);
        $report = array('total' => count($items), 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array(), 'ids' => array(), 'dry_run' => $dry_run);
        try {
            foreach ($items as $index => $item) {
                try {
                    if (!is_array($item)) {
                        throw new RuntimeException('Элемент должен быть объектом');
                    }
                    $title = trim((string) (isset($item['title']) ? $item['title'] : ''));
                    if ($title === '') {
                        throw new RuntimeException('Не указан title');
                    }
                    $slug = self::slugify(trim((string) (isset($item['slug']) ? $item['slug'] : $title)));
                    $existing = $this->fetch_one('SELECT id FROM blog_posts WHERE slug = ?', array($slug));
                    if ($existing && !$upsert) {
                        $report['skipped']++;
                        continue;
                    }
                    if ($dry_run) {
                        $report[$existing ? 'updated' : 'created']++;
                        continue;
                    }
                    $data = $item;
                    $data['title'] = $title;
                    if (!isset($data['status']) || $data['status'] === '') {
                        $data['status'] = $default_status;
                    }
                    if (!isset($data['author_id']) && !isset($data['author']) && isset($options['author_id'])) {
                        $data['author_id'] = (int) $options['author_id'];
                    }
                    if (!isset($data['author_id']) && !isset($data['author'])) {
                        $data['author_id'] = $this->first_id('blog_authors');
                    }
                    if (!isset($data['category_id']) && !isset($data['category']) && isset($options['category_id'])) {
                        $data['category_id'] = (int) $options['category_id'];
                    }
                    if (isset($data['category']) && !isset($data['category_id'])) {
                        $data['category_id'] = $this->resolve_reference('category', $data['category']);
                    }
                    if (!isset($data['category_id'])) {
                        $data['category_id'] = $this->first_id('blog_categories');
                    }
                    if (isset($data['author']) && !isset($data['author_id'])) {
                        $data['author_id'] = $this->resolve_reference('author', $data['author']);
                    }
                    if (isset($data['series']) && !isset($data['series_id'])) {
                        $data['series_id'] = $this->resolve_reference('series', $data['series']);
                    }
                    if (isset($data['tags'])) {
                        $data['tags'] = $this->normalize_tag_input($data['tags']);
                    }
                    if ($existing) {
                        $id = $this->save_post($data, (int) $existing['id'], 'Импорт');
                        $report['updated']++;
                    } else {
                        $id = $this->save_post($data, 0);
                        $report['created']++;
                    }
                    $report['ids'][] = $id;
                } catch (Exception $e) {
                    $report['errors'][] = array('index' => $index, 'message' => $e->getMessage());
                }
            }
        } catch (Exception $e) {
            throw $e;
        }
        return $report;
    }

    public function normalize_tag_input($tags)
    {
        if (is_string($tags)) {
            $tags = preg_split('/\s*,\s*/u', $tags);
        }
        if (!is_array($tags)) {
            return array();
        }
        $out = array();
        foreach ($tags as $tag) {
            if (is_array($tag)) {
                $name = isset($tag['name']) ? trim((string) $tag['name']) : '';
            } else {
                $name = trim((string) $tag);
            }
            if ($name !== '') {
                $out[] = $name;
            }
        }
        return array_values(array_unique($out));
    }

    public function ensure_installed()
    {
        $stmt = $this->dbh->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name='blog_posts'");
        $stmt->execute();
        if ($stmt->fetchColumn()) {
            return;
        }
        $migration = __DIR__ . '/../../../migrations/20261217_blog.sql';
        if (!is_file($migration)) {
            throw new RuntimeException('Не найден файл миграции блога');
        }
        $this->dbh->exec(file_get_contents($migration));
    }
}
