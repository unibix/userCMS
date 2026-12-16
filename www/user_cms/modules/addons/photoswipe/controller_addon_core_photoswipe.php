<?php
class controller_addon_core_photoswipe extends addon {

	function action_index() {
		$base = SITE_URL . '/user_cms/modules/addons/photoswipe/source';
		$version = '4.1.3';

		$this->page['head']  = "\t\t<!-- START photoswipe -->\n";
		$this->page['head'] .= $this->add_css_file($base . '/photoswipe.css?v=' . $version);
		$this->page['head'] .= $this->add_css_file($base . '/photoswipe-init.css?v=' . $version);
		$this->page['head'] .= $this->add_css_file($base . '/default-skin/default-skin.css?v=' . $version);
		$this->page['head'] .= $this->add_js_file($base . '/photoswipe.min.js?v=' . $version);
		$this->page['head'] .= $this->add_js_file($base . '/photoswipe-ui-default.min.js?v=' . $version);
		$this->page['head'] .= $this->add_js_file($base . '/photoswipe-init.js?v=' . $version);
		$this->page['head'] .= "\t\t<!-- END photoswipe -->\n";
		return $this->page;
	}
}
