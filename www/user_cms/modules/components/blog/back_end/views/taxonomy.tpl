<?php
$h = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$val = function ($key, $default = '') use ($edit) {
    return is_array($edit) && isset($edit[$key]) ? $edit[$key] : $default;
};
$typeLabels = array('category' => 'Категории', 'tag' => 'Теги', 'author' => 'Авторы', 'series' => 'Серии');
$action = $base_url . '/taxonomy?type=' . rawurlencode($type);
if (is_array($edit) && !empty($edit['id'])) {
    $action .= '&id=' . (int)$edit['id'];
}
?>
<style>
    .blog { max-width: 1080px; }
    .blog .blog-tax__layout { display:grid; grid-template-columns:minmax(0, 1fr) 380px; gap:20px; align-items:start; }
    .blog .blog-tax__card { background:#fff; border:1px solid #dde3ea; border-radius:10px; padding:16px; }
    .blog .blog-tax__card h2 { margin-top:0; font-size:18px; }
    .blog .blog-tax__nav { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
    .blog .blog-tax__nav a { padding:6px 12px; border:1px solid #d1d5db; border-radius:999px; text-decoration:none; }
    .blog .blog-tax__nav a.active { background:#1f2937; color:#fff; border-color:#1f2937; }
    .blog .form-group { margin-bottom:12px; }
    .blog .form-group label { display:block; margin-bottom:4px; font-size:13px; color:#374151; }
    .blog .form-group input[type=text], .blog .form-group input[type=number], .blog .form-group select, .blog .form-group textarea { width:100%; box-sizing:border-box; }
    .blog .form-group textarea { min-height:80px; }
    .blog .blog-tax__actions { display:flex; gap:10px; align-items:center; }
    .blog .blog-tax__notice { padding:12px 14px; border-radius:8px; margin-bottom:16px; }
    .blog .blog-tax__notice--ok { background:#ecfdf3; border:1px solid #a7f3d0; color:#065f46; }
    .blog .blog-tax__notice--error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
    .blog .blog-tax__meta { color:#6b7280; font-size:12px; }
    @media (max-width: 880px) { .blog .blog-tax__layout { grid-template-columns:1fr; } }
</style>
<main id="main" class="main blog">
    <h1 class="page_name"><?= $h($page_header) ?></h1>
    <p class="buttons"><a class="button" href="<?= $h($base_url) ?>">Назад к статьям</a></p>
    <?php if (!empty($flash['message'])) { ?><div class="blog-tax__notice blog-tax__notice--ok"><?= $h($flash['message']) ?></div><?php } ?>
    <?php if (!empty($flash['error'])) { ?><div class="blog-tax__notice blog-tax__notice--error"><?= $h($flash['error']) ?></div><?php } ?>
    <nav class="blog-tax__nav" aria-label="Разделы блога">
        <?php foreach ($types as $key => $label) { ?>
            <a href="<?= $h($base_url . '/taxonomy?type=' . $key) ?>"<?= $type === $key ? ' class="active"' : '' ?>><?= $h($label) ?></a>
        <?php } ?>
    </nav>

    <div class="blog-tax__layout">
        <div class="blog-tax__card">
            <h2><?= $h($typeLabels[$type]) ?></h2>
            <?php if (empty($list)) { ?>
                <p>Записей пока нет.</p>
            <?php } else { ?>
                <table class="main">
                    <thead>
                    <tr>
                        <?php if ($type === 'category') { ?><th>ID</th><th>Название</th><th>Slug</th><th>Статей</th><th></th><?php } ?>
                        <?php if ($type === 'tag') { ?><th>ID</th><th>Название</th><th>Slug</th><th>Статей</th><th></th><?php } ?>
                        <?php if ($type === 'author') { ?><th>ID</th><th>Имя</th><th>Slug</th><th>Статей</th><th></th><?php } ?>
                        <?php if ($type === 'series') { ?><th>ID</th><th>Серия</th><th>Slug</th><th>Статей</th><th></th><?php } ?>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($list as $row) { ?>
                        <tr>
                            <td><?= (int)$row['id'] ?></td>
                            <td>
                                <?php if ($type === 'series') { ?>
                                    <?= str_repeat('— ', isset($row['depth']) ? (int)$row['depth'] : 0) . $h($row['title']) ?>
                                <?php } else { ?>
                                    <?= str_repeat('— ', isset($row['depth']) ? (int)$row['depth'] : 0) . $h($row['name']) ?>
                                <?php } ?>
                            </td>
                            <td><?= $h($row['slug']) ?></td>
                            <td><?= isset($row['post_count']) ? (int)$row['post_count'] : (isset($row['count']) ? (int)$row['count'] : 0) ?></td>
                            <td>
                                <div class="blog-tax__actions">
                                    <a href="<?= $h($base_url . '/taxonomy?type=' . $type . '&id=' . (int)$row['id']) ?>">Изменить</a>
                                    <form method="post" action="<?= $h($base_url . '/taxonomy?type=' . $type) ?>" onsubmit="return confirm('Удалить запись справочника?');" style="display:inline">
                                        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                                        <input type="hidden" name="delete" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="link" style="color:#b91c1c">Удалить</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php } ?>
                    </tbody>
                </table>
            <?php } ?>
        </div>

        <div class="blog-tax__card">
            <h2><?= is_array($edit) && !empty($edit['id']) ? 'Изменить запись' : 'Добавить запись' ?></h2>
            <form method="post" action="<?= $h($action) ?>">
                <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
                <?php if ($type === 'series') { ?>
                    <div class="form-group">
                        <label for="title">Название серии</label>
                        <input id="title" type="text" name="title" value="<?= $h($val('title')) ?>" required>
                    </div>
                <?php } else { ?>
                    <div class="form-group">
                        <label for="name">Название</label>
                        <input id="name" type="text" name="name" value="<?= $h($val('name')) ?>" required>
                    </div>
                <?php } ?>
                <div class="form-group">
                    <label for="slug">Slug</label>
                    <input id="slug" type="text" name="slug" value="<?= $h($val('slug')) ?>" placeholder="генерируется автоматически">
                </div>
                <div class="form-group">
                    <label for="description">Описание</label>
                    <textarea id="description" name="description"><?= $h($val('description')) ?></textarea>
                </div>
                <?php if ($type === 'category') { ?>
                    <div class="form-group">
                        <label for="parent_id">Родительская категория</label>
                        <select id="parent_id" name="parent_id">
                            <option value="0">Корневая</option>
                            <?php foreach ($list as $row) { ?>
                                <?php if (!is_array($edit) || (int)$row['id'] !== (int)$val('id', 0)) { ?>
                                    <option value="<?= (int)$row['id'] ?>"<?= (int)$val('parent_id', 0) === (int)$row['id'] ? ' selected' : '' ?>><?= str_repeat('— ', isset($row['depth']) ? (int)$row['depth'] : 0) . $h($row['name']) ?></option>
                                <?php } ?>
                            <?php } ?>
                        </select>
                    </div>
                <?php } ?>
                <?php if ($type === 'author') { ?>
                    <div class="form-group">
                        <label for="bio">Биография (E-E-A-T)</label>
                        <textarea id="bio" name="bio"><?= $h($val('bio')) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="photo">Фото (URL)</label>
                        <input id="photo" type="text" name="photo" value="<?= $h($val('photo')) ?>">
                    </div>
                    <div class="form-group">
                        <label for="same_as">sameAs (URL профилей через запятую)</label>
                        <input id="same_as" type="text" name="same_as" value="<?= $h(is_array($val('same_as')) ? implode(', ', $val('same_as')) : $val('same_as')) ?>">
                    </div>
                <?php } ?>
                <div class="form-group">
                    <label for="meta_title">Meta title</label>
                    <input id="meta_title" type="text" name="meta_title" value="<?= $h($val('meta_title')) ?>">
                </div>
                <div class="form-group">
                    <label for="meta_description">Meta description</label>
                    <textarea id="meta_description" name="meta_description"><?= $h($val('meta_description')) ?></textarea>
                </div>
                <?php if ($type !== 'tag' && $type !== 'author') { ?>
                    <div class="form-group">
                        <label for="sort">Сортировка</label>
                        <input id="sort" type="number" name="sort" value="<?= (int)$val('sort', 0) ?>">
                    </div>
                <?php } ?>
                <?php if ($type === 'series') { ?>
                    <div class="form-group">
                        <label for="position">Позиция</label>
                        <input id="position" type="number" name="position" value="<?= (int)$val('position', 0) ?>">
                    </div>
                <?php } ?>
                <div class="blog-tax__actions">
                    <button type="submit" class="button">Сохранить</button>
                    <?php if (is_array($edit) && !empty($edit['id'])) { ?><a class="button" href="<?= $h($base_url . '/taxonomy?type=' . $type) ?>">Отмена</a><?php } ?>
                </div>
            </form>
        </div>
    </div>
</main>
