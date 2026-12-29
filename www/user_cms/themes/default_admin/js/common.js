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
						// <div class="btn-group"> visible across tabs.
						Array.prototype.forEach.call(content.children, function (child) {
							if (!child.classList.contains('btn-group') && !child.classList.contains('buttons')) {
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

	/* ---------- Update status (sidebar) ---------- */

	function initUpdateStatus() {
		var box = document.getElementById('sidebar-update');
		if (!box) return;
		var textEl = box.querySelector('[data-update-text]');
		var button = box.querySelector('[data-update-button]');
		if (!textEl || !button) return;

		var statusUrl = box.getAttribute('data-status-url') || '';
		var csrf = box.getAttribute('data-csrf') || '';
		var currentVersion = box.getAttribute('data-current-version') || '';
		var interval = parseInt(box.getAttribute('data-interval'), 10);
		if (!(interval > 0)) interval = 86400;
		var delay = parseInt(box.getAttribute('data-delay'), 10);
		if (!(delay >= 0)) delay = 10000;
		var CACHE_KEY = 'usercms_update_status_v1';
		var retries = 0;

		function readCache() {
			try {
				var raw = window.localStorage.getItem(CACHE_KEY);
				if (!raw) return null;
				var data = JSON.parse(raw);
				if (!data || typeof data.ts !== 'number' || !data.payload) return null;
				return data;
			} catch (e) {
				return null;
			}
		}

		function saveCache(payload) {
			try {
				window.localStorage.setItem(CACHE_KEY, JSON.stringify({
					ts: Date.now(),
					page_version: currentVersion,
					payload: payload
				}));
			} catch (e) {}
		}

		function render(payload) {
			box.hidden = false;
			box.classList.remove('is-available', 'is-error', 'is-checking');
			var checked = payload.checked_at ? 'Проверено: ' + payload.checked_at : '';
			box.title = checked;
			if (payload.checking) {
				box.classList.add('is-checking');
				textEl.textContent = 'Проверка обновлений…';
				button.hidden = true;
				return;
			}
			if (payload.available && payload.latest_version) {
				box.classList.add('is-available');
				textEl.textContent = 'Есть новая версия ' + payload.latest_version;
				button.hidden = false;
				if (payload.url) button.setAttribute('href', payload.url);
				box.title = checked || 'Доступно обновление';
			} else if (payload.error) {
				box.classList.add('is-error');
				textEl.textContent = 'Не удалось проверить обновления';
				button.hidden = true;
				box.title = payload.error;
			} else {
				textEl.textContent = 'У вас последняя версия';
				button.hidden = true;
			}
		}

		function requestStatus() {
			render({ checking: true });
			fetch(statusUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					'Accept': 'application/json',
					'X-Requested-With': 'XMLHttpRequest'
				},
				body: 'csrf_token=' + encodeURIComponent(csrf)
			}).then(function (response) {
				return response.json().catch(function () {
					return { ok: false, error: 'HTTP ' + response.status };
				});
			}).then(function (data) {
				if (!data || !data.ok) {
					throw new Error((data && data.error) || 'Не удалось проверить обновления');
				}
				if (data.checking) {
					render(data);
					if (retries < 3) {
						retries++;
						window.setTimeout(requestStatus, 15000);
					}
					return;
				}
				saveCache(data);
				render(data);
			}).catch(function (err) {
				var message = err && err.message ? err.message : 'Ошибка запроса';
				var payload = { ok: false, error: message, checking: false };
				saveCache(payload);
				render(payload);
			});
		}

		function start() {
			var cache = readCache();
			if (cache && cache.page_version === currentVersion
				&& (Date.now() - cache.ts) < interval * 1000
				&& cache.payload && !cache.payload.checking) {
				render(cache.payload);
				return;
			}
			requestStatus();
		}

		var schedule = function () {
			window.setTimeout(start, delay);
		};

		if (document.readyState === 'complete') {
			schedule();
		} else {
			window.addEventListener('load', schedule);
		}
	}

	ready(function () {
		initTabs();
		initSidebar();
		initSubmenus();
		initConfirm();
		initUpdateStatus();
	});
})();
