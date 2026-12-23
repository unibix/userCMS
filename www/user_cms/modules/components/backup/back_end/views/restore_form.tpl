<main id="main" class="main backup">
    <h1 class="page_name">Восстановление</h1>
    <?=$breadcrumbs;?>
    <form method="post" action="" enctype="multipart/form-data">
        <div class="form-group">
            <label for="backup">Файл резервной копии</label>
            <input type="file" id="backup" name="backup">
        </div>
        <input type="submit" name="send" value="Восстановить">
    </form>
</main>