<?php 
class helper_breadcrumbs {
	private $data = array();
	
	public function add($name, $href = '/') {
		if(is_array($name) && is_array($href)){
			foreach ($name as $key => $value) {
				$this->add($value, $href[$key]);
			}
		}else{
			$this->data[] = array(
				'name' => $name,
				'href' => $href
			);
		}
	}
	
	public function get_items() {
		return $this->data;
	}

	public function render() {
		return self::render_items($this->data);
	}

	/**
	 * Собирает разметку хлебных крошек из массива элементов.
	 * Поддерживает свой формат (name/href), а также массивы модулей
	 * с ключами name/url (например, blog и news).
	 */
	public static function render_items($items, $name_key = 'name', $href_key = 'href') {
		if (!is_array($items) || !count($items)) {
			return '';
		}

		$items = array_values($items);
		$last = count($items) - 1;
		$html = '<nav aria-label="breadcrumb"><ol class="breadcrumb">';
		foreach ($items as $key => $item) {
			$name = isset($item[$name_key]) ? htmlspecialchars((string) $item[$name_key], ENT_QUOTES, 'UTF-8') : '';
			if ($key < $last) {
				// Канонический ключ — href; для совместимости с модулями,
				// которые исторически используют url, поддерживаем и его.
				$url = '#';
				if (isset($item[$href_key])) {
					$url = $item[$href_key];
				} elseif (isset($item['url'])) {
					$url = $item['url'];
				}
				$href = htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
				$html .= '<li class="breadcrumb-item"><a class="breadcrumb-link" href="' . $href . '">' . $name . '</a></li>';
			} else {
				$html .= '<li class="breadcrumb-item active" aria-current="page"><span class="breadcrumb-link active">' . $name . '</span></li>';
			}
		}
		$html .= '</ol></nav>';
		return $html;
	}

	public function make_breadcrumbs($name, $href = '/'){
		$this->add($name, $href);
		return $this->render();
	}
}
