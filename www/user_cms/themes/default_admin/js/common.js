/*
 * UserCMS admin theme common script.
 * No jQuery / Bootstrap dependencies.
 */
(function () {
	'use strict';

	/* ---------- Cookies (legacy API) ---------- */

	// возвращает cookie если есть или undefined
	function getCookie(name) {
		var matches = document.cookie.match(new RegExp(
			'(?:^|; )' + name.replace(/([.$?*|{}()[\]\\/+^])/g, '\\$1') + '=([^;]*)'
		));
		return matches ? decodeURIComponent(matches[1]) : undefined;
	}

	// устанавливает cookie
	function setCookie(name, value, props) {
		props = props || {};
		var exp = props.expires;
		if (typeof exp === 'number' && exp) {
			var d = new Date();
			d.setTime(d.getTime() + exp * 1000);
			exp = props.expires = d;
		}
		if (exp && exp.toUTCString) {
			props.expires = exp.toUTCString();
		}

		value = encodeURIComponent(value);
		var updatedCookie = name + '=' + value;
		for (var propName in props) {
			if (!Object.prototype.hasOwnProperty.call(props, propName)) continue;
			updatedCookie += '; ' + propName;
			var propValue = props[propName];
			if (propValue !== true) {
				updatedCookie += '=' + propValue;
			}
		}
		document.cookie = updatedCookie;
	}

	// удаляет cookie
	function deleteCookie(name) {
		setCookie(name, null, { expires: -1 });
	}

	window.getCookie = getCookie;
	window.setCookie = setCookie;
	window.deleteCookie = deleteCookie;

	/* ---------- Loading overlay ---------- */

	function startLoading() {
		if (document.querySelector('.loading')) return;
		var overlay = document.createElement('div');
		overlay.className = 'loading';
		overlay.setAttribute('role', 'status');
		overlay.setAttribute('aria-label', 'Загрузка');
		overlay.innerHTML = '<span class="loading-spinner" aria-hidden="true"></span>';
		document.body.appendChild(overlay);
	}

	function endLoading() {
		document.querySelectorAll('.loading').forEach(function (node) {
			node.remove();
		});
	}

	/* ---------- Checkboxes ---------- */

	function checkAll(selector) {
		document.querySelectorAll(selector + ' input[type="checkbox"]:not(:disabled)').forEach(function (cb) {
			cb.checked = true;
		});
		return false;
	}

	function uncheckAll(selector) {
		document.querySelectorAll(selector + ' input[type="checkbox"]:not(:disabled)').forEach(function (cb) {
			cb.checked = false;
		});
		return false;
	}

	function confirmDelete() {
		return window.confirm('Вы уверены?');
	}

	window.startLoading = startLoading;
	window.endLoading = endLoading;
	window.checkAll = checkAll;
	window.uncheckAll = uncheckAll;
	window.confirmDelete = confirmDelete;

	/* ---------- DOM ready ---------- */

	function ready(fn) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fn);
		} else {
			fn();
		}
	}

	/* ---------- Tabs ---------- */

	function initTabs() {
		var tabsContainers = document.querySelectorAll('.tabs');
		tabsContainers.forEach(function (tabs) {
			if (tabs.dataset.tabsReady === '1') return;
			tabs.dataset.tabsReady = '1';
			var links = tabs.querySelectorAll('a');
			links.forEach(function (link) {
				link.addEventListener('click', function (event) {
					var href = link.getAttribute('href') || '';
					var target = null;
					if (href.charAt(0) === '#' && href.length > 1) {
						target = document.getElementById(href.slice(1));
					} else {
						// Legacy markup uses classes like "tab_main" without href.
						var tabClass = Array.prototype.find.call(link.classList, function (name) {
							return name.indexOf('tab_') === 0;
						});
						if (tabClass) target = document.getElementById(tabClass);
					}
					if (!target) return;

					event.preventDefault();

					links.forEach(function (other) {
						other.classList.toggle('active', other === link);
					});

					var content = document.getElementById('tabs_content');
					if (content) {
						// Hide only tab panes; keep shared form actions such as
						// <p class="buttons"> / <div class="buttons"> visible across tabs.
						Array.prototype.forEach.call(content.children, function (child) {
							if (!child.classList.contains('buttons')) {
								child.style.display = 'none';
							}
						});
						target.style.display = 'block';
					}
				});
			});
		});
	}

	/* ---------- Sidebar ---------- */

	function initSidebar() {
		var body = document.body;
		var toggle = document.querySelector('[data-sidebar-toggle]');
		var overlay = document.querySelector('[data-sidebar-close]');

		function setOpen(open) {
			body.classList.toggle('sidebar-open', open);
			if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		}

		if (toggle) {
			toggle.addEventListener('click', function () {
				setOpen(!body.classList.contains('sidebar-open'));
			});
		}
		if (overlay) {
			overlay.addEventListener('click', function () {
				setOpen(false);
			});
		}
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && body.classList.contains('sidebar-open')) {
				setOpen(false);
			}
		});
	}

	/* ---------- Submenu toggles ---------- */

	function initSubmenus() {
		document.querySelectorAll('#aside .has-children > a, #aside li.has-children > a').forEach(function (link) {
			var li = link.parentElement;
			var parent = li.parentElement;
			var linkHref = link.getAttribute('href');
			var hasRealHref = linkHref && linkHref !== '#' && linkHref !== '';

			if (hasRealHref) {
				// Let real links navigate; submenu toggling is only for placeholder parents.
				return;
			}
			link.setAttribute('role', 'button');
			link.setAttribute('aria-expanded', 'false');
			link.addEventListener('click', function (event) {
				event.preventDefault();
				var open = li.classList.toggle('is-open');
				link.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		});
	}

	/* ---------- Confirm buttons ---------- */

	function initConfirm() {
		document.addEventListener('click', function (event) {
			var target = event.target instanceof Element ? event.target.closest('.confirmButton') : null;
			if (!target) return;
			if (!confirmDelete()) {
				event.preventDefault();
				event.stopPropagation();
			}
		});
	}

	ready(function () {
		initTabs();
		initSidebar();
		initSubmenus();
		initConfirm();
	});
})();
