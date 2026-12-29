<main id="main" class="main backup">
    <h1 class="page_name">Резервное копирование</h1>
    <?php if (isset($errors) && !empty($errors)) { ?>
    <div class="alert alert-danger" role="alert">
        <?php foreach ($errors as $error) { ?>
        <p><?=$error?></p>
        <?php } ?>
    </div>
    <?php } ?>
    <?php if (isset($success) && !empty($success)) { ?>
    <div class="alert alert-success" role="alert">
        <?php foreach ($success as $msg) { ?>
        <?=$msg?><br>
        <?php } ?>
    </div>
    <?php } ?>
    <div class="btn-group">
        <a class="btn btn-primary" href="<?=$create_backup?>">Создать бэкап</a>
        <a class="btn btn-danger" href="<?=$restore_backup?>">Восстановить</a>
    </div>
    <table class="main">
        <tr>
            <th>Файл</th>
            <th>Размер</th>
            <th>Дата создания</th>
            <th>Действия</th>
        </tr>
        <?php foreach ($backups as $backup) { ?>
        <tr>
            <td><?=$backup['name']?></td>
            <td><?=$backup['size']?> мб</td>
            <td><?=$backup['date']?></td>
            <td>
                <div class="btn-group">
                    <a class="btn btn-secondary" href="<?=$backup['href_download']?>">скачать</a>
                    <a class="btn btn-secondary" href="<?=$backup['href_restore']?>">восстановить</a>
                    <a class="btn btn-danger confirmButton" href="<?=$backup['href_delete']?>">удалить</a>
                </div>
            </td>
        </tr>
        <?php } ?>
    </table>
</main>
