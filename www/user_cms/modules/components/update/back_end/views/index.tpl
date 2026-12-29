<?php
	$h = function ($value) {
		return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
	};
	$formatBytes = function ($bytes) {
		$bytes = (float)$bytes;
		if ($bytes >= 1048576) {
			return round($bytes / 1048576, 2) . ' МБ';
		}
		if ($bytes >= 1024) {
			return round($bytes / 1024, 1) . ' КБ';
		}
		return (int)$bytes . ' Б';
	};
?>
<main id="main" class="main update">
	<h1 class="page_name">Обновление User CMS</h1>
	<?php if (!empty($flash_error)) { ?>
	<div class="alert alert-danger" role="alert"><p><?=$h($flash_error)?></p></div>
	<?php } ?>
	<?php if (!empty($flash_message)) { ?>
	<div class="alert alert-success" role="alert"><p><?=$h($flash_message)?></p></div>
	<?php } ?>
	<?php if (empty($state['bootstrapped']) && empty($state['checked'])) { ?>
	<div class="alert alert-warning" role="alert">
		<p>Это первая проверка обновлений на сайте. Перед первым обновлением будет создан снимок состояний файлов; локальные правки движка до этого момента не отслеживаются.</p>
	</div>
	<?php } ?>
	<?php if (!$zip_available) { ?>
	<div class="alert alert-danger" role="alert">
		<p>Не найдено расширение PHP <code>zip</code> (ZipArchive) — устанавливать обновления невозможно, проверка будет работать.</p>
	</div>
	<?php } ?>

	<table class="main">
		<tr>
			<th style="width: 220px;">Параметр</th>
			<th>Значение</th>
		</tr>
		<tr>
			<td>Установленная версия</td>
			<td><strong><?=$h($installed_version)?></strong><?php if (!empty($edition)) { ?> (сборка <?=$h($edition)?>)<?php } ?></td>
		</tr>
		<tr>
			<td>Репозиторий релизов</td>
			<td><code><?=$h($repository)?></code></td>
		</tr>
		<tr>
			<td>Последняя проверка</td>
			<td><?php echo !empty($state['checked']) ? $h(date('d.m.Y H:i:s', strtotime($state['last_check']))) : 'ещё не выполнялась'; ?></td>
		</tr>
		<?php if (!empty($state['updated_at'])) { ?>
		<tr>
			<td>Последнее обновление</td>
			<td><?=$h(date('d.m.Y H:i:s', strtotime($state['updated_at'])))?></td>
		</tr>
		<?php } ?>
		<tr>
			<td>Состояние</td>
			<td>
				<?php if (!empty($state['error'])) { ?>
					<span class="alert alert-warning" style="display: inline-flex; margin: 0; padding: 3px 8px; border-radius: 6px; font-size: inherit; vertical-align: middle;" role="status">Ошибка проверки</span>
					<?=$h($state['error'])?>
				<?php } elseif (!empty($state['available']) && !empty($state['release'])) { ?>
					<span class="alert alert-success" style="display: inline-flex; margin: 0; padding: 3px 8px; border-radius: 6px; font-size: inherit; vertical-align: middle;" role="status">Доступно обновление <?=$h($state['release']['version'])?></span>
				<?php } elseif (!empty($state['checked'])) { ?>
					<?=$h($state['message'] !== '' ? $state['message'] : 'Обновлений нет')?>
				<?php } else { ?>
					Нажмите «Проверить обновления», чтобы узнать о новой версии.
				<?php } ?>
			</td>
		</tr>
		<tr>
			<td>PHP</td>
			<td><?=$h($php_version)?>, zip: <?php echo $zip_available ? 'есть' : 'нет'; ?></td>
		</tr>
	</table>

	<div class="btn-group">
		<form method="post" action="<?=$h($component_url)?>/check" style="display: inline-block; margin: 0;">
			<input type="hidden" name="csrf_token" value="<?=$h($csrf)?>">
			<input type="submit" value="Проверить обновления" class="btn btn-primary">
		</form>
	</div>

	<?php if (!empty($state['available']) && !empty($state['release'])) { $release = $state['release']; ?>
	<h2>Доступное обновление <?=$h($release['version'])?></h2>
	<table class="main">
		<tr>
			<th style="width: 220px;">Параметр</th>
			<th>Значение</th>
		</tr>
		<tr>
			<td>Релиз</td>
			<td>
				<?php if (!empty($release['html_url'])) { ?>
					<a href="<?=$h($release['html_url'])?>" target="_blank" rel="noopener noreferrer"><?=$h($release['tag'])?></a>
				<?php } else { ?>
					<?=$h($release['tag'])?>
				<?php } ?>
				<?php if (!empty($release['published_at'])) { ?> — <?=$h(date('d.m.Y H:i', strtotime($release['published_at'])))?><?php } ?>
			</td>
		</tr>
		<tr>
			<td>Архив обновления</td>
			<td><code><?=$h($release['archive_name'])?></code> (<?=$h($formatBytes($release['archive_size']))?>)</td>
		</tr>
		<tr>
			<td>Файлов в релизе</td>
			<td><?=(int)$release['files_count']?>, миграций: <?=(int)$release['migrations_count']?>, delta-архив: <?php echo !empty($release['has_delta']) ? 'есть' : 'нет'; ?></td>
		</tr>
	</table>
	<?php if (!empty($release['notes'])) { ?>
	<div class="alert alert-info" role="alert">
		<p><strong>Что нового:</strong></p>
		<p><?php echo nl2br($h($release['notes'])); ?></p>
	</div>
	<?php } ?>

	<?php if (!empty($preview)) { ?>
	<h2>План обновления</h2>
	<table class="main">
		<tr>
			<th>Действие</th>
			<th>Количество</th>
		</tr>
		<tr><td>Новых файлов</td><td><?=(int)$preview['add']?></td></tr>
		<tr><td>Обновляемых файлов</td><td><?=(int)$preview['update']?></td></tr>
		<tr><td>Файлов без изменений</td><td><?=(int)$preview['unchanged']?></td></tr>
		<tr><td>Файлов к удалению</td><td><?=count($preview['delete'])?></td></tr>
		<tr><td>Миграций к выполнению</td><td><?=count($preview['pending_migrations'])?></td></tr>
	</table>
	<?php if (empty($preview['has_baseline']) && !$preview['bootstrapped']) { ?>
	<div class="alert alert-warning" role="alert">
		<p>Файлы этой установки ещё не сверялись с релизом: локальные изменения не отслеживаются. После установки будет создан снимок для будущих обновлений.</p>
	</div>
	<?php } ?>
	<?php if (!empty($preview['preserved'])) { ?>
	<div class="alert alert-warning" role="alert">
		<p>Будут сохранены локально изменённые файлы (<?=count($preview['preserved'])?>): <code><?=$h(implode(', ', array_slice($preview['preserved'], 0, 20)))?></code></p>
	</div>
	<?php } ?>
	<?php if (!empty($preview['overwritten_local'])) { ?>
	<div class="alert alert-warning" role="alert">
		<p>Будут перезаписаны локально изменённые файлы движка (<?=count($preview['overwritten_local'])?>, перед этим создаётся резервная копия): <code><?=$h(implode(', ', array_slice($preview['overwritten_local'], 0, 20)))?></code></p>
	</div>
	<?php } ?>
	<?php if (!empty($preview['kept_removed'])) { ?>
	<div class="alert alert-warning" role="alert">
		<p>Не будут удалены удалённые из релиза, но локально изменённые файлы (<?=count($preview['kept_removed'])?>): <code><?=$h(implode(', ', array_slice($preview['kept_removed'], 0, 20)))?></code></p>
	</div>
	<?php } ?>
	<?php if (!empty($preview['pending_migrations'])) { ?>
	<div class="alert alert-info" role="alert">
		<p>Будут выполнены миграции: <?=$h(implode(', ', array_map(function ($m) { return $m['id']; }, $preview['pending_migrations'])))?></p>
	</div>
	<?php } ?>

	<div class="btn-group">
		<form method="post" action="<?=$h($component_url)?>/install" style="display: inline-block; margin: 0;" onsubmit="return confirm('Установить обновление <?=$h($release['version'])?>? Перед заменой файлов будет создана резервная копия.');">
			<input type="hidden" name="csrf_token" value="<?=$h($csrf)?>">
			<input type="hidden" name="full" value="0">
			<input type="submit" value="Установить обновление <?=$h($release['version'])?>" class="btn btn-primary">
		</form>
		<?php if (!empty($release['has_delta'])) { ?>
		<form method="post" action="<?=$h($component_url)?>/install" style="display: inline-block; margin: 0;" onsubmit="return confirm('Установить обновление <?=$h($release['version'])?> полным архивом?');">
			<input type="hidden" name="csrf_token" value="<?=$h($csrf)?>">
			<input type="hidden" name="full" value="1">
			<input type="submit" class="btn btn-secondary" value="Установить полным архивом">
		</form>
		<?php } ?>
	</div>
	<?php } ?>
	<?php } ?>

	<h2>Журнал обновлений</h2>
	<?php if (!empty($log)) { ?>
	<pre style="white-space: pre-wrap; word-break: break-word; background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 8px; padding: 12px; font-size: 12px; max-height: 360px; overflow: auto;"><?=$h($log)?></pre>
	<?php } else { ?>
	<p>Журнал пока пуст.</p>
	<?php } ?>
</main>
