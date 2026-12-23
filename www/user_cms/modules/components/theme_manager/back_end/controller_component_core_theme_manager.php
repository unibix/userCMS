<?php
class controller_component_core_theme_manager extends component
{
	public function action_index() {
		$this->load_helper('theme_shortcodes');
		$theme_name = isset($this->config['site_theme']) ? (string)$this->config['site_theme'] : '';

		// Показываем только текущую тему сайта, остальные темы и их файлы скрыты.
		$theme = $this->model->get_theme($theme_name);
		$this->data['themes'] = array();
		if(!empty($theme)) {
			$this->data['themes'][$theme_name] = $theme;
		}

		$this->data['page_name'] = 'Редактирование тем';
		$this->data['breadcrumbs'] = $this->helper_breadcrumbs->make_breadcrumbs(
			htmlspecialchars($this->data['page_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
			''
		);

		$this->data['button_install'] = SITE_URL . '/admin/' . $this->url['our_component_name'] . '/install';
		$this->data['button_change_theme'] = SITE_URL . '/admin/config';

		$page = array();
		$page['title'] = 'Менеджер тем';
		$page['keywords'] = 'Редактирование тем';
		$page['description'] = 'Редактирование тем';
		$page['html'] = $this->load_view('index');

		return $page;
	}

	public function action_theme() {
		$this->load_helper('theme_shortcodes');
		$theme_name = isset($this->url['actions'][1]) ? rawurldecode($this->url['actions'][1]) : '';
		$current_theme = isset($this->config['site_theme']) ? (string)$this->config['site_theme'] : '';

		// Редактировать файлы других тем нельзя, даже по прямой ссылке.
		if($theme_name === '' || $theme_name !== $current_theme) {
			return $this->theme_error('Редактирование доступно только для текущей темы сайта.');
		}

		$theme = $this->model->get_theme($theme_name);
		if(empty($theme)) {
			return $this->theme_error('Тема не найдена.');
		}

		$folder = isset($this->url['params']['folder']) ? rawurldecode($this->url['params']['folder']) : '';
		$file = isset($this->url['params']['file']) ? rawurldecode($this->url['params']['file']) : '';

		$path = $this->model->get_theme_file_path($theme, $folder, $file);
		if($path === false) {
			return $this->theme_error('Файл темы не найден или недоступен для редактирования.');
		}

		$error = '';
		if(isset($_POST['submit_theme'])) {
			// TODO добавить проверку на наличие необходимых прав
			$content = isset($_POST['theme_content']) && is_string($_POST['theme_content']) ? $_POST['theme_content'] : '';
			if(@file_put_contents($path, $content, LOCK_EX) !== false) {
				$url = SITE_URL . '/admin/' . $this->url['our_component_name'] . '/theme/' . rawurlencode($theme_name);
				if($folder !== '') {
					$url .= '/folder=' . rawurlencode($folder);
				}
				$url .= '/file=' . rawurlencode($file) . '/success=edited';
				$this->redirect($url);
			}
			$error = 'Не удалось сохранить файл. Проверьте права на запись.';
		}

		if($error !== '') {
			$this->data['theme_content'] = isset($_POST['theme_content']) && is_string($_POST['theme_content']) ? $_POST['theme_content'] : '';
		} else {
			$content = @file_get_contents($path);
			$this->data['theme_content'] = ($content === false) ? '' : $content;
		}
		$this->data['error'] = $error;
		$this->data['success'] = ($error === '' && isset($this->url['params']['success']) && $this->url['params']['success'] === 'edited') ? 'Изменения сохранены.' : '';

		// Предупреждаем, если в корневом *.tpl нет обязательных шорткодов.
		$this->data['shortcode_warning'] = '';
		if($error === '' && $folder === '' && strtolower(pathinfo($file, PATHINFO_EXTENSION)) === 'tpl'
			&& function_exists('theme_shortcodes_scan')) {
			$scan = theme_shortcodes_scan($this->data['theme_content']);
			$missing = theme_shortcodes_missing_root($scan);
			$this->data['shortcode_warning'] = theme_shortcodes_warning_html($file, $missing);
		}

		$page_name = 'Редактирование файла ' . $file . '. Тема ' . $theme['name'];
		$this->data['page_name'] = $page_name;
		$this->data['editor_file'] = $file;
		$this->data['breadcrumbs'] = $this->helper_breadcrumbs->make_breadcrumbs(
			htmlspecialchars($page_name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
			''
		);
		$page = array();
		$page['title'] = 'Менеджер тем';
		$page['keywords'] = 'Менеджер тем';
		$page['description'] = 'Менеджер тем';
		$page['html'] = $this->load_view('theme');

		return $page;
	}

	/**
	 * Страница ошибки менеджера тем.
	 */
	private function theme_error($message) {
		$this->data['page_name'] = 'Менеджер тем';

		$page = array();
		$page['title'] = 'Менеджер тем';
		$page['keywords'] = 'Менеджер тем';
		$page['description'] = 'Менеджер тем';
		$page['html'] = '<main id="main" class="main"><h1>' .
			htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
			'</h1><p><a class="button" href="' . SITE_URL . '/admin/' .
			htmlspecialchars($this->url['our_component_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') .
			'">К списку файлов темы</a></p></main>';

		return $page;
	}

	public function action_install() {
		$this->data['errors'] = array();
		$this->data['success'] = array(); 

		if(isset($this->url['params']['success']) && $this->url['params']['success']=='installed') {
			$this->data['success'][] = 'Тема установлена.';
		}
		if(isset($_POST['upload_theme'])) {
			$archive_types = array(
				'application/force-download',
				'application/x-zip-compressed'
			);
			
			if(is_uploaded_file($_FILES['theme']['tmp_name'])) {
				$expansion = explode('.', $_FILES['theme']['name']);
				$expansion = end($expansion);
				if($expansion == 'zip') {
					move_uploaded_file($_FILES['theme']['tmp_name'], ROOT_DIR . '/temp/' .$_FILES['theme']['name']);
					
					$zip = new ZipArchive;
					
					if($zip->open(ROOT_DIR . '/temp/' . $_FILES['theme']['name']) === true) {
						$zip->extractTo(ROOT_DIR . '/themes/');
						$zip->close();
						
						unlink(ROOT_DIR . '/temp/' . $_FILES['theme']['name']);
						
						$this->redirect(SITE_URL . '/admin/' . $this->url['our_component_name'] . '/install/success=installed');
					} else {
						$this->data['errors'][] = 'Не удалось открыть архив';
					}
				} else {
					$this->data['errors'][] = 'Файл должен быть архивом с расширением zip';
				}
			} else {
				$this->data['errors'][] = '';
			}
		}
		$this->data['page_name'] = 'Установка темы';
		$this->data['breadcrumbs'] = $this->helper_breadcrumbs->make_breadcrumbs($this->data['page_name'], '');
		$page['title'] = 'Менеджер тем';
		$page['keywords'] = 'Менеджер тем';
		$page['description'] = 'Менеджер тем';
		$page['html'] = $this->load_view('install');
		
		return $page;
	}
	
	public function action_edit() {
		$theme_name = isset($this->config['site_theme']) ? (string)$this->config['site_theme'] : '';
		$this->redirect(SITE_URL . '/admin/' . $this->url['our_component_name'] . '/theme/' . rawurlencode($theme_name) . '/file=index.tpl');
	}
	
}
