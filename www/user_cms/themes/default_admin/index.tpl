<!DOCTYPE html>
<html lang="ru">
<head>
    [head]
    <meta name="viewport" content="width=device-width, initial-scale=1">
</head>
<body class="admin-body">
<?php
    $admin_login = isset($_SESSION['login']) ? (string)$_SESSION['login'] : '';
    $admin_initial = $admin_login !== '' ? mb_strtoupper(mb_substr($admin_login, 0, 1)) : 'A';
    $admin_initial = htmlspecialchars($admin_initial, ENT_QUOTES, 'UTF-8');
    $admin_login = htmlspecialchars($admin_login, ENT_QUOTES, 'UTF-8');
    $site_name = htmlspecialchars(defined('SITE_NAME') ? SITE_NAME : '', ENT_QUOTES, 'UTF-8');
?>
<div id="wrapper" class="admin-shell">
    <aside class="left-side" id="admin-sidebar">
        <a class="brand" href="<?php echo SITE_URL; ?>/admin">
            <span class="brand-mark" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M20.5 13.2A8.6 8.6 0 1 1 10.8 3.5a6.9 6.9 0 0 0 9.7 9.7Z" fill="currentColor"/></svg>
            </span>
            <span class="brand-name">User<b>CMS</b></span>
        </a>
        <div class="site-chip" title="<?php echo $site_name; ?>"><?php echo $site_name; ?></div>
        <nav id="aside" class="sidebar-nav" aria-label="Главное меню">
            [position=main_menu]
        </nav>
        <div class="sidebar-bottom">
            <a href="<?php echo SITE_URL; ?>" target="_blank" rel="noopener">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 4h6v6M20 4l-9 9M10 6H5a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-5"/></svg>
                Перейти на сайт
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/users">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="8" r="3.5"/><path d="M4.5 20a7.5 7.5 0 0 1 15 0"/></svg>
                Профиль
            </a>
            <a href="<?php echo SITE_URL; ?>/admin/users/logout">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5M15 8l4 4-4 4M19 12H9"/></svg>
                Выйти
            </a>
        </div>
    </aside>
    <div class="sidebar-overlay" data-sidebar-close></div>
    <div class="right-side">
        <header class="topbar">
            <button type="button" class="icon-btn menu-toggle" data-sidebar-toggle aria-label="Открыть меню" aria-expanded="false" aria-controls="admin-sidebar">
                <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
            <div class="topbar-title">Панель управления</div>
            <div class="topbar-right">
                <a class="topbar-site" href="<?php echo SITE_URL; ?>" target="_blank" rel="noopener" title="Открыть сайт">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg>
                </a>
                <div class="topbar-user">
                    <span class="avatar" aria-hidden="true"><?php echo $admin_initial; ?></span>
                    <span class="topbar-user-name"><?php echo $admin_login !== '' ? $admin_login : 'admin'; ?></span>
                </div>
            </div>
        </header>
        <div class="admin-content">
            <div id="left_side" class="subnav">[position=left_menu]</div>
            <div class="additional-menu-btn">Доп. Меню</div>
            <div class="component-block">
                [component]
            </div>
        </div>
        <footer id="footer">
            <p>
                <a href="<?php echo SITE_URL; ?>/admin/update">Обновить</a>
                <span>·</span>
                <a href="<?php echo SITE_URL; ?>/admin/backup">Бэкап</a>
                <span>·</span>
                <a href="https://github.com/unibix/userCMS" target="_blank" rel="noopener">GitHub</a>
                <span>·</span>
                <a href="https://unibix.github.io/userCMS/" target="_blank" rel="noopener">Документация</a>
                <span>·</span>
                User CMS <?php echo USER_CMS_VERSION; ?> / <?php echo USER_CMS_EDITION; ?> © 2010–<?php echo date('Y'); ?>
            </p>
        </footer>
    </div>
</div>
</body>
</html>
