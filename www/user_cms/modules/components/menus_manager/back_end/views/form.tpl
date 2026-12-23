<main id="main" class="main menus_manager">
	<h1 class="page_name"><?php echo $page_name ; ?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $success; ?>
	</div>
	<?php } ?>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
	<?php foreach($errors as $error) { ?>
		<?php echo $error; ?><br>
	<?php } ?>
	</div>
	<?php } ?>
	<form method="post" action="">
		<div class="form-group">
			<label for="menu_name">Название:</label>
			<input id="menu_name" type="text" name="menu_name" value="<?php echo $menu['name']; ?>" >
		</div>
		
		<div class="form-group">
			<label for="menu_class">Класс:</label>
			<input id="menu_class" type="text" name="menu_class" value="<?php echo $menu['class']; ?>">
		</div>
    
    <?php if($this->url['actions'][0]=='add') { ?>
		<input type="hidden" name="menu_act" value="1" >
    
		<div class="form-group">
			<label for="menu_pos">Позиция:</label>
			<input id="menu_pos" type="text" name="menu_pos" value="<?php echo $menu['position']; ?>" >	
		</div>

    <?php } ?>
    
		<input type="submit" value="<?php echo $text_submit; ?>" name="submit" class="btn btn-primary">
	</form>
</main>
