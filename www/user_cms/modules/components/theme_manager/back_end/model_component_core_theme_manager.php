<?php

class model_component_core_theme_manager extends model
{
	private $file_extensions = array('js', 'css', 'tpl');

	public function get_themes($core = false) {
		if($core) {
			$path = ROOT_DIR . '/user_cms/themes';
		} else {
			$path = ROOT_DIR . '/themes';
		}

		if(!is_dir($path) || !is_readable($path)) {
			return array();
		}

		$themes = array();
		$themes_dir = @scandir($path);

		if($themes_dir === false) {
			return array();
		}

		foreach($themes_dir as $theme_name) {
			if($theme_name == '.' || $theme_name == '..' || !is_dir($path . '/' . $theme_name)) {
				continue;
			}

			$theme = $this->scan_theme($theme_name, $path . '/' . $theme_name, $core);
			if(!empty($theme)) {
				$themes[$theme_name] = $theme;
			}
		}

		if($core) {
			return $themes;
		}

		// Ядровая тема имеет приоритет над локальной с тем же названием.
		return $this->get_themes(true) + $themes;
	}

	/**
	 * Возвращает описание одной темы.
	 * Остальные темы при этом не сканируются.
	 */
	public function get_theme($theme_name) {
		$theme_name = (string)$theme_name;

		if($theme_name === '' || $this->has_forbidden_chars($theme_name)) {
			return array();
		}

		$core_dir = ROOT_DIR . '/user_cms/themes/' . $theme_name;
		$local_dir = ROOT_DIR . '/themes/' . $theme_name;

		if(is_dir($core_dir)) {
			return $this->scan_theme($theme_name, $core_dir, true);
		}

		if(is_dir($local_dir)) {
			return $this->scan_theme($theme_name, $local_dir, false);
		}

		return array();
	}

	private function scan_theme($theme_name, $theme_dir, $is_core) {
		$theme = array(
			'name' => $theme_name,
			'files' => array(),
			'folders' => array(),
			'shortcodes' => array(),
			'is_core_theme' => (bool)$is_core
		);

		$items = @scandir($theme_dir);
		if($items === false) {
			return array();
		}

		foreach($items as $item) {
			if($item == '.' || $item == '..') {
				continue;
			}

			$item_path = $theme_dir . '/' . $item;

			if(is_dir($item_path)) {
				$theme['folders'][$item] = array();
			} elseif(is_file($item_path) && $this->is_editable_file($item)) {
				$theme['files'][] = $item;
				if($this->is_tpl_file($item)) {
					$theme['shortcodes'][$item] = $this->scan_tpl_shortcodes($item_path);
				}
			}
		}

		// проходим по вложенным папкам
		foreach($theme['folders'] as $folder => $value) {
			$folder_path = $theme_dir . '/' . $folder;

			if(!is_readable($folder_path)) {
				continue;
			}

			$subfolders = @scandir($folder_path);
			if($subfolders === false) {
				continue;
			}

			foreach($subfolders as $subitem) {
				if($subitem == '.' || $subitem == '..') {
					continue;
				}

				$subitem_path = $folder_path . '/' . $subitem;
				if(is_file($subitem_path) && $this->is_editable_file($subitem)) {
					$theme['folders'][$folder][] = $subitem;
					if($this->is_tpl_file($subitem)) {
						$theme['shortcodes'][$folder . '/' . $subitem] = $this->scan_tpl_shortcodes($subitem_path);
					}
				}
			}
		}

		return $theme;
	}

	/**
	 * Возвращает реальный путь к файлу темы или false,
	 * если файл не существует, не разрешён или выходит за пределы темы.
	 */
	public function get_theme_file_path($theme, $folder = '', $file = '') {
		if(!is_array($theme) || empty($theme['name']) || $this->has_forbidden_chars((string)$theme['name'])) {
			return false;
		}

		$base_dir = !empty($theme['is_core_theme']) ? ROOT_DIR . '/user_cms/themes' : ROOT_DIR . '/themes';
		$theme_dir = realpath($base_dir . '/' . $theme['name']);

		if($theme_dir === false || !is_dir($theme_dir)) {
			return false;
		}

		$folder = (string)$folder;
		$file = (string)$file;

		if($file === '' || $this->has_forbidden_chars($file) || !$this->is_editable_file($file)) {
			return false;
		}
		if($folder !== '' && $this->has_forbidden_chars($folder)) {
			return false;
		}

		$path = $theme_dir . DIRECTORY_SEPARATOR
			. ($folder !== '' ? $folder . DIRECTORY_SEPARATOR : '')
			. $file;
		$real_path = realpath($path);

		if($real_path === false || !is_file($real_path)) {
			return false;
		}

		$theme_prefix = rtrim($theme_dir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
		if(strpos($real_path, $theme_prefix) !== 0) {
			return false;
		}

		return $real_path;
	}

	private function is_editable_file($file_name) {
		$extension = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
		return in_array($extension, $this->file_extensions, true);
	}

	private function is_tpl_file($file_name) {
		return strtolower(pathinfo($file_name, PATHINFO_EXTENSION)) === 'tpl';
	}

	/**
	 * Разбирает *.tpl на предмет шорткодов [head], [body_end], [component], [block=...].
	 */
	private function scan_tpl_shortcodes($path) {
		$this->load_shortcodes_helper();

		if(!function_exists('theme_shortcodes_scan')) {
			return array('head' => false, 'body_end' => false, 'component' => false, 'blocks' => array());
		}

		$content = @file_get_contents($path);
		return theme_shortcodes_scan($content === false ? '' : $content);
	}

	private function load_shortcodes_helper() {
		if(function_exists('theme_shortcodes_scan')) {
			return;
		}

		$paths = array(
			ROOT_DIR . '/modules/helpers/helper_theme_shortcodes.php',
			ROOT_DIR . '/user_cms/modules/helpers/helper_theme_shortcodes.php',
		);
		foreach($paths as $helper_path) {
			if(file_exists($helper_path)) {
				require_once($helper_path);
				return;
			}
		}
	}

	private function has_forbidden_chars($name) {
		if($name === '.' || $name === '..') {
			return true;
		}
		if(strpos($name, '/') !== false || strpos($name, '\\') !== false || strpos($name, "\0") !== false) {
			return true;
		}
		return false;
	}

	public function edit_theme($path, $filename) {

	}

}
