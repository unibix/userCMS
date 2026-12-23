<main id="main" class="main users">
	<h1 class="page_name"><?php echo $page_name ; ?></h1>
	<?php if($user) { ?>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
		<?php foreach($errors as $error) { ?>
		<p><?php echo $error; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
	<form method="post" action="">
		<div class="form-group">
			<label for="login">Имя пользователя:</label>
			<input id="login" type="text" name="login" value="<?php echo $user['login']; ?>" >
		</div>
		
		<div class="form-group">
			<label for="password">Пароль:</label>
			<input id="password" type="text" name="password" value="">
		</div>
		
		<div class="form-group">
			<label for="email">E-mail</label>
			<input id="email" type="text" name="email" value="<?php echo $user['email']; ?>" >
		</div>
		
		<div class="form-group form-check">
			<input id="access_level" type="checkbox" name="access_level" <?php if($user['access_level'] > 0) { ?> checked <?php } ?> >
			<label for="access_level">Admin</label>
		</div>
		
		<input type="submit" value="<?php echo $text_submit; ?>" name="<?php echo $name_submit; ?>" class="btn btn-primary">
	</form>
	<?php } ?>
</main>
