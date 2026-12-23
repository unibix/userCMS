<?php
$h = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
$action = $base_url . '/editor' . ((int)$item['id'] > 0 ? '?id=' . (int)$item['id'] : '');
$published = (int)$item['published_at'] > 0 ? date('Y-m-d\TH:i', (int)$item['published_at']) : '';
?>
<style>
    .blog { max-width: 1180px; }
    .blog .blog-editor__grid { display:grid; grid-template-columns:minmax(0, 2fr) minmax(280px, 1fr); gap:20px; align-items:start; }
    .blog fieldset { border:1px solid #dde3ea; border-radius:10px; background:#fff; padding:16px; margin:0 0 16px; }
    .blog legend { padding:0 6px; font-weight:700; }
    .blog .form-group { margin-bottom:14px; }
    .blog .form-group label { display:block; margin-bottom:4px; font-size:13px; color:#374151; }
    .blog .form-group input[type=text], .blog .form-group input[type=url], .blog .form-group input[type=datetime-local], .blog .form-group input[type=number], .blog .form-group select, .blog .form-group textarea { width:100%; box-sizing:border-box; }
    .blog .form-group textarea { min-height:120px; resize:vertical; }
    .blog .blog-editor__hint { color:#6b7280; font-size:12px; margin-top:4px; }
    .blog .blog-editor__row { display:flex; gap:10px; }
    .blog .blog-editor__row > * { flex:1; }
    .blog .blog-editor__check { display:flex; gap:8px; align-items:center; margin:8px 0; }
    .blog .blog-editor__notice { padding:12px 14px; border-radius:8px; margin-bottom:16px; }
    .blog .blog-editor__notice--error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
    .blog .blog-editor__notice--ok { background:#ecfdf3; border:1px solid #a7f3d0; color:#065f46; }
    .blog .blog-editor__revisions { margin:0; padding-left:18px; }
    .blog .blog-editor__revisions li { margin-bottom:8px; }
    .blog .blog-editor__revisions small { color:#6b7280; display:block; }
    @media (max-width: 860px) { .blog .blog-editor__grid { grid-template-columns:1fr; } }
</style>
<main id="main" class="main blog">
    <h1 class="page_name"><?= $h($page_header) ?></h1>
    <p class="buttons">
        <a class="button" href="<?= $h($base_url) ?>">Назад к списку</a>
        <?php if ((int)$item['id'] > 0) { ?><a class="button" target="_blank" rel="noopener" href="<?= $h(SITE_URL . '/blog/' . $item['slug']) ?>">Посмотреть на сайте</a><?php } ?>
    </p>
    <?php if (!empty($flash['message'])) { ?><div class="blog-editor__notice blog-editor__notice--ok"><?= $h($flash['message']) ?></div><?php } ?>
    <?php if (!empty($flash['error'])) { ?><div class="blog-editor__notice blog-editor__notice--error"><?= $h($flash['error']) ?></div><?php } ?>
    <?php if (!empty($errors)) { ?><div class="blog-editor__notice blog-editor__notice--error"><?php foreach ($errors as $error) { ?><div><?= $h($error) ?></div><?php } ?></div><?php } ?>

    <form action="<?= $h($action) ?>" method="post">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <div class="blog-editor__grid">
            <div>
                <fieldset>
                    <legend>Материал</legend>
                    <div class="form-group">
                        <label for="title">Заголовок (H1)</label>
                        <input id="title" type="text" name="title" value="<?= $h($item['title']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="slug">Slug (ЧПУ)</label>
                        <input id="slug" type="text" name="slug" value="<?= $h($item['slug']) ?>" placeholder="генерируется из заголовка">
                    </div>
                    <div class="form-group">
                        <label for="excerpt">Анонс</label>
                        <textarea id="excerpt" name="excerpt"><?= $h($item['excerpt']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="content">Текст статьи (HTML)</label>
                        <textarea id="content" name="content" class="wysiwyg" rows="24"><?= $h($item['content']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="cover">Обложка (URL или имя файла)</label>
                        <input id="cover" type="text" name="cover" value="<?= $h($item['cover']) ?>">
                    </div>
                </fieldset>

                <fieldset>
                    <legend>SEO</legend>
                    <div class="form-group">
                        <label for="meta_title">Meta title</label>
                        <input id="meta_title" type="text" name="meta_title" value="<?= $h($item['meta_title']) ?>" maxlength="255">
                        <div class="blog-editor__hint">Пусто — будет сформирован из заголовка и названия сайта.</div>
                    </div>
                    <div class="form-group">
                        <label for="meta_description">Meta description</label>
                        <textarea id="meta_description" name="meta_description" maxlength="320"><?= $h($item['meta_description']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="meta_keywords">Meta keywords</label>
                        <input id="meta_keywords" type="text" name="meta_keywords" value="<?= $h($item['meta_keywords']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="canonical">Canonical URL</label>
                        <input id="canonical" type="url" name="canonical" value="<?= $h($item['canonical']) ?>" placeholder="https://example.com/blog/...">
                    </div>
                    <div class="form-group">
                        <label for="robots">Robots</label>
                        <select id="robots" name="robots">
                            <?php foreach (array('index,follow', 'index,nofollow', 'noindex,follow', 'noindex,nofollow') as $robots) { ?>
                                <option value="<?= $h($robots) ?>"<?= $item['robots'] === $robots ? ' selected' : '' ?>><?= $h($robots) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="og_title">OG title</label>
                        <input id="og_title" type="text" name="og_title" value="<?= $h($item['og_title']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="og_description">OG description</label>
                        <textarea id="og_description" name="og_description"><?= $h($item['og_description']) ?></textarea>
                    </div>
                    <div class="form-group">
                        <label for="og_image">OG image</label>
                        <input id="og_image" type="text" name="og_image" value="<?= $h($item['og_image']) ?>">
                    </div>
                </fieldset>
            </div>

            <aside>
                <fieldset>
                    <legend>Публикация</legend>
                    <div class="form-group">
                        <label for="status">Статус</label>
                        <select id="status" name="status">
                            <?php foreach ($statuses as $key => $label) { ?>
                                <option value="<?= $h($key) ?>"<?= $item['status'] === $key ? ' selected' : '' ?>><?= $h($label) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="published_at">Дата публикации</label>
                        <input id="published_at" type="datetime-local" name="published_at" value="<?= $h($published) ?>">
                        <div class="blog-editor__hint">Для отложенной публикации выберите будущую дату и статус «Отложена».</div>
                    </div>
                    <label class="blog-editor__check">
                        <input type="checkbox" name="is_featured" value="1"<?= !empty($item['is_featured']) ? ' checked' : '' ?>>
                        Закрепить на главной блога
                    </label>
                </fieldset>

                <fieldset>
                    <legend>Таксономия</legend>
                    <div class="form-group">
                        <label for="category_id">Категория</label>
                        <select id="category_id" name="category_id">
                            <option value="0">Без категории</option>
                            <?php foreach ($categories as $category) { ?>
                                <option value="<?= (int)$category['id'] ?>"<?= (int)$item['category_id'] === (int)$category['id'] ? ' selected' : '' ?>><?= str_repeat('— ', (int)$category['depth']) . $h($category['name']) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="author_id">Автор</label>
                        <select id="author_id" name="author_id">
                            <option value="0">Без автора</option>
                            <?php foreach ($authors as $author) { ?>
                                <option value="<?= (int)$author['id'] ?>"<?= (int)$item['author_id'] === (int)$author['id'] ? ' selected' : '' ?>><?= $h($author['name']) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="series_id">Серия</label>
                        <select id="series_id" name="series_id">
                            <option value="0">Без серии</option>
                            <?php foreach ($series as $row) { ?>
                                <option value="<?= (int)$row['id'] ?>"<?= (int)$item['series_id'] === (int)$row['id'] ? ' selected' : '' ?>><?= $h($row['title']) ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="series_position">Позиция в серии</label>
                        <input id="series_position" type="number" name="series_position" min="0" value="<?= (int)$item['series_position'] ?>">
                    </div>
                    <div class="form-group">
                        <label for="tags">Теги (через запятую)</label>
                        <input id="tags" type="text" name="tags" value="<?= $h($tag_names) ?>" list="blog-tags">
                        <datalist id="blog-tags">
                            <?php foreach ($tags as $tag) { ?><option value="<?= $h($tag['name']) ?>"></option><?php } ?>
                        </datalist>
                    </div>
                    <div class="form-group">
                        <label for="related_ids">Похожие статьи (ID через запятую)</label>
                        <input id="related_ids" type="text" name="related_ids" value="<?= $h($related_ids) ?>">
                    </div>
                </fieldset>

                <fieldset>
                    <legend>История</legend>
                    <?php if (empty($revisions)) { ?>
                        <p class="blog-editor__hint">Изменений пока нет.</p>
                    <?php } else { ?>
                        <ul class="blog-editor__revisions">
                            <?php foreach ($revisions as $revision) { ?>
                                <li>
                                    <strong><?= $h($revision['title']) ?></strong>
                                    <small><?= $h(date('d.m.Y H:i', (int)$revision['created_at'])) ?><?= !empty($revision['note']) ? ' · ' . $h($revision['note']) : '' ?></small>
                                </li>
                            <?php } ?>
                        </ul>
                    <?php } ?>
                    <div class="form-group">
                        <label for="note">Комментарий к изменению</label>
                        <input id="note" type="text" name="note" value="" placeholder="Что изменилось">
                    </div>
                </fieldset>
            </aside>
        </div>
        <p class="buttons">
            <button type="submit" class="button">Сохранить</button>
            <a class="button" href="<?= $h($base_url) ?>">Отмена</a>
        </p>
    </form>
</main>
