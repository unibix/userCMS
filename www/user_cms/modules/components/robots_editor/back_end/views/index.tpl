<main id="main" class="main robots_editor">
<h1 class="page_name"><?php echo $page_name; ?></h1>
<?php if ($success) { ?>
<div class="alert alert-success" role="alert"><?php echo $success; ?></div>
<?php } ?>
<?php if ($robots !== false) { ?>
<form method="POST" action="">
<div class="form-group">
<label for="robots_content">Содержимое robots.txt</label>
<textarea class="code_editor" id="robots_content" style="min-height: 900px;" data-mode="text/plain" rows="50" name="robots_content"><?php echo $robots; ?></textarea>
</div>
<input type="submit" name="edit_robots" value="Сохранить изменения" class="btn btn-primary">
</form>
<?php } else { ?>
  Файл robots.txt не доступен для чтения
<?php } ?>
</main>
