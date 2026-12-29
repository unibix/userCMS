<?php
/*
 * Вкладка «FAQ» (подключается в edit.tpl и add.tpl).
 * Ожидает $faq_rows (массив question/answer) и $faq_issues (rowIndex => field => message).
 * Пустые строки (включая строки из одних пробелов) не сохраняются.
 */
$faq_esc = function ($value) {
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$faq_rows = isset($faq_rows) && is_array($faq_rows) ? $faq_rows : array();
$faq_issues = isset($faq_issues) && is_array($faq_issues) ? $faq_issues : array();
$faq_form_rows = array();
foreach ($faq_rows as $row) {
	if (!is_array($row)) {
		continue;
	}
	$faq_form_rows[] = array(
		'question' => isset($row['question']) ? (string)$row['question'] : '',
		'answer' => isset($row['answer']) ? (string)$row['answer'] : '',
	);
}
if (!count($faq_form_rows)) {
	$faq_form_rows[] = array('question' => '', 'answer' => '');
}
?>
<div class="faq-tab">
	<p class="hint">Вопрос и ответ обязательны для каждой заполненной строки. Строки можно перетаскивать за маркер «⋮⋮»; пустые строки (в том числе из одних пробелов) не выводятся. Вывод на сайте: <code>{plugin:faq=0}</code> — FAQ текущей страницы (аккордеон), <code>{plugin:faq=77}</code> — FAQ страницы main.id = 77, <code>{plugin:faq=0|list}</code> / <code>{plugin:faq=77|list}</code> — списком.</p>
	<div class="faq-tab__wrap">
		<table class="faq-editor">
			<thead>
				<tr>
					<th class="faq-editor__th faq-editor__th--drag" aria-label="Порядок"></th>
					<th class="faq-editor__th faq-editor__th--question">Вопрос</th>
					<th class="faq-editor__th faq-editor__th--answer">Ответ</th>
					<th class="faq-editor__th faq-editor__th--actions" aria-label="Действия"></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($faq_form_rows as $index => $row) { ?>
				<?php
				$row_issues = isset($faq_issues[$index]) && is_array($faq_issues[$index]) ? $faq_issues[$index] : array();
				$q_error = isset($row_issues['question']) ? (string)$row_issues['question'] : '';
				$a_error = isset($row_issues['answer']) ? (string)$row_issues['answer'] : '';
				?>
				<tr class="faq-row<?php echo ($q_error !== '' || $a_error !== '') ? ' faq-row--error' : ''; ?>" data-faq-row="<?php echo $index; ?>">
					<td class="faq-editor__cell faq-editor__cell--drag">
						<span class="faq-drag" draggable="true" title="Перетащите, чтобы изменить порядок" aria-label="Перетащить строку для изменения порядка">⋮⋮</span>
					</td>
					<td class="faq-editor__cell faq-editor__cell--question">
						<input type="text" class="faq-input faq-input--question<?php echo $q_error !== '' ? ' faq-input--error' : ''; ?>" name="faq_rows[<?php echo $index; ?>][question]" value="<?php echo $faq_esc($row['question']); ?>" aria-label="Вопрос"<?php echo $q_error !== '' ? ' aria-invalid="true"' : ''; ?>>
						<?php if ($q_error !== '') { ?>
						<span class="faq-error" role="alert" data-faq-error="question"><?php echo $faq_esc($q_error); ?></span>
						<?php } ?>
					</td>
					<td class="faq-editor__cell faq-editor__cell--answer">
						<textarea class="faq-input faq-input--answer<?php echo $a_error !== '' ? ' faq-input--error' : ''; ?>" name="faq_rows[<?php echo $index; ?>][answer]" rows="3" aria-label="Ответ"<?php echo $a_error !== '' ? ' aria-invalid="true"' : ''; ?>><?php echo $faq_esc($row['answer']); ?></textarea>
						<?php if ($a_error !== '') { ?>
						<span class="faq-error" role="alert" data-faq-error="answer"><?php echo $faq_esc($a_error); ?></span>
						<?php } ?>
					</td>
					<td class="faq-editor__cell faq-editor__cell--actions">
						<button type="button" class="btn btn-danger faq-remove" title="Удалить строку" aria-label="Удалить строку FAQ">×</button>
					</td>
				</tr>
				<?php } ?>
			</tbody>
		</table>
	</div>
						<div class="btn-group"><button type="button" class="btn btn-secondary faq-add-row">+ Добавить вопрос</button></div>
	<p class="hint">При потере фокуса и перед сохранением страницы проверяется, что у заполненной строки есть и вопрос, и ответ. Пустые строки не сохраняются.</p>
	<template id="faq-row-template">
		<tr class="faq-row" data-faq-row="__INDEX__">
			<td class="faq-editor__cell faq-editor__cell--drag">
				<span class="faq-drag" draggable="true" title="Перетащите, чтобы изменить порядок" aria-label="Перетащить строку для изменения порядка">⋮⋮</span>
			</td>
			<td class="faq-editor__cell faq-editor__cell--question">
				<input type="text" class="faq-input faq-input--question" name="faq_rows[__INDEX__][question]" value="" aria-label="Вопрос">
			</td>
			<td class="faq-editor__cell faq-editor__cell--answer">
				<textarea class="faq-input faq-input--answer" name="faq_rows[__INDEX__][answer]" rows="3" aria-label="Ответ"></textarea>
			</td>
			<td class="faq-editor__cell faq-editor__cell--actions">
				<button type="button" class="btn btn-danger faq-remove" title="Удалить строку" aria-label="Удалить строку FAQ">×</button>
			</td>
		</tr>
	</template>
</div>
<script type="text/javascript">
(function () {
	var root = document.querySelector('#tab_faq .faq-tab') || document.querySelector('.faq-tab');
	if (!root) return;
	var tbody = root.querySelector('.faq-editor tbody');
	var template = root.querySelector('#faq-row-template');
	var nextIndex = 0;
	var dragRow = null;

	function allRows() {
		return tbody ? Array.prototype.slice.call(tbody.querySelectorAll('.faq-row')) : [];
	}

	function reindexRows() {
		allRows().forEach(function (row, index) {
			row.setAttribute('data-faq-row', String(index));
			Array.prototype.forEach.call(row.querySelectorAll('[name]'), function (field) {
				field.name = field.name.replace(/^faq_rows\[\d+\]/, 'faq_rows[' + index + ']');
			});
		});
		nextIndex = allRows().length;
	}

	function setError(row, field, message) {
		var input = row.querySelector('.faq-input--' + field);
		var error = row.querySelector('.faq-error[data-faq-error="' + field + '"]');
		if (!input) return;
		if (message !== '') {
			if (!error) {
				error = document.createElement('span');
				error.className = 'faq-error';
				error.setAttribute('role', 'alert');
				error.setAttribute('data-faq-error', field);
				input.parentNode.appendChild(error);
			}
			error.textContent = message;
			input.classList.add('faq-input--error');
			input.setAttribute('aria-invalid', 'true');
		} else {
			if (error) error.parentNode.removeChild(error);
			input.classList.remove('faq-input--error');
			input.removeAttribute('aria-invalid');
		}
	}

	function validateRow(row) {
		var qInput = row.querySelector('.faq-input--question');
		var aInput = row.querySelector('.faq-input--answer');
		if (!qInput || !aInput) return true;
		var q = qInput.value.trim();
		var a = aInput.value.trim();
		var qMessage = (q === '' && a !== '') ? 'Заполните вопрос' : '';
		var aMessage = (a === '' && q !== '') ? 'Заполните ответ' : '';
		setError(row, 'question', qMessage);
		setError(row, 'answer', aMessage);
		row.classList.toggle('faq-row--error', qMessage !== '' || aMessage !== '');
		return qMessage === '' && aMessage === '';
	}

	function validateAll() {
		var rows = allRows();
		var valid = true;
		var firstInvalid = null;
		rows.forEach(function (row) {
			if (!validateRow(row)) {
				valid = false;
				if (!firstInvalid) {
					firstInvalid = row.querySelector('.faq-input--error') || row.querySelector('.faq-input');
				}
			}
		});
		if (!valid) {
			// Ошибка может быть на скрытой вкладке: открываем вкладку FAQ,
			// чтобы пользователь увидел сообщение и сфокусировался на поле.
			var faqTab = document.querySelector('a.tab_faq');
			if (faqTab) faqTab.click();
		}
		if (!valid && firstInvalid) {
			firstInvalid.focus();
			if (firstInvalid.scrollIntoView) firstInvalid.scrollIntoView({ block: 'center' });
		}
		return valid;
	}

	if (root.querySelector('.faq-add-row') && template && tbody) {
		root.querySelector('.faq-add-row').addEventListener('click', function () {
			var html = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
			tbody.insertAdjacentHTML('beforeend', html);
			reindexRows();
			var rows = allRows();
			var lastName = rows.length ? rows[rows.length - 1].querySelector('.faq-input--question') : null;
			if (lastName) lastName.focus();
		});
	}

	if (tbody) {
		tbody.addEventListener('click', function (event) {
			var btn = event.target.closest ? event.target.closest('.faq-remove') : null;
			if (!btn) return;
			if (!window.confirm('Удалить строку FAQ?')) return;
			var row = btn.closest('.faq-row');
			if (row) row.parentNode.removeChild(row);
			reindexRows();
		});

		tbody.addEventListener('input', function (event) {
			if (!event.target.closest) return;
			if (event.target.closest('.faq-input')) {
				var row = event.target.closest('.faq-row');
				if (row) validateRow(row);
			}
		});

		tbody.addEventListener('focusout', function (event) {
			if (!event.target.closest) return;
			if (event.target.closest('.faq-input')) {
				var row = event.target.closest('.faq-row');
				if (row) validateRow(row);
			}
		});

		tbody.addEventListener('dragstart', function (event) {
			var handle = event.target.closest ? event.target.closest('.faq-drag') : null;
			if (!handle) {
				event.preventDefault();
				return;
			}
			var row = handle.closest('.faq-row');
			if (!row) return;
			dragRow = row;
			row.classList.add('faq-row--dragging');
			if (event.dataTransfer) {
				event.dataTransfer.effectAllowed = 'move';
				try {
					event.dataTransfer.setData('text/plain', 'faq-row');
					event.dataTransfer.setDragImage(row, 24, 24);
				} catch (e) {}
			}
		});

		tbody.addEventListener('dragover', function (event) {
			if (!dragRow) return;
			event.preventDefault();
			if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
			var target = event.target.closest ? event.target.closest('.faq-row') : null;
			if (!target) {
				if (event.target === tbody) tbody.appendChild(dragRow);
				return;
			}
			if (target === dragRow) return;
			var rect = target.getBoundingClientRect();
			var insertBefore = (event.clientY - rect.top) < (rect.height / 2);
			if (insertBefore) {
				tbody.insertBefore(dragRow, target);
			} else {
				tbody.insertBefore(dragRow, target.nextSibling);
			}
		});

		tbody.addEventListener('drop', function (event) {
			if (!dragRow) return;
			event.preventDefault();
		});

		tbody.addEventListener('dragend', function () {
			if (dragRow) dragRow.classList.remove('faq-row--dragging');
			dragRow = null;
			reindexRows();
		});

		allRows().forEach(validateRow);
		reindexRows();
	}

	var form = root.closest ? root.closest('form') : null;
	if (form) {
		form.addEventListener('submit', function (event) {
			if (!validateAll()) {
				event.preventDefault();
			}
		});
	}
})();
</script>
