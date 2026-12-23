<!DOCTYPE html>
<html lang="ru">
<head>
    <title>Установка UserCMS</title>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <link href="user_cms/css/usercms.css" rel="stylesheet" type="text/css" media="screen" />
    <link href="user_cms/themes/default_admin/css/style.css" rel="stylesheet" type="text/css" media="screen" />
</head>
<body class="install-body">
<main class="install-shell">
    <div id="wrapper" class="install-card">
        <h1 class="page_name">Установка UserCMS 2</h1>
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" role="alert">
                <?php foreach ($errors as $error): ?>
                    <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" action="">
            <div class="form-group">
                <label for="site_name">Название сайта:</label>
                <input class="form-control" id="site_name" type="text" name="site_name" value="<?php echo htmlspecialchars($config['site_name'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Например: usermaster" required />
            </div>
            <div class="form-group">
                <label for="site_url">URL сайта:</label>
                <input class="form-control" id="site_url" type="text" name="site_url" value="<?php echo htmlspecialchars($config['site_url'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Например: http://www.usercms.ru" required />
            </div>
            <div class="form-group">
                <label for="login">Логин администратора:</label>
                <input class="form-control" id="login" type="text" name="login" value="<?php echo htmlspecialchars($config['login'], ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>
            <div class="form-group">
                <label for="password">Пароль администратора:</label>
                <input class="form-control" id="password" type="password" name="password" value="<?php echo htmlspecialchars($config['password'], ENT_QUOTES, 'UTF-8'); ?>" required />
            </div>
            <div class="form-group">
                <label for="mcp_password">Пароль MCP (управление сайтом через нейросети):</label>
                <input class="form-control" id="mcp_password" type="password" name="mcp_password" value="" autocomplete="new-password" />
                <small>Необязательно. Если оставить пустым, MCP будет отключён до указания пароля в mcp.php.</small>
            </div>
            <div class="form-group form-check">
                <input id="demo" type="checkbox" name="demo_data" value="1"<?php echo isset($_POST['demo_data']) ? ' checked' : ''; ?>>
                <label for="demo">Установить демоданные</label>
            </div>
            <div class="form-group">
                <input class="btn btn-primary" type="submit" name="form_install" value="Установить" />
            </div>
        </form>
    </div>
    <footer id="footer">
        <p>
            <a href="https://github.com/unibix/userCMS" target="_blank" rel="noopener">GitHub</a>
            <span>·</span>
            <a href="https://usercms.ru/documentation" target="_blank" rel="noopener">Документация</a>
        </p>
    </footer>
</main>
[body_end]
</body>
</html>
