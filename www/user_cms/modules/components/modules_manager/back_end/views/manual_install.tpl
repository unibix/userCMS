<main id="main" class="main modules_manager">
  <h1 class="page_name">Ручная установка</h1>
  <form action="" method="POST">
  <div class="form-group">
    <label for="manual_name">Название</label>
    <input id="manual_name" type="text" name="name" value="">
  </div>
  
  <div class="form-group">
    <label for="manual_type">Тип</label>
    <select id="manual_type" name="type">
      <?php foreach ($module_types as $type) { ?>
      <option value="<?php echo $type; ?>"><?php echo $type; ?></option>
      <?php } ?>
    </select>
  </div>
  
  <div class="form-group">
    <label for="manual_dir">Папка</label>
    <input id="manual_dir" type="text" name="dir">
  </div>
  
  <div class="form-group">
    <label for="manual_version">Версия</label>
    <input id="manual_version" type="text" name="version" value="1.0">
  </div>
  
  <div class="form-group">
    <label for="manual_description">Описание</label>
    <input id="manual_description" type="text" name="description" value="">
  </div>
  
  <input type="submit" name="install" value="Установить" class="btn btn-primary">
  </form>
</main>
