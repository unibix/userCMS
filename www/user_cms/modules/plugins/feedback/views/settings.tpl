<div id="feedback_settings">
  <div>
    <label>Направление отправки (можно указать несколько адресов через запятую):</label><br>
    <label>
    <?php if(SITE_EMAIL){?>
      Site e-mail1<input type="checkbox" id='site-email-1' value="<?=SITE_EMAIL?>"  class="check-email" onchange="addDefaultEmails()">
    <?php } ?>
    <?php if(SITE_EMAIL2){?>
      Site e-mail2<input type="checkbox" id='site-email-2' value="<?=SITE_EMAIL2;?>" class="check-email" onchange="addDefaultEmails()">
    <?php } ?>
    </label>
    <input type="text" name="mail_to" value="<?php echo $mail_to; ?>" id="mail-to"> 
    <label>Тема письма:</label>
    <input type="text" name="mail_subject" value="<?php echo $mail_subject; ?>">
    <label>Email "От кого"</label>
    <input type="text" name="mail_from" value="<?php echo $mail_from; ?>">
    <label>Текст "От кого"</label>
    <input type="text" name="mail_text_from" value="<?php echo $mail_text_from; ?>">
    <label>Сообщение об успешной отправке формы</label>
    <input type="text" name="mail_text_success" value="<?php echo $mail_text_success; ?>">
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
            <span class="text">Поле №<?php echo $i + 1; ?>: <?=$field['label'];?> </span> - <?php echo $field_types[$field['type']]?>
          </h3>
          <div class="field-content">
            <input type="hidden" name="fields[<?=$i?>][type]" value="<?=$field['type']?>">
            
            <span>Заголовок:</span> 
            <input type="text" name="fields[<?=$i?>][label]" value="<?=$field['label']?>">
            
          <?php if ($field['type'] == 'select') { ?>
            <span>Укажите пункты списка (каждый с новой строки): </span>
            <textarea name="fields[<?=$i?>][option_list]"><?=$field['option_list']?></textarea>
            
          <?php } elseif ($field['type'] == 'checkbox' || $field['type'] == 'radio') { ?>
            <span>Атрибут тега name:</span>
            <input type="text" name="fields[<?=$i?>][name]" value="<?=$field['name']?>">
            
            <span>Значение в письме - если выбрано:</span> 
            <input type="text" name="fields[<?=$i?>][text_selected]" value="<?=$field['text_selected']?>">
            
            <span>Значение в письме - если не выбрано:</span> 
            <input type="text" name="fields[<?=$i?>][text_not_selected]" value="<?=$field['text_not_selected']?>">
            
            <span>Начальное положение:</span>
              <input type="radio" name="fields[<?=$i?>][default_checked]" value="1" <?php if ($field['default_checked'] == 1) { ?>checked<?php } ?>> Выбран
              <input type="radio" name="fields[<?=$i?>][default_checked]" value="0" <?php if ($field['default_checked'] == 0) { ?>checked<?php } ?>> Не выбран <br>
            
          <?php } elseif($field['type'] == 'recaptcha'){?>
            <br><span>Ключ</span><br>
            <input type="text" name="fields[<?=$i?>][key]" value="<?=$field['key']?>">
            <span>Секретный ключ</span>
            <input type="text" name="fields[<?=$i?>][secret_key]" value="<?=$field['secret_key']?>">
            <input type="hidden" name="fields[<?=$i?>][validation]" value="recaptcha">


          <?php } elseif($field['type'] == 'captcha'){?>
            <span>Ширина картинки (px)</span>
            <input type="text" name="fields[<?=$i?>][captcha_width]" value="<?=isset($field['captcha_width'])?$field['captcha_width']:'';?>">
            <span>Высота картинки (px)</span>
            <input type="text" name="fields[<?=$i?>][captcha_height]" value="<?=isset($field['captcha_height'])?$field['captcha_height']:'';?>">
            <input type="hidden" name="fields[<?=$i?>][validation]" value="captcha">

          <?php } ?>
          
          <?php if ($field['type'] != 'submit' && $field['type'] != 'select') { ?>
            <input type="hidden" name="fields[<?=$i?>][required]" value="0">
            <span>Обязательно для заполнения:</span>
            <input type="checkbox" name="fields[<?=$i?>][required]" value="1" <?php if ($field['required'] == 1) { ?>checked<?php } ?>>
            
            <div class="validation-block">
              <?php if ($field['type'] == 'text' || $field['type'] == 'textarea') { ?>
                <span>Метод валидации:</span>
                <select name="fields[<?=$i?>][validation]">
                  <?php foreach ($validation_methods as $validation_method => $name) { ?>
                    <?php if ($field['validation'] == $validation_method) { ?>
                    <option selected value="<?php echo $validation_method; ?>"><?php echo $name; ?></option>
                    <?php } else { ?>
                    <option value="<?php echo $validation_method; ?>"><?php echo $name; ?></option>
                    <?php } ?>
                  <?php } ?>
                </select>
              <?php } ?>

              <span>Сообщение об ошибке:</span> 
              <input type="text" name="fields[<?=$i?>][error_message]" value="<?=$field['error_message']?>">
            </div>
          <?php } ?>
          
          </div>
        </div>
      <?php $i++; } ?>
    <?php } ?>
  </div>
  
  <div id="field_types_block">
    <label>Выберите тип поля для добавления:</label>
    <select multiple name="field_types">
      <?php foreach ($field_types as $field_type => $name) { ?>
      <option value="<?php echo $field_type; ?>"><?php echo $name; ?></option>
      <?php } ?>
    </select>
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
      var html = '<h3>' +
        '<span title="Поднять выше" class="arrows" onclick="moveUp(this.parentNode.parentNode)">&uarr;</span> ' +
        '<span title="Опустить ниже" class="arrows" onclick="moveDown(this.parentNode.parentNode)">&darr;</span>' +
        '<span class="remove" title="Удалить">x</span>' +
        '<span class="text">Поле №' + number + '</span> - ' + escapeHtml(getTypeName(type)) +
        '</h3>';
      html += '<div class="field-content">';
      html += '<input type="hidden" name="fields[' + index + '][type]" value="' + escapeHtml(type) + '">';
      html += '<span>Заголовок:</span> <input type="text" name="fields[' + index + '][label]" value="">';

      switch (type) {
        case 'text':
        case 'textarea':
          break;

        case 'select':
          html += '<span>Укажите пункты списка (каждый с новой строки): </span><textarea name="fields[' + index + '][option_list]"></textarea>';
          break;

        case 'checkbox':
        case 'radio':
          html += '<span>Атрибут тега name:</span> <input type="text" name="fields[' + index + '][name]" value="">';
          html += '<span>Значение в письме - если выбрано:</span> <input type="text" name="fields[' + index + '][text_selected]" value="">';
          html += '<span>Значение в письме - если не выбрано:</span> <input type="text" name="fields[' + index + '][text_not_selected]" value="">';
          html += '<span>Начальное положение:</span>';
          html += '<input type="radio" name="fields[' + index + '][default_checked]" checked value="1"> Выбран';
          html += '<input type="radio" name="fields[' + index + '][default_checked]" value="0"> Не выбран <br>';
          break;

        case 'recaptcha':
          html += '<br><span>Ключ:</span> <input type="text" name="fields[' + index + '][key]" value="" required>';
          html += '<span>Секретный ключ:</span> <input type="text" name="fields[' + index + '][secret_key]" value="" required>';
          html += '<input type="hidden" name="fields[' + index + '][validation]" value="recaptcha">';
          break;

        case 'captcha':
          html += '<span>Ширина картинки (px)</span> <input type="text" name="fields[' + index + '][captcha_width]" value="">';
          html += '<span>Высота картинки (px)</span> <input type="text" name="fields[' + index + '][captcha_height]" value="">';
          html += '<input type="hidden" name="fields[' + index + '][validation]" value="captcha">';
          break;
      }

      if (type !== 'submit' && type !== 'select') {
        html += '<input type="hidden" name="fields[' + index + '][required]" value="0">';
        html += '<span>Обязательно для заполнения:</span><input type="checkbox" name="fields[' + index + '][required]" value="1">';
        html += '<div class="validation-block">';
        if (type === 'text' || type === 'textarea') {
          html += '<span>Метод валидации:</span><select name="fields[' + index + '][validation]">' + validationOptions(index) + '</select>';
        }
        html += '<span>Сообщение об ошибке:</span> <input type="text" name="fields[' + index + '][error_message]" value="">';
        html += '</div>';
      }
      html += '</div>';

      var wrapper = document.createElement('div');
      wrapper.innerHTML = html;
      fieldsList.appendChild(wrapper);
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
  })();
  </script>
  <?php
  if(isset($plugin_id)) { ?>
  <h4>Для вставки формы на сайт используйте следующий код: { plugin:feedback=<?=$plugin_id;?> } без пробелов.</h4>
  <?php } ?>
</div>

<style type="text/css">
  .validation-block {display: none;}
  input[type="checkbox"]:checked + .validation-block {display: block;}
  #form_selected_fields div h3{position:relative;}
  #form_selected_fields .remove {float: right;}
  #form_selected_fields .arrows {color: #107710; cursor: pointer;}
</style>

