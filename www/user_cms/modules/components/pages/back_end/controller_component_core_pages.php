<?php 
/**
* класс текстовых страниц
*/
class controller_component_core_pages extends component {
	
	// вывод страниц и списка активированных компонентов
	public function action_index() {		
		$this->data['success'] = '';
		$this->data['errors'] = array();
		if (isset($this->url['params']['success'])) {
			if ($this->url['params']['success']=='deleted') {
				$this->data['success'] = 'Страница удалена';
			}
		}
		if (isset($this->url['params']['error'])) {
			if ($this->url['params']['error'] == 'del_main') {
				$this->data['errors'][] = 'Удаление главной страницы запрещено';
			}
		}
	
		$params = array('sort' => 'm.date_edit DESC, m.date_add DESC', 'children_count' => true);
		
		$this->data['main_page'] = $this->model->get_page(1);
		$this->data['main_page']['name'] = 'Главная';
		$this->data['pages_list'] = $this->model->get_pages_by_parent_id(0, $params);
		
		foreach($this->data['pages_list'] as $key => $page) {
			$this->data['pages_list'][$key]['full_url'] = $this->model->get_page_url($page['id']);
		}
		
		$this->load_model('component', 'components_manager');
		
		$this->data['components'] = $this->model_component_components_manager->get_activated_components();
		
		$this->data['page_name'] = 'Страницы сайта';
		$this->page['title'] = 'Страницы сайта';
		$this->page['keywords'] = 'Страницы сайта';
		$this->page['description'] = 'Страницы сайта';
		$this->page['html'] = $this->load_view();
		return $this->page;
	}
	
	public function action_edit() {
		$this->data['errors'] = array();
		$this->data['success'] = array();
		$this->data['notices'] = array();
		
		$this->load_helper('usercms');
		
		if (!isset($this->url['actions'][1])) {
			$this->redirect(SITE_URL . '/admin');
		}
		
		$this->data['id'] = (int)$this->url['actions'][1];
		
		if (isset($this->url['params']['success']) && $this->url['params']['success'] == 'edited') {
			$this->data['success'][] = 'Изменения сохранены';
			$url = $this->model->get_page_url($this->data['id']);
			$this->data['success'][] = '<a class="btn btn-secondary" href="' . SITE_URL . $url . '" target="_blank" rel="noopener">Просмотреть страницу</a>';
		}
		if (isset($this->url['params']['changed_url'])) {
			$this->data['notices'][] = 'Такой адрес страницы уже есть, URL был изменен: ' . $this->url['params']['changed_url'];
		}
		
		$result = $this->model->get_page($this->data['id']);
		$schema_row = $this->model->get_page_schema($this->data['id']);
		$this->data['schema_type'] = isset($_POST['page_schema_type']) ? trim((string)$_POST['page_schema_type']) : (isset($schema_row['schema_type']) ? (string)$schema_row['schema_type'] : '');
		$this->data['schema_data'] = isset($_POST['page_schema_data']) ? trim((string)$_POST['page_schema_data']) : (isset($schema_row['data']) ? (string)$schema_row['data'] : '');
		foreach (array('main_image', 'preview_image') as $image_field) {
			$this->data[$image_field] = isset($result[$image_field]) ? (string)$result[$image_field] : '';
		}
		foreach (array('main_image_alt', 'preview_image_alt') as $image_field) {
			$this->data[$image_field] = isset($_POST[$image_field]) ? trim((string)$_POST[$image_field]) : (isset($result[$image_field]) ? (string)$result[$image_field] : '');
		}
		$this->validate_schema_data();
		$this->process_price_data(isset($result['price']) ? $result['price'] : '');
		$this->process_faq_data(isset($result['faq']) ? $result['faq'] : '');
		if (isset($_POST['page_name'])) {
			$this->data['name'] = $_POST['page_name'];
			if (empty($this->data['name'])) {
				$this->data['errors'][] = 'Не указан заголовок страницы';
			}
		} else {
			$this->data['name'] = $result['name'];
		}
		
		if (isset($_POST['page_text'])) {
			$this->data['text'] = $this->helper_usercms->textarea_replace_back($_POST['page_text']);
		} else {
			$this->data['text'] = $this->helper_usercms->textarea_replace($result['text']);
		}
				
		if (isset($_POST['page_title'])) {
			$this->data['title'] = $_POST['page_title'];
		} else {
			$this->data['title'] = $result['title'];
		}
						
		if (isset($_POST['page_keywords'])) {
			$this->data['keywords'] = $_POST['page_keywords'];
		} else {
			$this->data['keywords'] = $result['keywords'];
		}
								
		if (isset($_POST['page_description'])) {
			$this->data['description'] = $_POST['page_description'];
		} else {
			$this->data['description'] = $result['description'];
		}
										
		if (isset($_POST['page_url']) && $this->data['id'] !== 1) {
			$_POST['page_url'] = str_replace('/', '', $_POST['page_url']);
			if (!empty($_POST['page_url'])) {
				$this->data['url'] = $this->str2url($_POST['page_url']);
				if ($this->model->url_exists($this->data['url'], $this->data['id'])) {
					$this->data['url'] = $this->model->url_modify($this->data['url'], $this->data['id']);
					$this->data['notices']['changed_url'] = 'Такой адрес страницы уже есть, URL был изменен: ' . $this->data['url'];
				}
			} else {
				$this->data['url'] = $this->str2url($this->data['name']);
				if ($this->model->url_exists($this->data['url'], $this->data['id'])) {
					$this->data['url'] = $this->model->url_modify($this->data['url'], $this->data['id']);
					$this->data['notices']['changed_url'] = 'Такой адрес страницы уже есть, URL был изменен: ' . $this->data['url'];
				}
			}
		} else {
			$this->data['url'] = $result['url'];
		}
		
		if (isset($_POST['page_view'])) {
			$this->data['page_view'] = $_POST['page_view'];
		} else {
			$this->data['page_view'] = !empty($result['view']) ? $result['view'] : 'index';
		}
				
		if (isset($_POST['theme_view'])) {
			$this->data['theme_view'] = $_POST['theme_view'];
		} else {
			$this->data['theme_view'] = !empty($result['theme_view']) ? $result['theme_view'] : 'index';
		}
		
		if (isset($_POST['page_parent_id'])) {
			$this->data['parent_id'] = $_POST['page_parent_id'];
		} else {
			$this->data['parent_id'] = $result['parent_id'];
		}
		
		if ((isset($_POST['edit']) || isset($_POST['edit_exit'])) && !$this->data['errors']) {
			$this->process_page_images();
		}

		if (isset($_POST['edit']) && !$this->data['errors']) {
			$this->model->edit_page($this->data);
			$this->model->save_page_schema($this->data['id'], $this->data['schema_type'], $this->data['schema_data']);
			$redirect = SITE_URL . '/admin/pages/edit/' . $this->data['id'] . '/success=edited';
			if (isset($this->data['notices']['changed_url'])) {
				$redirect .= '/changed_url=' . $this->data['url'];
			}
			$this->redirect($redirect);
			
		} elseif (isset($_POST['edit_exit']) && !$this->data['errors']) {
			$this->model->edit_page($this->data);
			$this->model->save_page_schema($this->data['id'], $this->data['schema_type'], $this->data['schema_data']);
			$this->redirect(SITE_URL . '/admin/pages');
		}
		
		if ($this->data['id'] !== 1) {
			$this->data['url'] = '/' . $this->data['url'];
		}
		
		$this->data['page_views'] = $this->get_page_views();
		$this->data['theme_views'] = $this->get_theme_views();
		$this->data['page_view_outputs_text'] = $this->view_outputs_text($this->data['page_view']);
		$this->data['view_text_map'] = $this->get_view_text_map($this->data['page_views']);
		
		$categories = $this->model->get_pages(0, array( 'type' => 'tree', 'sort' => 'm.name ASC' ));
		$this->data['categories_options'] = $this->build_categories_options($categories, array(1, $this->data['id']), '', $this->data['parent_id']);
		
		$this->data['page_name'] = 'Редактирование страницы';
		
		$this->page['title'] = 'Редактирование страницы';
		$this->page['keywords'] = 'Редактирование страницы';
		$this->page['description'] = 'Редактирование страницы';
		$this->page['html'] = $this->load_view('edit');
		return $this->page;
	}
	// добавление страницы или активация компонента
	public function action_add() {
		$this->data['errors'] = array();
		$this->data['success'] = array();
		$this->data['notices'] = array();
		
		if (isset($this->url['params']['success']) && $this->url['params']['success'] == 'added') {
			if (isset($this->url['params']['page'])) {
				$page = $this->model->get_page($this->url['params']['page']);
			} else {
				$page = array('name'=>'');
			}
			
			$page = $this->model->get_page($this->url['params']['page']);
			$this->data['success'][] = 'Страница ' . $page['name'] . ' добавлена.';
			
			if ($page['name']) {
				$url = $this->model->get_page_url($this->url['params']['page']);
				$this->data['success'][] = '<div class="btn-group"><a class="btn btn-secondary" href="' . SITE_URL . $url . '" target="_blank" rel="noopener">Просмотр</a><a class="btn btn-secondary" href="' . SITE_URL . '/admin/pages/edit/' . $page['id'] . '">Редактировать</a></div>';
			}
		}
		
		if (isset($this->url['params']['changed_url'])) {
			$this->data['notices'][] = 'Такой адрес страницы уже есть, URL был изменен: ' . $this->url['params']['changed_url'];
		}
		$this->data['schema_type'] = isset($_POST['page_schema_type']) ? trim((string)$_POST['page_schema_type']) : '';
		$this->data['schema_data'] = isset($_POST['page_schema_data']) ? trim((string)$_POST['page_schema_data']) : '';
		foreach (array('main_image', 'preview_image') as $image_field) {
			$this->data[$image_field] = '';
		}
		foreach (array('main_image_alt', 'preview_image_alt') as $image_field) {
			$this->data[$image_field] = isset($_POST[$image_field]) ? trim((string)$_POST[$image_field]) : '';
		}
		$this->validate_schema_data();
		$this->process_price_data('');
		$this->process_faq_data('');
		if (isset($_POST['page_name'])) {
			$this->data['name'] = $_POST['page_name'];
			if (empty($this->data['name'])) {
				$this->data['errors'][] = 'Не указан заголовок страницы';
			}
		} else {
			$this->data['name'] = '';
		}
		
		if (isset($_POST['page_text'])) {
			$this->data['text'] = $_POST['page_text'];
		} else {
			$this->data['text'] = '';
		}
				
		if (isset($_POST['page_title']) && !empty($_POST['page_title'])) {
			$this->data['title'] = $_POST['page_title'];
		} else {
			$this->data['title'] = $this->data['name'];
		}
						
		if (isset($_POST['page_keywords']) && !empty($_POST['page_keywords'])) {
			$this->data['keywords'] = $_POST['page_keywords'];
		} else {
			$this->data['keywords'] = $this->data['name'];
		}
								
		if (isset($_POST['page_description']) && !empty($_POST['page_description'])) {
			$this->data['description'] = $_POST['page_description'];
		} else {
			$this->data['description'] = $this->data['name'];
		}
										
		if (isset($_POST['page_url'])) {
			$_POST['page_url'] = str_replace('/', '', $_POST['page_url']);
			if (!empty($_POST['page_url'])) {
				$this->data['url'] = $this->str2url($_POST['page_url']);
				if ($this->model->url_exists($this->data['url'])) {
					$this->data['url'] = $this->model->url_modify($this->data['url']);
					$this->data['notices']['changed_url'] = 'Такой адрес страницы уже есть, URL был изменен: ' . $this->data['url'];
				}
			} else {
				$this->data['url'] = $this->str2url($this->data['name']);
				if ($this->model->url_exists($this->data['url'])) {
					$this->data['url'] = $this->model->url_modify($this->data['url']);
					$this->data['notices']['changed_url'] = 'Такой адрес страницы уже есть, URL был изменен: ' . $this->data['url'];
				}
			}
		} else {
			$this->data['url'] = '';
		}
		

		if (isset($_POST['page_view'])) {
			$this->data['page_view'] = $_POST['page_view'];
		} else {
			$this->data['page_view'] = 'index';
		}
				
		if (isset($_POST['theme_view'])) {
			$this->data['theme_view'] = $_POST['theme_view'];
		} else {
			$this->data['theme_view'] = 'index';
		}
		
		if (isset($_POST['page_parent_id'])) {
			$this->data['parent_id'] = $_POST['page_parent_id'];
		} elseif (isset($this->url['params']['parent_id'])) {
			$this->data['parent_id'] = $this->url['params']['parent_id'];
		} else {
			$this->data['parent_id'] = 0;
		}
		
		if ((isset($_POST['add']) || isset($_POST['add_exit'])) && !$this->data['errors']) {
			$this->process_page_images();
		}

		if (isset($_POST['add']) && !$this->data['errors']) {
			$page_id = $this->model->add_page($this->data);
			$this->model->save_page_schema($page_id, $this->data['schema_type'], $this->data['schema_data']);
			$redirect = SITE_URL . '/admin/pages/add/success=added/page=' . $page_id;
			if (isset($this->data['notices']['changed_url'])) {
				$redirect .= '/changed_url=' . $this->data['url'];
			}
			$this->redirect($redirect);
			
		} elseif (isset($_POST['add_exit']) && !$this->data['errors']) {
			$page_id = $this->model->add_page($this->data);
			$this->model->save_page_schema($page_id, $this->data['schema_type'], $this->data['schema_data']);
			$this->redirect(SITE_URL . '/admin/pages');
		}
		
		$this->data['page_views'] = $this->get_page_views();
		$this->data['theme_views'] = $this->get_theme_views();
		$this->data['page_view_outputs_text'] = $this->view_outputs_text($this->data['page_view']);
		$this->data['view_text_map'] = $this->get_view_text_map($this->data['page_views']);
		
		$categories = $this->model->get_pages(0, array( 'type' => 'tree', 'sort' => 'm.name ASC' ));
		$this->data['categories_options'] = $this->build_categories_options($categories, array(1));
		$this->data['page_name'] = 'Добавление новой страницы';
		
		$this->page['title'] = 'Добавление страницы';
		$this->page['keywords'] = 'Добавление страницы';
		$this->page['description'] = 'Добавление страницы';
		$this->page['html'] = $this->load_view('add');
		return $this->page;
	}
	
	public function action_delete() {
		if (isset($this->url['actions'][1]) && (int)$this->url['actions'][1] !== 0) {
			if ($this->url['actions'][1] == 1) {
				$this->redirect(SITE_URL . '/admin/pages/error=del_main');
			} elseif ($this->model->delete_page($this->url['actions'][1], true)) {
				$this->redirect(SITE_URL . '/admin/pages/success=deleted');
			}
		} else {
			$this->redirect(SITE_URL . '/admin/pages');
		}
	}
	
	public function action_ajax_get_children() {
	
		if (!isset($_POST['parent_id'])) {
			exit();
		}
		$this->data['parent_id'] = (int)$_POST['parent_id'];
		
		$params = array('sort' => 'm.date_add DESC', 'children_count' => true);
		$this->data['pages_list'] = $this->model->get_pages_by_parent_id($this->data['parent_id'], $params);
		
		foreach($this->data['pages_list'] as $key => $page) {
			$this->data['pages_list'][$key]['full_url'] = $this->model->get_page_url($page['id']);
		}
		
		$this->page['theme']['file'] = 'ajax';
		$this->page['html'] = $this->load_view('ajax_pages_rows');
		return $this->page;
	}
	
	/**
	 * Разбирает и проверяет данные вкладки «Прайс».
	 * Результат: $this->data['price_data'] (канонический массив),
	 * $this->data['price_issues'] (ошибки по строкам), $this->data['price'] (JSON для БД).
	 */
	protected function process_price_data($stored_price = '') {
		$this->load_helper('price');
		if (isset($_POST['price_titles']) || isset($_POST['price_rows'])) {
			$titles = isset($_POST['price_titles']) && is_array($_POST['price_titles']) ? $_POST['price_titles'] : array();
			$columns = array();
			foreach (helper_price::keys() as $key) {
				$columns[] = array(
					'key' => $key,
					'title' => isset($titles[$key]) && is_scalar($titles[$key]) ? trim((string)$titles[$key]) : '',
				);
			}
			$rows = isset($_POST['price_rows']) && is_array($_POST['price_rows']) ? $_POST['price_rows'] : array();
			$price_data = helper_price::normalize(array('columns' => $columns, 'rows' => $rows));
		} else {
			$price_data = helper_price::decode($stored_price);
		}

		$issues = helper_price::issues($price_data);
		foreach ($issues as $issue) {
			$this->data['errors'][] = 'Прайс, строка ' . $issue['line'] . ': ' . $issue['message'];
		}
		$this->data['price_data'] = $price_data;
		$this->data['price_issues'] = helper_price::issues_map($price_data);
		$this->data['price'] = helper_price::encode($price_data);
	}

	/**
	 * Разбирает и проверяет данные вкладки «FAQ».
	 * Результат: $this->data['faq_rows'] (строки для формы),
	 * $this->data['faq_issues'] (ошибки по строкам), $this->data['faq'] (JSON для БД).
	 */
	protected function process_faq_data($stored_faq = '') {
		$this->load_helper('faq');
		if (!class_exists('helper_faq')) {
			$this->data['faq_rows'] = array();
			$this->data['faq_issues'] = array();
			$this->data['faq'] = '[]';
			return;
		}
		if (isset($_POST['faq_rows']) && is_array($_POST['faq_rows'])) {
			$faq_rows = helper_faq::normalize($_POST['faq_rows']);
		} else {
			$faq_rows = helper_faq::decode($stored_faq);
		}

		$issues = helper_faq::issues($faq_rows);
		foreach ($issues as $issue) {
			$this->data['errors'][] = 'FAQ, строка ' . $issue['line'] . ': ' . $issue['message'];
		}
		$this->data['faq_rows'] = $faq_rows;
		$this->data['faq_issues'] = helper_faq::issues_map($faq_rows);
		$this->data['faq'] = helper_faq::encode($faq_rows);
	}

	protected function validate_schema_data() {
		$allowed = array('', 'WebPage', 'AboutPage', 'ContactPage', 'CollectionPage', 'Article', 'NewsArticle', 'BlogPosting', 'Product', 'Service', 'FAQPage', 'HowTo', 'Event', 'Recipe', 'ItemList');
		if (!in_array($this->data['schema_type'], $allowed, true)) {
			$this->data['errors'][] = 'Недопустимый тип микроразметки';
		}
		$this->data['schema_data'] = isset($this->data['schema_data']) ? trim((string)$this->data['schema_data']) : '';
		if ($this->data['schema_data'] !== '') {
			json_decode($this->data['schema_data'], true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				$this->data['errors'][] = 'Некорректный JSON в данных микроразметки: ' . json_last_error_msg();
			}
		}
	}

	protected function validate_page_image_upload($name) {
		if (empty($_FILES[$name]['name'])) {
			return '';
		}
		if (!isset($_FILES[$name]['error']) || $_FILES[$name]['error'] !== UPLOAD_ERR_OK) {
			$this->data['errors'][] = 'Ошибка загрузки изображения';
			return '';
		}
		$ext = strtolower(pathinfo($_FILES[$name]['name'], PATHINFO_EXTENSION));
		if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif'), true)) {
			$this->data['errors'][] = 'Недопустимый формат изображения (разрешены jpg, jpeg, png, gif)';
			return '';
		}
		$info = @getimagesize($_FILES[$name]['tmp_name']);
		if (!$info || !isset($info['mime']) || !in_array($info['mime'], array('image/jpeg', 'image/png', 'image/gif'), true)) {
			$this->data['errors'][] = 'Файл не является изображением';
			return '';
		}
		$_FILES[$name]['type'] = $info['mime'];
		return $ext;
	}

	protected function delete_page_media($url) {
		$url = trim((string)$url);
		if ($url === '' || strpos($url, '/uploads/modules/pages/') !== 0) {
			return;
		}
		$uploads_root = realpath(ROOT_DIR . '/uploads/modules/pages');
		$path = realpath(ROOT_DIR . $url);
		if ($uploads_root !== false && $path !== false && strpos($path, $uploads_root . DIRECTORY_SEPARATOR) === 0 && is_file($path)) {
			@unlink($path);
		}
	}

	protected function process_page_images() {
		$this->load_helper('image');
		$upload_dir = ROOT_DIR . '/uploads/modules/pages/';
		$mini_dir = $upload_dir . 'mini/';
		if (!is_dir($upload_dir)) {
			@mkdir($upload_dir, 0777, true);
		}
		if (!is_dir($mini_dir)) {
			@mkdir($mini_dir, 0777, true);
		}

		$has_main = !empty($_FILES['main_image']['name']);
		$has_preview = !empty($_FILES['preview_image']['name']);
		$main_upload_ok = $has_main ? ($this->validate_page_image_upload('main_image') !== '') : false;
		$preview_upload_ok = $has_preview ? ($this->validate_page_image_upload('preview_image') !== '') : false;
		if ($this->data['errors']) {
			return;
		}

		if (isset($_POST['remove_main_image']) && !$has_main) {
			$this->delete_page_media($this->data['main_image']);
			$this->data['main_image'] = '';
			$this->data['main_image_alt'] = '';
			if (strpos((string)$this->data['preview_image'], '/uploads/modules/pages/mini/') === 0) {
				$this->delete_page_media($this->data['preview_image']);
				$this->data['preview_image'] = '';
				$this->data['preview_image_alt'] = '';
			}
		}

		if ($main_upload_ok) {
			$old_main = $this->data['main_image'];
			$old_preview = $this->data['preview_image'];
			$auto_preview = !$has_preview && ($old_preview === '' || strpos($old_preview, '/uploads/modules/pages/mini/') === 0);
			$thumb_w = $auto_preview ? 1200 : 0;
			$thumb_h = $auto_preview ? 630 : 'auto';
			$image = $this->helper_image->img_upload('main_image', 1920, $upload_dir, $thumb_w, $thumb_h);
			if ($image) {
				if ($old_main !== '') {
					$this->delete_page_media($old_main);
				}
				if ($auto_preview && $old_preview !== '') {
					$this->delete_page_media($old_preview);
				}
				$this->data['main_image'] = '/uploads/modules/pages/' . $image;
				if ($auto_preview) {
					$this->data['preview_image'] = '/uploads/modules/pages/mini/' . $image;
				}
			}
		}

		if ($preview_upload_ok) {
			$old_preview = $this->data['preview_image'];
			$image = $this->helper_image->img_upload('preview_image', 1200, $upload_dir);
			if ($image) {
				if ($old_preview !== '') {
					$this->delete_page_media($old_preview);
				}
				$this->data['preview_image'] = '/uploads/modules/pages/' . $image;
			}
		}

		foreach (array('main_image_alt', 'preview_image_alt') as $field) {
			$this->data[$field] = isset($this->data[$field]) ? trim(strip_tags((string)$this->data[$field])) : '';
			if (mb_strlen($this->data[$field], 'UTF-8') > 255) {
				$this->data[$field] = mb_substr($this->data[$field], 0, 255, 'UTF-8');
			}
		}
	}
	/**
	 * Папка темы с собственными видами контента: themes/<тема>/pages.
	 */
	protected function get_theme_pages_dir() {
		return ROOT_DIR . '/themes/' . $this->config['site_theme'] . '/pages';
	}

	/**
	 * Виды контента страниц: правки компонента, ядро и папка pages текущей темы.
	 * Имя файла без .tpl — это и есть значение поля «Вид контента».
	 */
	protected function get_page_views() {
		$views = array();
		$dirs = array(
			ROOT_DIR . '/modules/components/' . $this->component_name . '/front_end/views',
			ROOT_DIR . '/user_cms/modules/components/' . $this->component_name . '/front_end/views',
			$this->get_theme_pages_dir()
		);
		foreach ($dirs as $dir) {
			$views = array_merge($views, $this->model->get_views($dir));
		}
		return array_values(array_unique($views));
	}

	/**
	 * Файлы темы в корне: index.tpl и дополнительные *.tpl (поле «Файл темы»).
	 */
	protected function get_theme_views() {
		$views = array_merge(
			$this->model->get_views(ROOT_DIR . '/themes/' . $this->config['site_theme']),
			$this->model->get_views(ROOT_DIR . '/user_cms/themes/' . $this->config['site_theme'])
		);
		return array_values(array_unique($views));
	}

	/**
	 * Выводит ли выбранный вид контента текст страницы.
	 * Порядок поиска файла повторяет component::get_view_path() для публичной части:
	 * тема → правка компонента → ядро. Если файл не найден, считаем, что текст
	 * выводится, — без нужды не предупреждаем.
	 */
	protected function view_outputs_text($view_name) {
		$view_name = trim((string)$view_name);
		if ($view_name === '' || strpos($view_name, '..') !== false) {
			return true;
		}
		$paths = array(
			$this->get_theme_pages_dir() . '/' . $view_name . '.tpl',
			ROOT_DIR . '/modules/components/' . $this->component_name . '/front_end/views/' . $view_name . '.tpl',
			ROOT_DIR . '/user_cms/modules/components/' . $this->component_name . '/front_end/views/' . $view_name . '.tpl',
			ROOT_DIR . '/modules/components/' . $this->component_name . '/front_end/views/index.tpl',
			ROOT_DIR . '/user_cms/modules/components/' . $this->component_name . '/front_end/views/index.tpl'
		);
		foreach ($paths as $path) {
			if (!is_file($path) || !is_readable($path)) {
				continue;
			}
			$source = (string)file_get_contents($path);
			return (bool)preg_match('/\$content\b/', $source);
		}
		return true;
	}

	/**
	 * Карта «вид контента → выводит ли текст» для живого обновления подсказки в форме.
	 */
	protected function get_view_text_map($views) {
		$map = array();
		foreach ((array)$views as $view_name) {
			$map[$view_name] = $this->view_outputs_text($view_name);
		}
		return $map;
	}

	public function build_categories_options($pages, $exceptions = array(), $name_prefix = '', $selected = 0) {
		static $html = '';
		
		foreach ($pages as $page) {
			if (!in_array($page['id'], $exceptions)) {
				if ($page['id'] == $selected) {
					$html .= '<option selected="selected" value="' . $page['id'] . '">' . $name_prefix . $page['name'] . '</option>' . "\n\t\t";
				} else {
					$html .= '<option value="' . $page['id'] . '">' . $name_prefix . $page['name'] . '</option>' . "\n\t\t";
				}
				
				if ($page['children']) {
					$this->build_categories_options($page['children'], $exceptions, $name_prefix . $page['name'] . ' &rsaquo; ', $selected);
				}
			}
		}
		
		return $html;
	}
}
