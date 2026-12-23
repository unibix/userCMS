<main id="main" class="main news">
    <div class="news-container">
        <article class="news-article">
            <?php include __DIR__ . '/partials/breadcrumbs.tpl'; ?>

            <header class="news-article__header">
                <div class="news-meta">
                    <span class="news-badge">Новость</span>
                    <time datetime="<?=htmlspecialchars($published_iso, ENT_QUOTES, 'UTF-8')?>"><?=date('d.m.Y H:i', (int) $article['date_publish'])?></time>
                </div>
                <h1 class="page_name"><?=htmlspecialchars($page_header, ENT_QUOTES, 'UTF-8')?></h1>
                <?php if (trim((string) $article['overview']) !== '') { ?>
                    <p class="news-lead"><?=htmlspecialchars($article['overview'], ENT_QUOTES, 'UTF-8')?></p>
                <?php } ?>
            </header>

            <?php if ($image_url !== '') { ?>
                <figure class="news-article__media">
                    <img src="<?=htmlspecialchars($image_url, ENT_QUOTES, 'UTF-8')?>" alt="<?=htmlspecialchars($page_header, ENT_QUOTES, 'UTF-8')?>" width="1200" height="675" decoding="async">
                </figure>
            <?php } ?>

            <div class="news-article__body">
                <?=$article['text']?>
            </div>

            <footer class="news-article__footer">
                <a class="news-more" href="<?=SITE_URL?>/news">← Все новости</a>
                <?php if ($modified_iso !== '' && $modified_iso !== $published_iso) { ?>
                    <p class="news-updated">Обновлено: <time datetime="<?=htmlspecialchars($modified_iso, ENT_QUOTES, 'UTF-8')?>"><?=date('d.m.Y H:i', (int) $article['date_edit'])?></time></p>
                <?php } ?>
            </footer>
        </article>
    </div>
</main>
