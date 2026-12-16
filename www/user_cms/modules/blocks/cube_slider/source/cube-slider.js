(function () {
	'use strict';

	function setSliderHeight(slider) {
		var width = slider.clientWidth;
		var ratio = parseFloat(slider.getAttribute('data-aspect-ratio')) || 2.9;
		var height = Math.round(width / ratio);

		if (height < 350) {
			height = 350;
		}

		slider.style.height = height + 'px';
	}

	function initSlider(slider) {
		if (slider.getAttribute('data-swiper-initialized') === '1') {
			return;
		}
		slider.setAttribute('data-swiper-initialized', '1');

		setSliderHeight(slider);

		if (typeof Swiper === 'undefined') {
			slider.style.opacity = '1';
			return;
		}

		var speed = parseInt(slider.getAttribute('data-speed'), 10) || 1000;
		var frequency = parseInt(slider.getAttribute('data-frequency'), 10) || 3000;
		var delay = Math.max(frequency - speed, 0);
		var arrowLeft = slider.querySelector('.swiper-button-prev');
		var arrowRight = slider.querySelector('.swiper-button-next');
		var pagination = slider.querySelector('.swiper-pagination');

		new Swiper(slider, {
			loop: true,
			speed: speed,
			autoplay: {
				delay: delay,
				disableOnInteraction: false,
				pauseOnMouseEnter: true
			},
			navigation: arrowLeft && arrowRight ? {
				nextEl: arrowRight,
				prevEl: arrowLeft
			} : false,
			pagination: pagination ? {
				el: pagination,
				clickable: true
			} : false,
			keyboard: {
				enabled: true
			},
			a11y: {
				enabled: true
			},
			on: {
				init: function (instance) {
					setSliderHeight(slider);
					instance.update();
					slider.style.opacity = '1';
				},
				resize: function () {
					setSliderHeight(slider);
				}
			}
		});
	}

	function initSliders() {
		var sliders = document.querySelectorAll('.cube-slider');
		for (var i = 0; i < sliders.length; i++) {
			initSlider(sliders[i]);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', initSliders);
	} else {
		initSliders();
	}

	window.addEventListener('resize', function () {
		var sliders = document.querySelectorAll('.cube-slider');
		for (var i = 0; i < sliders.length; i++) {
			setSliderHeight(sliders[i]);
		}
	});
})();
