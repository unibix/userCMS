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
<main id="main" class="main sitemap_xml">
	<h1 class="page_name"><?=$h($page_name)?></h1>
	<?php if (!empty($error)) { ?>
	<div class="alert alert-danger" role="alert"><p><?=$h($error)?></p></div>
	<?php } ?>
	<?php if (!empty($success)) { ?>
	<div class="alert alert-success" role="alert"><p><?=$h($success)?></p></div>
	<?php } ?>

	<p>Файлы карты создаются и обновляются только из этой админки (или через MCP-инструмент <code>sitemap_generate</code>).
		Публичный адрес <code>/sitemap2.xml</code> отключён и отдаёт 404.</p>

	<table class="main">
		<tr>
			<th style="width: 260px;">Файл</th>
			<th>Состояние</th>
		</tr>
		<?php foreach ($files as $name => $info) { ?>
		<tr>
			<td><code><?=$h($name)?></code></td>
			<td>
				<?php if (!empty($info['exists'])) { ?>
					есть, <?=$h($formatBytes($info['size']))?>,
					изменён <?=$h(date('d.m.Y H:i:s', (int)$info['mtime']))?>
				<?php } else { ?>
					файла нет
				<?php } ?>
			</td>
		</tr>
		<?php } ?>
		<tr>
			<td>robots.txt</td>
			<td>ссылки <code>Sitemap:</code> проверяются и обновляются при генерации</td>
		</tr>
	</table>

	<form method="POST" action="<?=$h($site_url . '/admin/' . 'sitemap_xml' . '/generate')?>">
		<input type="hidden" name="csrf_token" value="<?=$h($csrf)?>">
		<div class="btn-group">
			<input type="submit" class="btn btn-primary" value="Создать/обновить карты сайта, новостей, блога и RSS">
		</div>
	</form>
</main>
