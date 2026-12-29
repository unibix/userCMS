<main id="main" class="main modules_manager">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php 
	if(isset($errors) && !empty($errors)) { ?>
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
	<?php } ?>

	<div id="add_tabs" class="tabs">
		<ul>
			<li><a class="tab_main">Основное</a></li>
			<li><a class="tab_pages">Разделы</a></li>
			<li><a class="tab_params active">Параметры</a></li>
		</ul>
	</div>

	<form method="post" action="" enctype="multipart/form-data" >
		<input type="hidden" name="type" value="addon" >
		<div id="tabs_content">
			<div id="tab_main">

        <div class="form-group">
          <label for="name">Название</label>
          <input type="text" id="name" name="name" value="<?php echo $module_info['name']; ?>" >
        </div>
        <?php if ($module_info['type'] == 'addon') { ?>
        <div class="form-group">
          <label for="position">Позиция</label>
          <select id="position" name="position">
            <?php if ($module_info['position'] == 'before') { ?>
            <option selected value="before">before</option>
            <option value="after">after</option>
            <?php } else { ?>
            <option value="before">before</option>
            <option selected value="after">after</option>
            <?php } ?>
          </select>
        </div>
        <?php } elseif ($module_info['type'] == 'plugin') { ?>
          <input type="hidden" name="position" value="<?php echo $module_info['module_dir']; ?>">
        <?php } else { ?>
        <div class="form-group">
          <label for="position">Позиция</label>
          <input type="text" id="position" name="position" value="<?php echo $module_info['position']; ?>">
        </div>
        <?php } ?>
        <div class="form-group">
          <label>Использовать в админке:</label>
          <div class="form-options">
            <div class="form-check">
              <input id="back_end_yes" type="radio" name="back_end" value="1" <?php if($module_info['back_end']) { ?>checked<?php } ?> >
              <label for="back_end_yes">Да</label>
            </div>
            <div class="form-check">
              <input id="back_end_no" type="radio" name="back_end" value="0" <?php if(!$module_info['back_end']) { ?>checked<?php } ?> >
              <label for="back_end_no">Нет</label>
            </div>
          </div>
        </div>
		    </div>
		    <div id="tab_pages">
          <div class="backend-note" <?php if (!$module_info['back_end']) { ?>style="display: none"<?php } ?>>Настройка разделов для админки не требуется</div>
          <div id="module_section_types">
            <div class="form-options">
              <div class="form-check">
                <input <?php if ($section_type == 'all') { ?>checked<?php } ?> id="section_type_all" type="radio" name="section_type" value="all">
                <label for="section_type_all">На всех</label>
              </div>
              <div class="form-check">
                <input <?php if ($section_type == 'choosed') { ?>checked<?php } ?> id="section_type_choosed" type="radio" name="section_type" value="choosed">
                <label for="section_type_choosed">На выбранных</label>
              </div>
              <div class="form-check">
                <input <?php if ($section_type == 'except') { ?>checked<?php } ?> id="section_type_except" type="radio" name="section_type" value="except">
                <label for="section_type_except">На всех, кроме выбранных</label>
              </div>
            </div>
          </div>
          <div id="module_sections" <?php if ($section_type == 'all') { ?>style="display: none;"<?php } ?>>
            <div class="list">
              <?php $first_component = true; ?>
              <fieldset>
                <legend>Страницы</legend>
                <?php foreach ($sections as $section) { ?>
                <?php if ($section['component'] != 'pages' && $first_component) {
                        $first_component = false; ?>
              </fieldset>
              <fieldset>
                <legend>Компоненты</legend>
                <?php } ?>
                <div class="form-check">
                  <?php if ($module_info['sections'] && in_array($section['main_id'], $module_info['sections']['values'])) { ?>
                  <input checked id="module_section_<?php echo $section['main_id']; ?>" type="checkbox" name="sections[]" value="<?php echo $section['main_id']; ?>">
                  <?php } else { ?>
                  <input id="module_section_<?php echo $section['main_id']; ?>" type="checkbox" name="sections[]" value="<?php echo $section['main_id']; ?>">
                  <?php } ?>
                  <label for="module_section_<?php echo $section['main_id']; ?>"><?php echo $section['name']; ?></label>
                </div>
                <?php } ?>
              </fieldset>
            </div>
            <div class="btn-group">
              <button type="button" class="btn btn-secondary" onClick="checkAll('#tab_pages')">Отметить все</button>
              <button type="button" class="btn btn-secondary" onClick="uncheckAll('#tab_pages')">Снять выделение</button>
            </div>
          </div>
		    </div>
		    <div id="tab_params" style="display: block;">

		    	<?php echo $params; ?>

		    </div>
    </div>
		<input type="submit" name="edit_settings" value="Сохранить изменения" class="btn btn-primary"> 
	</form>
</main>

<script type="text/javascript">
(function () {
  var form = document.querySelector('#tabs_content');
  if (!form) return;

  var sectionTypes = document.getElementById('module_section_types');
  var sections = document.getElementById('module_sections');
  var note = form.querySelector('#tab_pages .backend-note');

  function isBackEnd() {
    var checked = form.querySelector('input[name="back_end"]:checked');
    return checked && checked.value === '1';
  }

  function getGeneratedInput() {
    return sectionTypes.querySelector('input[type="hidden"][name="section_type"][data-modules-manager="1"]');
  }

  function syncSections() {
    var type = sectionTypes.querySelector('input[type="radio"][name="section_type"]:checked');
    if (isBackEnd() || (type && type.value === 'all')) {
      sections.style.display = 'none';
    } else {
      sections.style.display = '';
    }
  }

  function syncBackEnd() {
    var generated = getGeneratedInput();
    if (isBackEnd()) {
      if (!generated) {
        generated = document.createElement('input');
        generated.type = 'hidden';
        generated.name = 'section_type';
        generated.value = 'all';
        generated.setAttribute('data-modules-manager', '1');
        sectionTypes.appendChild(generated);
      }
      if (note) note.style.display = '';
      sectionTypes.style.display = 'none';
      sections.style.display = 'none';
    } else {
      if (generated) generated.remove();
      if (note) note.style.display = 'none';
      sectionTypes.style.display = '';
      syncSections();
    }
  }

  form.querySelectorAll('input[name="back_end"]').forEach(function (radio) {
    radio.addEventListener('change', syncBackEnd);
  });
  sectionTypes.querySelectorAll('input[type="radio"][name="section_type"]').forEach(function (radio) {
    radio.addEventListener('change', syncSections);
  });

  syncBackEnd();
})();
</script>
