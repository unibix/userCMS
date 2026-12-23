<main id="main" class="main modules_manager">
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

	<form method="post" action="" enctype="multipart/form-data" >
		<div class="form-group">
			<label for="update_archive">Выберите архив (.zip) для обновления</label>
			<input type="file" id="update_archive" name="file" >
		</div>
		<input type="submit" name="update" value="Обновить" class="btn btn-primary"> 
	</form>
</main>
