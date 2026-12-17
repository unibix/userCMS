<?php 
class model_component_core_news extends model
{
    private $component = 'news';

    private $item_template = array(
        'id' => 0,
        'url' => '',
        'header' => '',
        'overview' => '',
        'photo' => '',
        'text' => '',
        'title' => '',
        'keywords' => '',
        'description' => '',
        'date_create' => 0,
        'date_edit' => 0,
        'date_publish' => 0,
        'parent_id' => 0,
        'is_category' => 0,
    );

    public function new_article()
    {
        $item = $this->item_template;
        $item['date_create'] = time();
        $item['date_publish'] = time();
        return $item;
    }


    public function new_category()
    {
        $item = $this->item_template;
        $item['date_create'] = time();
        $item['date_publish'] = time();
        $item['is_category'] = 1;
        return $item;
    }

    // сохранить элемент (если новый - то INSERT-ом, иначе - UPDATE-ом)
    public function save($item)
    {
        $keys = array_keys($this->item_template);
        foreach ($item as $key => $value) if (!in_array($key, $keys, true)) unset($item[$key]);

        if ($item['id'] == 0) {
            unset($item['id']);
            $fields = '('.implode(',', $keys).')';
            $placeholders = '(:'.implode(',:', $keys).')';
            $sql = "INSERT INTO news $fields VALUES $placeholders";
        } else {
            $set = array();
            foreach ($keys as $key) if ($key != 'id') $set[] = $key.'=:'.$key;
            $set = implode(',', $set);
            $sql = "UPDATE news SET $set WHERE id=:id";
        }
        $stmt = $this->dbh->prepare($sql);
        if ($stmt->execute($item)) {
            if (isset($item['id'])) return $item['id'];
            else return $this->dbh->lastInsertId();
        } else {
            return 0;
        }
    }


    public function delete_article($id)
    {
        if (is_numeric($id)) {
            $article = $this->get($id);
            if (!empty($article['photo'])) {
                $upload_dir = ROOT_DIR.'/uploads/modules/'.$this->component.'/';
                if (file_exists($upload_dir.$article['photo'])) unlink($upload_dir.$article['photo']);
                if (file_exists($upload_dir.'/mini/'.$article['photo'])) unlink($upload_dir.'/mini/'.$article['photo']);
            }
            return $this->dbh->exec("DELETE FROM news WHERE id=$id");
        }
    }


    protected function delete_child_articles($parent_id)
    {
        $child_articles = $this->dbh->query("SELECT * FROM news WHERE parent_id=$parent_id AND is_category=0");
        foreach ($child_articles as $child_article) $this->delete_article($child_article['id']);
    }
    protected function get_child_categories($parent_id)
    {
        return $this->dbh->query("SELECT id FROM news WHERE parent_id=$parent_id AND is_category=1");
    }
    // удалить категорию и рекурсивно всех потомков
    public function delete_category($id)
    {
        if (is_numeric($id)) {
            $this->delete_child_articles($id);
            $child_categories = $this->get_child_categories($id);
            foreach ($child_categories as $child_category) $this->delete_category($child_category['id']);
            $this->delete_article($id); // насамом деле удаляем категорию (просто нерекурсивно, поэтому отличие от удаления статьи нет)
        }
    }


    public function get($id)
    {
        if (is_numeric($id)) {
            $stmt = $this->dbh->prepare("SELECT * FROM news WHERE id = ?");
            $stmt->execute(array((int) $id));
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            return $row ? $row : null;
        }
        return null;
    }

    // читать потомков постранично с заданной сортировкой
    public function fetch_childrens($parent_id, $offset, $limit, $order_by, $is_asc)
    {
        if (is_numeric($parent_id) && is_numeric($offset) && is_numeric($limit) && in_array($order_by, array_keys($this->new_article()))) {
            $order_type = $is_asc ? 'ASC' : 'DESC';
            return $this->dbh->query("SELECT * FROM news WHERE parent_id=$parent_id ORDER BY $order_by $order_type LIMIT $offset,$limit");
        }
    }

    public function count_childrens($parent_id)
    {
        if (is_numeric($parent_id)) {
            $r = $this->dbh->row("SELECT COUNT(id) AS c FROM news WHERE parent_id=$parent_id");
            return $r ? $r['c'] : 0;
        }
    }

    // найти элемент, соответствующий данной комбинации экшнов в URL
    public function find_by_actions($url_actions)
    {
        $c = count($url_actions);
        $parent_id = 0;
        $result = array(
            'item' => false,
            'labels' => array(), // заголовки родительских категорий (нужны для breadcrumbs)
        );
         if ($c == 0) return $result;
         foreach ($url_actions as $n => $url) {
            $stmt = $this->dbh->prepare("SELECT * FROM news WHERE parent_id = ? AND url = ? AND is_category = 1 LIMIT 1");
            $stmt->execute(array((int) $parent_id, (string) $url));
            $category = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($n == $c-1) {
                $stmt = $this->dbh->prepare("SELECT * FROM news WHERE parent_id = ? AND url = ? AND is_category = 0 LIMIT 1");
                $stmt->execute(array((int) $parent_id, (string) $url));
                $article = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($article) {
                    $result['item'] = $article;
                    $result['labels'][] = $article['header'];
                } elseif ($category) {
                    $result['item'] = $category;
                    $result['labels'][] = $category['header'];
                } else {
                    $result['item'] = false;
                }
            } else {
                if ($category) {
                    $parent_id = $category['id'];
                    $result['labels'][] = $category['header'];
                } else {
                    $result['item'] = false;
                    break;
                }
            }
        }
        return $result;
    }

    // получить полный URL элемента по его id
    public function get_full_url($id)
    {
        $url = array();
        while ($id > 0) {
            $item = $this->get($id);
            if (!empty($item)) {
                $url[] = $item['url'];
                $id = $item['parent_id'];
            } else {
                return '';
            }
        }
        return '/'.implode('/', array_reverse($url));
    }

    // найти эл-ты с заданным url у данного родителя (используется в контроллере как проверка чтобы не возникали конфликтующие URL)
    public function find_conflict_id($url, $parent_id)
    {
        $stmt = $this->dbh->prepare("SELECT id FROM news WHERE parent_id = ? AND url = ?");
        $stmt->execute(array((int) $parent_id, (string) $url));
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        return $r ? $r['id'] : 0;
    }



    // получить список id всех дочерних категорий (рекурсивно)
    protected function get_child_categories_id_recursively($parent_id)
    {
        $result = array();
        $child_categories = $this->get_child_categories($parent_id);
        foreach ($child_categories as $child_category) {
            $result[] = $child_category['id'];
            $inner_ids = $this->get_child_categories_id_recursively($child_category['id']);
            foreach ($inner_ids as $id) $result[] = $id;
        }
        return $result; 
    }
    // получить список доступных родителей (чтобы можно было переместить категорию не образовав замкнутый цикл наследования)
    public function get_available_parents($item)
    {
        if ($item['id'] == 0 || $item['is_category'] == 0) {
            return $this->dbh->query("SELECT * FROM news WHERE is_category=1");
        } else {
            $not_available = $this->get_child_categories_id_recursively($item['id']);
            if (!empty($not_available)) {
                $not_available[] = $item['id'];
                return $this->dbh->query("SELECT * FROM news WHERE is_category=1 AND id NOT IN (".implode(',', $not_available).")");
            } else {
                return $this->dbh->query("SELECT * FROM news WHERE is_category=1 AND id!=".$item['id']);
            }
        }
    }



    // скорректировать дату публикации потомков (при проходе в глубину дерева даты публикации не должны уменьшаться. Нельзя публиковать новость раньше, чем категорию, в которой она находится)
    public function adjust_childs_date_publish($category)
    {
        $childs = $this->dbh->query("SELECT * FROM news WHERE parent_id=$category[id]");
        foreach ($childs as $child) {
            if ($child['date_publish'] < $category['date_publish']) {
                $stmt = $this->dbh->prepare("UPDATE news SET date_publish = ? WHERE id = ?");
                $stmt->execute(array((int) $category['date_publish'], (int) $child['id']));
                $child['date_publish'] = $category['date_publish'];
                if ($child['is_category'] == 1) $this->adjust_childs_date_publish($child);
            }
        }
    }

    // -----------------------------------------------------------------
    // Управление из MCP: списки, сохранение и массовый импорт.
    // -----------------------------------------------------------------

    public static function slugify($text)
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
        $text = strtolower($text);
        $text = preg_replace('/[^a-z0-9]+/', '-', $text);
        $text = trim((string) $text, '-');
        return $text !== '' ? $text : 'item';
    }

    public function normalize_date($value, $fallback = 0)
    {
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
            $ts = (int) $value;
            return $ts > 0 ? $ts : (int) $fallback;
        }
        if (is_string($value) && trim($value) !== '') {
            $ts = strtotime(trim($value));
            if ($ts !== false && $ts > 0) {
                return $ts;
            }
        }
        return (int) $fallback;
    }

    public function resolve_parent($value)
    {
        if (is_int($value) || (is_string($value) && ctype_digit(trim($value)))) {
            return (int) $value;
        }
        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }
        $stmt = $this->dbh->prepare("SELECT id FROM news WHERE is_category = 1 AND (url = ? OR LOWER(header) = LOWER(?)) LIMIT 1");
        $stmt->execute(array($value, $value));
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? (int) $row['id'] : 0;
    }

    public function admin_list($filters = array(), $limit = 50, $offset = 0)
    {
        $where = array('1=1');
        $params = array();
        if (isset($filters['is_category']) && $filters['is_category'] !== '') {
            $where[] = 'is_category = :is_category';
            $params['is_category'] = !empty($filters['is_category']) ? 1 : 0;
        }
        if (isset($filters['parent_id']) && $filters['parent_id'] !== '') {
            $where[] = 'parent_id = :parent_id';
            $params['parent_id'] = (int) $filters['parent_id'];
        }
        if (isset($filters['published']) && $filters['published'] !== '' && $filters['published'] !== 'all') {
            if ($filters['published'] === 'published') {
                $where[] = 'date_publish <= :now';
                $params['now'] = time();
            } elseif ($filters['published'] === 'scheduled') {
                $where[] = 'date_publish > :now';
                $params['now'] = time();
            }
        }
        if (!empty($filters['query'])) {
            $where[] = '(header LIKE :query OR overview LIKE :query OR text LIKE :query OR url LIKE :query)';
            $params['query'] = '%' . (string) $filters['query'] . '%';
        }
        $order = 'date_publish';
        if (!empty($filters['order']) && in_array($filters['order'], array('date_publish', 'date_edit', 'date_create', 'id', 'header'), true)) {
            $order = $filters['order'];
        }
        $limit = max(1, min(500, (int) $limit));
        $offset = max(0, (int) $offset);
        $sql = 'SELECT * FROM news WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order . ' DESC, id DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
        $stmt = $this->dbh->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function admin_count($filters = array())
    {
        $where = array('1=1');
        $params = array();
        if (isset($filters['is_category']) && $filters['is_category'] !== '') {
            $where[] = 'is_category = :is_category';
            $params['is_category'] = !empty($filters['is_category']) ? 1 : 0;
        }
        if (isset($filters['parent_id']) && $filters['parent_id'] !== '') {
            $where[] = 'parent_id = :parent_id';
            $params['parent_id'] = (int) $filters['parent_id'];
        }
        if (isset($filters['published']) && $filters['published'] !== '' && $filters['published'] !== 'all') {
            if ($filters['published'] === 'published') {
                $where[] = 'date_publish <= :now';
                $params['now'] = time();
            } elseif ($filters['published'] === 'scheduled') {
                $where[] = 'date_publish > :now';
                $params['now'] = time();
            }
        }
        if (!empty($filters['query'])) {
            $where[] = '(header LIKE :query OR overview LIKE :query OR text LIKE :query OR url LIKE :query)';
            $params['query'] = '%' . (string) $filters['query'] . '%';
        }
        $stmt = $this->dbh->prepare('SELECT COUNT(*) FROM news WHERE ' . implode(' AND ', $where));
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Сохранить новость или категорию из MCP. Возвращает id записи.
     * Поля, не переданные в $data, у существующей записи сохраняются.
     */
    public function save_item(array $data, $id = 0)
    {
        $id = (int) $id;
        $existing = $id > 0 ? $this->get($id) : null;
        if ($id > 0 && !$existing) {
            throw new RuntimeException('Новость не найдена: ' . $id);
        }
        $isCategory = array_key_exists('is_category', $data)
            ? (!empty($data['is_category']) ? 1 : 0)
            : ($existing ? (int) $existing['is_category'] : 0);
        $item = $existing ? $existing : ($isCategory ? $this->new_category() : $this->new_article());
        $item['id'] = $id;
        $item['is_category'] = $isCategory;

        $allowed = array('url', 'header', 'overview', 'photo', 'text', 'title', 'keywords', 'description');
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $item[$field] = trim((string) $data[$field]);
            }
        }
        if (array_key_exists('parent_id', $data)) {
            $item['parent_id'] = $this->resolve_parent($data['parent_id']);
        }
        if (!empty($data['parent'])) {
            $item['parent_id'] = $this->resolve_parent($data['parent']);
        }
        $parentId = (int) $item['parent_id'];
        if ($id > 0 && $parentId === $id) {
            throw new RuntimeException('Запись не может быть родителем самой себе');
        }
        if ($parentId > 0) {
            $parent = $this->get($parentId);
            if (!$parent || (int) $parent['is_category'] !== 1) {
                throw new RuntimeException('Родительская категория не найдена: ' . $parentId);
            }
            // Проверяем цикл при перемещении категории.
            $walk = $parentId;
            $guard = 0;
            while ($walk > 0 && $guard++ < 50) {
                if ($walk === $id) {
                    throw new RuntimeException('Нельзя переместить категорию внутрь её потомка');
                }
                $row = $this->get($walk);
                $walk = $row ? (int) $row['parent_id'] : 0;
            }
        }
        $item['header'] = trim((string) $item['header']);
        if ($item['header'] === '') {
            throw new RuntimeException('Не указан header (заголовок)');
        }
        $url = trim((string) $item['url']);
        $url = $url !== '' ? self::slugify($url) : self::slugify($item['header']);
        $baseUrl = $url;
        $suffix = 2;
        while ($this->find_conflict_id($url, $parentId) !== 0 && (int) $this->find_conflict_id($url, $parentId) !== $id) {
            $url = $baseUrl . '-' . $suffix++;
        }
        $item['url'] = $url;

        $fallbackDate = $existing ? (int) $existing['date_publish'] : time();
        if (array_key_exists('date_publish', $data)) {
            $item['date_publish'] = $this->normalize_date($data['date_publish'], $fallbackDate);
        } elseif (!$existing) {
            $item['date_publish'] = time();
        }
        if ($parentId > 0) {
            $parent = $this->get($parentId);
            if ($parent && (int) $item['date_publish'] < (int) $parent['date_publish']) {
                $item['date_publish'] = (int) $parent['date_publish'];
            }
        }
        $item['date_edit'] = time();
        if (!$existing) {
            $item['date_create'] = time();
        }
        $savedId = (int) $this->save($item);
        if ($savedId <= 0) {
            throw new RuntimeException('Не удалось сохранить запись news');
        }
        if ($isCategory) {
            $item['id'] = $savedId;
            $this->adjust_childs_date_publish($item);
        }
        return $savedId;
    }

    public function import_items(array $items, array $options = array())
    {
        $dryRun = !empty($options['dry_run']);
        $upsert = isset($options['upsert']) ? (bool) $options['upsert'] : true;
        $limit = isset($options['limit']) ? max(1, (int) $options['limit']) : 500;
        $items = array_slice(array_values($items), 0, $limit);
        $report = array('total' => count($items), 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => array(), 'ids' => array(), 'dry_run' => $dryRun);
        foreach ($items as $index => $item) {
            try {
                if (!is_array($item)) {
                    throw new RuntimeException('Элемент должен быть объектом');
                }
                $header = trim((string) (isset($item['header']) ? $item['header'] : (isset($item['title']) ? $item['title'] : '')));
                if ($header === '') {
                    throw new RuntimeException('Не указан header');
                }
                $item['header'] = $header;
                $isCategory = !empty($item['is_category']) ? 1 : 0;
                $parentId = 0;
                if (array_key_exists('parent_id', $item)) {
                    $parentId = $this->resolve_parent($item['parent_id']);
                    $item['parent_id'] = $parentId;
                } elseif (isset($item['parent'])) {
                    $parentId = $this->resolve_parent($item['parent']);
                    $item['parent_id'] = $parentId;
                }
                $url = trim((string) (isset($item['url']) ? $item['url'] : ''));
                $url = $url !== '' ? self::slugify($url) : self::slugify($header);
                if (!empty($item['existing_id'])) {
                    $existingId = (int) $item['existing_id'];
                    if (!$this->get($existingId)) {
                        $existingId = 0;
                    }
                } else {
                    $stmt = $this->dbh->prepare("SELECT id FROM news WHERE parent_id = ? AND url = ? AND is_category = ? LIMIT 1");
                    $stmt->execute(array($parentId, $url, $isCategory));
                    $row = $stmt->fetch(PDO::FETCH_ASSOC);
                    $existingId = $row ? (int) $row['id'] : 0;
                }
                if ($existingId > 0 && !$upsert) {
                    $report['skipped']++;
                    continue;
                }
                if ($dryRun) {
                    $report[$existingId > 0 ? 'updated' : 'created']++;
                    continue;
                }
                $savedId = $this->save_item($item, $existingId);
                $report[$existingId > 0 ? 'updated' : 'created']++;
                $report['ids'][] = $savedId;
            } catch (Exception $e) {
                $report['errors'][] = array('index' => $index, 'message' => $e->getMessage());
            }
        }
        return $report;
    }
}