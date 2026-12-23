<?php
$h = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$query = function (array $extra = array()) use ($filters) {
    $params = array_filter(array(
        'status' => $filters['status'],
        'category' => $filters['category_id'] ?: '',
        'author' => $filters['author_id'] ?: '',
        'search' => $filters['search'],
    ), function ($v) { return $v !== '' && $v !== null; });
    return http_build_query(array_merge($params, $extra));
};
?>
<style>
    .blog { max-width: 1280px; }
    .blog .blog-admin__head { display:flex; align-items:center; justify-content:space-between; gap:16px; flex-wrap:wrap; margin-bottom:18px; }
    .blog .blog-admin__head h1 { margin:0; }
    .blog .blog-admin__actions { display:flex; gap:8px; flex-wrap:wrap; }
    .blog .blog-admin__filters { display:flex; gap:8px; flex-wrap:wrap; align-items:end; margin:0 0 18px; padding:14px; background:#fff; border:1px solid #dde3ea; border-radius:10px; }
    .blog .blog-admin__filters label { display:grid; gap:4px; font-size:12px; color:#4b5563; }
    .blog .blog-admin__filters input, .blog .blog-admin__filters select { min-width:160px; }
    .blog table.main td, .blog table.main th { vertical-align:middle; }
    .blog .blog-admin__title { font-weight:600; }
    .blog .blog-admin__slug { color:#6b7280; font-size:12px; }
    .blog .blog-admin__badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:12px; background:#eef2f7; color:#374151; white-space:nowrap; }
    .blog .blog-admin__badge--published { background:#e7f6ec; color:#166534; }
    .blog .blog-admin__badge--draft { background:#f3f4f6; color:#4b5563; }
    .blog .blog-admin__badge--review { background:#fff7e6; color:#92400e; }
    .blog .blog-admin__badge--scheduled { background:#e8f0ff; color:#1d4ed8; }
    .blog .blog-admin__badge--archived { background:#f3f4f6; color:#6b7280; }
    .blog .blog-admin__tags { display:flex; gap:4px; flex-wrap:wrap; }
    .blog .blog-admin__tag { font-size:11px; padding:1px 6px; border-radius:4px; background:#f1f5f9; color:#475569; }
    .blog .blog-admin__row-actions { display:flex; gap:10px; align-items:center; white-space:nowrap; }
    .blog .blog-admin__pagination { display:flex; gap:6px; flex-wrap:wrap; margin-top:16px; }
    .blog .blog-admin__pagination a, .blog .blog-admin__pagination span { padding:6px 10px; border:1px solid #d1d5db; border-radius:6px; text-decoration:none; }
    .blog .blog-admin__pagination .active { background:#1f2937; color:#fff; border-color:#1f2937; }
    .blog .blog-admin__notice { padding:12px 14px; border-radius:8px; margin-bottom:16px; }
    .blog .blog-admin__notice--ok { background:#ecfdf3; border:1px solid #a7f3d0; color:#065f46; }
    .blog .blog-admin__notice--error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
</style>
<main id="main" class="main blog">
    <div class="blog-admin__head">
        <h1 class="page_name">Блог</h1>
        <div class="blog-admin__actions">
            <a class="button" href="<?= $h($base_url . '/editor') ?>">Добавить статью</a>
            <a class="button" href="<?= $h($base_url . '/taxonomy?type=category') ?>">Категории</a>
            <a class="button" href="<?= $h($base_url . '/taxonomy?type=tag') ?>">Теги</a>
            <a class="button" href="<?= $h($base_url . '/taxonomy?type=author') ?>">Авторы</a>
            <a class="button" href="<?= $h($base_url . '/taxonomy?type=series') ?>">Серии</a>
            <a class="button" href="<?= $h($base_url . '/import') ?>">Импорт</a>
            <a class="button" href="<?= $h($base_url . '/export') ?>">Экспорт JSON</a>
        </div>
    </div>
    <?php if (!empty($flash['message'])) { ?><div class="blog-admin__notice blog-admin__notice--ok"><?= $h($flash['message']) ?></div><?php } ?>
    <?php if (!empty($flash['error'])) { ?><div class="blog-admin__notice blog-admin__notice--error"><?= $h($flash['error']) ?></div><?php } ?>

    <form class="blog-admin__filters" method="get" action="<?= $h($base_url) ?>">
        <label>Статус
            <select name="status">
                <option value="">Все статусы</option>
                <?php foreach ($statuses as $key => $label) { ?>
                    <option value="<?= $h($key) ?>"<?= $filters['status'] === $key ? ' selected' : '' ?>><?= $h($label) ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Категория
            <select name="category">
                <option value="0">Все категории</option>
                <?php foreach ($categories as $category) { ?>
                    <option value="<?= (int)$category['id'] ?>"<?= (int)$filters['category_id'] === (int)$category['id'] ? ' selected' : '' ?>><?= str_repeat('— ', (int)$category['depth']) . $h($category['name']) ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Автор
            <select name="author">
                <option value="0">Все авторы</option>
                <?php foreach ($authors as $author) { ?>
                    <option value="<?= (int)$author['id'] ?>"<?= (int)$filters['author_id'] === (int)$author['id'] ? ' selected' : '' ?>><?= $h($author['name']) ?></option>
                <?php } ?>
            </select>
        </label>
        <label>Поиск
            <input type="search" name="search" value="<?= $h($filters['search']) ?>" placeholder="Заголовок, slug, анонс">
        </label>
        <button type="submit" class="button">Показать</button>
        <a class="button" href="<?= $h($base_url) ?>">Сбросить</a>
    </form>

    <?php if (empty($posts)) { ?>
        <p>Статей пока нет. <a href="<?= $h($base_url . '/editor') ?>">Создайте первую статью</a>.</p>
    <?php } else { ?>
        <table class="main">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Статья</th>
                    <th>Категория</th>
                    <th>Автор</th>
                    <th>Статус</th>
                    <th>Дата</th>
                    <th>Теги</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($posts as $post) { ?>
                <tr>
                    <td><?= (int)$post['id'] ?></td>
                    <td>
                        <a class="blog-admin__title" href="<?= $h($base_url . '/editor?id=' . (int)$post['id']) ?>"><?= $h($post['title']) ?></a>
                        <div class="blog-admin__slug">/<?= $h($post['slug']) ?><?= !empty($post['is_featured']) ? ' · закреплена' : '' ?></div>
                    </td>
                    <td><?= $h($post['category_name'] ?: '—') ?></td>
                    <td><?= $h($post['author_name'] ?: '—') ?></td>
                    <td><span class="blog-admin__badge blog-admin__badge--<?= $h($post['status']) ?>"><?= $h(isset($statuses[$post['status']]) ? $statuses[$post['status']] : $post['status']) ?></span></td>
                    <td><?= $post['published_at'] > 0 ? $h(date('d.m.Y H:i', (int)$post['published_at'])) : '—' ?></td>
                    <td>
                        <div class="blog-admin__tags">
                            <?php foreach ((array)$post['tags'] as $tag) { ?><span class="blog-admin__tag"><?= $h($tag['name']) ?></span><?php } ?>
                        </div>
                    </td>
                    <td>
                        <div class="blog-admin__row-actions">
                            <a href="<?= $h($base_url . '/editor?id=' . (int)$post['id']) ?>">Изменить</a>
                            <form method="post" action="<?= $h($base_url . '/delete') ?>" onsubmit="return confirm('Удалить статью?');" style="display:inline">
                                <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                <input type="hidden" name="id" value="<?= (int)$post['id'] ?>">
                                <button type="submit" class="link" style="color:#b91c1c">Удалить</button>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
        <?php if ((int)$pages > 1) { ?>
            <nav class="blog-admin__pagination" aria-label="Страницы">
                <?php for ($i = 1; $i <= (int)$pages; $i++) { ?>
                    <?php if ($i === (int)$page) { ?><span class="active"><?= $i ?></span><?php } else { ?><a href="<?= $h($base_url . '?' . $query(array('page' => $i))) ?>"><?= $i ?></a><?php } ?>
                <?php } ?>
            </nav>
        <?php } ?>
    <?php } ?>
</main>
