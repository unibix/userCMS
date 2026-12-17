<section class="news-announce" aria-labelledby="news-announce-title">
    <div class="news-announce__head">
        <div>
            <p class="news-announce__eyebrow">Что происходит</p>
            <h2 id="news-announce-title">Последние новости</h2>
        </div>
        <?php if ($params['show_all_news_link']) { ?>
            <a class="news-announce__all" href="<?=SITE_URL?>/<?=htmlspecialchars($component_url, ENT_QUOTES, 'UTF-8')?>">
                Все новости <span aria-hidden="true">→</span>
            </a>
        <?php } ?>
    </div>

    <?php if (!empty($items)) { ?>
        <div class="news-announce__grid">
            <?php foreach ($items as $item) { ?>
                <article class="news-announce__card">
                    <?php if ($params['show_photo'] && $item['thumb_url'] !== '') { ?>
                        <a class="news-announce__media" href="<?=htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8')?>" tabindex="-1" aria-hidden="true">
                            <img src="<?=htmlspecialchars($item['thumb_url'], ENT_QUOTES, 'UTF-8')?>" alt="<?=htmlspecialchars($item['header'], ENT_QUOTES, 'UTF-8')?>" width="640" height="400" loading="lazy" decoding="async">
                        </a>
                    <?php } ?>
                    <div class="news-announce__body">
                        <div class="news-announce__meta">
                            <span class="news-announce__badge">Новость</span>
                            <time datetime="<?=htmlspecialchars($item['date_iso'], ENT_QUOTES, 'UTF-8')?>"><?=$item['date_text']?></time>
                        </div>
                        <h3><a href="<?=htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($item['header'], ENT_QUOTES, 'UTF-8')?></a></h3>
                        <?php if ($params['show_overview'] && $item['excerpt'] !== '') { ?>
                            <p><?=htmlspecialchars($item['excerpt'], ENT_QUOTES, 'UTF-8')?></p>
                        <?php } ?>
                        <a class="news-announce__more" href="<?=htmlspecialchars($item['url'], ENT_QUOTES, 'UTF-8')?>">Подробнее <span aria-hidden="true">→</span></a>
                    </div>
                </article>
            <?php } ?>
        </div>
    <?php } else { ?>
        <p class="news-announce__empty">Пока нет опубликованных новостей.</p>
    <?php } ?>
</section>
