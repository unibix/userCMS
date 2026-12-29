<main id="main" class="main menus_manager">
	<h1 class="page_name"><?php echo $page_name ; ?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
	<?php foreach($success as $success) { ?>
		<?php echo $success; ?><br>
	<?php } ?>
	</div>
	<?php } ?>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
	<?php foreach($errors as $error) { ?>
		<?php echo $error; ?><br>
	<?php } ?>
	</div>
	<?php } ?>
  	<?php if($notices) { ?>
	<div class="alert alert-warning" role="alert">
		<?php foreach($notices as $notice) { ?>
		<p><?php echo $notice; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
  <div class="btn-group">
    <a class="btn btn-primary" href="<?php echo SITE_URL; ?>/admin/menus_manager/add">Создать новое меню</a>
  </div>
<?php if($menus) { ?>
<table class="main">
		<tr>
			<th>Название</th><th>Класс</th><th>Элементов</th><th>Действия</th>
		</tr>

		<?php foreach($menus as $menu) { ?>
		<tr>
			<td><?php echo $menu['name']; ?></td>
			<td><?php echo $menu['class']; ?></td>
			<td><?php echo $menu['count']; ?></td>
			<td><div class="btn-group">
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/menus_manager/menu/<?php echo $menu['id']; ?>">Элементы</a>
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/menus_manager/edit/<?php echo $menu['id']; ?>">Изменить</a>
				<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/menus_manager/delete/<?php echo $menu['id']; ?>" >Удалить</a>
			</div></td>
		</tr>
  <?php } ?>
	</table>
<?php } ?>
</main>
<script type="text/javascript">
</script>
