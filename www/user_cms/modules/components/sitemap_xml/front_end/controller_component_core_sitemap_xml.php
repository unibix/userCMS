<?php

class controller_component_core_sitemap_xml extends component {

	public function action_index() {
		$this->load_model('component', 'sitemap_xml');

		$result = $this->model_component_sitemap_xml->generate();

		if (empty($result['sitemap']['error']) && $result['sitemap']['written']) {
			$this->data['success'] = 'sitemap.xml сгенерирован (' . (int)$result['sitemap']['count'] . ' URL)';
		} else {
			$this->data['error'] = 'sitemap.xml: ' . ($result['sitemap']['error'] ?: 'не записан');
		}

		if ($result['feeds']['file'] !== '') {
			if ($result['feeds']['written']) {
				$this->data['success'] .= '; ' . $result['feeds']['file'] . ' (' . (int)$result['feeds']['count'] . ' фидов)';
			} else {
				$this->data['error'] .= '; ' . $result['feeds']['file'] . ': ' . ($result['feeds']['error'] ?: 'не записан');
			}
		}

		$this->data['robots_updated'] = $result['robots']['updated'];
		if (!$result['robots']['updated'] && $result['robots']['error']) {
			$this->data['error'] .= '; robots.txt: ' . $result['robots']['error'];
		}

		$this->data['page_name'] = 'Генератор sitemap.xml';
		$this->page['title'] = 'sitemap.xml';
		$this->page['keywords'] = 'sitemap';
		$this->page['description'] = 'Генерация sitemap.xml в корень сайта';
		$this->page['html'] = $this->load_view();
		return $this->page;
	}
}