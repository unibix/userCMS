<main id="main" class="main theme_manager">
  <h1 class="page_name"><?=$page_name;?></h1>
  <?=$breadcrumbs;?>
  <?php if($success) { ?>
  <div class="notice success">
    <?php foreach($success as $msg) { ?>
    <?php echo $msg; ?><br>
    <?php } ?>
  </div>
  <?php } ?>
  <?php if($errors) { ?>
  <div class="notice error">
    <?php foreach($errors as $error) { ?>
    <?php echo $error; ?><br>
    <?php } ?>
  </div>
  <?php } ?>
  <form method="post" action="" enctype="multipart/form-data">
    <div class="form-group">
      <label for="theme_archive">Выберите архив(.zip) для загрузки:</label>
      <input id="theme_archive" type="file" name="theme">
    </div>
    <input type="submit" name="upload_theme" value="Загрузить">
  </form>
</main>
