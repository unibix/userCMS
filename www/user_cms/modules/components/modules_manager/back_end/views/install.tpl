<main id="main" class="main modules_manager">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?=$breadcrumbs;?>
	<?php 
	if($errors) { ?>
	<div class="error">
		<?php foreach($errors as $error) { 
		 echo $error . '<br>';
		 } ?>
	</div>
	<?php 
	}
	if(isset($message)) { ?>
	<div class="success">
		<?php echo $message; ?>
	</div>
	<?php 
	} ?>
	<p class="buttons">
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/manual_install" class="button">Ручная установка</a> 
	</p>
	<form method="post" action="" enctype="multipart/form-data" >
		<div class="form-group">
			<label for="module_archive">Выберите архив (.zip) для установки</label>
			<input type="file" id="module_archive" name="file" >
		</div>
		<input type="submit" name="install" value="Установить"> 
	</form>
</main>
