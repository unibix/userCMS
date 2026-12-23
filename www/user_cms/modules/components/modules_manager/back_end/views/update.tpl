<main id="main" class="main modules_manager">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?=$breadcrumbs;?>
	<?php 
	if(isset($errors)) { ?>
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

	<form method="post" action="" enctype="multipart/form-data" >
		<div class="form-group">
			<label for="update_archive">Выберите архив (.zip) для обновления</label>
			<input type="file" id="update_archive" name="file" >
		</div>
		<input type="submit" name="update" value="Обновить"> 
	</form>
</main>
