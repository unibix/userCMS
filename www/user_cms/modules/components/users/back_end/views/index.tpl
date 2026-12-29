<main id="main" class="main users">
	<h1 class="page_name"><?php echo $page_name ; ?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $success; ?>
	</div>
	<?php } ?>
	
	<div class="btn-group">
		<a class="btn btn-primary" href="<?php echo SITE_URL . '/admin/users/add'; ?>">Добавить пользователя</a>
	</div>
	<table class="users main">
		<tr>
			<th>id</th><th>Логин</th><th>Email</th><th>admin</th><th>Дата регистрации</th><th>Дата изменения</th><th>Действия</th>
		</tr>
	<?php foreach($users as $user) { ?>
		<tr <?php if($added_id == $user['id']) { ?> class="just-added" <?php } ?>>
			<td><?php echo $user['id']; ?></td>
			<td><?php echo $user['login']; ?></td>
			<td><?php echo $user['email']; ?></td>
			<td><?php if($user['access_level'] >= 1 ) { ?> + <?php } else { ?> - <?php } ?></td>
			<td><?php echo date('d.m.Y H:i', (int)$user['date_add']); ?></td>
			<td><?php echo date('d.m.Y H:i', (int)$user['date_edit']); ?></td>
			<td>
				<div class="btn-group">
					<a class="btn btn-secondary" href="<?php echo SITE_URL . '/admin/users/edit/' . $user['id']; ?>">Изменить</a>
					<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL . '/admin/users/delete/' . $user['id']; ?>">Удалить</a>
				</div>
			</td>
		</tr>
	<?php } ?>
	</table>
</main>
