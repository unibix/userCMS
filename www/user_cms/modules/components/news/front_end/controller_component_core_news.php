<?php
/**
 * Публичный контроллер новостной ленты: категории, статьи, пагинация,
 * хлебные крошки, SEO-поля и разметка Schema.org NewsArticle.
 */
class controller_component_core_news extends component
{
    /** @var helper_seo */
    protected $seo;
    /** @var helper_schema */
    protected $schema;
    protected $per_page = 10;

    public function __construct($config, $url, $component, $dbh)
    {
        parent::__construct($config, $url, $component, $dbh);
        $this->load_helper('seo');
        $this->load_helper('schema');
        $this->seo = $this->helper_seo;

        $profile = array();
        $stmt = $this->dbh->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name='site_profile'");
        $stmt->execute();
        if ($stmt->fetchColumn()) {
            $stmt = $this->dbh->prepare("SELECT * FROM site_profile WHERE id = 1");
            $stmt->execute();
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $profile = $row;
            }
        }
        $this->schema = new helper_schema($profile, $this->config);
        $this->per_page = isset($this->component_config['index_page_count']) ? max(1, (int) $this->component_config['index_page_count']) : 10;
        if ($this->per_page <= 1) {
            $this->per_page = 10;
        }
        $this->data['img_folder'] = 'news';
        $this->page['head'] = $this->add_css_file('/user_cms/modules/components/news/front_end/views/style.css');
    }

    public function action_index()
    {
        return $this->dispatch(array());
    }

    public function action_else()
    {
        $actions = $this->url['actions'];
        if (count($actions) === 1 && $actions[0] === 'index') {
            $actions = array();
        }
        return $this->dispatch($actions);
    }

    protected function dispatch($actions)
    {
        $actions = array_values(array_filter(array_map('strval', (array) $actions), 'strlen'));

        if (empty($actions)) {
            return $this->show_category(0, array(), array());
        }

        $result = $this->model->find_by_actions($actions);
        if ($result['item'] === false) {
            return $this->action_404();
        }

        if ((int) $result['item']['is_category'] === 1) {
            return $this->show_category((int) $result['item']['id'], $actions, $result['labels']);
        }
        return $this->show_article($result['item'], $actions, $result['labels']);
    }

    protected function page_number($pages_count)
    {
        $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
        if ($page < 1) {
            $page = 1;
        }
        if ($pages_count > 0 && $page > $pages_count) {
            return 0;
        }
        return $page;
    }

    /**
     * @param int   $parent_id
     * @param array $actions   Уже разобранные сегменты URL категории.
     * @param array $labels    Заголовки категорий по уровням.
     */
    protected function show_category($parent_id, $actions = array(), $labels = array())
    {
        $category = $parent_id > 0 ? $this->model->get($parent_id) : null;
        if ($parent_id > 0 && (!$category || (int) $category['is_category'] !== 1 || (int) $category['date_publish'] >= time())) {
            return $this->action_404();
        }

        $total = $this->model->count_childrens($parent_id);
        $pages_count = max(1, (int) ceil($total / $this->per_page));
        $page = $this->page_number($pages_count);
        if ($page === 0) {
            return $this->action_404();
        }
        $items = $this->model->fetch_childrens($parent_id, ($page - 1) * $this->per_page, $this->per_page);

        $h1 = $category ? $category['header'] : 'Новости';
        $path = '/news' . (!empty($actions) ? '/' . implode('/', $actions) : '');
        $canonical = SITE_URL . $path . ($page > 1 ? '?page=' . $page : '');

        $crumbs = $this->build_crumbs($actions, $labels);
        $items = $this->prepare_items($items, $path);

        $title = $this->seo->title($h1, $category ? $category['title'] : '');
        $fallback = $category ? $category['overview'] : 'Актуальные новости, события и анонсы сайта ' . SITE_NAME . '.';
        if ($category && trim((string) $category['description']) === '' && trim((string) $category['overview']) === '') {
            $fallback = 'Новости и события раздела «' . $h1 . '».';
        }
        $description = $this->seo->description(
            $category ? $category['description'] : '',
            $fallback,
            $h1,
            160
        );
        $keyword_parts = array();
        if ($category) {
            $keyword_parts[] = $category['header'];
        }
        $keyword_parts[] = 'новости';
        $keyword_parts[] = 'события';
        if (SITE_NAME !== '') {
            $keyword_parts[] = SITE_NAME;
        }
        $keywords = $this->seo->keywords($category ? $category['keywords'] : '', $keyword_parts, $h1);

        $this->data = array_merge($this->data, array(
            'page_header' => $h1,
            'items' => $items,
            'category' => $category,
            'items_count' => $total,
            'pages_count' => $pages_count,
            'current_page' => $page,
            'pagination' => $this->build_pagination($page, $pages_count, $path),
            'breadcrumbs' => $crumbs,
            'current_url' => $canonical,
            'base_url' => SITE_URL . $path,
        ));

        $this->page['title'] = $title;
        $this->page['keywords'] = $keywords;
        $this->page['description'] = $description;
        $this->page['seo'] = array(
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large, max-snippet:-1',
            'type' => 'website',
            'og_title' => $title,
            'og_description' => $description,
        );
        $this->page['json_ld'] = $this->listing_schema($h1, $description, $canonical, $items, $crumbs);
        $this->page['html'] = $this->load_view('category');
        return $this->page;
    }

    protected function show_article($article, $actions = array(), $labels = array())
    {
        $h1 = $article['header'];
        $path = '/news/' . implode('/', $actions);
        $canonical = SITE_URL . $path;

        $crumbs = $this->build_crumbs($actions, $labels);
        $category_labels = array_slice($labels, 0, max(0, count($labels) - 1));

        $title = $this->seo->title($h1, $article['title']);
        $fallback = trim((string) $article['overview']) !== ''
            ? $article['overview']
            : $this->seo->excerpt_from_html($article['text'], 180);
        $description = $this->seo->description($article['description'], $fallback, $h1, 160);

        $keyword_parts = array();
        if (!empty($category_labels)) {
            $keyword_parts[] = end($category_labels);
        }
        $keyword_parts[] = 'новости';
        $keyword_parts[] = 'события';
        if (SITE_NAME !== '') {
            $keyword_parts[] = SITE_NAME;
        }
        $keywords = $this->seo->keywords($article['keywords'], $keyword_parts, $h1);

        $image = '';
        if (!empty($article['photo'])) {
            $image = SITE_URL . '/uploads/modules/news/' . rawurlencode($article['photo']);
        }
        $published = (int) $article['date_publish'];
        $modified = (int) $article['date_edit'] > 0 ? (int) $article['date_edit'] : $published;
        $published_iso = $this->seo->iso_date($published);
        $modified_iso = $this->seo->iso_date($modified);

        $this->data = array_merge($this->data, array(
            'page_header' => $h1,
            'article' => $article,
            'breadcrumbs' => $crumbs,
            'current_url' => $canonical,
            'published_iso' => $published_iso,
            'modified_iso' => $modified_iso,
            'image_url' => $image,
            'category' => null,
        ));

        $this->page['title'] = $title;
        $this->page['keywords'] = $keywords;
        $this->page['description'] = $description;
        $this->page['seo'] = array(
            'canonical' => $canonical,
            'robots' => 'index, follow, max-image-preview:large, max-snippet:-1, max-video-preview:-1',
            'type' => 'article',
            'og_title' => $title,
            'og_description' => $description,
            'published_time' => $published_iso,
            'modified_time' => $modified_iso,
            'article_author' => SITE_NAME,
            'article_section' => !empty($category_labels) ? end($category_labels) : 'Новости',
            'article_tags' => $keywords,
        );
        if ($image !== '') {
            $this->page['seo']['image'] = $image;
            $this->page['seo']['image_alt'] = $h1;
        }
        $this->page['json_ld'] = array(
            $this->breadcrumb_schema($crumbs, $canonical),
            $this->article_schema($article, $h1, $description, $keywords, $canonical, $image, $published_iso, $modified_iso, $category_labels),
        );
        $this->page['html'] = $this->load_view('article');
        return $this->page;
    }

    protected function prepare_items($items, $path)
    {
        foreach ($items as &$item) {
            $item['link'] = SITE_URL . $path . '/' . rawurlencode($item['url']);
            $item['date_text'] = date('d.m.Y H:i', (int) $item['date_publish']);
            $item['date_iso'] = $this->seo->iso_date($item['date_publish']);
            $overview = trim((string) $item['overview']);
            if ($overview === '') {
                $overview = $this->seo->excerpt_from_html($item['text'], 190);
            } else {
                $overview = $this->seo->cut($overview, 190);
            }
            $item['excerpt'] = $overview;
            $item['thumb_url'] = !empty($item['photo'])
                ? SITE_URL . '/uploads/modules/news/mini/' . rawurlencode($item['photo'])
                : '';
        }
        unset($item);
        return $items;
    }

    protected function build_crumbs($actions, $labels)
    {
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
        );
        $news = array('name' => 'Новости', 'url' => SITE_URL . '/news');
        if (empty($labels)) {
            $crumbs[] = $news;
            return $crumbs;
        }
        $crumbs[] = $news;
        $path = '/news';
        foreach ($labels as $index => $label) {
            if (isset($actions[$index])) {
                $path .= '/' . $actions[$index];
            }
            $crumbs[] = array('name' => $label, 'url' => SITE_URL . $path);
        }
        return $crumbs;
    }

    protected function build_pagination($page, $pages, $base_path)
    {
        if ($pages <= 1) {
            return '';
        }
        $link = function ($number) use ($base_path) {
            return SITE_URL . $base_path . ($number > 1 ? '?page=' . $number : '');
        };
        $html = '<nav class="news-pagination" aria-label="Страницы новостей"><ul>';
        if ($page > 1) {
            $html .= '<li><a href="' . htmlspecialchars($link($page - 1), ENT_QUOTES, 'UTF-8') . '" rel="prev">Назад</a></li>';
        }
        for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
            if ($i === $page) {
                $html .= '<li><span aria-current="page">' . $i . '</span></li>';
            } else {
                $html .= '<li><a href="' . htmlspecialchars($link($i), ENT_QUOTES, 'UTF-8') . '">' . $i . '</a></li>';
            }
        }
        if ($page < $pages) {
            $html .= '<li><a href="' . htmlspecialchars($link($page + 1), ENT_QUOTES, 'UTF-8') . '" rel="next">Вперёд</a></li>';
        }
        $html .= '</ul></nav>';
        return $html;
    }

    protected function breadcrumb_schema($crumbs, $url)
    {
        $items = array();
        foreach ($crumbs as $index => $crumb) {
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $index + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            );
        }
        return array(
            '@type' => 'BreadcrumbList',
            '@id' => $url . '#breadcrumbs',
            'itemListElement' => $items,
        );
    }

    protected function listing_schema($h1, $description, $canonical, $items, $crumbs)
    {
        $list_items = array();
        foreach ($items as $index => $item) {
            $list_items[] = array(
                '@type' => 'ListItem',
                'position' => $index + 1,
                'url' => $item['link'],
                'name' => $item['header'],
            );
        }
        $collection = array(
            '@type' => 'CollectionPage',
            '@id' => $canonical . '#webpage',
            'name' => $h1,
            'description' => $description,
            'url' => $canonical,
            'primaryImageOfPage' => array(),
            'mainEntity' => array(
                '@type' => 'ItemList',
                '@id' => $canonical . '#news',
                'name' => 'Новости',
                'itemListElement' => $list_items,
            ),
        );
        if ($this->schema->website_id() !== '') {
            $collection['isPartOf'] = array('@id' => $this->schema->website_id());
        }
        if (empty($collection['primaryImageOfPage'])) {
            unset($collection['primaryImageOfPage']);
        }
        return array($this->breadcrumb_schema($crumbs, $canonical), $collection);
    }

    protected function article_schema($article, $h1, $description, $keywords, $canonical, $image, $published_iso, $modified_iso, $category_labels)
    {
        $node = array(
            '@type' => 'NewsArticle',
            '@id' => $canonical . '#newsarticle',
            'mainEntityOfPage' => array('@type' => 'WebPage', '@id' => $canonical),
            'headline' => $h1,
            'description' => $description,
            'url' => $canonical,
            'datePublished' => $published_iso,
            'dateModified' => $modified_iso,
            'inLanguage' => defined('SITE_LANG') ? SITE_LANG : 'ru',
            'keywords' => $keywords,
            'articleSection' => !empty($category_labels) ? end($category_labels) : 'Новости',
        );
        if ($image !== '') {
            $node['image'] = array($image);
        }
        if (!empty($article['text'])) {
            $node['articleBody'] = $this->seo->clean($article['text']);
        }
        if (SITE_NAME !== '') {
            $publisher = array(
                '@type' => 'Organization',
                'name' => SITE_NAME,
                'url' => SITE_URL . '/',
            );
            if ($this->schema->organization_id() !== '') {
                $publisher['@id'] = $this->schema->organization_id();
            }
            $node['author'] = $publisher;
            $node['publisher'] = $publisher;
        }
        if ($this->schema->website_id() !== '') {
            $node['isPartOf'] = array('@id' => $this->schema->website_id());
        }
        return $node;
    }
}
