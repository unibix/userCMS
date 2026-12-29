<main id="main" class="main pages">
	<h1 class="page_name"><?php echo $page_name . ' "' . trim($name) . '"'; ?></h1>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
		<?php foreach($errors as $error) { ?>
		<p><?php echo $error; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
		<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php foreach($success as $msg) { ?>
		<p><?php echo $msg; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
	<?php if($notices) { ?>
	<div class="alert alert-warning" role="alert">
		<?php foreach($notices as $notice) { ?>
		<p><?php echo $notice; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
	<div id="add_tabs" class="tabs">
		<ul>
			<li><a class="tab_main active">Основное</a></li>
			<li><a class="tab_seo">SEO</a></li>
			<li><a class="tab_schema">Микроразметка</a></li>
			<li><a class="tab_price">Прайс</a></li>
			<li><a class="tab_faq">FAQ</a></li>
			<li><a class="tab_images">Изображения</a></li>
			<li><a class="tab_view">Вид</a></li>
		</ul>
	</div>
	<form method="post" enctype="multipart/form-data" action="<?php echo SITE_URL;?>/admin/pages/edit/<?php echo $id;?>">
		<div id="tabs_content">
			<div id="tab_main" style="display: block;">
				<div class="form-group">
					<label for="page_name_input">Название страницы</label>
					<input type="text" id="page_name_input" name="page_name" value="<?php echo $name; ?>">
				</div>
				<div class="form-group">
					<label for="page_text">Текст</label>
					<div id="page_text_notice" class="alert alert-warning" role="alert"<?php echo !empty($page_view_outputs_text) ? ' style="display:none;"' : ''; ?>>
						<p>Текст из этого поля не будет выводиться на сайте: в выбранном виде контента «<span id="page_text_notice_view"><?php echo htmlspecialchars($page_view, ENT_QUOTES, 'UTF-8'); ?></span>» нет переменной <code>$content</code>.</p>
						<p>Выберите другой вид контента на вкладке «Вид» или добавьте в шаблон вывод <code>&lt;?php echo $content; ?&gt;</code>.</p>
					</div>
					<textarea class="wysiwyg" id="page_text" name="page_text" ><?php echo $text; ?></textarea>
				</div>
        <?php if ($id != 1) { ?>
				<div class="form-group">
					<label for="page_parent_id">Родительская страница</label>
					<select id="page_parent_id" name="page_parent_id">
						<option value="0">Нет родительской страницы</option>
          <?php echo $categories_options; ?>
					</select>
				</div>
        <?php } ?>
			</div>
			<div id="tab_seo">
				<div class="form-group">
					<label for="page_title">Заголовок (title)<span>Количество символов: <?php echo mb_strlen($title, 'UTF-8'); ?> (рекомендуется до 70).</span></label>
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
        <?php if ($id !== 1) { ?>
				<div class="form-group">
					<label for="page_url">URL</label>
					<input type="text" id="page_url" name="page_url" value="<?php echo $url; ?>">
				</div>
        <?php } else { ?>
          <input type="hidden" name="page_url" value="<?php echo $url; ?>">
        <?php } ?>
			</div>
			<div id="tab_schema">
				<div class="form-group">
					<label for="page_schema_type">Тип микроразметки (Schema.org)</label>
					<select name="page_schema_type" id="page_schema_type">
						<?php
						$schema_types = array(
							'' => 'Не использовать',
							'WebPage' => 'WebPage',
							'AboutPage' => 'AboutPage',
							'ContactPage' => 'ContactPage',
							'CollectionPage' => 'CollectionPage',
							'Article' => 'Article',
							'NewsArticle' => 'NewsArticle',
							'BlogPosting' => 'BlogPosting',
							'Product' => 'Product',
							'Service' => 'Service',
							'FAQPage' => 'FAQPage',
							'HowTo' => 'HowTo',
							'Event' => 'Event',
							'Recipe' => 'Recipe',
							'ItemList' => 'ItemList'
						);
						$current_schema_type = isset($schema_type) ? $schema_type : '';
						foreach ($schema_types as $schema_value => $schema_label) {
							echo '<option value="' . htmlspecialchars($schema_value, ENT_QUOTES, 'UTF-8') . '"' . ($current_schema_type === $schema_value ? ' selected' : '') . '>' . htmlspecialchars($schema_label, ENT_QUOTES, 'UTF-8') . '</option>';
						}
						?>
					</select>
				</div>
				<div class="form-group">
					<label for="page_schema_data">Дополнительные поля (JSON)</label>
					<textarea name="page_schema_data" id="page_schema_data" rows="14" style="width:100%;font-family:monospace;"><?php echo htmlspecialchars(isset($schema_data) ? $schema_data : '', ENT_QUOTES, 'UTF-8'); ?></textarea>
					<p class="hint">Пример: {"offers":{"price":"1000","priceCurrency":"RUB"},"faq":[{"question":"Вопрос","answer":"Ответ"}]}. Поле faq выводит блок «Частые вопросы» на странице и разметку FAQPage.</p>
				</div>
			</div>
			<div id="tab_price">
				<?php include __DIR__ . '/price_tab.tpl'; ?>
			</div>
			<div id="tab_faq">
				<?php include __DIR__ . '/faq_tab.tpl'; ?>
			</div>
			<div id="tab_images">
				<?php if (!empty($main_image)) { ?>
				<img src="<?php echo htmlspecialchars(SITE_URL . $main_image, ENT_QUOTES, 'UTF-8'); ?>" alt="" style="max-width:300px;display:block;margin-bottom:5px;">
				<div class="form-group form-check">
					<input id="remove_main_image" type="checkbox" name="remove_main_image" value="1">
					<label for="remove_main_image">Удалить основное изображение</label>
				</div>
				<?php } ?>
				<div class="form-group">
					<label for="main_image">Основное изображение (main_image)</label>
					<input type="file" name="main_image" id="main_image" accept="image/jpeg,image/png,image/gif">
				</div>
				<div class="form-group">
					<label for="main_image_alt">Alt основного изображения</label>
					<input type="text" id="main_image_alt" name="main_image_alt" value="<?php echo htmlspecialchars(isset($main_image_alt) ? $main_image_alt : '', ENT_QUOTES, 'UTF-8'); ?>">
				</div>
				<?php if (!empty($preview_image)) { ?>
				<img src="<?php echo htmlspecialchars(SITE_URL . $preview_image, ENT_QUOTES, 'UTF-8'); ?>" alt="" style="max-width:200px;display:block;margin-bottom:5px;">
				<?php } ?>
				<div class="form-group">
					<label for="preview_image">Preview-изображение (preview_image)</label>
					<input type="file" name="preview_image" id="preview_image" accept="image/jpeg,image/png,image/gif">
				</div>
				<div class="form-group">
					<label for="preview_image_alt">Alt preview-изображения</label>
					<input type="text" id="preview_image_alt" name="preview_image_alt" value="<?php echo htmlspecialchars(isset($preview_image_alt) ? $preview_image_alt : '', ENT_QUOTES, 'UTF-8'); ?>">
					<p class="hint">Если preview не выбран, при загрузке основного изображения автоматически создаётся превью 1200×630 в mini/.</p>
				</div>
			</div>
			<div id="tab_view">
				<div class="form-group">
					<label for="page_view">Вид контента (по умолч. index)</label>
					<select id="page_view" name="page_view">
						<?php foreach ($page_views as $filename) { ?>
							<?php if ($filename == $page_view) { ?>
							<option selected value="<?php echo $filename; ?>"><?php echo $filename; ?></option>
							<?php } else { ?>
							<option value="<?php echo $filename; ?>"><?php echo $filename; ?></option>            
							<?php } ?>
						<?php } ?>
					</select>
				</div>
				<div class="form-group">
					<label for="theme_view">Файл темы (по умолч. index)</label>
					<select id="theme_view" name="theme_view">
						<?php foreach ($theme_views as $filename) { ?>
							<?php if ($filename == $theme_view) { ?>
							<option selected value="<?php echo $filename; ?>"><?php echo $filename; ?></option>
							<?php } else { ?>
							<option value="<?php echo $filename; ?>"><?php echo $filename; ?></option>            
							<?php } ?>
						<?php } ?>
					</select>
				</div>
			</div>
			<div class="btn-group"><input type="submit" name="edit" value="Сохранить" class="btn btn-primary"> <input type="submit" name="edit_exit" value="Сохранить и выйти" class="btn btn-primary"> </div>
		</div>
	</form>
  <script type="text/javascript">
    (function () {
      var input = document.querySelector('input[name="page_title"]');
      var counter = document.querySelector('label[for="page_title"] span');
      if (!input || !counter) return;
      function updateCounter() {
        var length = input.value.length;
        counter.textContent = 'Количество символов: ' + length + ' (рекомендуется до 70).';
        counter.classList.toggle('warning-text', length > 70);
      }
      input.addEventListener('input', updateCounter);
    })();

    (function () {
      var map = <?php echo json_encode(isset($view_text_map) ? $view_text_map : array(), JSON_UNESCAPED_UNICODE); ?>;
      var select = document.getElementById('page_view');
      var notice = document.getElementById('page_text_notice');
      var viewName = document.getElementById('page_text_notice_view');
      if (!select || !notice) return;
      select.addEventListener('change', function () {
        var value = select.value;
        var outputs = Object.prototype.hasOwnProperty.call(map, value) ? map[value] : true;
        if (viewName) viewName.textContent = value;
        notice.style.display = outputs ? 'none' : '';
      });
    })();
  </script>
</main>
