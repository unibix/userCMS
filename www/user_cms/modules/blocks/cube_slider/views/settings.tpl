<style>
	.slide {
		padding: 20px;
		border: 1px solid #E7DFD7;
    	border-radius: 8px;
    	background: #ffffff;
    	box-shadow: 0 2px 10px rgba(0,0,0,0.5);
    	box-sizing: border-box;
    	margin-bottom: 30px;
    	background-position: center center;
    	background-size: cover;
	}
	.slide > input {box-sizing: border-box;}
	.with_image .form-group > label {color: #000000; text-shadow: 0px 0px 5px #ffffff;}
	.with_image .form-group > label, .with_image .form-group > input {opacity: 0.3; transition: opacity 0.3s ease;}
	.with_image:hover .form-group > label, .with_image:hover .form-group > input {opacity: 1;}
</style>

<div class="module-settings">
	<?php if (!empty($errors)) echo '<div class="alert alert-danger" role="alert">'.implode('<br>', $errors).'</div>' ?>
	<h2>Настройки слайдера CUBE</h2>
	<div class="form-group">
		<label for="slider_aspect_ratio">Отношение ширина/высота слайда</label>
		<input id="slider_aspect_ratio" type="text" name="aspect_ratio" value="<?=$settings['aspect_ratio']?>">
	</div>
	<div class="form-group">
		<label for="slider_speed">Длительность анимации смены слайда, мс</label>
		<input id="slider_speed" type="text" name="speed" value="<?=$settings['speed']?>">
	</div>
	<div class="form-group">
		<label for="slider_frequency">Период смены слайдов, мс (должен быть больше длительности анимации)</label>
		<input id="slider_frequency" type="text" name="frequency" value="<?=$settings['frequency']?>">
	</div>
	<div class="form-group form-check">
		<input id="slider_has_shadow" type="checkbox" name="has_shadow" value="true" <?=($settings['has_shadow']) ? 'checked' : ''?>>
		<label for="slider_has_shadow">Добавить тень под слайдером</label>
	</div>
	<h2>Слайды</h2>
	<p class="buttons">
<input type="button" value="Добавить слайд" onclick="addSlide()" class="btn btn-primary">
	</p>
	<div id="slides">
	<?php $slide_index = 0; foreach($settings['slides'] as $slide) {
		if ($slide['image'] != '') {
			$image = ' style="background-image: url(\''.SITE_URL.$slide['image'].'\')"';
			$class = ' with_image';
		} else {
			$image = '';
			$class = '';
		} ?>
		<div class="slide<?=$class?>"<?=$image?>>
			<input type="hidden" name="images[]" value="<?=$slide['image']?>">
			<div class="form-group">
				<label for="slide_file_<?=$slide_index?>">Файл</label>
				<input id="slide_file_<?=$slide_index?>" type="file" name="files[]">
			</div>
			<div class="form-group">
				<label for="slide_text_<?=$slide_index?>">Текст на картинке</label>
				<input id="slide_text_<?=$slide_index?>" type="text" name="texts[]" value="<?=$slide['text']?>">
			</div>
			<div class="form-group">
				<label for="slide_btn_text_<?=$slide_index?>">Текст на кнопке (ссылке)</label>
				<input id="slide_btn_text_<?=$slide_index?>" type="text" name="btn_texts[]" value="<?=$slide['btn_text']?>">
			</div>
			<div class="form-group">
				<label for="slide_href_<?=$slide_index?>">Адрес ссылки</label>
				<input id="slide_href_<?=$slide_index?>" type="text" name="hrefs[]" value="<?=$slide['href']?>">
			</div>
			<div class="form-actions">
				<input type="button" value="Поднять" onclick="moveSlideUp(this)" class="btn btn-secondary">
				<input type="button" value="Опустить" onclick="moveSlideDown(this)" class="btn btn-secondary">
				<input type="button" value="Удалить" onclick="deleteSlide(this)" class="btn btn-danger">
			</div>
		</div>
	<?php $slide_index++; } ?>
	</div>
</div>

<script>
	var slideIndex = <?php echo (int)count($settings['slides']); ?>;

	function addSlide() {
		var index = slideIndex++;
		var div = document.createElement('DIV');
		div.className = 'slide';
		div.innerHTML =
			'<input type="hidden" name="images[]" value="">' +
			'<div class="form-group"><label for="slide_file_' + index + '">Файл</label><input id="slide_file_' + index + '" type="file" name="files[]"></div>' +
			'<div class="form-group"><label for="slide_text_' + index + '">Текст на картинке</label><input id="slide_text_' + index + '" type="text" name="texts[]"></div>' +
			'<div class="form-group"><label for="slide_btn_text_' + index + '">Текст на кнопке (ссылке)</label><input id="slide_btn_text_' + index + '" type="text" name="btn_texts[]"></div>' +
			'<div class="form-group"><label for="slide_href_' + index + '">Адрес ссылки</label><input id="slide_href_' + index + '" type="text" name="hrefs[]"></div>' +
			'<div class="form-actions">' +
			'<input type="button" value="Поднять" onclick="moveSlideUp(this)" class="btn btn-secondary">' +
			'<input type="button" value="Опустить" onclick="moveSlideDown(this)" class="btn btn-secondary">' +
			'<input type="button" value="Удалить" onclick="deleteSlide(this)" class="btn btn-danger">' +
			'</div>';
		document.getElementById('slides').appendChild(div);
	}

	function deleteSlide(btn) {
		var slide = btn.closest('.slide');
		if (slide) {
			slide.parentNode.removeChild(slide);
		}
	}

	function moveSlideUp(btn) {
		var slide = btn.closest('.slide');
		if (!slide || !slide.previousElementSibling) {
			return;
		}
		slide.parentNode.insertBefore(slide, slide.previousElementSibling);
	}

	function moveSlideDown(btn) {
		var slide = btn.closest('.slide');
		if (!slide || !slide.nextElementSibling) {
			return;
		}
		slide.parentNode.insertBefore(slide.nextElementSibling, slide);
	}
</script>
