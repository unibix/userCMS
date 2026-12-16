<?php
/**
 * Управление автообновлением User CMS: проверка релизов GitHub и установка обновления.
 */
class controller_component_core_update extends component {

	public function action_index() {
		$flash = $this->popFlash();
		$model = $this->model;
		$csrf = $this->csrfToken();
		$this->data['title'] = 'Обновление User CMS';
		$this->data['state'] = $model->getStateSummary();
		$this->data['preview'] = $model->getPreview();
		$this->data['repository'] = $model->getRepository();
		$this->data['log'] = $model->readLogTail(60);
		$this->data['csrf'] = $csrf;
		$this->data['flash_message'] = $flash['message'];
		$this->data['flash_error'] = $flash['error'];
		$this->data['installed_version'] = $model->getCurrentVersion();
		$this->data['edition'] = $model->getEdition();
		$this->data['php_version'] = PHP_VERSION;
		$this->data['zip_available'] = class_exists('ZipArchive');
		$this->data['component_url'] = SITE_URL . '/admin/' . $this->component_name;
		$this->page['html'] = $this->load_view();
		$this->page['title'] = 'Обновление User CMS';
		return $this->page;
	}

	public function action_check() {
		$this->assertPostWithToken();
		$model = $this->model;
		@set_time_limit(120);
		$result = $model->checkForUpdates();
		if (!empty($result['error'])) {
			$this->setFlash('', 'Проверка обновлений: ' . $result['error']);
		} elseif (!empty($result['available'])) {
			$this->setFlash($result['message'] . '. Нажмите «Установить обновление» для установки.', '');
		} else {
			$this->setFlash($result['message'] !== '' ? $result['message'] : 'Обновлений нет.', '');
		}
		$this->redirect(SITE_URL . '/admin/' . $this->component_name);
	}

	public function action_install() {
		$this->assertPostWithToken();
		$model = $this->model;
		@set_time_limit(0);
		$forceFull = !empty($_POST['full']);
		$result = $model->installUpdate($forceFull);
		if (empty($result['ok'])) {
			$this->setFlash('', isset($result['error']) ? $result['error'] : 'Не удалось установить обновление.');
		} else {
			$message = 'Обновление установлено: версия ' . $result['version']
				. ' (файлов записано: ' . $result['files_written']
				. ', добавлено: ' . $result['files_added']
				. ', обновлено: ' . $result['files_updated']
				. ', удалено: ' . $result['files_deleted']
				. ', архив: ' . ($result['archive'] === 'delta' ? 'delta' : 'полный') . ').';
			if (!empty($result['backup_dir'])) {
				$message .= ' Резервная копия: ' . $result['backup_dir'] . '.';
			}
			if (!empty($result['warning'])) {
				$message .= ' Внимание: ' . $result['warning'];
			}
			if (!empty($result['preserved'])) {
				$message .= ' Сохранены локально изменённые файлы: ' . implode(', ', array_slice($result['preserved'], 0, 20));
			}
			if (!empty($result['overwritten_local'])) {
				$message .= ' Перезаписаны локально изменённые файлы (резервная копия сохранена): ' . implode(', ', array_slice($result['overwritten_local'], 0, 20));
			}
			$this->setFlash($message, '');
		}
		$this->redirect(SITE_URL . '/admin/' . $this->component_name);
	}

	/**
	 * AJAX: статус обновлений для блока в боковой панели админки.
	 * Возвращает JSON; к GitHub обращается не чаще одного раза в сутки.
	 */
	public function action_status() {
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store, no-cache, must-revalidate');
		$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper((string)$_SERVER['REQUEST_METHOD']) : '';
		if ($method !== 'POST') {
			http_response_code(405);
			echo json_encode(array('ok' => false, 'error' => 'Используйте POST-запрос.'), JSON_UNESCAPED_UNICODE);
			exit;
		}
		$token = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
		if ($token === '' || !hash_equals($this->getCsrf(), $token)) {
			http_response_code(403);
			echo json_encode(array('ok' => false, 'error' => 'Неверный CSRF-токен. Обновите страницу.'), JSON_UNESCAPED_UNICODE);
			exit;
		}
		$url = SITE_URL . '/admin/' . $this->component_name;
		// Запрос к GitHub может занять несколько секунд — не держим блокировку сессии.
		if (session_status() === PHP_SESSION_ACTIVE) {
			session_write_close();
		}
		@set_time_limit(120);
		try {
			$status = $this->model->getSidebarStatus();
		} catch (Exception $e) {
			http_response_code(500);
			echo json_encode(array('ok' => false, 'error' => $e->getMessage()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
			exit;
		}
		$status['ok'] = true;
		$status['url'] = $url;
		echo json_encode($status, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
		exit;
	}

	private function getCsrf() {
		if (empty($_SESSION['update_csrf']) || !is_string($_SESSION['update_csrf'])) {
			$_SESSION['update_csrf'] = bin2hex(random_bytes(16));
		}
		return $_SESSION['update_csrf'];
	}

	private function csrfToken() {
		return $this->getCsrf();
	}

	private function assertPostWithToken() {
		if (empty($_SERVER['REQUEST_METHOD']) || strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'POST') {
			$this->setFlash('', 'Недопустимый метод запроса. Используйте кнопки на странице обновления.');
			$this->redirect(SITE_URL . '/admin/' . $this->component_name);
		}
		$token = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
		if ($token === '' || !hash_equals($this->getCsrf(), $token)) {
			$this->setFlash('', 'Неверный CSRF-токен. Обновите страницу и повторите действие.');
			$this->redirect(SITE_URL . '/admin/' . $this->component_name);
		}
	}

	private function setFlash($message, $error) {
		$_SESSION['update_flash'] = array('message' => (string)$message, 'error' => (string)$error);
	}

	private function popFlash() {
		$flash = array('message' => '', 'error' => '');
		if (isset($_SESSION['update_flash']) && is_array($_SESSION['update_flash'])) {
			$flash['message'] = isset($_SESSION['update_flash']['message']) ? (string)$_SESSION['update_flash']['message'] : '';
			$flash['error'] = isset($_SESSION['update_flash']['error']) ? (string)$_SESSION['update_flash']['error'] : '';
			unset($_SESSION['update_flash']);
		} elseif (isset($_SESSION['success'])) {
			$flash['message'] = (string)$_SESSION['success'];
			unset($_SESSION['success']);
		}
		return $flash;
	}
}
