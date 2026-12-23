    <main id="main" class="main users"> 
        <h1 class="page_name">Вход</h1>
		<?php if($errors) { ?>
		<div class="alert alert-danger" role="alert">
			<?php foreach ($errors as $error) { ?>
				<?php echo $error; ?> <br>
			<?php } ?>
		</div>
		<?php } ?>
        <form method="post" action="<?php echo SITE_URL . '/admin/users/login' ; ?>">
            <div class="form-group">
                <label for="username">Логин:</label>
                <input id="username" type="text" name="username" value="" placeholder="Например: usermaster" />
            </div>
            <div class="form-group">
                <label for="password">Пароль:</label>
                <input id="password" type="password" name="password" value="" placeholder="Например: dgbfdghcxhgchfg" />
            </div>
            <input type="submit" name="login" value="Войти" class="btn btn-primary">
        </form>
    </main>
