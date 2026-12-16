<?php
class controller_component_core_llms_editor extends component {
	public function action_index() {
		if (isset($_SESSION['success'])) {
			$this->data['success'] = $_SESSION['success'];
			unset($_SESSION['success']);
		} else {
			$this->data['success'] = '';
		}

		if (isset($_POST['save_llms'])) {
			$llms = isset($_POST['llms_content']) ? $_POST['llms_content'] : '';
			$llms_full = isset($_POST['llms_full_content']) ? $_POST['llms_full_content'] : '';

			file_put_contents(ROOT_DIR . '/llms.txt', $llms);
			file_put_contents(ROOT_DIR . '/llms-full.txt', $llms_full);

			@chmod(ROOT_DIR . '/llms.txt', 0644);
			@chmod(ROOT_DIR . '/llms-full.txt', 0644);

			$_SESSION['success'] = 'Изменения сохранены';

			$this->redirect(SITE_URL . '/admin/llms_editor');
		}

		if (!file_exists(ROOT_DIR . '/llms.txt')) {
			file_put_contents(ROOT_DIR . '/llms.txt', '');
			@chmod(ROOT_DIR . '/llms.txt', 0644);
		}
		if (!file_exists(ROOT_DIR . '/llms-full.txt')) {
			file_put_contents(ROOT_DIR . '/llms-full.txt', '');
			@chmod(ROOT_DIR . '/llms-full.txt', 0644);
		}

		if (is_readable(ROOT_DIR . '/llms.txt')) {
			$this->data['llms'] = file_get_contents(ROOT_DIR . '/llms.txt');
		} else {
			$this->data['llms'] = false;
		}
		if (is_readable(ROOT_DIR . '/llms-full.txt')) {
			$this->data['llms_full'] = file_get_contents(ROOT_DIR . '/llms-full.txt');
		} else {
			$this->data['llms_full'] = false;
		}

		$this->data['page_name'] = 'Редактор llms.txt / llms-full.txt';

		$this->page['title'] = 'Редактор llms.txt / llms-full.txt';
		$this->page['keywords'] = 'llms.txt, llms-full.txt, AI-агенты';
		$this->page['description'] = 'Редактор llms.txt и llms-full.txt — файлов для AI-агентов и LLM';
		$this->page['html'] = $this->load_view();
		return $this->page;
	}
}