(function () {
	'use strict';

	if (typeof document === 'undefined') {
		return;
	}

	var pswpElement = null;

	function escapeHtml(value) {
		return String(value || '')
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#039;')
			.replace(/\r?\n/g, '<br>');
	}

	function getPswpElement() {
		if (pswpElement && document.body.contains(pswpElement)) {
			return pswpElement;
		}

		pswpElement = document.createElement('div');
		pswpElement.className = 'pswp';
		pswpElement.setAttribute('tabindex', '-1');
		pswpElement.setAttribute('role', 'dialog');
		pswpElement.setAttribute('aria-hidden', 'true');
		pswpElement.innerHTML =
			'<div class="pswp__bg"></div>' +
			'<div class="pswp__scroll-wrap">' +
				'<div class="pswp__container">' +
					'<div class="pswp__item"></div>' +
					'<div class="pswp__item"></div>' +
					'<div class="pswp__item"></div>' +
				'</div>' +
				'<div class="pswp__ui pswp__ui--hidden">' +
					'<div class="pswp__top-bar">' +
						'<div class="pswp__counter"></div>' +
						'<button class="pswp__button pswp__button--close" type="button" title="Закрыть (Esc)"></button>' +
						'<button class="pswp__button pswp__button--fs" type="button" title="На весь экран"></button>' +
						'<button class="pswp__button pswp__button--zoom" type="button" title="Увеличить/уменьшить"></button>' +
						'<div class="pswp__preloader">' +
							'<div class="pswp__preloader__icn">' +
								'<div class="pswp__preloader__cut">' +
									'<div class="pswp__preloader__donut"></div>' +
								'</div>' +
							'</div>' +
						'</div>' +
					'</div>' +
					'<button class="pswp__button pswp__button--arrow--left" type="button" title="Назад"></button>' +
					'<button class="pswp__button pswp__button--arrow--right" type="button" title="Вперёд"></button>' +
					'<div class="pswp__caption">' +
						'<div class="pswp__caption__center"></div>' +
					'</div>' +
				'</div>' +
			'</div>';

		document.body.appendChild(pswpElement);
		return pswpElement;
	}

	function getGroupKey(link) {
		var key = link.getAttribute('data-fancybox');
		if (key && key !== 'false') {
			return key;
		}
		key = link.getAttribute('rel');
		if (key) {
			return key;
		}
		return null;
	}

	function getGroupLinks(link) {
		var key = getGroupKey(link);
		if (!key) {
			return [link];
		}

		var links = document.querySelectorAll('a[data-fancybox], a[rel]');
		var result = [];
		for (var i = 0; i < links.length; i++) {
			if (links[i].getAttribute('data-fancybox') === key || links[i].getAttribute('rel') === key) {
				result.push(links[i]);
			}
		}
		if (result.indexOf(link) === -1) {
			result.unshift(link);
		}
		return result;
	}

	function getImageSize(src, link) {
		return new Promise(function (resolve) {
			var size = (link.getAttribute('data-size') || '').split('x');
			var width = parseInt(link.getAttribute('data-pswp-width') || size[0], 10);
			var height = parseInt(link.getAttribute('data-pswp-height') || size[1], 10);

			if (width > 0 && height > 0) {
				resolve({ w: width, h: height });
				return;
			}

			var image = new Image();
			image.onload = function () {
				resolve({
					w: image.naturalWidth || 1200,
					h: image.naturalHeight || 800
				});
			};
			image.onerror = function () {
				resolve({ w: 1200, h: 800 });
			};
			image.src = src;
		});
	}

	function buildItems(links) {
		return Promise.all(links.map(function (link) {
			var thumb = link.querySelector('img');
			var src = link.getAttribute('href') || link.getAttribute('data-src') ||
				(thumb && (thumb.currentSrc || thumb.src)) || '';
			var caption = link.getAttribute('data-caption') || link.getAttribute('title') ||
				(thumb && thumb.getAttribute('alt')) || '';

			return getImageSize(src, link).then(function (size) {
				var item = {
					src: src,
					w: size.w,
					h: size.h,
					title: escapeHtml(caption)
				};

				if (thumb && (thumb.currentSrc || thumb.src) && (thumb.currentSrc || thumb.src) !== src) {
					item.msrc = thumb.currentSrc || thumb.src;
				}

				return item;
			});
		}));
	}

	function openGallery(links, index) {
		var pswp = getPswpElement();

		return buildItems(links).then(function (items) {
			var gallery = new PhotoSwipe(pswp, PhotoSwipeUI_Default, items, {
				index: index,
				bgOpacity: 0.95,
				showHideOpacity: true,
				closeOnScroll: false,
				history: false,
				focus: false,
				loop: true,
				shareEl: false,
				fullscreenEl: true,
				zoomEl: true,
				counterEl: true,
				arrowEl: true,
				captionEl: true,
				preloaderEl: true,
				getThumbBoundsFn: function (itemIndex) {
					var thumb = links[itemIndex] ? links[itemIndex].querySelector('img') : null;
					if (!thumb) {
						return undefined;
					}
					var rect = thumb.getBoundingClientRect();
					return {
						x: rect.left + window.pageXOffset,
						y: rect.top + window.pageYOffset,
						w: rect.width
					};
				}
			});

			gallery.init();
			return gallery;
		});
	}

	document.addEventListener('click', function (event) {
		var target = event.target;
		var link = target && target.closest ? target.closest('a.fancybox, a[data-fancybox]') : null;

		if (!link) {
			return;
		}
		if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
			return;
		}
		if (typeof PhotoSwipe === 'undefined' || typeof PhotoSwipeUI_Default === 'undefined') {
			return;
		}

		var links = getGroupLinks(link);
		var index = links.indexOf(link);
		if (index < 0) {
			index = 0;
		}

		event.preventDefault();

		var loader = document.createElement('div');
		loader.className = 'pswp-loader';
		var showTimer = window.setTimeout(function () {
			document.body.appendChild(loader);
		}, 120);

		var removeLoader = function () {
			window.clearTimeout(showTimer);
			if (loader.parentNode) {
				loader.parentNode.removeChild(loader);
			}
		};

		openGallery(links, index).then(removeLoader, removeLoader);
	});
})();
