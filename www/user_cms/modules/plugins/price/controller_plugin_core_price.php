<?php
/*
 * Плагин «Прайс-лист».
 *
 * Шорткод: {plugin:price=0}  — прайс текущей страницы
 *          {plugin:price=77} — прайс страницы main.id = 77
 *
 * Данные хранятся в pages.price (JSON), формат и подготовку к выводу
 * выполняет helper_price.
 */
class controller_plugin_core_price extends plugin {

	function action_index($plugin) {
		$this->load_helper('price');

		$target_id = 0;
		$param = trim((string)$this->run_params);
		if ($param !== '' && preg_match('/^\d+$/', $param)) {
			$target_id = (int)$param;
		}
		if ($target_id <= 0) {
			$target_id = (int)self::get_global_data('page_id');
		}
		if ($target_id <= 0) {
			return $this->page;
		}

		$row = $this->dbh->row(
			'SELECT m.id, m.name, m.parent_id, m.url, p.price
			 FROM main m
			 LEFT JOIN pages p ON p.main_id = m.id
			 WHERE m.id = ' . (int)$target_id . ' LIMIT 1'
		);
		if (!is_array($row)) {
			return $this->page;
		}
		$raw_price = isset($row['price']) ? (string)$row['price'] : '';
		if (trim($raw_price) === '') {
			return $this->page;
		}

		$page_name = isset($row['name']) ? (string)$row['name'] : '';
		$page_url = $this->page_absolute_url($row);
		$prepared = helper_price::prepare($raw_price, $page_name, $page_url);
		if (!empty($prepared['empty'])) {
			return $this->page;
		}

		if (file_exists($this->view_dir . '/style.css')) {
			$style_url = SITE_URL . '/modules/plugins/price/views/style.css';
		} else {
			$style_url = SITE_URL . '/user_cms/modules/plugins/price/views/style.css';
		}
		$this->page['head'] = $this->add_css_file($style_url);

		$this->data = $prepared;
		$this->page['html'] = $this->load_view('price');

		$schema = helper_price::build_schema($prepared);
		if ($schema) {
			$this->page['json_ld'] = array($schema);
		}

		return $this->page;
	}

	/**
	 * Абсолютный URL страницы: собирает слаги родителей (home = «/»).
	 */
	private function page_absolute_url($row) {
		$segments = array();
		$cursor = $row;
		$guard = 0;
		while (is_array($cursor) && $guard++ < 64) {
			$slug = isset($cursor['url']) ? trim((string)$cursor['url']) : '';
			$slug = trim($slug, '/');
			if ($slug !== '' && $slug !== '.') {
				$segments[] = $slug;
			}
			$parent_id = isset($cursor['parent_id']) ? (int)$cursor['parent_id'] : 0;
			if ($parent_id <= 0) {
				break;
			}
			$cursor = $this->dbh->row(
				'SELECT id, parent_id, url FROM main WHERE id = ' . $parent_id . ' LIMIT 1'
			);
		}

		$segments = array_reverse($segments);
		$path = '/' . implode('/', $segments);
		if ($path === '/') {
			return rtrim(SITE_URL, '/') . '/';
		}
		return rtrim(SITE_URL, '/') . $path;
	}
}
