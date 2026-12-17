<?php
/**
 * Блок последних новостей для главной страницы.
 */
class controller_block_core_news_announce extends block
{
    public function action_index($block)
    {
        $params = $this->normalize_params($this->decode_params($block));

        $stmt = $this->dbh->prepare("SELECT url FROM main WHERE component = 'news' ORDER BY id ASC LIMIT 1");
        $stmt->execute();
        $r = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$r) {
            $this->page['html'] = '<p class="news-announce__disabled">Компонент новостей не активирован.</p>';
            return $this->page;
        }
        $component_url = trim((string) $r['url'], '/');

        $sql = "SELECT id, url, header, overview, text, photo, date_publish, parent_id
                FROM news
                WHERE is_category = 0 AND date_publish < :today";
        if ((int) $params['category_id'] >= 0) {
            $sql .= " AND parent_id = :category_id";
        }
        $sql .= " ORDER BY date_publish DESC, id DESC LIMIT :limit";
        $stmt = $this->dbh->prepare($sql);
        $stmt->bindValue(':today', time(), PDO::PARAM_INT);
        if ((int) $params['category_id'] >= 0) {
            $stmt->bindValue(':category_id', (int) $params['category_id'], PDO::PARAM_INT);
        }
        $stmt->bindValue(':limit', (int) $params['count_news'], PDO::PARAM_INT);
        $stmt->execute();
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as &$item) {
            $item['url'] = SITE_URL . '/' . $component_url . $this->get_full_url((int) $item['id']);
            $item['date_text'] = date('d.m.Y H:i', (int) $item['date_publish']);
            $item['date_iso'] = date('c', (int) $item['date_publish']);
            $item['thumb_url'] = !empty($item['photo'])
                ? SITE_URL . '/uploads/modules/news/mini/' . rawurlencode($item['photo'])
                : '';
            $overview = trim((string) $item['overview']);
            if ($overview === '') {
                $overview = trim(strip_tags((string) $item['text']));
            }
            $item['excerpt'] = $overview;
        }
        unset($item);

        $this->data['items'] = $items;
        $this->data['params'] = $params;
        $this->data['img_folder'] = 'news';
        $this->data['component_url'] = $component_url;
        $this->page['head'] = $this->add_css_file('/user_cms/modules/blocks/news_announce/views/style.css');
        $this->page['html'] = $this->load_view('news');
        return $this->page;
    }

    protected function decode_params($block)
    {
        $raw = isset($block['params']) ? $block['params'] : '';
        $params = array();
        if (is_array($raw)) {
            $params = $raw;
        } elseif (is_string($raw) && $raw !== '') {
            $decoded = @unserialize($raw, array('allowed_classes' => false));
            if (is_array($decoded)) {
                $params = $decoded;
            }
        }
        return $params;
    }

    protected function normalize_params($params)
    {
        if (!isset($params['count_news'])) {
            $params['count_news'] = 3;
        }
        $params['count_news'] = max(1, min(12, (int) $params['count_news']));
        if (!isset($params['category_id'])) {
            $params['category_id'] = -1;
        }
        $params['category_id'] = (int) $params['category_id'];
        foreach (array('show_overview', 'show_photo', 'show_all_news_link') as $key) {
            $params[$key] = isset($params[$key]) ? (bool) $params[$key] : true;
        }
        return $params;
    }

    protected function save_settings($params, $submit_name)
    {
        if (isset($_POST[$submit_name])) {
            $params = $this->normalize_params($params);
            $this->page['params'] = serialize($params);
        }
        $this->data['params'] = $this->normalize_params($params);
        $stmt = $this->dbh->prepare("SELECT id, header FROM news WHERE is_category = 1 AND date_publish < :today ORDER BY header ASC");
        $stmt->bindValue(':today', time(), PDO::PARAM_INT);
        $stmt->execute();
        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $categories[] = array('id' => 0, 'header' => 'Родительская категория');
        $categories[] = array('id' => -1, 'header' => 'Из всех категорий');
        $this->data['categories'] = $categories;
        $this->page['html'] = $this->load_view('settings');
        return $this->page;
    }

    public function action_activate()
    {
        $params = array(
            'count_news' => 3,
            'category_id' => -1,
            'show_overview' => true,
            'show_photo' => true,
            'show_all_news_link' => true,
        );
        return $this->save_settings($params, 'activate');
    }

    public function action_settings($block)
    {
        $params = $this->normalize_params($this->decode_params($block));
        if (isset($_POST['edit_settings'])) {
            $params['count_news'] = isset($_POST['count_news']) ? (int) $_POST['count_news'] : 3;
            $params['category_id'] = isset($_POST['category_id']) ? (int) $_POST['category_id'] : -1;
            $params['show_overview'] = isset($_POST['show_overview']);
            $params['show_photo'] = isset($_POST['show_photo']);
            $params['show_all_news_link'] = isset($_POST['show_all_news_link']);
        }
        return $this->save_settings($params, 'edit_settings');
    }

    public function get_full_url($id)
    {
        $url = array();
        $seen = array();
        while ($id > 0) {
            if (isset($seen[$id])) {
                return '';
            }
            $seen[$id] = true;
            $stmt = $this->dbh->prepare("SELECT url, parent_id FROM news WHERE id = :id LIMIT 1");
            $stmt->bindValue(':id', (int) $id, PDO::PARAM_INT);
            $stmt->execute();
            $item = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                return '';
            }
            $url[] = $item['url'];
            $id = (int) $item['parent_id'];
        }
        return '/' . implode('/', array_reverse($url));
    }
}
