<main id="main" class="main pages">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php if (!empty($page_image)) { ?>
	<figure class="page-image">
		<img src="<?php echo htmlspecialchars(SITE_URL . $page_image, ENT_QUOTES, 'UTF-8'); ?>" alt="<?php echo htmlspecialchars(!empty($page_image_alt) ? $page_image_alt : $page_name, ENT_QUOTES, 'UTF-8'); ?>" loading="eager" decoding="async">
	</figure>
	<?php } ?>
	<?php echo $breadcrumbs;?>
  <?php if (isset($children) && !empty($children)) { ?>
  <div id="page_children">
    <ul>
      <?php foreach ($children as $child) { ?>
      <li><a href="<?php echo $child['href']; ?>"><?php echo $child['name']; ?></a></li>
      <?php } ?>
    </ul>
  </div>
  <?php } ?>
	<?php echo $content; ?>
</main>
