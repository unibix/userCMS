<?php $esc = function ($value) { return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8'); }; ?>
<div id="feedback_settings">
  <div>
    <div class="form-group">
      <label for="mail-to">Направление отправки (можно указать несколько адресов через запятую):</label>
      <?php if(SITE_EMAIL || SITE_EMAIL2) { ?>
      <div class="form-options">
        <?php if(SITE_EMAIL){?>
        <div class="form-check">
          <input type="checkbox" id="site-email-1" value="<?=SITE_EMAIL?>" class="check-email" onchange="addDefaultEmails()">
          <label for="site-email-1">Основной e-mail сайта (<?=$esc(SITE_EMAIL)?>)</label>
        </div>
        <?php } ?>
        <?php if(SITE_EMAIL2){?>
        <div class="form-check">
          <input type="checkbox" id="site-email-2" value="<?=SITE_EMAIL2;?>" class="check-email" onchange="addDefaultEmails()">
          <label for="site-email-2">Дополнительный e-mail сайта (<?=$esc(SITE_EMAIL2)?>)</label>
        </div>
        <?php } ?>
      </div>
      <?php } ?>
      <input type="text" name="mail_to" value="<?php echo $esc($mail_to); ?>" id="mail-to">
    </div>
    <div class="form-group">
      <label for="mail_subject">Тема письма:</label>
      <input type="text" id="mail_subject" name="mail_subject" value="<?php echo $esc($mail_subject); ?>">
    </div>
    <div class="form-group">
      <label for="mail_from">Email "От кого"</label>
      <input type="text" id="mail_from" name="mail_from" value="<?php echo $esc($mail_from); ?>">
    </div>
    <div class="form-group">
      <label for="mail_text_from">Текст "От кого"</label>
      <input type="text" id="mail_text_from" name="mail_text_from" value="<?php echo $esc($mail_text_from); ?>">
    </div>
    <div class="form-group">
      <label for="mail_text_success">Сообщение об успешной отправке формы</label>
      <input type="text" id="mail_text_success" name="mail_text_success" value="<?php echo $esc($mail_text_success); ?>">
    </div>
  </div>

  <h2>Поля формы</h2>

  <div id="form_selected_fields" style="text-align: left">
    <?php if ($fields) { $i = 0; ?>
      <?php foreach ($fields as $field) { ?>
        <div>
          <h3>
            <span title="Поднять выше" class="arrows" onclick="moveUp(this.parentNode.parentNode)">&uarr;</span>
            <span title="Опустить ниже" class="arrows" onclick="moveDown(this.parentNode.parentNode)">&darr;</span>
            <span class="remove" title="Удалить">x</span>
            <span class="text">Поле №<?php echo $i + 1; ?>: <?=$esc($field['label']);?> </span> - <?php echo $field_types[$field['type']]?>
          </h3>
          <div class="field-content">
            <input type="hidden" name="fields[<?=$i?>][type]" value="<?=$esc($field['type'])?>">

            <div class="form-group">
              <label for="field_<?=$i?>_label">Заголовок:</label>
              <input type="text" id="field_<?=$i?>_label" name="fields[<?=$i?>][label]" value="<?=$esc($field['label'])?>">
            </div>

          <?php if ($field['type'] == 'select') { ?>
            <div class="form-group">
              <label for="field_<?=$i?>_option_list">Укажите пункты списка (каждый с новой строки):</label>
              <textarea id="field_<?=$i?>_option_list" name="fields[<?=$i?>][option_list]"><?=$esc($field['option_list'])?></textarea>
            </div>

          <?php } elseif ($field['type'] == 'checkbox' || $field['type'] == 'radio') { ?>
            <div class="form-group">
              <label for="field_<?=$i?>_name">Атрибут тега name:</label>
              <input type="text" id="field_<?=$i?>_name" name="fields[<?=$i?>][name]" value="<?=$esc($field['name'])?>">
            </div>
            <div class="form-group">
              <label for="field_<?=$i?>_text_selected">Значение в письме - если выбрано:</label>
              <input type="text" id="field_<?=$i?>_text_selected" name="fields[<?=$i?>][text_selected]" value="<?=$esc($field['text_selected'])?>">
            </div>
            <div class="form-group">
              <label for="field_<?=$i?>_text_not_selected">Значение в письме - если не выбрано:</label>
              <input type="text" id="field_<?=$i?>_text_not_selected" name="fields[<?=$i?>][text_not_selected]" value="<?=$esc($field['text_not_selected'])?>">
            </div>
            <div class="form-group">
              <label>Начальное положение:</label>
              <div class="form-options">
                <div class="form-check">
                  <input type="radio" id="field_<?=$i?>_default_1" name="fields[<?=$i?>][default_checked]" value="1" <?php if ($field['default_checked'] == 1) { ?>checked<?php } ?>>
                  <label for="field_<?=$i?>_default_1">Выбран</label>
                </div>
                <div class="form-check">
                  <input type="radio" id="field_<?=$i?>_default_0" name="fields[<?=$i?>][default_checked]" value="0" <?php if ($field['default_checked'] == 0) { ?>checked<?php } ?>>
                  <label for="field_<?=$i?>_default_0">Не выбран</label>
                </div>
              </div>
            </div>

          <?php } elseif($field['type'] == 'recaptcha'){?>
            <div class="form-group">
              <label for="field_<?=$i?>_key">Ключ</label>
              <input type="text" id="field_<?=$i?>_key" name="fields[<?=$i?>][key]" value="<?=$esc($field['key'])?>">
            </div>
            <div class="form-group">
              <label for="field_<?=$i?>_secret_key">Секретный ключ</label>
              <input type="text" id="field_<?=$i?>_secret_key" name="fields[<?=$i?>][secret_key]" value="<?=$esc($field['secret_key'])?>">
            </div>
            <input type="hidden" name="fields[<?=$i?>][validation]" value="recaptcha">

          <?php } elseif($field['type'] == 'captcha'){?>
            <div class="form-group">
              <label for="field_<?=$i?>_captcha_width">Ширина картинки (px)</label>
              <input type="text" id="field_<?=$i?>_captcha_width" name="fields[<?=$i?>][captcha_width]" value="<?=isset($field['captcha_width'])?$esc($field['captcha_width']):'';?>">
            </div>
            <div class="form-group">
              <label for="field_<?=$i?>_captcha_height">Высота картинки (px)</label>
              <input type="text" id="field_<?=$i?>_captcha_height" name="fields[<?=$i?>][captcha_height]" value="<?=isset($field['captcha_height'])?$esc($field['captcha_height']):'';?>">
            </div>
            <input type="hidden" name="fields[<?=$i?>][validation]" value="captcha">

          <?php } ?>

          <?php if ($field['type'] != 'submit' && $field['type'] != 'select') { ?>
            <input type="hidden" name="fields[<?=$i?>][required]" value="0">
            <div class="form-group form-check">
              <input type="checkbox" id="field_<?=$i?>_required" name="fields[<?=$i?>][required]" value="1" <?php if ($field['required'] == 1) { ?>checked<?php } ?>>
              <label for="field_<?=$i?>_required">Обязательно для заполнения:</label>
            </div>
            <div class="validation-block">
              <?php if ($field['type'] == 'text' || $field['type'] == 'textarea') { ?>
                <div class="form-group">
                  <label for="field_<?=$i?>_validation">Метод валидации:</label>
                  <select id="field_<?=$i?>_validation" name="fields[<?=$i?>][validation]">
                    <?php foreach ($validation_methods as $validation_method => $name) { ?>
                      <?php if ($field['validation'] == $validation_method) { ?>
                      <option selected value="<?php echo $validation_method; ?>"><?php echo $name; ?></option>
                      <?php } else { ?>
                      <option value="<?php echo $validation_method; ?>"><?php echo $name; ?></option>
                      <?php } ?>
                    <?php } ?>
                  </select>
                </div>
              <?php } ?>
              <div class="form-group">
                <label for="field_<?=$i?>_error_message">Сообщение об ошибке:</label>
                <input type="text" id="field_<?=$i?>_error_message" name="fields[<?=$i?>][error_message]" value="<?=$esc($field['error_message'])?>">
              </div>
            </div>
          <?php } ?>

          </div>
        </div>
      <?php $i++; } ?>
    <?php } ?>
  </div>

  <div id="field_types_block">
    <div class="form-group">
      <label for="field_types">Выберите тип поля для добавления:</label>
      <select multiple id="field_types" name="field_types">
        <?php foreach ($field_types as $field_type => $name) { ?>
        <option value="<?php echo $field_type; ?>"><?php echo $name; ?></option>
        <?php } ?>
      </select>
    </div>
  </div>
  <script type="text/javascript">
  (function () {
    var fieldNum = <?php echo (int)count($fields); ?>;
    var fieldsList = document.getElementById('form_selected_fields');
    var typeSelect = document.querySelector('#feedback_settings select[name="field_types"]');
    if (!fieldsList || !typeSelect) return;

    var selectedTypes = new Set();

    function escapeHtml(value) {
      return String(value).replace(/[&<>"']/g, function (character) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[character];
      });
    }

    function getTypeName(type) {
      var option = typeSelect.querySelector('option[value="' + type + '"]');
      return option ? option.textContent.trim() : type;
    }

    function validationOptions(index) {
      var html = '';
      <?php foreach ($validation_methods as $validation_method => $name) { ?>
      html += '<option value="<?php echo $validation_method; ?>"><?php echo $name; ?></option>';
      <?php } ?>
      return html;
    }

    function buildField(type) {
      var index = fieldNum++;
      var number = fieldsList.children.length + 1;
      var p = 'field_' + index + '_';
      var html = '<h3>' +
        '<span title="Поднять выше" class="arrows" onclick="moveUp(this.parentNode.parentNode)">&uarr;</span> ' +
        '<span title="Опустить ниже" class="arrows" onclick="moveDown(this.parentNode.parentNode)">&darr;</span>' +
        '<span class="remove" title="Удалить">x</span>' +
        '<span class="text">Поле №' + number + '</span> - ' + escapeHtml(getTypeName(type)) +
        '</h3>';
      html += '<div class="field-content">';
      html += '<input type="hidden" name="fields[' + index + '][type]" value="' + escapeHtml(type) + '">';
      html += '<div class="form-group"><label for="' + p + 'label">Заголовок:</label><input type="text" id="' + p + 'label" name="fields[' + index + '][label]" value=""></div>';

      switch (type) {
        case 'text':
        case 'textarea':
          break;

        case 'select':
          html += '<div class="form-group"><label for="' + p + 'option_list">Укажите пункты списка (каждый с новой строки):</label><textarea id="' + p + 'option_list" name="fields[' + index + '][option_list]"></textarea></div>';
          break;

        case 'checkbox':
        case 'radio':
          html += '<div class="form-group"><label for="' + p + 'name">Атрибут тега name:</label><input type="text" id="' + p + 'name" name="fields[' + index + '][name]" value=""></div>';
          html += '<div class="form-group"><label for="' + p + 'text_selected">Значение в письме - если выбрано:</label><input type="text" id="' + p + 'text_selected" name="fields[' + index + '][text_selected]" value=""></div>';
          html += '<div class="form-group"><label for="' + p + 'text_not_selected">Значение в письме - если не выбрано:</label><input type="text" id="' + p + 'text_not_selected" name="fields[' + index + '][text_not_selected]" value=""></div>';
          html += '<div class="form-group"><label>Начальное положение:</label><div class="form-options">' +
            '<div class="form-check"><input type="radio" id="' + p + 'default_1" name="fields[' + index + '][default_checked]" checked value="1"><label for="' + p + 'default_1">Выбран</label></div>' +
            '<div class="form-check"><input type="radio" id="' + p + 'default_0" name="fields[' + index + '][default_checked]" value="0"><label for="' + p + 'default_0">Не выбран</label></div>' +
            '</div></div>';
          break;

        case 'recaptcha':
          html += '<div class="form-group"><label for="' + p + 'key">Ключ:</label><input type="text" id="' + p + 'key" name="fields[' + index + '][key]" value="" required></div>';
          html += '<div class="form-group"><label for="' + p + 'secret_key">Секретный ключ:</label><input type="text" id="' + p + 'secret_key" name="fields[' + index + '][secret_key]" value="" required></div>';
          html += '<input type="hidden" name="fields[' + index + '][validation]" value="recaptcha">';
          break;

        case 'captcha':
          html += '<div class="form-group"><label for="' + p + 'captcha_width">Ширина картинки (px)</label><input type="text" id="' + p + 'captcha_width" name="fields[' + index + '][captcha_width]" value=""></div>';
          html += '<div class="form-group"><label for="' + p + 'captcha_height">Высота картинки (px)</label><input type="text" id="' + p + 'captcha_height" name="fields[' + index + '][captcha_height]" value=""></div>';
          html += '<input type="hidden" name="fields[' + index + '][validation]" value="captcha">';
          break;
      }

      if (type !== 'submit' && type !== 'select') {
        html += '<input type="hidden" name="fields[' + index + '][required]" value="0">';
        html += '<div class="form-group form-check"><input type="checkbox" id="' + p + 'required" name="fields[' + index + '][required]" value="1"><label for="' + p + 'required">Обязательно для заполнения:</label></div>';
        html += '<div class="validation-block">';
        if (type === 'text' || type === 'textarea') {
          html += '<div class="form-group"><label for="' + p + 'validation">Метод валидации:</label><select id="' + p + 'validation" name="fields[' + index + '][validation]">' + validationOptions(index) + '</select></div>';
        }
        html += '<div class="form-group"><label for="' + p + 'error_message">Сообщение об ошибке:</label><input type="text" id="' + p + 'error_message" name="fields[' + index + '][error_message]" value=""></div>';
        html += '</div>';
      }
      html += '</div>';

      var wrapper = document.createElement('div');
      wrapper.innerHTML = html;
      fieldsList.appendChild(wrapper);
      syncValidation(wrapper);
    }

    function syncValidation(wrapper) {
      if (!wrapper) return;
      var checkbox = wrapper.querySelector('input[name$="[required]"][type="checkbox"]');
      var block = wrapper.querySelector('.validation-block');
      if (checkbox && block) {
        block.style.display = checkbox.checked ? 'block' : 'none';
      }
    }

    function renumberFields() {
      Array.prototype.forEach.call(fieldsList.children, function (wrapper, index) {
        var text = wrapper.querySelector('h3 .text');
        if (text) text.textContent = 'Поле №' + (index + 1);
      });
    }

    typeSelect.addEventListener('change', function () {
      var current = new Set(Array.prototype.map.call(typeSelect.selectedOptions, function (option) {
        return option.value;
      }));
      current.forEach(function (type) {
        if (!selectedTypes.has(type)) buildField(type);
      });
      selectedTypes = current;
    });

    fieldsList.addEventListener('click', function (event) {
      var remove = event.target.closest('h3 .remove');
      if (remove) {
        var wrapper = remove.closest('div');
        if (wrapper) {
          wrapper.remove();
          renumberFields();
        }
        return;
      }

      var text = event.target.closest('h3 .text');
      if (text) {
        var content = text.closest('div').querySelector('.field-content');
        if (content) content.style.display = content.style.display === 'none' ? '' : 'none';
      }
    });

    fieldsList.addEventListener('change', function (event) {
      if (event.target.matches('input[name$="[required]"][type="checkbox"]')) {
        syncValidation(event.target.closest('.field-content'));
      }
    });

    window.moveUp = function (element) {
      var index = Array.prototype.indexOf.call(fieldsList.children, element);
      if (index > 0) {
        fieldsList.insertBefore(element, fieldsList.children[index - 1]);
        renumberFields();
      }
    };

    window.moveDown = function (element) {
      var index = Array.prototype.indexOf.call(fieldsList.children, element);
      if (index > -1 && index < fieldsList.children.length - 1) {
        var next = fieldsList.children[index + 1];
        fieldsList.insertBefore(element, next.nextElementSibling);
        renumberFields();
      }
    };

    window.addDefaultEmails = function () {
      var input = document.getElementById('mail-to');
      if (!input) return;

      var siteEmails = Array.prototype.map.call(document.querySelectorAll('.check-email'), function (checkbox) {
        return checkbox.value.trim();
      });
      var manual = input.value.split(',').map(function (email) {
        return email.trim();
      }).filter(function (email) {
        return email && siteEmails.indexOf(email) === -1;
      });
      var checked = Array.prototype.filter.call(document.querySelectorAll('.check-email'), function (checkbox) {
        return checkbox.checked;
      }).map(function (checkbox) {
        return checkbox.value.trim();
      });

      var result = [];
      checked.concat(manual).forEach(function (email) {
        if (email && result.indexOf(email) === -1) result.push(email);
      });
      input.value = result.join(',');
    };

    Array.prototype.forEach.call(fieldsList.children, syncValidation);
  })();
  </script>
  <?php
  if(isset($plugin_id)) { ?>
  <h4>Для вставки формы на сайт используйте следующий код: { plugin:feedback=<?=$plugin_id;?> } без пробелов.</h4>
  <?php } ?>
</div>

<style type="text/css">
  .validation-block {display: none;}
  #form_selected_fields div h3{position:relative;}
  #form_selected_fields .remove {float: right;}
  #form_selected_fields .arrows {color: #107710; cursor: pointer;}
</style>
