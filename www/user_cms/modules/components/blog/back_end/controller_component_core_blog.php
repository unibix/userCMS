<?php
/**
 * Админка блога: статьи, SEO-поля, статусы, таксономии, импорт/экспорт.
 */
class controller_component_core_blog extends component
{
    private function store()
    {
        return $this->model->store;
    }

    private function baseUrl($action = '', array $query = array())
    {
        $url = SITE_URL . '/admin/' . $this->component_name;
        if ($action !== '') {
            $url .= '/' . rawurlencode($action);
        }
        if (!empty($query)) {
            $url .= '?' . http_build_query($query);
        }
        return $url;
    }

    private function csrf()
    {
        if (empty($_SESSION['blog_csrf']) || !is_string($_SESSION['blog_csrf'])) {
            $_SESSION['blog_csrf'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['blog_csrf'];
    }

    private function checkCsrf()
    {
        $token = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
        if ($token === '' || !hash_equals($this->csrf(), $token)) {
            throw new RuntimeException('Неверный CSRF-токен. Обновите страницу.');
        }
    }

    private function redirectTo($url)
    {
        $this->redirect($url);
        exit();
    }

    private function flash($message, $error = '')
    {
        $_SESSION['blog_flash'] = array('message' => (string)$message, 'error' => (string)$error);
    }

    private function popFlash()
    {
        $flash = array('message' => '', 'error' => '');
        if (isset($_SESSION['blog_flash']) && is_array($_SESSION['blog_flash'])) {
            $flash = array_merge($flash, $_SESSION['blog_flash']);
            unset($_SESSION['blog_flash']);
        }
        return $flash;
    }

    private function statuses()
    {
        return array(
            'draft' => 'Черновик',
            'review' => 'На ревью',
            'scheduled' => 'Отложена',
            'published' => 'Опубликована',
            'archived' => 'Архив',
        );
    }

    private function categoryOptions($parent = 0, $depth = 0, array $rows = array(), $exclude = 0)
    {
        $out = array();
        foreach ($rows as $row) {
            if ((int)$row['parent_id'] !== (int)$parent || (int)$row['id'] === (int)$exclude) {
                continue;
            }
            $row['depth'] = $depth;
            $out[] = $row;
            $out = array_merge($out, $this->categoryOptions($row['id'], $depth + 1, $rows, $exclude));
        }
        return $out;
    }

    public function action_index()
    {
        $store = $this->store();
        $store->promote_scheduled();
        $status = isset($_GET['status']) ? (string)$_GET['status'] : '';
        $category = isset($_GET['category']) ? (int)$_GET['category'] : 0;
        $author = isset($_GET['author']) ? (int)$_GET['author'] : 0;
        $search = isset($_GET['search']) ? trim((string)$_GET['search']) : '';
        $page = max(1, isset($_GET['page']) ? (int)$_GET['page'] : 1);
        $per_page = 20;
        $filters = array('status' => $status, 'category_id' => $category, 'author_id' => $author, 'search' => $search);
        $total = $store->count_admin_posts($filters);
        $posts = $store->list_admin_posts($filters, $per_page, ($page - 1) * $per_page);
        $categories = $this->categoryOptions(0, 0, $store->get_categories());
        $flash = $this->popFlash();

        $this->data = array_merge($this->data, array(
            'page_header' => 'Блог',
            'posts' => $posts,
            'total' => $total,
            'page' => $page,
            'per_page' => $per_page,
            'pages' => max(1, (int)ceil($total / $per_page)),
            'filters' => $filters,
            'categories' => $categories,
            'authors' => $store->get_authors(),
            'statuses' => $this->statuses(),
            'csrf' => $this->csrf(),
            'flash' => $flash,
            'base_url' => $this->baseUrl(),
        ));
        $this->page['title'] = 'Блог — управление статьями';
        $this->page['keywords'] = 'блог, статьи, управление';
        $this->page['description'] = 'Управление статьями блога, SEO-полями, статусами и таксономиями.';
        $this->page['html'] = $this->load_view('table');
        return $this->page;
    }

    public function action_editor()
    {
        $store = $this->store();
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $errors = array();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->checkCsrf();
                $data = array();
                $fields = array('title', 'slug', 'excerpt', 'content', 'cover', 'status', 'published_at',
                    'category_id', 'author_id', 'series_id', 'series_position', 'meta_title', 'meta_description',
                    'meta_keywords', 'canonical', 'robots', 'og_title', 'og_description', 'og_image');
                foreach ($fields as $field) {
                    $data[$field] = isset($_POST[$field]) ? trim((string)$_POST[$field]) : '';
                }
                $data['is_featured'] = !empty($_POST['is_featured']) ? 1 : 0;
                $data['tags'] = isset($_POST['tags']) ? $this->parseTagNames((string)$_POST['tags']) : array();
                $ids = isset($_POST['related_ids']) ? preg_split('/\s*,\s*/', (string)$_POST['related_ids']) : array();
                $data['related_ids'] = array_values(array_filter(array_map('intval', $ids)));
                $data['note'] = isset($_POST['note']) ? trim((string)$_POST['note']) : '';
                $saved = $store->save_post($data, $id, $data['note']);
                $this->flash('Статья сохранена. Ревизия добавлена в историю.');
                $this->redirectTo($this->baseUrl('editor', array('id' => $saved)));
            } catch (Throwable $e) {
                $errors[] = $e->getMessage();
            }
        }

        $item = $id > 0 ? $store->get_post($id) : null;
        if (!$item) {
            $id = 0;
            $item = array(
                'id' => 0, 'title' => '', 'slug' => '', 'excerpt' => '', 'content' => '', 'cover' => '',
                'status' => 'draft', 'published_at' => time(), 'category_id' => 0, 'author_id' => 0,
                'series_id' => 0, 'series_position' => 0, 'meta_title' => '', 'meta_description' => '',
                'meta_keywords' => '', 'canonical' => '', 'robots' => 'index,follow', 'og_title' => '',
                'og_description' => '', 'og_image' => '', 'is_featured' => 0, 'tags' => array(),
            );
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (array('title', 'slug', 'excerpt', 'content', 'cover', 'status', 'published_at', 'meta_title',
                'meta_description', 'meta_keywords', 'canonical', 'robots', 'og_title', 'og_description', 'og_image') as $field) {
                if (isset($_POST[$field])) $item[$field] = (string)$_POST[$field];
            }
            $item['category_id'] = isset($_POST['category_id']) ? (int)$_POST['category_id'] : 0;
            $item['author_id'] = isset($_POST['author_id']) ? (int)$_POST['author_id'] : 0;
            $item['series_id'] = isset($_POST['series_id']) ? (int)$_POST['series_id'] : 0;
            $item['series_position'] = isset($_POST['series_position']) ? (int)$_POST['series_position'] : 0;
            $item['is_featured'] = !empty($_POST['is_featured']) ? 1 : 0;
            $item['tag_names'] = isset($_POST['tags']) ? (string)$_POST['tags'] : '';
            $item['related_text'] = isset($_POST['related_ids']) ? (string)$_POST['related_ids'] : '';
        }
        $tag_names = array();
        foreach ((array)$item['tags'] as $tag) {
            $tag_names[] = is_array($tag) ? $tag['name'] : $tag;
        }
        $related = $id > 0 ? $store->get_related($item, 100) : array();
        $related_ids = array();
        foreach ($related as $r) {
            $related_ids[] = (int)$r['id'];
        }
        $view_url = $id > 0 ? SITE_URL . $store->post_url($item) : '';
        $categories = $this->categoryOptions(0, 0, $store->get_categories());
        $this->data = array_merge($this->data, array(
            'page_header' => $id > 0 ? 'Редактирование статьи' : 'Новая статья',
            'item' => $item,
            'errors' => $errors,
            'categories' => $categories,
            'authors' => $store->get_authors(),
            'series' => $store->get_series_list(),
            'tags' => $store->get_all_tags(),
            'tag_names' => implode(', ', $tag_names),
            'related_ids' => implode(', ', $related_ids),
            'revisions' => $id > 0 ? $store->get_post_revisions($id) : array(),
            'statuses' => $this->statuses(),
            'view_url' => $view_url,
            'csrf' => $this->csrf(),
            'base_url' => $this->baseUrl(),
            'flash' => $this->popFlash(),
        ));
        $this->page['title'] = $id > 0 ? 'Редактирование статьи блога' : 'Новая статья блога';
        $this->page['keywords'] = 'блог, статья, SEO';
        $this->page['description'] = 'Редактор статьи блога с SEO-полями и историей версий.';
        $this->page['html'] = $this->load_view('editor');
        return $this->page;
    }

    public function action_delete()
    {
        try {
            $this->checkCsrf();
            $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;
            if ($id > 0) {
                $this->store()->delete_post($id);
                $this->flash('Статья удалена.');
            }
        } catch (Throwable $e) {
            $this->flash('', $e->getMessage());
        }
        $this->redirectTo($this->baseUrl());
    }

    public function action_taxonomy()
    {
        $store = $this->store();
        $type = isset($_GET['type']) ? (string)$_GET['type'] : 'category';
        $allowed = array('category' => 'Категории', 'tag' => 'Теги', 'author' => 'Авторы', 'series' => 'Серии');
        if (!isset($allowed[$type])) {
            $type = 'category';
        }
        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->checkCsrf();
                if (isset($_POST['delete'])) {
                    $id = (int)$_POST['delete'];
                    if ($type === 'category') $store->delete_category($id);
                    elseif ($type === 'tag') $store->delete_tag($id);
                    elseif ($type === 'author') $store->delete_author($id);
                    else $store->delete_series($id);
                    $this->flash('Запись справочника удалена.');
                    $this->redirectTo($this->baseUrl('taxonomy', array('type' => $type)));
                }
                $data = array();
                foreach (array('name', 'title', 'slug', 'parent_id', 'description', 'meta_title', 'meta_description',
                    'sort', 'position', 'bio', 'photo', 'same_as') as $field) {
                    if (isset($_POST[$field])) $data[$field] = trim((string)$_POST[$field]);
                }
                if ($type === 'category') $store->save_category($data, $id);
                elseif ($type === 'tag') $store->save_tag($data, $id);
                elseif ($type === 'author') $store->save_author($data, $id);
                else $store->save_series($data, $id);
                $this->flash('Справочник сохранён.');
                $this->redirectTo($this->baseUrl('taxonomy', array('type' => $type)));
            } catch (Throwable $e) {
                $this->flash('', $e->getMessage());
            }
        }

        $edit = null;
        if ($type === 'category') {
            $rows = $store->get_categories();
            $edit = $id > 0 ? $store->get_category($id) : null;
            $list = $this->categoryOptions(0, 0, $rows);
        } elseif ($type === 'tag') {
            $list = $store->get_all_tags();
            $edit = $id > 0 ? $store->find_tag_by_id($id) : null;
        } elseif ($type === 'author') {
            $list = $store->get_authors();
            $edit = $id > 0 ? $store->find_author_by_id($id) : null;
        } else {
            $list = $store->get_series_list();
            $edit = $id > 0 ? $store->find_series_by_id($id) : null;
        }
        $this->data = array_merge($this->data, array(
            'page_header' => 'Блог — ' . $allowed[$type],
            'type' => $type,
            'types' => $allowed,
            'list' => $list,
            'edit' => $edit,
            'csrf' => $this->csrf(),
            'flash' => $this->popFlash(),
            'base_url' => $this->baseUrl(),
        ));
        $this->page['title'] = 'Блог — ' . $allowed[$type];
        $this->page['keywords'] = 'блог, ' . $type;
        $this->page['description'] = 'Управление справочниками блога: ' . $allowed[$type] . '.';
        $this->page['html'] = $this->load_view('taxonomy');
        return $this->page;
    }

    public function action_import()
    {
        $store = $this->store();
        $report = null;
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                $this->checkCsrf();
                $raw = isset($_POST['json']) ? (string)$_POST['json'] : '';
                if (substr($raw, 0, 3) === "\xEF\xBB\xBF") $raw = substr($raw, 3);
                $trimmed = ltrim($raw);
                if (trim($trimmed) === '') {
                    throw new RuntimeException('Вставьте JSON-массив или CSV с заголовком.');
                }
                if ($trimmed[0] === '[' || $trimmed[0] === '{') {
                    $decoded = json_decode($raw, true);
                    if (!is_array($decoded)) {
                        throw new RuntimeException('JSON должен быть массивом статей: ' . json_last_error_msg());
                    }
                    if (isset($decoded['items']) && is_array($decoded['items'])) {
                        $decoded = $decoded['items'];
                    }
                } else {
                    $decoded = model_blog_store::parse_csv($raw);
                }
                $report = $store->import_posts($decoded, array(
                    'dry_run' => !empty($_POST['dry_run']),
                    'upsert' => !empty($_POST['upsert']),
                    'status' => isset($_POST['status']) ? (string)$_POST['status'] : 'draft',
                ));
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }
        $this->data = array_merge($this->data, array(
            'page_header' => 'Импорт статей блога',
            'report' => $report,
            'error' => $error,
            'statuses' => $this->statuses(),
            'csrf' => $this->csrf(),
            'base_url' => $this->baseUrl(),
        ));
        $this->page['title'] = 'Импорт статей блога';
        $this->page['keywords'] = 'блог, импорт, JSON, CSV';
        $this->page['description'] = 'Массовый импорт статей блога из JSON или CSV.';
        $this->page['html'] = $this->load_view('import');
        return $this->page;
    }

    public function action_export()
    {
        $items = $this->store()->export_posts(array());
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="blog-export.json"');
        echo json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit();
    }

    private function parseTagNames($value)
    {
        return array_values(array_filter(array_map('trim', preg_split('/\s*,\s*/u', $value))));
    }
}
