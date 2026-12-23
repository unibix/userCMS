<main id="main" class="main news">
    <div class="news-container">
        <?php include __DIR__ . '/partials/breadcrumbs.tpl'; ?>

        <header class="news-header">
            <p class="news-eyebrow">Лента событий</p>
            <h1 class="page_name"><?=htmlspecialchars($page_header, ENT_QUOTES, 'UTF-8')?></h1>
            <?php if (!empty($category) && trim((string) $category['overview']) !== '') { ?>
                <p class="news-lead"><?=htmlspecialchars($category['overview'], ENT_QUOTES, 'UTF-8')?></p>
            <?php } ?>
        </header>

        <?php if (!empty($category) && trim((string) $category['text']) !== '') { ?>
            <div class="news-intro"><?=$category['text']?></div>
        <?php } ?>

        <?php if (!empty($items)) { ?>
            <div class="news-grid">
                <?php foreach ($items as $item) { ?>
                    <article class="news-card<?=((int) $item['is_category'] === 1 ? ' news-card--category' : '')?>">
                        <?php if ((int) $item['is_category'] !== 1 && $item['thumb_url'] !== '') { ?>
                            <a class="news-card__media" href="<?=htmlspecialchars($item['link'], ENT_QUOTES, 'UTF-8')?>" tabindex="-1" aria-hidden="true">
                                <img src="<?=htmlspecialchars($item['thumb_url'], ENT_QUOTES, 'UTF-8')?>" alt="<?=htmlspecialchars($item['header'], ENT_QUOTES, 'UTF-8')?>" width="640" height="360" loading="lazy" decoding="async">
                            </a>
                        <?php } ?>
                        <div class="news-card__body">
                            <div class="news-meta">
                                <?php if ((int) $item['is_category'] === 1) { ?>
                                    <span class="news-badge">Раздел</span>
                                <?php } else { ?>
                                    <span class="news-badge">Новость</span>
                                <?php } ?>
                                <time datetime="<?=htmlspecialchars($item['date_iso'], ENT_QUOTES, 'UTF-8')?>"><?=$item['date_text']?></time>
                            </div>
                            <h2><a href="<?=htmlspecialchars($item['link'], ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($item['header'], ENT_QUOTES, 'UTF-8')?></a></h2>
                            <?php if ($item['excerpt'] !== '') { ?>
                                <p class="news-card__excerpt"><?=htmlspecialchars($item['excerpt'], ENT_QUOTES, 'UTF-8')?></p>
                            <?php } ?>
                            <a class="news-more" href="<?=htmlspecialchars($item['link'], ENT_QUOTES, 'UTF-8')?>">
                                <?=((int) $item['is_category'] === 1 ? 'Перейти в раздел' : 'Читать новость')?>
                                <span aria-hidden="true">→</span>
                            </a>
                        </div>
                    </article>
                <?php } ?>
            </div>

            <?=$pagination?>
        <?php } else { ?>
            <div class="news-empty">
                <p>Здесь пока нет новостей.</p>
            </div>
        <?php } ?>
    </div>
</main>
