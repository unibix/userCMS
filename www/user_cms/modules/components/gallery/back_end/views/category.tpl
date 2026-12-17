<div id="content">
	<h1 id="page_name"><?php echo $page_name; ?></h1>
	<?=$breadcrumbs;?>
	<?php 
	if(isset($errors)) { ?>
	<div class="error">
		<?php foreach($errors as $error) { 
		 echo $error . '<br>';
		 } ?>
	</div>
	<?php 
	}
	if(isset($message)) { ?>
	<div class="success">
		<?php echo $message; ?>
	</div>
	<?php 
	} ?>
	<form method="post" action="" enctype="multipart/form-data" >
		<div class="form-group">
			<label for="image_text">Описание:</label>
			<input type="text" id="image_text" name="text">
		</div>
		<div class="form-group">
			<label for="images">Выберите файл(ы) загрузки (максимальный размер файла: <b><?=$max_file_size?>МБ</b>)</label>
			<input type="file" id="images" name="images[]" multiple>
		</div>
		<div class="form-group form-check">
			<input id="image_stamp" type="checkbox" name="stamp" />
			<label for="image_stamp">Применить водяной знак</label>
		</div>
		<input type="submit" name="submit" value="Закачать">
	</form>
  <?php if($items) { ?>
  <form method="post">
  <div id="sortable">
  <?php foreach($items as $item) { ?>
    <div class="item">
      <img width="100" src="<?php echo $category['path'] . '/mini/' . $item['image']; ?>"><br>
      <a href="<?php echo SITE_URL . '/admin/gallery/delete_img/' . $item['id']; ?>">Удалить</a>
      <input type="hidden" class="sort" name="order_<?=$item['id']?>" value="<?=$item['id']?>">
    </div>
  <?php } ?>
  </div>
  <input type="submit" name="save_order" value="Сохранить сортировку">
  </form>
  <?php } ?>
</div>

<script>
(function () {
	var sortable = document.getElementById('sortable');
	if (!sortable) return;

	var dragged = null;

	function updateSort() {
		sortable.querySelectorAll('.item').forEach(function (item, index) {
			var input = item.querySelector('.sort');
			if (input) input.value = index;
		});
	}

	function getDragAfterElement(y) {
		var items = Array.prototype.slice.call(sortable.querySelectorAll('.item:not(.dragging)'));
		return items.reduce(function (closest, child) {
			var box = child.getBoundingClientRect();
			var offset = y - box.top - box.height / 2;
			if (offset < 0 && offset > closest.offset) {
				return { offset: offset, element: child };
			}
			return closest;
		}, { offset: Number.NEGATIVE_INFINITY, element: null }).element;
	}

	sortable.querySelectorAll('.item').forEach(function (item) {
		item.draggable = true;
	});

	sortable.addEventListener('dragstart', function (event) {
		var item = event.target.closest('.item');
		if (!item) return;
		dragged = item;
		item.classList.add('dragging');
		if (event.dataTransfer) {
			event.dataTransfer.effectAllowed = 'move';
			event.dataTransfer.setData('text/plain', '');
		}
	});

	sortable.addEventListener('dragover', function (event) {
		if (!dragged) return;
		event.preventDefault();
		var after = getDragAfterElement(event.clientY);
		if (after === null) {
			sortable.appendChild(dragged);
		} else if (after !== dragged) {
			sortable.insertBefore(dragged, after);
		}
	});

	sortable.addEventListener('dragend', function () {
		if (dragged) dragged.classList.remove('dragging');
		dragged = null;
		updateSort();
	});
})();
</script>
<style>
	#sortable {display: flex; flex-wrap: wrap;}
	#sortable .item{ text-align: center; margin: 5px 10px; padding: 5px; background: #FFFFFF; border-radius: 4px; box-shadow: 0 0 2px #999999;}
</style>

