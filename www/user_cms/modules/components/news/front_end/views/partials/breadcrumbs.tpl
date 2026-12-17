<?php if (!empty($breadcrumbs)) { ?>
<nav class="news-breadcrumbs" aria-label="Хлебные крошки">
    <ol>
        <?php $last_crumb = count($breadcrumbs) - 1; ?>
        <?php foreach ($breadcrumbs as $crumb_index => $crumb) { ?>
            <li>
                <?php if ($crumb_index === $last_crumb) { ?>
                    <span aria-current="page"><?=htmlspecialchars($crumb['name'], ENT_QUOTES, 'UTF-8')?></span>
                <?php } else { ?>
                    <a href="<?=htmlspecialchars($crumb['url'], ENT_QUOTES, 'UTF-8')?>"><?=htmlspecialchars($crumb['name'], ENT_QUOTES, 'UTF-8')?></a>
                <?php } ?>
            </li>
        <?php } ?>
    </ol>
</nav>
<?php } ?>
