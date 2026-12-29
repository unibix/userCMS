<tr class="children_<?php echo $parent_id; ?>">
	<td colspan="5" style="padding: 0;">
		<div id="children_<?php echo $parent_id; ?>" style="display: none;">
		<table>
		<?php foreach($pages_list as $page) { ?>
			<tr class="row_<?php echo $page['id']; ?> child">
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
				<td><a href="<?php echo SITE_URL . $page['full_url']; ?>" target="_blank"><?php echo $page['url']; ?></a></td>
				<td class="td_140"><?php echo date('d.m.Y H:i', (int)$page['date_add']); ?></td>
				<td class="td_190">
					<div class="btn-group">
						<a class="btn btn-secondary" href="<?php echo SITE_URL;?>/admin/pages/edit/<?php echo $page['id'] ?>">Изменить</a>
						<a class="btn btn-danger confirmButton" href="<?php echo SITE_URL;?>/admin/pages/delete/<?php echo $page['id'] ?>">Удалить</a>
					</div>
				</td>
			</tr>
		<?php } ?>
		</table>
		</div>
	</td>
</tr>
