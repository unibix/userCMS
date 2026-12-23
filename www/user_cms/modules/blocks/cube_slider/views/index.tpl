<?php if (!empty($settings['slides'])) { ?>
<div class="cube-slider swiper<?=($settings['has_shadow']) ? ' has-shadow' : ''?>" data-aspect-ratio="<?=$settings['aspect_ratio']?>" data-speed="<?=$settings['speed']?>" data-frequency="<?=$settings['frequency']?>">
	<div class="swiper-wrapper">
		<?php foreach ($settings['slides'] as $slide) { ?>
		<div class="swiper-slide" style="background-image: url('<?=$slide['image']?>')">
			<div class="slide-info">
			<?php if ($slide['text'] != '') { ?>
				<h2><?=$slide['text']?></h2>
			<?php } ?>
			<?php if ($slide['href'] != '') { 
				if ($slide['btn_text'] == '') $slide['btn_text'] = 'Подробнее'; ?>
				<a class="btn btn-primary" href="<?=$slide['href']?>"><?=$slide['btn_text']?></a>
			<?php } ?>
			</div>
		</div>
		<?php } ?>
	</div>
	<div class="swiper-button-prev left-arrow" aria-label="Назад"></div>
	<div class="swiper-button-next right-arrow" aria-label="Вперёд"></div>
	<div class="swiper-pagination"></div>
</div>
<?php } ?>
