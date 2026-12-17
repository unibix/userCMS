<?php
/**
 * Публичный контроллер SEO-блога: категории, теги, авторы, серии,
 * поиск, статьи, пагинация, хлебные крошки и разметка Schema.org.
 */
class controller_component_core_blog extends component
{
    /** @var helper_seo */
    protected $seo;
    /** @var helper_schema */
    protected $schema;
    protected $per_page = 9;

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
        $this->per_page = isset($this->component_config['index_page_count']) ? max(1, (int) $this->component_config['index_page_count']) : 9;
        if ($this->per_page <= 1) {
            $this->per_page = 9;
        }
        $this->data['base_url'] = SITE_URL . '/blog';
        $this->data['img_folder'] = 'blog';
        $this->page['head'] = $this->add_css_file('/user_cms/modules/components/blog/front_end/views/style.css');
    }

    public function action_index()
    {
        return $this->dispatch(array());
    }

    protected function action_404_blog()
    {
        return $this->action_404();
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
        $this->model->promote_scheduled();
        $actions = array_values(array_filter(array_map('strval', (array) $actions), 'strlen'));

        if (count($actions) === 2 && $actions[0] === 'tag') {
            $tag = $this->model->find_tag($actions[1]);
            return $tag ? $this->show_tag($tag) : $this->action_404();
        }
        if (count($actions) === 2 && $actions[0] === 'author') {
            $author = $this->model->find_author($actions[1]);
            return $author ? $this->show_author($author) : $this->action_404();
        }
        if (count($actions) === 2 && $actions[0] === 'series') {
            $series = $this->model->find_series($actions[1]);
            return $series ? $this->show_series($series) : $this->action_404();
        }
        if (count($actions) === 1 && $actions[0] === 'search') {
            return $this->show_search();
        }
        if (empty($actions)) {
            return $this->show_listing(null, array(), array());
        }

        $last = $actions[count($actions) - 1];
        $prefix = array_slice($actions, 0, -1);

        $category = $this->model->find_category($last);
        if ($category) {
            $path = array();
            foreach ($this->model->get_category_path($category['id']) as $c) {
                $path[] = $c['slug'];
            }
            if ($path === $actions) {
                return $this->show_listing($category, array('category_id' => $category['id']), $path);
            }
        }

        $post = $this->model->get_public_post($last);
        if ($post) {
            $path = array();
            foreach ($this->model->get_category_path($post['category_id']) as $c) {
                $path[] = $c['slug'];
            }
            if ($path === $prefix) {
                return $this->show_article($post);
            }
        }

        return $this->action_404();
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

    protected function show_listing($category, $filters, $category_slugs = array())
    {
        $filters = array_merge($filters, array());
        if (!empty($_GET['q'])) {
            $filters['search'] = trim((string) $_GET['q']);
        }
        $total = $this->model->count_posts($filters);
        $pages_count = max(1, (int) ceil($total / $this->per_page));
        $page = $this->page_number($pages_count);
        if ($page === 0) {
            return $this->action_404();
        }
        $posts = $this->model->list_posts($filters, $this->per_page, ($page - 1) * $this->per_page);

        $path = '/blog';
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
            array('name' => 'Блог', 'url' => SITE_URL . '/blog'),
        );
        $category_path = array();
        if ($category) {
            $category_path = $this->model->get_category_path($category['id']);
            $slug_parts = array();
            foreach ($category_path as $c) {
                $slug_parts[] = $c['slug'];
                $crumbs[] = array('name' => $c['name'], 'url' => SITE_URL . '/blog/' . implode('/', $slug_parts));
            }
            $path = '/blog/' . implode('/', $slug_parts);
        }

        if ($category) {
            $h1 = $category['name'];
            $meta_title = $category['meta_title'] !== '' ? $category['meta_title'] : '';
            $fallback_desc = $category['description'] !== '' ? $category['description'] : 'Статьи и материалы в категории «' . $category['name'] . '».';
            $canonical_path = $path;
        } else {
            $h1 = 'Статьи и инструкции';
            $meta_title = '';
            $fallback_desc = 'Полезные статьи, инструкции, обзоры и практические руководства.';
            $canonical_path = $path;
        }

        $title = $this->seo->title($h1, $meta_title);
        $description = $this->seo->description(
            $category ? $category['meta_description'] : '',
            $fallback_desc,
            $h1,
            160
        );
        $keyword_parts = array();
        if ($category) {
            $keyword_parts[] = $category['name'];
        }
        $keyword_parts[] = 'блог';
        $keyword_parts[] = 'статьи';
        $keyword_parts[] = 'инструкции';
        $keywords = $this->seo->keywords('', $keyword_parts, $h1);

        $query = array();
        if (!empty($filters['search'])) {
            $query['q'] = $filters['search'];
        }
        if ($page > 1) {
            $query['page'] = $page;
        }
        $canonical = SITE_URL . $canonical_path . (!empty($query) ? '?' . http_build_query($query) : '');

        $this->data = array_merge($this->data, array(
            'page_header' => $h1,
            'posts' => $posts,
            'category' => $category,
            'category_path' => $category_path,
            'total' => $total,
            'pages_count' => $pages_count,
            'current_page' => $page,
            'pagination' => $this->build_pagination($page, $pages_count, $canonical_path, !empty($filters['search']) ? array('q' => $filters['search']) : array()),
            'tags' => $this->model->get_tags(30),
            'categories' => $this->model->get_categories(),
            'breadcrumbs' => $crumbs,
            'current_url' => $canonical,
            'search_query' => isset($_GET['q']) ? trim((string) $_GET['q']) : '',
            'listing_type' => 'category',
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
        $blog_node = array(
            '@type' => 'Blog',
            '@id' => SITE_URL . '/blog#blog',
            'name' => $category ? $category['name'] : 'Блог',
            'description' => $description,
            'url' => $canonical,
            'inLanguage' => defined('SITE_LANG') ? SITE_LANG : 'ru',
        );
        if ($this->schema->organization_id() !== '') {
            $blog_node['publisher'] = array('@id' => $this->schema->organization_id());
        }
        $this->page['json_ld'] = array($this->breadcrumb_schema($crumbs), $blog_node);
        $this->page['html'] = $this->load_view('category');
        return $this->page;
    }

    protected function show_article($post)
    {
        $this->model->increment_views($post['id']);
        $post['views'] = (int) $post['views'] + 1;

        $processed = $this->seo->toc($post['content']);
        $post['content'] = $processed['html'];
        $post['toc'] = $processed['items'];
        $post['reading_time'] = $this->seo->reading_time($post['content']);
        $post['tags'] = $this->model->get_post_tags($post['id']);

        $tags = array();
        foreach ($post['tags'] as $tag) {
            $tags[] = $tag['name'];
        }

        $url_path = $this->model->post_url($post);
        $canonical = !empty($post['canonical']) ? $post['canonical'] : SITE_URL . $url_path;
        if (preg_match('#^/#', $canonical)) {
            $canonical = SITE_URL . $canonical;
        }
        $category_path = $this->model->get_category_path($post['category_id']);
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
            array('name' => 'Блог', 'url' => SITE_URL . '/blog'),
        );
        $slug_parts = array();
        foreach ($category_path as $c) {
            $slug_parts[] = $c['slug'];
            $crumbs[] = array('name' => $c['name'], 'url' => SITE_URL . '/blog/' . implode('/', $slug_parts));
        }
        $crumbs[] = array('name' => $post['title'], 'url' => SITE_URL . $url_path);

        $h1 = $post['title'];
        $meta_title = trim((string) $post['meta_title']);
        $title = $this->seo->title($h1, $meta_title);
        $description = $this->seo->description(
            $post['meta_description'],
            $post['excerpt'] !== '' ? $post['excerpt'] : $this->seo->excerpt_from_html($post['content'], 200),
            $h1,
            160
        );
        $keyword_parts = $tags;
        if (!empty($post['category_name'])) {
            $keyword_parts[] = $post['category_name'];
        }
        $keyword_parts[] = 'блог';
        $keywords = $this->seo->keywords($post['meta_keywords'], $keyword_parts, $h1);

        $robots = isset($post['robots']) && $post['robots'] !== '' ? $post['robots'] : 'index, follow, max-image-preview:large';
        $robots = preg_replace('/[^a-z,\- ]/i', '', $robots);

        $image = $post['og_image'] !== '' ? $post['og_image'] : $post['cover'];
        if ($image === '' && !empty($this->config['default_og_image'])) {
            $image = $this->config['default_og_image'];
        }
        $image = $image !== '' ? $this->schema->abs_url($image) : '';

        $og_title = $post['og_title'] !== '' ? $post['og_title'] : $title;
        $og_description = $post['og_description'] !== '' ? $post['og_description'] : $description;

        $author_url = !empty($post['author_slug']) ? SITE_URL . '/blog/author/' . $post['author_slug'] : '';
        $schema_node = array(
            '@type' => 'BlogPosting',
            '@id' => $canonical . '#article',
            'mainEntityOfPage' => array('@type' => 'WebPage', '@id' => $canonical),
            'headline' => $h1,
            'description' => $description,
            'url' => $canonical,
            'datePublished' => $this->seo->iso_date($post['published_at']),
            'dateModified' => $this->seo->iso_date($post['updated_at']),
            'inLanguage' => defined('SITE_LANG') ? SITE_LANG : 'ru',
            'wordCount' => str_word_count(strip_tags($post['content'])),
            'keywords' => $keywords,
            'articleSection' => isset($post['category_name']) ? $post['category_name'] : '',
        );
        if ($image !== '') {
            $schema_node['image'] = array($image);
        }
        if (!empty($post['author_name'])) {
            $author_node = array(
                '@type' => 'Person',
                'name' => $post['author_name'],
            );
            if ($author_url !== '') {
                $author_node['url'] = $author_url;
            }
            if (!empty($post['author_position'])) {
                $author_node['jobTitle'] = $post['author_position'];
            }
            if (!empty($post['author_bio'])) {
                $author_node['description'] = $post['author_bio'];
            }
            if (!empty($post['author_photo'])) {
                $author_node['image'] = $this->schema->abs_url('/uploads/modules/blog/authors/' . $post['author_photo']);
            }
            $schema_node['author'] = $author_node;
            if ($author_url !== '') {
                $schema_node['author']['@id'] = $author_url . '#person';
            }
        }
        if ($this->schema->organization_id() !== '') {
            $schema_node['publisher'] = array('@id' => $this->schema->organization_id());
        }

        $this->data = array_merge($this->data, array(
            'page_header' => $h1,
            'post' => $post,
            'article' => $post,
            'breadcrumbs' => $crumbs,
            'related' => $this->model->get_related($post, 3),
            'series_posts' => $post['series_id'] ? $this->model->get_series_posts($post['series_id'], $post['id']) : array(),
            'categories' => $this->model->get_categories(),
            'tags' => $this->model->get_tags(30),
            'current_url' => $canonical,
        ));

        $this->page['title'] = $title;
        $this->page['keywords'] = $keywords;
        $this->page['description'] = $description;
        $this->page['seo'] = array(
            'canonical' => $canonical,
            'robots' => $robots,
            'type' => 'article',
            'og_title' => $og_title,
            'og_description' => $og_description,
            'published_time' => $this->seo->iso_date($post['published_at']),
            'modified_time' => $this->seo->iso_date($post['updated_at']),
            'article_author' => !empty($post['author_name']) ? $post['author_name'] : '',
            'article_section' => isset($post['category_name']) ? $post['category_name'] : '',
            'article_tags' => implode(', ', $tags),
        );
        if ($image !== '') {
            $this->page['seo']['image'] = $image;
            $this->page['seo']['image_alt'] = $h1;
        }
        $this->page['json_ld'] = array($this->breadcrumb_schema($crumbs), $schema_node);
        $this->page['html'] = $this->load_view('article');
        return $this->page;
    }

    protected function finalize_listing($result, $h1, $title, $description, $keywords, $breadcrumbs, $base_path, $query = array(), $robots = 'index, follow, max-image-preview:large, max-snippet:-1')
    {
        $last_url = end($breadcrumbs);
        $canonical = $last_url['url'];
        $page = isset($result['current_page']) ? (int) $result['current_page'] : 1;
        if ($page > 1) {
            $params = $query;
            $params['page'] = $page;
            $canonical .= '?' . http_build_query($params);
        } elseif (!empty($query)) {
            $canonical .= '?' . http_build_query($query);
        }
        $this->data['page_header'] = $h1;
        $this->data['breadcrumbs'] = $breadcrumbs;
        $this->data['current_url'] = $canonical;
        $this->data['pagination'] = $this->build_pagination($page, isset($result['pages_count']) ? (int) $result['pages_count'] : 1, $base_path, $query);
        $result['title'] = $title;
        $result['keywords'] = $keywords;
        $result['description'] = $description;
        $result['seo'] = array(
            'canonical' => $canonical,
            'robots' => $robots,
            'type' => 'website',
            'og_title' => $title,
            'og_description' => $description,
        );
        if (isset($result['json_ld'][0])) {
            $result['json_ld'][0] = $this->breadcrumb_schema($breadcrumbs);
        }
        $result['html'] = $this->load_view('category');
        return $result;
    }

    protected function show_tag($tag)
    {
        $result = $this->show_listing(null, array('tag_id' => $tag['id']), array());
        $h1 = 'Статьи по тегу «' . $tag['name'] . '»';
        $title = $this->seo->title($h1, '');
        $description = $this->seo->description('', 'Публикации блога по теме «' . $tag['name'] . '»: статьи, инструкции и обзоры.', $h1, 160);
        $keywords = $this->seo->keywords('', array($tag['name'], 'блог', 'статьи'), $h1);
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
            array('name' => 'Блог', 'url' => SITE_URL . '/blog'),
            array('name' => 'Тег «' . $tag['name'] . '»', 'url' => SITE_URL . '/blog/tag/' . $tag['slug']),
        );
        $this->data['listing_type'] = 'tag';
        return $this->finalize_listing($result, $h1, $title, $description, $keywords, $crumbs, '/blog/tag/' . $tag['slug']);
    }

    protected function show_author($author)
    {
        $result = $this->show_listing(null, array('author_id' => $author['id']), array());
        $h1 = 'Автор: ' . $author['name'];
        $fallback = $author['meta_description'] !== '' ? $author['meta_description'] : ($author['bio'] !== '' ? $author['bio'] : 'Статьи автора ' . $author['name'] . '.');
        $title = $this->seo->title($h1, $author['meta_title'] !== '' ? $author['meta_title'] : '');
        $description = $this->seo->description($author['meta_description'], $fallback, $h1, 160);
        $keywords = $this->seo->keywords('', array($author['name'], 'автор', 'блог'), $h1);
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
            array('name' => 'Блог', 'url' => SITE_URL . '/blog'),
            array('name' => $author['name'], 'url' => SITE_URL . '/blog/author/' . $author['slug']),
        );
        $this->data['author'] = $author;
        $this->data['listing_type'] = 'author';
        return $this->finalize_listing($result, $h1, $title, $description, $keywords, $crumbs, '/blog/author/' . $author['slug']);
    }

    protected function show_series($series)
    {
        $result = $this->show_listing(null, array('series_id' => $series['id']), array());
        $h1 = 'Серия: ' . $series['title'];
        $title = $this->seo->title($h1, '');
        $description = $this->seo->description('', $series['description'] !== '' ? $series['description'] : 'Статьи серии «' . $series['title'] . '».', $h1, 160);
        $keywords = $this->seo->keywords('', array($series['title'], 'серия статей', 'блог'), $h1);
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
            array('name' => 'Блог', 'url' => SITE_URL . '/blog'),
            array('name' => 'Серия «' . $series['title'] . '»', 'url' => SITE_URL . '/blog/series/' . $series['slug']),
        );
        $this->data['series'] = $series;
        $this->data['listing_type'] = 'series';
        return $this->finalize_listing($result, $h1, $title, $description, $keywords, $crumbs, '/blog/series/' . $series['slug']);
    }

    protected function show_search()
    {
        $q = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
        $result = $this->show_listing(null, array('search' => $q), array());
        $h1 = $q !== '' ? 'Результаты поиска: ' . $q : 'Поиск по блогу';
        $title = $this->seo->title($h1, '');
        $description = $this->seo->description('', 'Поиск по статьям и инструкциям блога.', $h1, 160);
        $keywords = $this->seo->keywords('', array($q !== '' ? $q : 'поиск', 'блог'), $h1);
        $crumbs = array(
            array('name' => 'Главная', 'url' => SITE_URL . '/'),
            array('name' => 'Блог', 'url' => SITE_URL . '/blog'),
            array('name' => 'Поиск', 'url' => SITE_URL . '/blog/search'),
        );
        $this->data['listing_type'] = 'search';
        $result = $this->finalize_listing($result, $h1, $title, $description, $keywords, $crumbs, '/blog/search', $q !== '' ? array('q' => $q) : array(), 'noindex, follow');
        if (!empty($result['json_ld'])) {
            unset($result['json_ld'][1]);
            $result['json_ld'] = array_values($result['json_ld']);
        }
        return $result;
    }

    protected function build_pagination($page, $pages, $base_path, $query = array())
    {
        if ($pages <= 1) {
            return '';
        }
        $link = function ($number) use ($base_path, $query) {
            $params = $query;
            if ($number > 1) {
                $params['page'] = $number;
            }
            return SITE_URL . $base_path . (!empty($params) ? '?' . http_build_query($params) : '');
        };
        $html = '<nav class="blog-pagination" aria-label="Страницы"><ul>';
        if ($page > 1) {
            $html .= '<li><a href="' . $link($page - 1) . '" rel="prev">Назад</a></li>';
        }
        for ($i = max(1, $page - 2); $i <= min($pages, $page + 2); $i++) {
            if ($i === $page) {
                $html .= '<li><span aria-current="page">' . $i . '</span></li>';
            } else {
                $html .= '<li><a href="' . $link($i) . '">' . $i . '</a></li>';
            }
        }
        if ($page < $pages) {
            $html .= '<li><a href="' . $link($page + 1) . '" rel="next">Вперёд</a></li>';
        }
        $html .= '</ul></nav>';
        return $html;
    }

    protected function breadcrumb_schema($crumbs)
    {
        $items = array();
        foreach ($crumbs as $i => $crumb) {
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $crumb['name'],
                'item' => $crumb['url'],
            );
        }
        return array(
            '@type' => 'BreadcrumbList',
            '@id' => end($crumbs)['url'] . '#breadcrumbs',
            'itemListElement' => $items,
        );
    }
}
