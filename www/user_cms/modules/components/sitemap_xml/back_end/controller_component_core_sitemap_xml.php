<?php
/**
 * Управление картой сайта: создание и обновление sitemap.xml, sitemap_news.xml,
 * sitemap_blog.xml, sitemap_feeds.xml и RSS-лент только из админки (и через MCP sitemap_generate).
 * Публичный /sitemap2.xml отключён.
 */
class controller_component_core_sitemap_xml extends component {

	public function action_index() {
		$flash = $this->popFlash();
		$model = $this->model;

		$this->data['page_name'] = 'Карта сайта .xml';
		$this->data['csrf'] = $this->getCsrf();
		$this->data['success'] = $flash['success'];
		$this->data['error'] = $flash['error'];
		$this->data['files'] = $model->get_files_status();
		$this->data['site_url'] = rtrim(SITE_URL, '/');

		$this->page['title'] = 'Карта сайта .xml';
		$this->page['keywords'] = 'sitemap';
		$this->page['description'] = 'Создание и обновление sitemap.xml, карт новостей и блога, RSS-лент и sitemap_feeds.xml';
		$this->page['html'] = $this->load_view();
		return $this->page;
	}

	public function action_generate() {
		if (empty($_SERVER['REQUEST_METHOD']) || strtoupper((string)$_SERVER['REQUEST_METHOD']) !== 'POST') {
			$this->setFlash('', 'Недопустимый метод запроса. Используйте кнопку на странице карты сайта.');
			$this->redirect(SITE_URL . '/admin/' . $this->component_name);
		}
		$token = isset($_POST['csrf_token']) ? (string)$_POST['csrf_token'] : '';
		if ($token === '' || !hash_equals($this->getCsrf(), $token)) {
			$this->setFlash('', 'Неверный CSRF-токен. Обновите страницу и повторите действие.');
			$this->redirect(SITE_URL . '/admin/' . $this->component_name);
		}

		$model = $this->model;
		$result = $model->generate();

		$messages = array();
		$errors = array();

		if ($result['sitemap']['written']) {
			$messages[] = 'sitemap.xml создан/обновлён (' . (int)$result['sitemap']['count'] . ' URL).';
		} else {
			$errors[] = 'sitemap.xml: ' . ($result['sitemap']['error'] ?: 'не записан');
		}

		$labels = array(
			'news' => 'sitemap_news.xml',
			'blog' => 'sitemap_blog.xml',
			'rss_news' => 'rss_news.xml',
			'rss_blog' => 'rss_blog.xml',
		);
		foreach ($labels as $key => $label) {
			$info = $result[$key];
			if (!empty($info['written'])) {
				$messages[] = $label . ' создан/обновлён (' . (int)$info['count'] . ' записей).';
			} elseif (!empty($info['removed'])) {
				$messages[] = $label . ' удалён — записей для него нет.';
			} elseif ($info['error'] !== '') {
				$errors[] = $label . ': ' . $info['error'];
			}
		}

		if ($result['feeds']['written']) {
			$messages[] = 'sitemap_feeds.xml создан/обновлён (' . (int)$result['feeds']['count'] . ' фидов).';
		} elseif ($result['feeds']['removed']) {
			$messages[] = 'Фидов нет — устаревший sitemap_feeds.xml удалён.';
		} elseif ($result['feeds']['error'] !== '') {
			$errors[] = 'sitemap_feeds.xml: ' . $result['feeds']['error'];
		} elseif ((int)$result['feeds']['count'] === 0) {
			$messages[] = 'Фидов нет — sitemap_feeds.xml не создан.';
		}

		if ($result['robots']['updated'] && empty($result['robots']['error'])) {
			$messages[] = 'robots.txt актуален.';
		} elseif ($result['robots']['error'] !== '') {
			$errors[] = 'robots.txt: ' . $result['robots']['error'];
		}

		$this->setFlash(implode(' ', $messages), implode(' ', $errors));
		$this->redirect(SITE_URL . '/admin/' . $this->component_name);
	}

	private function getCsrf() {
		if (empty($_SESSION['sitemap_xml_csrf']) || !is_string($_SESSION['sitemap_xml_csrf'])) {
			$_SESSION['sitemap_xml_csrf'] = bin2hex(random_bytes(16));
		}
		return $_SESSION['sitemap_xml_csrf'];
	}

	private function setFlash($message, $error) {
		$_SESSION['sitemap_xml_flash'] = array('success' => (string)$message, 'error' => (string)$error);
	}

	private function popFlash() {
		$flash = array('success' => '', 'error' => '');
		if (isset($_SESSION['sitemap_xml_flash']) && is_array($_SESSION['sitemap_xml_flash'])) {
			$flash['success'] = isset($_SESSION['sitemap_xml_flash']['success']) ? (string)$_SESSION['sitemap_xml_flash']['success'] : '';
			$flash['error'] = isset($_SESSION['sitemap_xml_flash']['error']) ? (string)$_SESSION['sitemap_xml_flash']['error'] : '';
			unset($_SESSION['sitemap_xml_flash']);
		}
		return $flash;
	}
}
