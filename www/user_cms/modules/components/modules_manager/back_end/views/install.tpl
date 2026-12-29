<main id="main" class="main modules_manager">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php 
	if($errors) { ?>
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
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/manual_install" class="btn btn-secondary">Ручная установка</a> 
	</div>
	<form method="post" action="" enctype="multipart/form-data" >
		<div class="form-group">
			<label for="module_archive">Выберите архив (.zip) для установки</label>
			<input type="file" id="module_archive" name="file" >
		</div>
		<input type="submit" name="install" value="Установить" class="btn btn-primary"> 
	</form>
</main>
