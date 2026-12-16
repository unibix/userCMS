<?php
class model_component_core_llms_editor extends model {

	public function get_pages($parent_id = 0, $parent_url = '/', $level = 0) {
		static $retval = array();

		$sql = "SELECT * FROM main
				WHERE parent_id = '" . (int)$parent_id . "' AND url != 'sitemap2.xml'
				ORDER BY id ASC";

		$results = $this->dbh->query($sql);

		foreach ($results as $result) {
			if ($result['url'] != '/') {
				$retval[] = array(
					'name' => $result['name'],
					'url'  => SITE_URL . $parent_url . $result['url'],
					'lvl'  => $level
				);

				$this->get_pages($result['id'], $parent_url . $result['url'] . '/', $level + 1);
			} else {
				$retval[] = array(
					'name' => 'Главная страница',
					'url'  => SITE_URL,
					'lvl'  => $level
				);
			}
		}

		return $retval;
	}
}