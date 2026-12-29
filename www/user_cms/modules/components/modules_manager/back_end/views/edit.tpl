<main id="main" class="main modules_manager">
	<h1 class="page_name">Добавление новой страницы</h1>
	<div class="btn-group"><a class="btn btn-secondary" href="<?php echo SITE_URL;?>/pages/add_component">Активировать компонент</a></div>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
		<?php foreach($errors as $error) { ?>
		<p><?php echo $error; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
	<div id="add_tabs" class="tabs">
		<ul>
			<li><a class="tab_main active">Основное</a></li>
			<li><a class="tab_seo">SEO</a></li>
			<li><a class="tab_view">Вид</a></li>
			<li><a class="tab_settings">Настройки</a></li>
		</ul>
	</div>
	<form method="post" action="<?php echo SITE_URL;?>/admin/pages/edit/<?php echo $id;?>">
		<div id="tabs_content">
			<div id="tab_main" style="display: block;">
				<div class="form-group">
					<label for="page_name_input">Название страницы</label>
					<input type="text" id="page_name_input" name="page_name" value="<?php echo $name; ?>">
				</div>
				<div class="form-group">
					<label for="imperator">Текст</label>
					<textarea id="imperator" name="page_text" ><?php echo $text; ?></textarea>
				</div>
				<div class="form-group">
					<label for="page_parent_id">Категория</label>
					<select id="page_parent_id" name="page_parent_id">
						<option value="0" <?php if(!$parent_id) { ?> selected <?php } ?>>Нет родительской страницы</option>
						<?php foreach($categories as $category) { ?>
						<option value="<?php echo $category['id'];?>" <?php if($parent_id==$category['id']) { ?> selected <?php } ?> ><?php echo $category['name'];?></option>
						<?php } ?>
					</select>
				</div>
			</div>
			<div id="tab_seo">
				<div class="form-group">
					<label for="page_title">Заголовок (title)</label>
					<input type="text" id="page_title" name="page_title" value="<?php echo $title; ?>">
				</div>
				<div class="form-group">
					<label for="page_keywords">Ключевые слова(keywords)</label>
					<input type="text" id="page_keywords" name="page_keywords" value="<?php echo $keywords; ?>">
				</div>
				<div class="form-group">
					<label for="page_description">Описание (description)</label>
					<input type="text" id="page_description" name="page_description" value="<?php echo $description; ?>">
				</div>
				<div class="form-group">
					<label for="page_url">URL</label>
					<input type="text" id="page_url" name="page_url" value="<?php echo $url; ?>">
				</div>
			</div>
			<div id="tab_view">
				view
			</div>
			<div id="tab_settings">
				settings
			</div>
			<div class="btn-group"><input type="submit" name="edit" value="Сохранить" class="btn btn-primary"> <input type="submit" name="edit_exit" value="Сохранить и выйти" class="btn btn-primary"> </div>
		</div>
	</form>
</main>
