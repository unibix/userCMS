<!DOCTYPE html>
<html lang="<?=defined('SITE_LANG') ? SITE_LANG : 'ru'?>">
<head>
    [head]
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="site-brand" href="<?=SITE_URL?>/">
            <span class="site-brand-name"><?=SITE_NAME?></span>
            <?php if (!empty(SITE_SLOGAN)) { ?>
            <span class="site-brand-slogan"><?=SITE_SLOGAN?></span>
            <?php } ?>
        </a>
        <button class="nav-toggle" type="button" aria-controls="site-nav" aria-expanded="false">
            <span class="nav-toggle-bars" aria-hidden="true"></span>
            <span class="sr-only">Меню</span>
        </button>
        <nav class="site-nav" id="site-nav" aria-label="Основное меню">
            [position=top_menu]
        </nav>
    </div>
</header>

<?php if (IS_MAIN_PAGE) { ?>
<div class="container slider-region">[position=slider]</div>
<?php } ?>

<div class="container site-layout">
    <main class="site-main">[component]</main>
    <aside class="site-aside" aria-label="Боковое меню">[position=aside]</aside>
</div>

<?php if (IS_MAIN_PAGE) { ?>
<div class="container home-news-region">[position=home_news]</div>
<?php } ?>

<footer class="site-footer">
    <div class="container footer-inner">
        <div class="footer-copy"><?=SITE_NAME?> &copy; <?=date('Y')?></div>
        <div class="footer-links">
            <a href="<?=SITE_URL?>/map">Карта сайта</a>
        </div>
        <div class="footer-engine">
            Работает на <a href="https://github.com/unibix/userCMS" target="_blank" rel="noopener">UserCMS <?=USER_CMS_VERSION?></a>
        </div>
    </div>
</footer>
[body_end]
</body>
</html>
