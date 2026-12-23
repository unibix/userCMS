<main id="main" class="main components_manager">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php 
	if($errors) { ?>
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
	<?php 
	} ?>
  <form method="post" action="">
  <?php if($this->url['actions'][0]=='activate') { ?>
    <div class="form-group">
      <label for="component">Компонент:</label>
      <select name="component" id="component">
        <?php foreach($components as $component) { ?>
          <?php if($component_dir == $component['dir']) { ?>
            <option selected value="<?php echo $component['dir']; ?>"><?php echo $component['name'] . ' &nbsp;(' . $component['dir'] . ')'; ?></option>
          <?php } else { ?>
            <option value="<?php echo $component['dir']; ?>"><?php echo $component['name'] . ' &nbsp; (' . $component['dir'] . ')'; ?></option>
          <?php } ?>
        <?php } ?>
      </select>
    </div>
  <?php } ?>
    
    <div class="form-group">
      <label for="component_name">Название</label>
      <input type="text" id="component_name" name="name" value="<?php echo $name; ?>">
    </div>
    
    <div class="form-group">
      <label for="page_title">Заголовок (title)</label>
      <input type="text" id="page_title" name="title" value="<?php echo $title; ?>">
    </div>
    
    <div class="form-group">
      <label for="page_keywords">Ключевые слова(keywords)</label>
      <input type="text" id="page_keywords" name="keywords" value="<?php echo $keywords; ?>">
    </div>
    
    <div class="form-group">
      <label for="page_description">Описание (description)</label>
      <input type="text" id="page_description" name="description" value="<?php echo $description; ?>">
    </div>
    
    <div class="form-group">
      <label for="page_url">URL</label>
      <input type="text" id="page_url" name="url" value="<?php echo $url; ?>">
    </div>
    
    <input type="submit" name="component_info" value="<?php echo $text_submit; ?>" class="btn btn-primary">
  </form>
</main>
