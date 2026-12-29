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
    if (empty($_SESSION['update_csrf']) || !is_string($_SESSION['update_csrf'])) {
        $_SESSION['update_csrf'] = bin2hex(random_bytes(16));
    }
    $update_csrf = htmlspecialchars((string)$_SESSION['update_csrf'], ENT_QUOTES, 'UTF-8');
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
        <div class="sidebar-panel">
            <div class="sidebar-panel-title">Панель управления</div>
            <div class="sidebar-user">
                <span class="avatar" aria-hidden="true"><?php echo $admin_initial; ?></span>
                <span class="user-name"><?php echo $admin_login !== '' ? $admin_login : 'admin'; ?></span>
            </div>
        </div>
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
        <div class="sidebar-footer">
            <nav class="sidebar-footer-links" aria-label="Сервис">
                <a href="<?php echo SITE_URL; ?>/admin/update">Обновить</a>
                <span aria-hidden="true">·</span>
                <a href="<?php echo SITE_URL; ?>/admin/backup">Бэкап</a>
                <span aria-hidden="true">·</span>
                <a href="https://github.com/unibix/userCMS" target="_blank" rel="noopener">GitHub</a>
                <span aria-hidden="true">·</span>
                <a href="https://unibix.github.io/userCMS/" target="_blank" rel="noopener">Документация</a>
            </nav>
            <p class="sidebar-copyright">User CMS <?php echo USER_CMS_VERSION; ?> / <?php echo USER_CMS_EDITION; ?> © 2010–<?php echo date('Y'); ?></p>
        </div>
        <div class="sidebar-update" id="sidebar-update" data-status-url="<?php echo SITE_URL; ?>/admin/update/status" data-csrf="<?php echo $update_csrf; ?>" data-current-version="<?php echo htmlspecialchars(USER_CMS_VERSION, ENT_QUOTES, 'UTF-8'); ?>" data-interval="86400" data-delay="10000" hidden>
            <span class="sidebar-update-text" data-update-text></span>
            <a class="btn btn-primary sidebar-update-btn" data-update-button href="<?php echo SITE_URL; ?>/admin/update" hidden>Перейти к обновлению</a>
        </div>
    </aside>
    <div class="sidebar-overlay" data-sidebar-close></div>
    <button type="button" class="btn btn-secondary menu-toggle" data-sidebar-toggle aria-label="Открыть меню" aria-expanded="false" aria-controls="admin-sidebar">
        <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
    </button>
    <div class="right-side">
        <div class="admin-content">
            <div class="component-block">
                [component]
            </div>
        </div>
    </div>
</div>
[body_end]
</body>
</html>
