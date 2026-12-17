<?php
/*
 * Вывод прайс-листа. Переменные приходят из controller_plugin_core_price::action_index():
 * $mode ('single'|'table'), $columns, $rows, $caption, $page_name, $page_url, $currency.
 */
if (!isset($mode) || !isset($rows) || !count($rows)) {
	return;
}
$esc = function ($value) {
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$page_url = isset($page_url) ? (string)$page_url : '';
$page_name = isset($page_name) ? (string)$page_name : '';
$currency = isset($currency) && $currency !== '' ? (string)$currency : 'RUB';
$caption = isset($caption) && $caption !== '' ? (string)$caption : 'Цены';
$has_name_column = false;
foreach ($columns as $column) {
	if ($column['key'] === 'name') {
		$has_name_column = true;
		break;
	}
}

if ($mode === 'single') {
	$row = $rows[0];
	$row_currency = isset($row['currency']) && $row['currency'] !== '' ? $row['currency'] : $currency;
	$single_name = $row['name'] !== '' ? $row['name'] : ($page_name !== '' ? $page_name : $caption);
	?>
<div class="price-single" itemscope itemtype="https://schema.org/Offer">
	<meta itemprop="name" content="<?php echo $esc($single_name); ?>">
	<meta itemprop="priceCurrency" content="<?php echo $esc($row_currency); ?>">
	<meta itemprop="availability" content="https://schema.org/InStock">
	<?php if ($page_url !== '') { ?><link itemprop="url" href="<?php echo $esc($page_url); ?>"><?php } ?>
	<span itemprop="price" content="<?php echo $esc($row['price_value']); ?>"><?php echo $row['price_html']; ?></span>
	<span itemprop="itemOffered" itemscope itemtype="https://schema.org/Service">
		<span itemprop="name" class="price-single__name"><?php echo $esc($single_name); ?></span>
	</span>
</div>
	<?php
	return;
}
?>
<div class="price-table-wrap">
	<table class="price-table" itemscope itemtype="https://schema.org/OfferCatalog">
		<caption class="price-table__caption" itemprop="name"><?php echo $esc($caption); ?></caption>
		<meta itemprop="numberOfItems" content="<?php echo count($rows); ?>">
		<thead>
			<tr>
				<?php foreach ($columns as $column) { ?>
				<th scope="col" class="price-table__th price-table__th--<?php echo $esc($column['key']); ?>">
					<?php if ($column['title'] !== '') { ?>
					<?php echo $esc($column['title']); ?>
					<?php } else { ?>
					<span class="price-table__empty-th" aria-label="<?php echo $esc($column['label']); ?>"></span>
					<?php } ?>
				</th>
				<?php } ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ($rows as $row) { ?>
			<?php $row_currency = isset($row['currency']) && $row['currency'] !== '' ? $row['currency'] : $currency; ?>
			<tr class="price-table__row" itemprop="itemListElement" itemscope itemtype="https://schema.org/Offer">
				<?php $first_cell = true; ?>
				<?php foreach ($columns as $column) { ?>
				<td class="price-table__cell price-table__cell--<?php echo $esc($column['key']); ?>" data-label="<?php echo $esc($column['label']); ?>">
					<?php if ($first_cell) { ?>
					<meta itemprop="name" content="<?php echo $esc($row['name'] !== '' ? $row['name'] : ($page_name !== '' ? $page_name : $caption)); ?>">
					<meta itemprop="priceCurrency" content="<?php echo $esc($row_currency); ?>">
					<meta itemprop="availability" content="https://schema.org/InStock">
					<?php if ($page_url !== '') { ?><link itemprop="url" href="<?php echo $esc($page_url); ?>"><?php } ?>
					<?php $first_cell = false; ?>
					<?php } ?>
					<?php if ($column['key'] === 'name') { ?>
					<span itemprop="itemOffered" itemscope itemtype="https://schema.org/Service">
						<span itemprop="name"><?php echo $row['name_html']; ?></span>
					</span>
					<?php } elseif ($column['key'] === 'extra') { ?>
					<span itemprop="additionalProperty" itemscope itemtype="https://schema.org/PropertyValue">
						<span itemprop="name" class="price-table__visually-hidden"><?php echo $esc($column['label']); ?></span>
						<span itemprop="value"><?php echo $row['extra_html']; ?></span>
					</span>
					<?php } elseif ($column['key'] === 'old_price') { ?>
					<?php if ($row['old_price_html'] !== '') { ?>
					<span class="price-table__old"><s><?php echo $row['old_price_html']; ?></s></span>
					<?php } ?>
					<?php } elseif ($column['key'] === 'price') { ?>
					<span class="price-table__price"><span itemprop="price" content="<?php echo $esc($row['price_value']); ?>"><?php echo $row['price_html']; ?></span></span>
					<?php } ?>
				</td>
				<?php } ?>
			</tr>
			<?php } ?>
		</tbody>
	</table>
</div>
