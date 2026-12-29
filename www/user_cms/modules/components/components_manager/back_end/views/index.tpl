<main id="main" class="main components_manager">
	<h1 class="page_name"><?php echo $page_name; ?></h1>
	<?php if($success) { ?>
	<div class="alert alert-success" role="alert">
		<?php echo $success; ?>
	</div>
	<?php } ?>
	<div class="btn-group">
		<a href="<?php echo SITE_URL;?>/admin/components_manager/activate" class="btn btn-primary">Активировать</a> 
		<a href="<?php echo SITE_URL;?>/admin/components_manager/activated" class="btn btn-primary">Активированые компоненты</a> 
	</div>
	<table class="main"> 
		<tr>
			<th>Название</th><th>Просмотр</th><th>Действия</th>
		</tr>
		<?php foreach($components_list as $component) { ?>
		<tr>
			<td><?php echo $component['name']; ?></td>
			<td>
        <?php if ($component['href']) { ?>
        <a target="_blank" href="<?php echo $component['href']; ?>"><?php echo $component['dir']; ?></a>
        <?php } else { ?>
        <?php echo $component['dir']; ?>
        <?php } ?>
      </td>
			<td>
				<div class="btn-group">
       <?php if ((file_exists(ROOT_DIR . '/modules/components/' . $component['dir'] . '/back_end/controller_component_' . $component['dir'] . '.php')) OR (file_exists(ROOT_DIR . '/user_cms/modules/components/' . $component['dir'] . '/back_end/controller_component_core_' . $component['dir'] . '.php'))) { ?>
          <a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/<?php echo $component['dir']; ?>">Управление</a>
        <?php } ?>
		<?php if(!isset($component['no_settings'])) { ?>
        <a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/components_manager/settings/<?php echo $component['dir']; ?>">Настройки</a>
		<?php } ?>
        <?php if ($component['actions']) { ?>
          <?php foreach ($component['actions'] as $action) { ?>
          <a class="btn btn-secondary" href="<?php echo $action['href']; ?>"><?php echo $action['text']; ?></a>
          <?php } ?>
        <?php } ?>
				</div>
			</td>
		</tr>
		<?php } ?>
	</table>
</main>
