<style type="text/css">
  .actions {width: 200px;}
  #main table tr td.folder {background: #F6EA9D;}
  #main table tr td.subfile {padding-left: 15px;}
  #main table tr td.file {}
  h3 {font-size: 1.3em; padding-bottom: 5px;}
</style>
<main id="main" class="main theme_manager">
	<h1 class="page_name"><?php echo htmlspecialchars($page_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h1>
	<?php if (!empty($success)) { ?>
	<div class="alert alert-success" role="alert"><?php echo htmlspecialchars($success, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
	<?php } ?>
	<?php if (!empty($error)) { ?>
	<div class="alert alert-danger" role="alert"><?php echo htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
	<?php } ?>
	<?php if (!empty($shortcode_warning)) { ?>
	<div class="alert alert-warning" role="alert"><?php echo $shortcode_warning; ?></div>
	<?php } ?>
<form method="post" action="">
  <div class="form-group">
    <label for="theme_content">Содержимое файла</label>
    <textarea class="code_editor" id="theme_content" style="min-height: 900px;" data-file="<?php echo htmlspecialchars((string)$editor_file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" rows="50" name="theme_content" spellcheck="false" wrap="off"><?php echo htmlspecialchars((string)$theme_content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
  </div>
  <input type="submit" name="submit_theme" value="Сохранить изменения" class="btn btn-primary">
</form>
</main>
