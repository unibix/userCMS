<main id="main" class="main modules_manager">
	<h1 class="page_name"><?=$page_name;?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $success; ?>
	</div>
	<?php } ?>
	<div class="btn-group">
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/install" class="btn btn-primary">Установить</a> 
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/update" class="btn btn-primary">Обновить</a> 
	</div>
	<table class="main">
		<tr>
			<th>Название</th><th>Тип</th><th>Папка</th><th>Версия</th><th>Дата установки</th><th>Действия</th>
		</tr>
		<?php foreach($modules_list as $module) { 
			$module['date_add'] = date('d-m-Y', (int)$module['date_add']);
		?>
		<tr>
			<td title="<?php echo $module['description']; ?>"><?php echo $module['name']; ?></td>
			<td><?php echo $module['type']; ?></td>
			<td><?php echo $module['dir']; ?></td>
			<td><?php echo $module['version']; ?></td>
			<td><?php echo $module['date_add']; ?></td>
			<td><div class="btn-group">
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/modules_manager/activate/<?php echo $module['id']; ?>">Активировать</a>
				<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/modules_manager/delete/<?php echo $module['id']; ?>" >Удалить</a>
			</div></td>
		</tr>
		<?php } ?>
	</table>
	
</main>
