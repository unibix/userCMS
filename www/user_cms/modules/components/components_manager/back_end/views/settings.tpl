<main id="main" class="main components_manager">
  <h1 class="page_name"><?php echo $page_name; ?></h1>
  <?=$breadcrumbs;?>
  <?php if ($success) { ?>
  <div class="success"><?php echo $success; ?></div>
  <?php } ?>
  <?php if ($config) { ?>
  <form method="POST" action="">
    <?php foreach ($config as $key => $data) { ?>
    <div class="form-group">
      <label for="setting_<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>"><?php echo $data['name']; ?></label>
      <input type="text" id="setting_<?php echo htmlspecialchars($key, ENT_QUOTES, 'UTF-8'); ?>" name="<?php echo $key; ?>" value="<?php echo $data['value']; ?>">
    </div>
    <?php } ?>
    <input type="submit" name="edit_settings" value="Сохранить">
  </form>
  <div class="help-message">
    1 - да, 0 - нет
  </div>
  <?php } else { ?>
  <p>Настройки не требуются</p>
  <?php } ?>
</main>
