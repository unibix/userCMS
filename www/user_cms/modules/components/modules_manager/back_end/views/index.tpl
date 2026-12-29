<main id="main" class="main modules_manager">
	<h1 class="page_name"><?=$page_name;?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $success; ?>
	</div>
	<?php } ?>
	<div class="btn-group">
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/installed" class="btn btn-primary">Активировать</a> 
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/install" class="btn btn-primary">Установить</a> 
		<a href="<?php echo SITE_URL;?>/admin/modules_manager/update" class="btn btn-primary">Обновить</a> 
	</div>
  <h4>Сайт <span>(front-end)</span></h4>
	<table class="main front_end">
    <thead>
      <tr>
        <th>ID</th><th>Название</th><th class="td_50">Тип</th><th class="td_190">Позиция</th><th class="td_70">Порядок загрузки</th><th class="td_115">Дата изменения</th><th class="td_115">Действия</th>
      </tr>
    </thead>
		<?php foreach($front_end_modules_list as $module) { ?>
		<tr data-item-id="<?php echo $module['id']; ?>">
			<td><?php echo $module['id']; ?></td>
			<td><?php echo $module['name']; ?></td>
			<td title="<?php echo $module['module_dir']; ?>"><?php echo $module['type']; ?></td>
			<td>
        <?php if($module['type'] == 'addon') { ?>
          <span class="addon_position">
        <?php } ?>

        <?php if ($module['type'] == 'block') { 
                $module['position'] = '[position=<span class="module-position">' . $module['position'] . '</span>]';
              } elseif ($module['type'] == 'plugin') {
                $module['position'] = '<span class="copy-label">copy</span><span class="sibl"><span>{</span>plugin:' . $module['position'] . '=' . $module['id'] . '}</span>';
              } ?>
        <?php echo $module['position']; ?>
        <?php if($module['type'] == 'addon') { ?>
          </span>
        <?php } ?>
      </td>
			<td class="sort">
        <?php if($module['type'] != 'plugin') { ?>
          <span class="before">↑</span> <span class="after">↓</span>
        <?php } else {/*nothing*/} ?>
      </td>
			<td><?php echo date('d-m-Y', (int)$module['date_edit']); ?></td>
			<td><div class="btn-group">
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/modules_manager/settings/<?php echo $module['id']; ?>">Настройки</a>
				<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/modules_manager/deactivate/<?php echo $module['id']; ?>" >Деактивировать</a>
			</div></td>
		</tr>
		<?php } ?>
	</table>
  
  <h4>Админка <span>(back-end)</span></h4>
  <table class="main back_end">
    <thead>
      <tr>
         <th>ID</th><th>Название</th><th class="td_50">Тип</th><th class="td_190">Позиция</th><th class="td_70">Порядок загрузки</th><th class="td_115">Дата изменения</th><th class="td_115">Действия</th>
      </tr>
    </thead>
		<?php foreach($back_end_modules_list as $module) { ?>
		<tr data-item-id="<?php echo $module['id']; ?>">
			<td><?php echo $module['id']; ?></td>
      <td><?php echo $module['name']; ?></td>
			<td title="<?php echo $module['module_dir']; ?>" class="td_50"><?php echo $module['type']; ?></td>
			<td class="td_190">
        <?php if($module['type'] == 'addon') { ?>
          <span class="addon_position">
        <?php } ?>
        <?php if ($module['type'] == 'block') { 
                $module['position'] = '[position=<span class="module-position">' . $module['position'] . '</span>]';
              } elseif ($module['type'] == 'plugin') {
                $module['position'] = '<span class="copy-label">copy</span><span class="sibl"><span>{</span>plugin:' . $module['position'] . '=' . $module['id'] . '}</span>';
              } ?>
        <?php echo $module['position']; ?>
        <?php if($module['type'] == 'addon') { ?>
          </span>
        <?php } ?>
      </td>
			<td class="sort td_70">
        <?php if($module['type'] != 'plugin') { ?>
          <span class="before">↑</span> <span class="after">↓</span>
        <?php } else {/*nothing*/} ?>   
      </td>
			<td class="td_115"><?php echo date('d-m-Y', (int)$module['date_edit']); ?></td>
			<td class="td_115"><div class="btn-group">
				<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/modules_manager/settings/<?php echo $module['id']; ?>">Настройки</a>
				<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/modules_manager/deactivate/<?php echo $module['id']; ?>" >Деактивировать</a>
			</div></td>
		</tr>
		<?php } ?>
  </table>
  <script type="text/javascript">
(function () {
  function getPositionKey(row) {
    var element = row.querySelector('.module-position, .addon_position');
    return element ? element.textContent.replace(/\s+/g, ' ').trim() : '';
  }

  function updateArrows(table) {
    ['.module-position', '.addon_position'].forEach(function (selector) {
      var groups = new Map();
      table.querySelectorAll(selector).forEach(function (element) {
        var row = element.closest('tr');
        if (!row) return;
        var key = element.textContent.replace(/\s+/g, ' ').trim();
        if (!groups.has(key)) groups.set(key, []);
        var rows = groups.get(key);
        if (rows.indexOf(row) === -1) rows.push(row);
      });

      groups.forEach(function (rows) {
        rows.forEach(function (row, index) {
          var before = row.querySelector('.sort .before');
          var after = row.querySelector('.sort .after');
          if (!before || !after) return;
          before.style.display = '';
          after.style.display = '';
          if (rows.length <= 1) {
            before.style.display = 'none';
            after.style.display = 'none';
          } else {
            if (index === 0) before.style.display = 'none';
            if (index === rows.length - 1) after.style.display = 'none';
          }
        });
      });
    });
  }

  function updateAllArrows() {
    document.querySelectorAll('table.main').forEach(updateArrows);
  }

  function getAdjacentRow(row, direction) {
    var sibling = row[direction === 'before' ? 'previousElementSibling' : 'nextElementSibling'];
    while (sibling && sibling.classList.contains('child')) {
      sibling = sibling[direction === 'before' ? 'previousElementSibling' : 'nextElementSibling'];
    }
    return sibling;
  }

  function getRowBlock(row) {
    var block = [row];
    var next = row.nextElementSibling;
    if (next && next.classList.contains('child')) block.push(next);
    return block;
  }

  function swapRowBlocks(first, second) {
    var firstBlock = getRowBlock(first);
    var secondBlock = getRowBlock(second);
    var parent = first.parentElement;
    var firstPlaceholder = document.createComment('sort');
    var secondPlaceholder = document.createComment('sort');

    parent.insertBefore(firstPlaceholder, first);
    parent.insertBefore(secondPlaceholder, second);

    var firstFragment = document.createDocumentFragment();
    firstBlock.forEach(function (node) { firstFragment.appendChild(node); });
    var secondFragment = document.createDocumentFragment();
    secondBlock.forEach(function (node) { secondFragment.appendChild(node); });

    parent.insertBefore(firstFragment, secondPlaceholder);
    parent.insertBefore(secondFragment, firstPlaceholder);
    firstPlaceholder.remove();
    secondPlaceholder.remove();
  }

  function copyText(text) {
    function fallback() {
      var temp = document.createElement('textarea');
      temp.value = text;
      temp.setAttribute('readonly', '');
      temp.style.position = 'fixed';
      temp.style.opacity = '0';
      document.body.appendChild(temp);
      temp.select();
      try { document.execCommand('copy'); } catch (error) {}
      temp.remove();
    }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).catch(fallback);
    } else {
      fallback();
    }
  }

  document.querySelectorAll('.copy-label').forEach(function (button) {
    button.addEventListener('click', function () {
      var sibling = button.parentElement.querySelector('.sibl');
      if (sibling) copyText(sibling.textContent.trim());
    });
  });

  document.addEventListener('click', function (event) {
    var arrow = event.target.closest('.sort span.before, .sort span.after');
    if (!arrow) return;

    var row = arrow.closest('tr');
    if (!row || row.classList.contains('child')) return;

    var itemId = row.getAttribute('data-item-id');
    if (!itemId) return;

    var table = row.closest('table.main');
    if (!table) return;

    var direction = arrow.classList.contains('before') ? 'before' : 'after';
    var replaceRow = getAdjacentRow(row, direction);
    if (!replaceRow || replaceRow.classList.contains('child')) return;

    var replaceItemId = replaceRow.getAttribute('data-item-id');
    if (!replaceItemId) return;

    var position = getPositionKey(row);
    if (!position || position !== getPositionKey(replaceRow)) return;

    row.classList.add('moving');
    if (window.startLoading) window.startLoading();

    var backEnd = table.classList.contains('back_end') ? 1 : 0;
    var url = '<?php echo SITE_URL; ?>/admin/modules_manager/change_activated_module_sort'
      + '/module_id=' + encodeURIComponent(itemId)
      + '/direction=' + encodeURIComponent(direction)
      + '/back_end=' + backEnd
      + '/module_replace_id=' + encodeURIComponent(replaceItemId);

    fetch(url, { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function (response) {
        if (!response.ok) throw new Error('HTTP ' + response.status);
        return response.text();
      })
      .then(function (result) {
        if (parseInt(result.trim(), 10) === 1) {
          swapRowBlocks(row, replaceRow);
        }
      })
      .catch(function () {})
      .finally(function () {
        updateAllArrows();
        setTimeout(function () {
          document.querySelectorAll('table.main tr.moving').forEach(function (tr) {
            tr.classList.remove('moving');
          });
          if (window.endLoading) window.endLoading();
        }, 300);
      });
  });

  updateAllArrows();
})();
</script>
</main>
<style>
  .copy-label {
    background: lightgray;
    border-radius: 5px;
    padding: 5px;
    color: gray;
  }
  .copy-label:hover {
    transition: all 0.2s;
    color: white;
    cursor: pointer;
  }
</style>
