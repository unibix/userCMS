<?php
$e = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$post = isset($post) ? $post : $article;
$category_link = '';
if (!empty($post['category_id'])) {
    $last_url = end($breadcrumbs);
    $category_crumbs = array_slice($breadcrumbs, 2, max(0, count($breadcrumbs) - 3));
    if (!empty($category_crumbs)) {
        $category_crumb = end($category_crumbs);
        $category_link = $category_crumb['url'];
        $category_name = $category_crumb['name'];
    }
}
?>
<div class="blog-page blog">
    <div class="blog-shell blog-shell-article">
        <main id="main" class="main blog">
            <nav class="blog-breadcrumbs" aria-label="Хлебные крошки">
                <ol>
                    <?php foreach ($breadcrumbs as $i => $crumb) { ?>
                        <li>
                            <?php if ($i < count($breadcrumbs) - 1) { ?>
                                <a href="<?= $e($crumb['url']) ?>"><?= $e($crumb['name']) ?></a>
                            <?php } else { ?>
                                <span aria-current="page"><?= $e($crumb['name']) ?></span>
                            <?php } ?>
                        </li>
                    <?php } ?>
                </ol>
            </nav>

            <article class="blog-article">
                <header class="blog-article-header">
                    <?php if ($category_link !== '') { ?>
                        <a class="blog-article-category" href="<?= $e($category_link) ?>"><?= $e(isset($category_name) ? $category_name : '') ?></a>
                    <?php } ?>
                    <h1 class="page_name"><?= $e($post['title']) ?></h1>
                    <?php if (!empty($post['excerpt'])) { ?>
                        <p class="blog-article-lead"><?= $e($post['excerpt']) ?></p>
                    <?php } ?>
                    <div class="blog-article-meta">
                        <?php if (!empty($post['author_name'])) { ?>
                            <span class="blog-author-chip">
                                <?php if (!empty($post['author_photo'])) { ?>
                                    <img src="<?= $e(SITE_URL . '/uploads/modules/blog/authors/' . $post['author_photo']) ?>" alt="" width="36" height="36" loading="lazy">
                                <?php } ?>
                                <span>
                                    <?php if (!empty($post['author_slug'])) { ?>
                                        <a href="<?= $e(SITE_URL . '/blog/author/' . $post['author_slug']) ?>" rel="author"><?= $e($post['author_name']) ?></a>
                                    <?php } else { ?>
                                        <?= $e($post['author_name']) ?>
                                    <?php } ?>
                                    <?php if (!empty($post['author_position'])) { ?>
                                        <small><?= $e($post['author_position']) ?></small>
                                    <?php } ?>
                                </span>
                            </span>
                        <?php } ?>
                        <time datetime="<?= date('c', (int) $post['published_at']) ?>"><?= date('d.m.Y', (int) $post['published_at']) ?></time>
                        <?php if (!empty($post['reading_time'])) { ?>
                            <span><?= (int) $post['reading_time'] ?> мин чтения</span>
                        <?php } ?>
                        <?php if (!empty($post['views'])) { ?>
                            <span><?= (int) $post['views'] ?> просмотров</span>
                        <?php } ?>
                    </div>
                </header>

                <?php if (!empty($post['cover'])) { ?>
                    <figure class="blog-article-cover">
                        <img src="<?= $e(SITE_URL . '/uploads/modules/blog/' . ltrim((string) $post['cover'], '/')) ?>" alt="<?= $e($post['title']) ?>" decoding="async">
                    </figure>
                <?php } ?>

                <div class="blog-article-layout<?= !empty($post['toc']) ? ' has-toc' : '' ?>">
                    <?php if (!empty($post['toc'])) { ?>
                        <aside class="blog-toc" aria-label="Содержание статьи">
                            <h2>Содержание</h2>
                            <ol>
                                <?php foreach ($post['toc'] as $toc_item) { ?>
                                    <li class="blog-toc-level-<?= (int) $toc_item['level'] ?>"><a href="#<?= $e($toc_item['id']) ?>"><?= $e($toc_item['title']) ?></a></li>
                                <?php } ?>
                            </ol>
                        </aside>
                    <?php } ?>

                    <div class="blog-content">
                        <?= $post['content'] ?>
                    </div>
                </div>

                <?php if (!empty($post['tags'])) { ?>
                    <footer class="blog-article-tags">
                        <span>Теги:</span>
                        <?php foreach ($post['tags'] as $tag) { ?>
                            <a href="<?= $e(SITE_URL . '/blog/tag/' . $tag['slug']) ?>"><?= $e($tag['name']) ?></a>
                        <?php } ?>
                    </footer>
                <?php } ?>
            </article>

            <?php if (!empty($series_posts)) { ?>
                <section class="blog-series" aria-labelledby="blog-series-title">
                    <h2 id="blog-series-title">Другие статьи серии</h2>
                    <ol>
                        <?php foreach ($series_posts as $series_post) { ?>
                            <li><a href="<?= $e(SITE_URL . $series_post['url']) ?>"><?= $e($series_post['title']) ?></a></li>
                        <?php } ?>
                    </ol>
                </section>
            <?php } ?>

            <?php if (!empty($related)) { ?>
                <section class="blog-related" aria-labelledby="blog-related-title">
                    <h2 id="blog-related-title">Похожие статьи</h2>
                    <div class="blog-grid blog-grid-related">
                        <?php foreach ($related as $related_post) { ?>
                            <article class="blog-card">
                                <a class="blog-card-cover" href="<?= $e(SITE_URL . $related_post['url']) ?>" tabindex="-1" aria-hidden="true">
                                    <?php if (!empty($related_post['cover'])) { ?>
                                        <img src="<?= $e(SITE_URL . '/uploads/modules/blog/' . ltrim((string) $related_post['cover'], '/')) ?>" alt="<?= $e($related_post['title']) ?>" loading="lazy" decoding="async">
                                    <?php } else { ?>
                                        <span class="blog-card-placeholder" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($related_post['title'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                                    <?php } ?>
                                </a>
                                <div class="blog-card-body">
                                    <p class="blog-card-meta"><time datetime="<?= date('c', (int) $related_post['published_at']) ?>"><?= date('d.m.Y', (int) $related_post['published_at']) ?></time></p>
                                    <h3 class="blog-card-title"><a href="<?= $e(SITE_URL . $related_post['url']) ?>"><?= $e($related_post['title']) ?></a></h3>
                                </div>
                            </article>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>

            <?php if (!empty($post['author_name'])) { ?>
                <section class="blog-author-box" aria-label="Об авторе">
                    <?php if (!empty($post['author_photo'])) { ?>
                        <img src="<?= $e(SITE_URL . '/uploads/modules/blog/authors/' . $post['author_photo']) ?>" alt="" width="88" height="88" loading="lazy">
                    <?php } ?>
                    <div>
                        <h2>Об авторе</h2>
                        <p class="blog-author-name">
                            <?php if (!empty($post['author_slug'])) { ?>
                                <a href="<?= $e(SITE_URL . '/blog/author/' . $post['author_slug']) ?>"><?= $e($post['author_name']) ?></a>
                            <?php } else { ?>
                                <?= $e($post['author_name']) ?>
                            <?php } ?>
                        </p>
                        <?php if (!empty($post['author_bio'])) { ?>
                            <p><?= $e($post['author_bio']) ?></p>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>
        </main>

        <aside class="blog-sidebar" aria-label="Разделы блога">
            <section class="blog-widget">
                <h2>Категории</h2>
                <ul class="blog-category-list">
                    <?php foreach ($categories as $item) { ?>
                        <li>
                            <a href="<?= $e(SITE_URL . $item['url']) ?>">
                                <span><?= $e($item['name']) ?></span>
                                <span class="blog-count"><?= (int) $item['posts_count'] ?></span>
                            </a>
                        </li>
                    <?php } ?>
                </ul>
            </section>
            <?php if (!empty($tags)) { ?>
                <section class="blog-widget">
                    <h2>Теги</h2>
                    <div class="blog-tag-cloud">
                        <?php foreach ($tags as $tag) { ?>
                            <a href="<?= $e(SITE_URL . '/blog/tag/' . $tag['slug']) ?>"><?= $e($tag['name']) ?></a>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>
        </aside>
    </div>
</div>
