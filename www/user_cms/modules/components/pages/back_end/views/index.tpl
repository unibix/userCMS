<main id="main" class="main pages">
	<h1 class="page_name"><?=$page_name;?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $success; ?>
	</div>
	<?php } ?>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
	<?php foreach($errors as $error) { ?>
		<?php echo $error; ?><br>
	<?php } ?>
	</div>
	<?php } ?>
	<div class="btn-group">
    <a href="<?php echo SITE_URL;?>/admin/pages/add" class="btn btn-primary">Создать новую страницу</a>
	</div>
	<table id="pages_list" class="main with-children ajax-rows">
		<tr>
			<th>Название</th><th>URL</th><th>Дата изменения</th><th>Действия</th>
		</tr>
		<tr class="row_<?php echo $main_page['id']; ?>">
			<td class="element">
				<span class="element-title"><?php echo htmlspecialchars($main_page['name'], ENT_QUOTES, 'UTF-8'); ?></span>
				<div class="element-meta">
					<div>Файл темы: <code><?php echo htmlspecialchars(!empty($main_page['theme_view']) ? $main_page['theme_view'] : 'index', ENT_QUOTES, 'UTF-8'); ?></code></div>
					<div>Вид темы: <code><?php echo htmlspecialchars(!empty($main_page['view']) ? $main_page['view'] : 'index', ENT_QUOTES, 'UTF-8'); ?></code></div>
				</div>
			</td>
			<td><a href="<?php echo SITE_URL; ?>" target="_blank"><?php echo $main_page['url']; ?></a></td>
			<td class="td_140"><?php echo date('d.m.Y H:i', (int)$main_page['date_edit']); ?></td>
			<td class="td_190">
				<div class="btn-group">
					<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/pages/edit/<?php echo $main_page['id'] ?>">Изменить</a>
				</div>
			</td>
		</tr>
		<?php foreach($pages_list as $page) { ?>
		<?php if($page['id']!= 1) { ?>
		<tr class="row_<?php echo $page['id']; ?>">
			<td class="element">
				<?php if($page['children_count']) { ?>
				<span class="parent-page" data-parent_id="<?php echo $page['id']; ?>">
				</span>
				<?php } ?>
				<span class="element-title"><?php echo htmlspecialchars($page['name'], ENT_QUOTES, 'UTF-8'); ?></span>
				<div class="element-meta">
					<div>Файл темы: <code><?php echo htmlspecialchars(!empty($page['theme_view']) ? $page['theme_view'] : 'index', ENT_QUOTES, 'UTF-8'); ?></code></div>
					<div>Вид темы: <code><?php echo htmlspecialchars(!empty($page['view']) ? $page['view'] : 'index', ENT_QUOTES, 'UTF-8'); ?></code></div>
				</div>
			</td>
			<td><a href="<?php echo SITE_URL . $page['full_url']; ?>" target="_blank">/<?php echo $page['url']; ?></a></td>
			<td class="td_140"><?php echo date('d.m.Y H:i', (int)$page['date_edit']); ?></td>
			<td class="td_190">
				<div class="btn-group">
					<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/pages/edit/<?php echo $page['id'] ?>">Изменить</a>
					<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/pages/delete/<?php echo $page['id'] ?>">Удалить</a>
				</div>
			</td>
		</tr>
		<?php } ?>
		<?php } ?>
	</table>
  
  <?php if ($components) { ?>
  <h2>Активированные компоненты</h2>
	<div class="btn-group"><a href="<?php echo SITE_URL;?>/admin/components_manager/activate" class="btn btn-primary">Активировать компонент</a></div>
  <table class="main" style="margin-top: 20px;">
    <thead>
      <tr>
        <th>Название компонента</th>
        <th>URL</th>
        <th>Дата изменения</th>
        <th>Компонент</th>
        <th>Действия</th>
      </tr>
    </thead>
    <tbody>
    <?php foreach($components as $component) { ?>
		<tr class="row_<?php echo $page['id']; ?>">
			<td class="element"><?php echo htmlspecialchars($component['name'], ENT_QUOTES, 'UTF-8'); ?></td>
			<td class="page_url"><a href="<?php echo SITE_URL . '/' . $component['url']; ?>" target="_blank"><?php echo $component['url']; ?></a></td>
			<?php if ($component['date_edit']) { ?>
      <td class="page_date_add"><?php echo date('d.m.Y H:i', (int)$component['date_edit']); ?></td>
      <?php } else { ?>
      <td class="page_date_add"><?php echo date('d.m.Y H:i', (int)$component['date_add']); ?></td>
      <?php } ?>
			<td class="page_component"><?php echo $component['component']; ?></td>
			<td>
				<div class="btn-group">
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/<?php echo $component['component'] ?>">Управление</a>
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/components_manager/edit/<?php echo $component['id'] ?>">Изменить</a>
				<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/components_manager/deactivate/<?php echo $component['id'] ?>">Деактивировать</a>
				<?php foreach($component['config'] as $key => $value) { 
					if(strpos($key, 'action_') === 0) {
						$key = str_replace('action_', '', $key);
					?>
					<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/<?php echo $component['component']; ?>/<?php echo $key; ?>"><?php echo $value; ?></a>
					<?php
					}
				} ?>
				</div>
			</td>
		</tr>
		<?php } ?>
    </tbody>
  </table>
  <?php } ?>
</main>
<script>
(function () {
	function getTableDepth(element) {
		var depth = 0;
		var table = element.closest('table');
		while (table) {
			depth++;
			if (table.id === 'pages_list') break;
			table = table.parentElement ? table.parentElement.closest('table') : null;
		}
		return depth;
	}

	function setContainerVisible(row, parentId, visible) {
		var childrenRow = row.nextElementSibling;
		if (!childrenRow || !childrenRow.classList.contains('children_' + parentId)) return;
		var container = childrenRow.querySelector('#children_' + parentId);
		if (!container) return;
		container.style.display = visible ? 'block' : 'none';
		childrenRow.style.display = visible ? '' : 'none';
	}

	document.addEventListener('click', function (event) {
		var trigger = event.target.closest('.parent-page');
		if (!trigger) return;

		var parentId = trigger.getAttribute('data-parent_id');
		if (!parentId) return;

		var row = trigger.closest('tr');
		if (!row || !row.classList.contains('row_' + parentId)) return;

		if (trigger.dataset.loading === '1') return;

		var existingRow = row.nextElementSibling;
		var hasChildrenRow = existingRow && existingRow.classList.contains('children_' + parentId);

		if (hasChildrenRow) {
			var container = existingRow.querySelector('#children_' + parentId);
			var isVisible = container && container.style.display !== 'none';
			row.classList.toggle('parent_row', !isVisible);
			setContainerVisible(row, parentId, !isVisible);
			return;
		}

		var depth = getTableDepth(trigger);
		trigger.dataset.loading = '1';
		if (window.startLoading) window.startLoading();

		fetch('<?php echo SITE_URL; ?>/admin/pages/ajax_get_children', {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
				'X-Requested-With': 'XMLHttpRequest'
			},
			body: 'parent_id=' + encodeURIComponent(parentId)
		})
			.then(function (response) {
				if (!response.ok) throw new Error('HTTP ' + response.status);
				return response.text();
			})
			.then(function (html) {
				row.insertAdjacentHTML('afterend', html);
				var newRow = row.nextElementSibling;
				if (!newRow || !newRow.classList.contains('children_' + parentId)) {
					row.classList.remove('parent_row');
					return;
				}
				var newContainer = newRow.querySelector('#children_' + parentId);
				if (!newContainer) {
					row.classList.remove('parent_row');
					return;
				}
				var padding = (depth + 1) * 12 + 10;
				newContainer.querySelectorAll('.element').forEach(function (cell) {
					cell.style.paddingLeft = padding + 'px';
				});
				row.classList.add('parent_row');
				newRow.style.display = '';
				newContainer.style.display = 'block';
			})
			.catch(function () {
				row.classList.remove('parent_row');
			})
			.finally(function () {
				delete trigger.dataset.loading;
				if (window.endLoading) window.endLoading();
			});
	});
})();
</script>
