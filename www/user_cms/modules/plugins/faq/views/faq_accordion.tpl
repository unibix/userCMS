<?php
/*
 * FAQ в виде аккордеона. Переменные приходят из controller_plugin_core_faq::action_index().
 * $items — валидные пары question/answer; $dom_id — уникальный id блока.
 * Разметка намеренно не использует классы Bootstrap (.accordion-button/.accordion-item),
 * чтобы не конфликтовать с Bootstrap 5+, и опирается на нативные details/summary.
 */
if (!isset($items) || !is_array($items) || !count($items)) {
	return;
}
$esc = function ($value) {
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
};
$dom_id = isset($dom_id) && $dom_id !== '' ? (string)$dom_id : 'geoFaq';
$heading = isset($heading) && $heading !== '' ? (string)$heading : 'Частые вопросы';
$heading_id = $dom_id . '-heading';
$group_name = $dom_id . '-group';
?>
<section class="geo-faq geo-faq-section" aria-labelledby="<?php echo $esc($heading_id); ?>">
	<h2 class="geo-faq__heading" id="<?php echo $esc($heading_id); ?>"><?php echo $esc($heading); ?></h2>
	<div class="accordion geo-faq geo-faq--accordion" id="<?php echo $esc($dom_id); ?>" data-geo-faq="accordion">
		<?php foreach ($items as $index => $item) { ?>
		<?php
		$q_id = $dom_id . '-q-' . ($index + 1);
		$a_id = $dom_id . '-a-' . ($index + 1);
		?>
		<details class="geo-faq__item" name="<?php echo $esc($group_name); ?>">
			<summary class="geo-faq__question" id="<?php echo $esc($q_id); ?>">
				<span class="geo-faq__question-text"><?php echo $esc($item['question']); ?></span>
				<span class="geo-faq__icon" aria-hidden="true"></span>
			</summary>
			<div class="geo-faq__answer" id="<?php echo $esc($a_id); ?>" role="region" aria-labelledby="<?php echo $esc($q_id); ?>">
				<p><?php echo nl2br($esc($item['answer'])); ?></p>
			</div>
		</details>
		<?php } ?>
	</div>
</section>
