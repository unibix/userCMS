<main id="main" class="main menus_manager">
	<h1 class="page_name"><?php echo $page_name ; ?></h1>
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
	<form method="post" action="">
		<div class="form-group">
			<label for="item_name">Название:</label>
			<input id="item_name" type="text" name="item_name" value="<?php echo $item['name']; ?>" >
		</div>
		
		<div class="form-group">
			<label for="item_url">Ссылка:</label>
			<input id="item_url" type="text" name="item_url" value="<?php echo $item['url']; ?>">
		</div>

		<div class="form-group">
			<label for="item_class">Класс:</label>
			<input id="item_class" type="text" name="item_class" value="<?php echo $item['class']; ?>">
		</div>
		
    <div class="form-group">
      <label for="items_list">Родительская ссылка</label>
      <select name="parent_id" id="items_list">
        <option value="0">Нет</option>
      <?php foreach ($items as $parent_item) { ?>
        <?php if (isset($item['parent_id']) && $parent_item['id'] == $item['parent_id']) { ?>
        <option selected value="<?php echo $parent_item['id']; ?>"><?php echo $parent_item['name']; ?></option>
        <?php } else { ?>
        <option value="<?php echo $parent_item['id']; ?>"><?php echo $parent_item['name']; ?></option>
        <?php } ?>
      <?php } ?>
      </select>
    </div>
		<input type="submit" value="<?php echo $text_submit; ?>" name="submit" class="btn btn-primary">
	</form>
</main>
