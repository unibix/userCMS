<?php
/*
 * Вкладка «Прайс» (подключается в edit.tpl и add.tpl).
 * Ожидает $price_data (columns/rows) и $price_issues (rowIndex => field => message).
 */
$price_esc = function ($value) {
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
if (!isset($price_data) || !is_array($price_data) || !isset($price_data['columns'])) {
	$price_data = array(
		'columns' => array(
			array('key' => 'name', 'title' => 'Наименование'),
			array('key' => 'extra', 'title' => ''),
			array('key' => 'old_price', 'title' => 'Цена без скидки'),
			array('key' => 'price', 'title' => 'Цена'),
		),
		'rows' => array(),
	);
}
$price_issues = isset($price_issues) && is_array($price_issues) ? $price_issues : array();
$price_titles = array('name' => 'Наименование', 'extra' => '', 'old_price' => 'Цена без скидки', 'price' => 'Цена');
foreach ($price_data['columns'] as $column) {
	$price_titles[$column['key']] = $column['title'];
}
$price_labels = array(
	'name' => 'Наименование',
	'extra' => 'Дополнительный параметр',
	'old_price' => 'Цена без скидки',
	'price' => 'Цена',
);
$price_columns = array(
	'name' => 'Наименование',
	'extra' => 'Дополнительный параметр',
	'old_price' => 'Цена без скидки',
	'price' => 'Цена',
);

$price_rows = array();
foreach ($price_data['rows'] as $row) {
	$price_rows[] = array(
		'name' => isset($row['name']) ? (string)$row['name'] : '',
		'extra' => isset($row['extra']) ? (string)$row['extra'] : '',
		'old_price' => isset($row['old_price']) ? (string)$row['old_price'] : '',
		'price' => isset($row['price']) ? (string)$row['price'] : '',
	);
}
if (!count($price_rows)) {
	$price_rows[] = array('name' => '', 'extra' => '', 'old_price' => '', 'price' => '');
}
?>
<div class="price-tab">
	<p class="hint">Цена — любой текст: <code>1500</code>, <code>1500,50</code>, <code>от 1000</code>, <code>от 1000 рублей за сеанс</code>, <code>1000руб</code>, <code>1000\2000</code>, <code>1000 $</code>. Число без валюты выводится с рублём, текст сохраняется как есть. Столбец «Цена» обязателен для каждой строки; остальные столбцы и их названия можно менять. Пустые столбцы на сайте не выводятся.</p>
	<div class="price-tab__wrap">
		<table class="price-editor">
			<thead>
				<tr>
					<?php foreach (array('name', 'extra', 'old_price', 'price') as $key) { ?>
					<th class="price-editor__th price-editor__th--<?php echo $key; ?>">
						<input type="text" class="price-title-input" name="price_titles[<?php echo $key; ?>]" value="<?php echo $price_esc($price_titles[$key]); ?>" placeholder="<?php echo $price_esc($price_columns[$key]); ?>" aria-label="Название столбца «<?php echo $price_esc($price_columns[$key]); ?>»">
					</th>
					<?php } ?>
					<th class="price-editor__th price-editor__th--actions" aria-label="Действия"></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($price_rows as $index => $row) { ?>
				<?php
				$row_issues = isset($price_issues[$index]) && is_array($price_issues[$index]) ? $price_issues[$index] : array();
				$old_error = isset($row_issues['old_price']) ? $row_issues['old_price'] : '';
				$price_error = isset($row_issues['price']) ? $row_issues['price'] : '';
				?>
				<tr class="price-row<?php echo ($old_error !== '' || $price_error !== '') ? ' price-row--error' : ''; ?>" data-price-row="<?php echo $index; ?>">
					<?php foreach (array('name', 'extra', 'old_price', 'price') as $key) { ?>
					<?php $field_error = $key === 'old_price' ? $old_error : ($key === 'price' ? $price_error : ''); ?>
					<td class="price-editor__cell price-editor__cell--<?php echo $key; ?>">
						<input type="text" class="price-input price-input--<?php echo $key; ?><?php echo $field_error !== '' ? ' price-input--error' : ''; ?>" name="price_rows[<?php echo $index; ?>][<?php echo $key; ?>]" value="<?php echo $price_esc($row[$key]); ?>" aria-label="<?php echo $price_esc($price_labels[$key]); ?>" autocomplete="off"<?php echo $field_error !== '' ? ' aria-invalid="true"' : ''; ?>>
						<?php if ($field_error !== '') { ?>
						<span class="price-error" role="alert" data-price-error="<?php echo $key; ?>"><?php echo $price_esc($field_error); ?></span>
						<?php } ?>
					</td>
					<?php } ?>
					<td class="price-editor__cell price-editor__cell--actions">
						<button type="button" class="btn btn-danger price-remove" title="Удалить строку" aria-label="Удалить строку">×</button>
					</td>
				</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
						<div class="btn-group"><button type="button" class="btn btn-secondary price-add-row">+ Добавить строку</button></div>
	<p class="hint">Если «Цена без скидки» равна или ниже «Цены», она будет скрыта на сайте, а поле подсветится красным. Шорткод вывода: <code>{plugin:price=0}</code> (текущая страница) или <code>{plugin:price=77}</code> (прайс страницы main.id = 77).</p>
	<template id="price-row-template">
		<tr class="price-row" data-price-row="__INDEX__">
			<?php foreach (array('name', 'extra', 'old_price', 'price') as $key) { ?>
			<td class="price-editor__cell price-editor__cell--<?php echo $key; ?>">
				<?php if ($key === 'name') { ?>
				<input type="text" class="price-input price-input--name" name="price_rows[__INDEX__][name]" value="" aria-label="Наименование">
				<?php } elseif ($key === 'extra') { ?>
				<input type="text" class="price-input price-input--extra" name="price_rows[__INDEX__][extra]" value="" aria-label="Дополнительный параметр">
				<?php } elseif ($key === 'old_price') { ?>
				<input type="text" class="price-input price-input--old_price" name="price_rows[__INDEX__][old_price]" value="" aria-label="Цена без скидки" autocomplete="off">
				<?php } else { ?>
				<input type="text" class="price-input price-input--price" name="price_rows[__INDEX__][price]" value="" aria-label="Цена" autocomplete="off">
				<?php } ?>
			</td>
			<?php } ?>
			<td class="price-editor__cell price-editor__cell--actions">
				<button type="button" class="btn btn-danger price-remove" title="Удалить строку" aria-label="Удалить строку">×</button>
			</td>
		</tr>
	</template>
</div>
<script type="text/javascript">
(function () {
	var root = document.querySelector('#tab_price .price-tab') || document.querySelector('.price-tab');
	if (!root) return;
	var tbody = root.querySelector('.price-editor tbody');
	var template = root.querySelector('#price-row-template');
	var nextIndex = 0;
	if (tbody) {
		Array.prototype.forEach.call(tbody.querySelectorAll('.price-row'), function (row) {
			var idx = parseInt(row.getAttribute('data-price-row'), 10);
			if (!isNaN(idx) && idx >= nextIndex) nextIndex = idx + 1;
		});
	}

	function parseNumberToken(token) {
		var t = String(token).replace(/[\s\u00a0]+/g, '');
		if (/^-?\d{1,3}(?:,\d{3})+(?:\.\d+)?$/.test(t)) return parseFloat(t.replace(/,/g, ''));
		return parseFloat(t.replace(',', '.'));
	}

	function extractNumbers(raw) {
		var s = String(raw == null ? '' : raw);
		var re = /\d+(?:[\s\u00a0]\d{3})*(?:[.,]\d+)?/g;
		var out = [];
		var m;
		while ((m = re.exec(s)) !== null) {
			var n = parseNumberToken(m[0]);
			if (!isNaN(n)) out.push(n);
		}
		return out;
	}

	function maxNumber(raw) {
		var nums = extractNumbers(raw);
		if (!nums.length) return null;
		return Math.max.apply(null, nums);
	}

	function checkRow(row) {
		var oldInput = row.querySelector('.price-input--old_price');
		var priceInput = row.querySelector('.price-input--price');
		if (!oldInput || !priceInput) return;
		var oldNum = maxNumber(oldInput.value);
		var priceNum = maxNumber(priceInput.value);
		var message = '';
		if (oldInput.value.trim() !== '' && oldNum !== null && priceNum !== null && oldNum <= priceNum) {
			message = oldNum < priceNum ? 'Цена без скидки ниже цены со скидкой' : 'Цена без скидки совпадает с ценой со скидкой';
		}
		var error = row.querySelector('.price-error[data-price-error="old_price"]');
		if (message !== '') {
			if (!error) {
				error = document.createElement('span');
				error.className = 'price-error';
				error.setAttribute('role', 'alert');
				error.setAttribute('data-price-error', 'old_price');
				oldInput.parentNode.appendChild(error);
			}
			error.textContent = message;
			oldInput.classList.add('price-input--error');
			oldInput.setAttribute('aria-invalid', 'true');
		} else if (error) {
			error.parentNode.removeChild(error);
			oldInput.classList.remove('price-input--error');
			oldInput.removeAttribute('aria-invalid');
		}
	}

	if (root.querySelector('.price-add-row') && template && tbody) {
		root.querySelector('.price-add-row').addEventListener('click', function () {
			var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
			nextIndex++;
			tbody.insertAdjacentHTML('beforeend', html);
			var rows = tbody.querySelectorAll('.price-row');
			var lastName = rows[rows.length - 1].querySelector('.price-input--name');
			if (lastName) lastName.focus();
		});
	}

	if (tbody) {
		tbody.addEventListener('click', function (event) {
			var btn = event.target.closest ? event.target.closest('.price-remove') : null;
			if (!btn) return;
			if (!window.confirm('Удалить строку?')) return;
			var row = btn.closest('.price-row');
			if (row) row.parentNode.removeChild(row);
		});
		tbody.addEventListener('input', function (event) {
			if (event.target.closest('.price-input--old_price') || event.target.closest('.price-input--price')) {
				var row = event.target.closest('.price-row');
				if (row) checkRow(row);
			}
		});
		Array.prototype.forEach.call(tbody.querySelectorAll('.price-row'), checkRow);
	}
})();
</script>
