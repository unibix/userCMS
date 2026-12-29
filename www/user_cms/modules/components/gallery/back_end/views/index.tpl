<main id="main" class="main gallery">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php 
	if(isset($errors)) { ?>
	<div class="alert alert-danger" role="alert">
		<?php foreach($errors as $error) { 
		 echo $error . '<br>';
		 } ?>
	</div>
	<?php 
	}
	if(isset($message)) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $message; ?>
	</div>
	<?php 
	} ?>
  
  <div class="btn-group">
    <a class="btn btn-primary" href="<?php echo SITE_URL; ?>/admin/gallery/add">Добавить категорию</a>
  </div>
  <?php if($categories) { ?>
  <table class="main">
    <tr>
      <th>Заголок</th>
      <th>Количество фото</th>
      <th>Действия</th>
    </tr>
    <?php foreach($categories as $category) { ?>
    <tr>
      <td><div style="margin-left:<?php echo $category['step']*10;?>px;"><?php echo $category['name']; ?></div></td>
      <td><?php echo $category['count_items']; ?></td>
      <td>
        <div class="btn-group">
          <a class="btn btn-secondary" href="<?php echo SITE_URL; ?>/admin/gallery/category/<?php echo $category['id']; ?>">Изображения</a>
          <a class="btn btn-secondary" href="<?php echo SITE_URL; ?>/admin/gallery/edit/<?php echo $category['id']; ?>">Изменить</a>
          <a class="btn btn-danger confirmButton" href="<?php echo SITE_URL; ?>/admin/gallery/delete/<?php echo $category['id']; ?>">Удалить</a>
        </div>
      </td>
    </tr>
    <?php } ?>
  </table>
  <?php } ?>
</main>
