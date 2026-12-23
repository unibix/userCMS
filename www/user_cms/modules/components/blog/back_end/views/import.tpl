<?php
$h = function ($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};
?>
<style>
    .blog { max-width: 1000px; }
    .blog .blog-import__card { background:#fff; border:1px solid #dde3ea; border-radius:10px; padding:16px; margin-bottom:16px; }
    .blog textarea { width:100%; min-height:320px; font-family:Consolas, monospace; font-size:13px; box-sizing:border-box; }
    .blog .form-group { margin-bottom:12px; }
    .blog .form-group label { display:block; margin-bottom:4px; font-size:13px; color:#374151; }
    .blog label.check { display:flex; gap:8px; align-items:center; margin:8px 0; }
    .blog .blog-import__notice { padding:12px 14px; border-radius:8px; margin-bottom:16px; }
    .blog .blog-import__notice--ok { background:#ecfdf3; border:1px solid #a7f3d0; color:#065f46; }
    .blog .blog-import__notice--error { background:#fef2f2; border:1px solid #fecaca; color:#991b1b; }
    .blog .blog-import__report { background:#f8fafc; border:1px solid #dbe3ec; border-radius:8px; padding:14px; }
    .blog .blog-import__report ul { margin:8px 0 0; padding-left:20px; }
</style>
<main id="main" class="main blog">
    <h1 class="page_name"><?= $h($page_header) ?></h1>
    <p class="buttons"><a class="button" href="<?= $h($base_url) ?>">Назад к статьям</a></p>
    <?php if (!empty($error)) { ?><div class="blog-import__notice blog-import__notice--error"><?= $h($error) ?></div><?php } ?>
    <?php if (!empty($report)) { ?>
        <div class="blog-import__report">
            <strong>Результат импорта</strong>
            <?php if (!empty($report['message'])) { ?><p><?= $h($report['message']) ?></p><?php } ?>
            <?php if (!empty($report['errors'])) { ?>
                <ul>
                    <?php foreach ($report['errors'] as $itemError) { ?><li><?= $h($itemError) ?></li><?php } ?>
                </ul>
            <?php } ?>
        </div>
    <?php } ?>

    <form method="post" action="<?= $h($base_url . '/import') ?>">
        <input type="hidden" name="csrf_token" value="<?= $h($csrf) ?>">
        <div class="blog-import__card">
            <div class="form-group">
                <label for="json">JSON-массив статей или CSV с заголовком в первой строке</label>
                <textarea id="json" name="json" spellcheck="false" placeholder='[{"title":"Пример","content":"HTML","status":"published","tags":["SEO"]}]

title,slug,content,status,tags
Пример,primer,"HTML-текст",draft,SEO|контент'></textarea>
                <p>CSV: разделитель <code>,</code>, <code>;</code> или табуляция; первая строка — имена полей. Теги можно перечислить через <code>|</code> или запятую в кавычках.</p>
            </div>
            <div class="form-group">
                <label for="status">Статус для импортируемых статей</label>
                <select id="status" name="status">
                    <?php foreach ($statuses as $key => $label) { ?><option value="<?= $h($key) ?>"><?= $h($label) ?></option><?php } ?>
                </select>
            </div>
            <label class="check"><input type="checkbox" name="dry_run" value="1"> Проверка без сохранения (dry run)</label>
            <label class="check"><input type="checkbox" name="upsert" value="1"> Обновлять существующие статьи с тем же slug</label>
            <p class="buttons"><button type="submit" class="button">Импортировать</button></p>
        </div>
    </form>
    <div class="blog-import__card">
        <h2>Формат импорта</h2>
        <p>JSON: массив статей или объект с полем <code>items</code>. CSV: первая строка — заголовок, далее строки. Поддерживаются поля: <code>title</code>, <code>slug</code>, <code>excerpt</code>, <code>content</code>, <code>cover</code>, <code>status</code>, <code>published_at</code>, <code>category_id</code>/<code>category</code>, <code>author_id</code>/<code>author</code>, <code>series_id</code>/<code>series</code>, <code>tags</code>, <code>related_ids</code>, <code>meta_title</code>, <code>meta_description</code>, <code>meta_keywords</code>, <code>canonical</code>, <code>robots</code>, <code>og_title</code>, <code>og_description</code>, <code>og_image</code>, <code>is_featured</code>.</p>
    </div>
</main>
