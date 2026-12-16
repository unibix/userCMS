<style type="text/css">
  .actions {width: 200px;}
  #content table tr td.folder {background: #F6EA9D;}
  #content table tr td.subfile {padding-left: 15px;}
  #content table tr td.file {}
  h3 {font-size: 1.3em; padding-bottom: 5px;}
</style>
<div id="content">
	<h1><?php echo htmlspecialchars($page_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h1>
  <?=$breadcrumbs;?>
  <p class="buttons">
    <a class="button" href="<?php echo htmlspecialchars($button_install, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Установить тему</a>
    <a class="button" href="<?php echo htmlspecialchars($button_change_theme, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Сменить тему</a>
  </p>
  <?php if (empty($themes)) { ?>
  <div class="notice error">Текущая тема сайта не найдена или не содержит файлов для редактирования.</div>
  <?php } ?>
	<table class="main themes">
    <tr>
      <th>
        Название
      </th>
      <th class="actions">
        Действие
      </th>
    </tr>
  <?php foreach ($themes as $theme) { ?>
    <tr>
      <td colspan="2">
        <div class="theme">
          <h3><?php echo htmlspecialchars($theme['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h3>
          <table style="width: 100%;">
          <?php foreach($theme['folders'] as $folder => $value) { ?>
            <?php if($value) { ?>
            <tr>
              <td class="folder">
                <?php echo htmlspecialchars($folder, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
              </td>
              <td class="actions">
              </td>
            </tr>
              <?php foreach($value as $subfile) {  ?>
              <tr>
                <td class="subfile">
                  <?php echo htmlspecialchars($subfile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                </td>
                <td class="actions">
                  <a href="<?php echo SITE_URL; ?>/admin/theme_manager/theme/<?php echo rawurlencode($theme['name']); ?>/folder=<?php echo rawurlencode($folder); ?>/file=<?php echo rawurlencode($subfile); ?>">Изменить</a>
                </td>
              </tr>
              <?php } ?>
            <?php } ?>
          <?php } ?>
          <?php foreach($theme['files'] as $file) { ?>
            <tr>
              <td class="file">
                <?php echo htmlspecialchars($file, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
              </td>
              <td class="actions">
                <a href="<?php echo SITE_URL; ?>/admin/theme_manager/theme/<?php echo rawurlencode($theme['name']); ?>/file=<?php echo rawurlencode($file); ?>">Изменить</a>
              </td>
            </tr>
          <?php } ?>
          </table>
        </div>
      </td>
    </tr>
  <?php } ?>
	</table>

</div>
