<?php
/*
 * Плагин «FAQ».
 *
 * Шорткод: {plugin:faq=0}       — FAQ текущей страницы (аккордеон)
 *          {plugin:faq=77}      — FAQ страницы main.id = 77
 *          {plugin:faq=0|list}  — текущая страница, формат списка
 *          {plugin:faq=77|list} — страница main.id = 77, формат списка
 *
 * Данные хранятся в pages.faq (JSON), формат и подготовку к выводу
 * выполняет helper_faq.
 */
class controller_plugin_core_faq extends plugin {

	function action_index($plugin) {
		$this->load_helper('faq');
		if (!class_exists('helper_faq')) {
			return $this->page;
		}

		$param = trim((string)$this->run_params);
		$parts = explode('|', $param, 2);
		$target_param = isset($parts[0]) ? trim($parts[0]) : '';
		$format = isset($parts[1]) ? helper_faq::normalize_format($parts[1]) : 'accordion';

		$target_id = preg_match('/^\d+$/', $target_param) ? (int)$target_param : 0;
		$current_id = (int)self::get_global_data('page_id');
		if ($target_id <= 0) {
			$target_id = $current_id;
		}
		if ($target_id <= 0) {
			return $this->page;
		}

		$row = $this->dbh->row(
			'SELECT m.id, m.name, m.parent_id, m.url, p.faq
			 FROM main m
			 LEFT JOIN pages p ON p.main_id = m.id
			 WHERE m.id = ' . (int)$target_id . ' LIMIT 1'
		);
		if (!is_array($row)) {
			return $this->page;
		}
		$raw_faq = isset($row['faq']) ? (string)$row['faq'] : '';
		if (trim($raw_faq) === '' || trim($raw_faq) === '[]') {
			return $this->page;
		}
		$items = helper_faq::valid(helper_faq::decode($raw_faq));
		if (!count($items)) {
			return $this->page;
		}

		static $instance = 0;
		$instance++;
		$dom_id = $instance === 1 ? 'geoFaq' : 'geoFaq-' . $instance;

		$current_row = $row;
		if ($current_id > 0 && $current_id !== $target_id) {
			$found = $this->dbh->row(
				'SELECT m.id, m.name, m.parent_id, m.url
				 FROM main m WHERE m.id = ' . (int)$current_id . ' LIMIT 1'
			);
			if (is_array($found)) {
				$current_row = $found;
			}
		}
		$page_url = $this->page_absolute_url($current_row);
		$page_name = isset($current_row['name']) ? trim((string)$current_row['name']) : '';
		$heading = 'Частые вопросы';
		$schema_name = $page_name !== '' ? $page_name . ' — ' . $heading : $heading;

		$view = $format === 'list' ? 'faq_list' : 'faq_accordion';
		$this->data = array(
			'items' => $items,
			'dom_id' => $dom_id,
			'heading' => $heading,
			'format' => $format,
			'page_name' => $page_name,
			'page_url' => $page_url,
		);
		$this->page['html'] = $this->load_view($view);

		$schema = helper_faq::build_schema($items, $page_url, $schema_name);
		if ($schema) {
			$this->page['json_ld'] = array($schema);
		}

		static $style_added = false;
		if (!$style_added) {
			if (file_exists($this->view_dir . '/style.css')) {
				$style_url = SITE_URL . '/modules/plugins/faq/views/style.css';
			} else {
				$style_url = SITE_URL . '/user_cms/modules/plugins/faq/views/style.css';
			}
			$this->page['head'] = $this->add_css_file($style_url);
			$style_added = true;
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
