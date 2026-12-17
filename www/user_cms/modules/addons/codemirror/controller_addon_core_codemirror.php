<?php


class controller_addon_core_codemirror extends addon  {

	public function action_index() {

		$base = SITE_URL . '/user_cms/modules/addons/codemirror/source';
		$version = '5.65.21';

		// Редактор кода нужен только на страницах, где есть поле .code_editor.
		// В [body_end] выводится небольшой загрузчик: он проверяет наличие
		// редакторов и только тогда подключает локальные стили и скрипты.
		$this->page['head'] = '';

		$config = array(
			'base' => $base,
			'version' => $version,
			'css' => array(
				'/lib/codemirror.css',
				'/theme/blackboard.css',
			),
			'js' => array(
				'/lib/codemirror.min.js',
				'/mode/xml/xml.js',
				'/mode/javascript/javascript.js',
				'/mode/css/css.js',
				'/mode/clike/clike.js',
				'/mode/htmlmixed/htmlmixed.js',
				'/mode/php/php.js',
			),
		);

		$script = <<<'JS'
(function (config) {
	function hasEditor() {
		return document.querySelectorAll('.code_editor').length > 0;
	}

	function assetUrl(path) {
		return config.base + path + '?v=' + encodeURIComponent(config.version);
	}

	function loadCss(href) {
		var link = document.createElement('link');
		link.rel = 'stylesheet';
		link.type = 'text/css';
		link.href = href;
		document.head.appendChild(link);
	}

	function loadScript(src, done) {
		var script = document.createElement('script');
		script.src = src;
		script.onload = done;
		script.onerror = function () {
			if (window.console && console.error) {
				console.error('CodeMirror: failed to load ' + src);
			}
		};
		document.body.appendChild(script);
	}

	function modeFor(area) {
		var mode = area.getAttribute('data-mode');
		if (mode) {
			return mode;
		}
		var file = area.getAttribute('data-file') || '';
		var ext = file.indexOf('.') !== -1 ? file.split('.').pop().toLowerCase() : '';
		switch (ext) {
			case 'php':
			case 'phtml':
			case 'inc':
			case 'tpl':
				return 'application/x-httpd-php';
			case 'html':
			case 'htm':
				return 'htmlmixed';
			case 'css':
				return 'css';
			case 'js':
				return 'javascript';
			case 'json':
				return 'application/json';
			case 'xml':
			case 'svg':
				return 'xml';
			default:
				return 'text/plain';
		}
	}

	function initEditors() {
		if (typeof CodeMirror === 'undefined') {
			return;
		}
		var areas = document.querySelectorAll('.code_editor');
		for (var i = 0; i < areas.length; i++) {
			(function (area) {
				var options = {
					mode: modeFor(area),
					theme: 'blackboard',
					lineNumbers: true
				};
				var minHeight = parseInt(window.getComputedStyle(area).minHeight, 10);
				if (minHeight > 0) {
					options.height = minHeight + 'px';
				}
				CodeMirror.fromTextArea(area, options);
			})(areas[i]);
		}
	}

	function start() {
		if (!hasEditor()) {
			return;
		}
		for (var i = 0; i < config.css.length; i++) {
			loadCss(assetUrl(config.css[i]));
		}
		var scripts = config.js;
		var next = 0;
		(function loadNext() {
			if (next >= scripts.length) {
				initEditors();
				return;
			}
			var src = assetUrl(scripts[next]);
			next++;
			loadScript(src, loadNext);
		})();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})(
JS;
		$script .= json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ');';

		$this->page['body_end']  = "\t\t<!-- START codemirror -->\n";
		$this->page['body_end'] .= $this->add_js($script);
		$this->page['body_end'] .= "\t\t<!-- END codemirror -->\n";
		return $this->page;
	}

}
