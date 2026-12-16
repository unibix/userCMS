<?php
class controller_component_core_llms_full extends component {
	public function action_index() {
		$this->load_model('component', 'llms_editor');

		$pages = $this->model_component_llms_editor->get_pages();

		$out = "# " . SITE_NAME . "\n\n";
		$out .= "> " . SITE_URL . " — краткий индекс страниц сайта для AI-агентов и LLM.\n\n";

		foreach ($pages as $page) {
			$out .= "## " . $page['name'] . "\n" . $page['url'] . "\n";
		}

		file_put_contents(ROOT_DIR . '/llms.txt', $out);
		@chmod(ROOT_DIR . '/llms.txt', 0644);

		$_SESSION['success'] = 'llms.txt сгенерирован';
		$this->redirect(SITE_URL . '/admin/llms_editor');
	}
}