<main id="main" class="main menus_manager">
	<h1 class="page_name"><?php echo $page_name ; ?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
	<?php foreach($success as $success) { ?>
		<?php echo $success; ?><br>
	<?php } ?>
	</div>
	<?php } ?>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
	<?php foreach($errors as $error) { ?>
		<?php echo $error; ?><br>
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
  <div class="btn-group">
    <a class="btn btn-primary" href="<?php echo SITE_URL; ?>/admin/menus_manager/add_item/menu_id=<?php echo $menu['id']; ?>">Добавить элемент</a>
  </div>
<?php if($items) { ?>
<table class="main ajax-rows">
  <thead>
		<tr>
			<th>Название</th><th>Ссылка</th><th>Сортировка</th><th>Действия</th>
		</tr>
  </thead>
  <tbody>
    <?php echo $menu_table_body; ?>
  </tbody>
	</table>
<?php } ?>
<script type="text/javascript">
(function () {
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

  document.addEventListener('click', function (event) {
    var arrow = event.target.closest('.sort span.before, .sort span.after');
    if (!arrow) return;

    var row = arrow.closest('tr');
    if (!row || row.classList.contains('child')) return;

    var itemId = row.getAttribute('data-item-id');
    if (!itemId) return;

    var direction = arrow.classList.contains('before') ? 'before' : 'after';
    var replaceRow = getAdjacentRow(row, direction);
    if (!replaceRow || replaceRow.classList.contains('child')) return;

    row.classList.add('moving');
    if (window.startLoading) window.startLoading();

    var url = '<?php echo SITE_URL; ?>/admin/menus_manager/change_item_sort'
      + '/item_id=' + encodeURIComponent(itemId)
      + '/direction=' + encodeURIComponent(direction);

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
        setTimeout(function () {
          document.querySelectorAll('table.main tr.moving').forEach(function (tr) {
            tr.classList.remove('moving');
          });
          if (window.endLoading) window.endLoading();
        }, 300);
      });
  });
})();
</script>
</main>
