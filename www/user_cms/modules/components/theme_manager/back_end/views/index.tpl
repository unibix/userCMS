<style type="text/css">
  .td_actions {width: 160px;}
  .shortcodes {width: 45%; white-space: normal;}
  #main table tr td.folder {background: #F6EA9D;}
  #main table tr td.subfile {padding-left: 15px;}
  #main table tr td.file {}
  h3 {font-size: 1.3em; padding-bottom: 5px;}
  #main .shortcode {display: inline-block; margin: 2px 6px 2px 0; font-family: monospace; white-space: nowrap;}
  #main .shortcode-ok {color: #2e7d32;}
  #main .shortcode-missing {color: #c62828; font-weight: bold;}
  #main .shortcode-warning {color: #b8860b; font-weight: bold;}
</style>
<main id="main" class="main theme_manager">
	<h1 class="page_name"><?php echo htmlspecialchars($page_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h1>
  <div class="btn-group">
    <a class="btn btn-primary" href="<?php echo htmlspecialchars($button_install, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Установить тему</a>
    <a class="btn btn-primary" href="<?php echo htmlspecialchars($button_change_theme, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Сменить тему</a>
  </div>
  <?php if (empty($themes)) { ?>
  <div class="alert alert-danger" role="alert">Текущая тема сайта не найдена или не содержит файлов для редактирования.</div>
  <?php } ?>
	<table class="main themes">
    <tr>
      <th>
        Название
      </th>
      <th class="shortcodes">
        Шорткоды
      </th>
      <th class="td_actions">
        Действие
      </th>
    </tr>
  <?php foreach ($themes as $theme) { ?>
    <tr>
      <td colspan="3">
        <div class="theme">
          <h3><?php echo htmlspecialchars($theme['name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h3>
          <table style="width: 100%;">
          <?php foreach($theme['folders'] as $folder => $value) { ?>
            <?php if($value) { ?>
            <tr>
              <td class="folder">
                <?php echo htmlspecialchars($folder, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
              </td>
              <td class="shortcodes"></td>
              <td class="td_actions">
              </td>
            </tr>
              <?php foreach($value as $subfile) {  ?>
              <tr>
                <td class="subfile">
                  <?php echo htmlspecialchars($subfile, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                </td>
                <td class="shortcodes">
                  <?php
                  if (strtolower(pathinfo($subfile, PATHINFO_EXTENSION)) === 'tpl'
                      && function_exists('theme_shortcodes_blocks_html')
                      && isset($theme['shortcodes'][$folder . '/' . $subfile])) {
                      echo theme_shortcodes_blocks_html($theme['shortcodes'][$folder . '/' . $subfile]);
                  }
                  ?>
                </td>
                <td>
                  <div class="btn-group">
                    <a class="btn btn-secondary" href="<?php echo SITE_URL; ?>/admin/theme_manager/theme/<?php echo rawurlencode($theme['name']); ?>/folder=<?php echo rawurlencode($folder); ?>/file=<?php echo rawurlencode($subfile); ?>">Изменить</a>
                  </div>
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
              <td class="shortcodes">
                <?php
                if (strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'tpl'
                    && function_exists('theme_shortcodes_root_html')
                    && isset($theme['shortcodes'][$file])) {
                    echo theme_shortcodes_root_html($theme['shortcodes'][$file]);
                }
                ?>
              </td>
              <td>
                <div class="btn-group">
                  <a class="btn btn-secondary" href="<?php echo SITE_URL; ?>/admin/theme_manager/theme/<?php echo rawurlencode($theme['name']); ?>/file=<?php echo rawurlencode($file); ?>">Изменить</a>
                </div>
              </td>
            </tr>
          <?php } ?>
          </table>
        </div>
      </td>
    </tr>
  <?php } ?>
	</table>

</main>
