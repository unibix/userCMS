<main id="main" class="main llms_editor">
<h1 class="page_name"><?php echo $page_name; ?></h1>
<?php if ($success) { ?>
<div class="alert alert-success" role="alert"><?php echo $success; ?></div>
<?php } ?>
<?php if ($llms !== false && $llms_full !== false) { ?>
<form method="POST" action="">
<div class="form-group">
<label for="llms_editor">llms.txt</label>
<p class="hint">llms.txt — краткий индекс для AI-агентов (H1, blockquote, секции-ссылки).</p>
<textarea class="code_editor" id="llms_editor" style="min-height: 400px;" data-mode="text/plain" rows="25" name="llms_content"><?php echo $llms; ?></textarea>
</div>
<div class="form-group">
<label for="llms_full_editor">llms-full.txt</label>
<p class="hint">llms-full.txt — полный текст страниц inline (необязательно).</p>
<textarea class="code_editor" id="llms_full_editor" style="min-height: 400px;" data-mode="text/plain" rows="25" name="llms_full_content"><?php echo $llms_full; ?></textarea>
</div>
<input type="submit" name="save_llms" value="Сохранить изменения" class="btn btn-primary">
</form>
<?php } else { ?>
  Файлы llms.txt / llms-full.txt не доступны для чтения
<?php } ?>
</main>
