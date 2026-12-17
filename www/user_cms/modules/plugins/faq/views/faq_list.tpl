<?php
/*
 * FAQ в виде списка (все ответы видны сразу).
 * Переменные приходят из controller_plugin_core_faq::action_index().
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
?>
<section class="geo-faq geo-faq-section" aria-labelledby="<?php echo $esc($heading_id); ?>">
	<h2 class="geo-faq__heading" id="<?php echo $esc($heading_id); ?>"><?php echo $esc($heading); ?></h2>
	<div class="geo-faq geo-faq--list" id="<?php echo $esc($dom_id); ?>" data-geo-faq="list">
		<dl class="geo-faq__list">
			<?php foreach ($items as $item) { ?>
			<div class="geo-faq__item">
				<dt class="geo-faq__question-text"><?php echo $esc($item['question']); ?></dt>
				<dd class="geo-faq__answer"><p><?php echo nl2br($esc($item['answer'])); ?></p></dd>
			</div>
			<?php } ?>
		</dl>
	</div>
</section>
