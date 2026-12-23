<?php
$e = function ($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
};
$base = isset($base_url) ? $base_url : SITE_URL . '/blog';
?>
<div class="blog-page blog">
    <div class="blog-shell">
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

            <header class="blog-hero">
                <p class="blog-eyebrow">Блог сайта</p>
                <h1 class="page_name"><?= $e($page_header) ?></h1>
                <?php if (!empty($category) && !empty($category['description'])) { ?>
                    <p class="blog-lead"><?= $e($category['description']) ?></p>
                <?php } elseif (empty($search_query)) { ?>
                    <p class="blog-lead">Практические руководства, обзоры и ответы на вопросы. Материалы регулярно обновляются.</p>
                <?php } ?>
                <form class="blog-search" action="<?= $e($base) ?>/search" method="get" role="search">
                    <label class="sr-only" for="blog-search-q">Поиск по блогу</label>
                    <input id="blog-search-q" type="search" name="q" value="<?= $e($search_query) ?>" placeholder="Поиск по статьям…" autocomplete="off">
                    <button type="submit">Найти</button>
                </form>
            </header>

            <?php if (empty($posts)) { ?>
                <div class="blog-empty">
                    <h2>Статьи не найдены</h2>
                    <p><?= $search_query !== '' ? 'Попробуйте изменить запрос или посмотрите все публикации.' : 'В этом разделе пока нет опубликованных материалов.' ?></p>
                    <a class="blog-button" href="<?= $e($base) ?>">Все статьи</a>
                </div>
            <?php } else { ?>
                <div class="blog-grid">
                    <?php foreach ($posts as $post) { ?>
                        <?php $reading = (int) $post['reading_time']; ?>
                        <article class="blog-card">
                            <a class="blog-card-cover" href="<?= $e(SITE_URL . $post['url']) ?>" tabindex="-1" aria-hidden="true">
                                <?php if (!empty($post['cover'])) { ?>
                                    <img src="<?= $e(SITE_URL . '/uploads/modules/blog/' . ltrim((string) $post['cover'], '/')) ?>" alt="<?= $e($post['title']) ?>" loading="lazy" decoding="async">
                                <?php } else { ?>
                                    <span class="blog-card-placeholder" aria-hidden="true"><?= $e(mb_strtoupper(mb_substr($post['title'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                                <?php } ?>
                            </a>
                            <div class="blog-card-body">
                                <p class="blog-card-meta">
                                    <?php if (!empty($post['category_name'])) { ?>
                                        <a href="<?= $e(SITE_URL . (strpos($post['url'], '/') !== false ? substr($post['url'], 0, strrpos($post['url'], '/')) : '/blog')) ?>"><?= $e($post['category_name']) ?></a>
                                        <span aria-hidden="true">·</span>
                                    <?php } ?>
                                    <time datetime="<?= date('c', (int) $post['published_at']) ?>"><?= date('d.m.Y', (int) $post['published_at']) ?></time>
                                    <?php if ($reading > 0) { ?>
                                        <span aria-hidden="true">·</span>
                                        <span><?= $reading ?> мин чтения</span>
                                    <?php } ?>
                                </p>
                                <h2 class="blog-card-title"><a href="<?= $e(SITE_URL . $post['url']) ?>"><?= $e($post['title']) ?></a></h2>
                                <?php if (!empty($post['excerpt'])) { ?>
                                    <p class="blog-card-excerpt"><?= $e($post['excerpt']) ?></p>
                                <?php } ?>
                                <a class="blog-card-more" href="<?= $e(SITE_URL . $post['url']) ?>">Читать статью <span aria-hidden="true">→</span></a>
                            </div>
                        </article>
                    <?php } ?>
                </div>
                <?= isset($pagination) ? $pagination : '' ?>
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
                            <a href="<?= $e(SITE_URL . '/blog/tag/' . $tag['slug']) ?>"><?= $e($tag['name']) ?> <span><?= (int) $tag['posts_count'] ?></span></a>
                        <?php } ?>
                    </div>
                </section>
            <?php } ?>
            <section class="blog-widget blog-widget-cta">
                <h2>Нужна консультация?</h2>
                <p>Расскажите о задаче — подскажем решение и подготовим предложение.</p>
                <a class="blog-button" href="<?= $e(SITE_URL) ?>/feedback">Связаться</a>
            </section>
        </aside>
    </div>
</div>
