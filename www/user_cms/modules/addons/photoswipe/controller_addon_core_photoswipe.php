<?php
class controller_addon_core_photoswipe extends addon {

	function action_index() {
		$base = SITE_URL . '/user_cms/modules/addons/photoswipe/source';
		$version = '4.1.3';

		// PhotoSwipe нужен только при клике по галерее: стили и скрипты не должны
		// тормозить первую отрисовку. Выводим их в конце body (шорткод [body_end]),
		// скрипты — с defer (у photoswipe-init.js обработчик клика на document,
		// поэтому порядок после библиотек сохраняется).
		$this->page['head'] = '';
		$this->page['body_end']  = "\t\t<!-- START photoswipe -->\n";
		$this->page['body_end'] .= $this->add_css_file($base . '/photoswipe.css?v=' . $version);
		$this->page['body_end'] .= $this->add_css_file($base . '/photoswipe-init.css?v=' . $version);
		$this->page['body_end'] .= $this->add_css_file($base . '/default-skin/default-skin.css?v=' . $version);
		$this->page['body_end'] .= $this->add_js_defer_file($base . '/photoswipe.min.js?v=' . $version);
		$this->page['body_end'] .= $this->add_js_defer_file($base . '/photoswipe-ui-default.min.js?v=' . $version);
		$this->page['body_end'] .= $this->add_js_defer_file($base . '/photoswipe-init.js?v=' . $version);
		$this->page['body_end'] .= "\t\t<!-- END photoswipe -->\n";
		return $this->page;
	}
}
