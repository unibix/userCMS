<main id="main" class="main gallery">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php if($errors) { ?>
	<div class="alert alert-danger" role="alert">
		<?php foreach($errors as $error) { ?>
		<p><?php echo $error; ?></p>
		<?php } ?>
	</div>
	<?php } ?>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php foreach($success as $msg) { ?>
		<p><?php echo $msg; ?></p>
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
	<div id="add_tabs" class="tabs">
		<ul>
			<li><a class="tab_main active">Основное</a></li>
			<li><a class="tab_seo">SEO</a></li>
		</ul>
	</div>
	<form method="post" action="" enctype="multipart/form-data">
		<div id="tabs_content">
			<div id="tab_main" style="display: block;">
				<div class="form-group">
					<label for="name">Заголовок категории:</label>
					<input type="text" id="name" name="name" value="<?php echo $name; ?>">
				</div>
      
      <div class="image-box form-group">  
        <?php if($image) { ?>
        <img width="120" src="<?php echo SITE_URL . '/uploads/modules/gallery/' . $dir . '/mini/' . $image; ?>">
        <style type="text/css">
.image-box {overflow: hidden;}
.image-box img {
  float: left;
  margin: 0 15px 0 0;
}  
#wrapper .image-box input[type="file"] {
    width: 75%;
}
</style>
        <?php } ?>
        <label for="image">Изображение:</label>
				<input type="file" id="image" name="image">
      </div>
      
				<div class="form-group">
					<label for="parent">Родительская категория:</label>
					<select id="parent" name="parent">
						<option value="0">Галерея</option>
						<?php if (!empty($parents)) foreach($parents as $prt) { ?>
						<option value="<?php echo $prt['id']; ?>"<?php if ($prt['id']==$parent) { ?> selected<?php } ?>><?php echo $prt['name']; ?></option>
						<?php } ?>
					</select>
				</div>
				
				<div class="form-group">
					<label for="preview">Краткое описание (можно оставить пустым):</label>
					<textarea id="preview" name="preview" ><?php echo $preview; ?></textarea>
				</div>
        
				<div class="form-group">
					<label for="text">Текст:</label>
					<textarea class="wysiwyg" id="text" name="text" ><?php echo $text; ?></textarea>
				</div>
        
        <?php if($this->url['actions'][0] != 'edit') { ?>
				<div class="form-group">
					<label for="dir">Название папки для изображений:</label>
					<input type="text" id="dir" name="dir" value="<?php echo $dir; ?>">
				</div>
        <?php } ?>
			</div>
			<div id="tab_seo">
				<div class="form-group">
					<label for="title">Заголовок (title):</label>
					<input type="text" id="title" name="title" value="<?php echo $title; ?>">
				</div>
				<div class="form-group">
					<label for="keywords">Ключевые слова(keywords):</label>
					<input type="text" id="keywords" name="keywords" value="<?php echo $keywords; ?>">
				</div>
				<div class="form-group">
					<label for="description">Описание (description):</label>
					<input type="text" id="description" name="description" value="<?php echo $description; ?>">
				</div>
				<div class="form-group">
					<label for="url">URL:</label>
					<input type="text" id="url" name="url" value="<?php echo $url; ?>">
				</div>
			</div>
<div class="btn-group"><input type="submit" name="submit_gallery" value="<?php echo $text_submit; ?>" class="btn btn-primary"></div>
		</div>
	</form>
</main>
