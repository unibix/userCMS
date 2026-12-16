<?php 
/*
* main component's model
*/

class model_component_core_config {

	public $dbh;
	
	function __construct($dbh){
		$this->dbh = $dbh;
	}
	
	public function get_config() {
		if(file_exists('config.ini')) {
			return parse_ini_file('config.ini');
		} else {
			return false;
		}
	}
	
	public function update_config($data = array()) {
		if ( file_exists('config.ini') ) {
			$fp = fopen('config.ini',"w");
			foreach ($data as $key => $value) {
				fwrite($fp, $key . '="' . $value . "\"\r\n");
			}
			fclose($fp);
			
			return true;
		} else {
			return false; 
		}
	}
	
	public function get_themes() {
		$core_themes = scandir(ROOT_DIR . '/user_cms/themes');
		$themes = scandir(ROOT_DIR . '/themes');
		unset($core_themes[0], $core_themes[1], $themes[0], $themes[1]);
		return array_merge($themes, $core_themes);
	}

	/* ------------------------------------------------------------------
	 * Профиль организации и SEO (таблица site_profile)
	 * ------------------------------------------------------------------ */

	public function site_profile_defaults() {
		return array(
			'org_type'            => 'Organization',
			'legal_name'          => '',
			'name'                => '',
			'description'         => '',
			'phone'               => '',
			'email'               => '',
			'postal_code'         => '',
			'country'             => '',
			'region'              => '',
			'locality'            => '',
			'street'              => '',
			'house'               => '',
			'lat'                 => '',
			'lng'                 => '',
			'opening_hours'       => '',
			'price_range'         => '',
			'same_as'             => '',
			'logo'                => '',
			'default_og_image'    => '',
			'language'            => 'ru',
			'locale'              => '',
			'twitter_site'        => '',
			'twitter_creator'     => '',
			'google_verification' => '',
			'yandex_verification' => '',
			'tax_id'              => '',
			'registration_number' => '',
			'updated_at'          => '',
		);
	}

	public function ensure_site_profile_table() {
		$this->dbh->exec('CREATE TABLE IF NOT EXISTS "site_profile" (
			"id" integer NOT NULL PRIMARY KEY,
			"org_type" text NOT NULL DEFAULT \'Organization\',
			"legal_name" text NOT NULL DEFAULT \'\',
			"name" text NOT NULL DEFAULT \'\',
			"description" text NOT NULL DEFAULT \'\',
			"phone" text NOT NULL DEFAULT \'\',
			"email" text NOT NULL DEFAULT \'\',
			"postal_code" text NOT NULL DEFAULT \'\',
			"country" text NOT NULL DEFAULT \'\',
			"region" text NOT NULL DEFAULT \'\',
			"locality" text NOT NULL DEFAULT \'\',
			"street" text NOT NULL DEFAULT \'\',
			"house" text NOT NULL DEFAULT \'\',
			"lat" text NOT NULL DEFAULT \'\',
			"lng" text NOT NULL DEFAULT \'\',
			"opening_hours" text NOT NULL DEFAULT \'\',
			"price_range" text NOT NULL DEFAULT \'\',
			"same_as" text NOT NULL DEFAULT \'\',
			"logo" text NOT NULL DEFAULT \'\',
			"default_og_image" text NOT NULL DEFAULT \'\',
			"language" text NOT NULL DEFAULT \'ru\',
			"locale" text NOT NULL DEFAULT \'\',
			"twitter_site" text NOT NULL DEFAULT \'\',
			"twitter_creator" text NOT NULL DEFAULT \'\',
			"google_verification" text NOT NULL DEFAULT \'\',
			"yandex_verification" text NOT NULL DEFAULT \'\',
			"tax_id" text NOT NULL DEFAULT \'\',
			"registration_number" text NOT NULL DEFAULT \'\',
			"updated_at" integer NOT NULL DEFAULT 0
		)');
	}

	public function get_site_profile() {
		$defaults = $this->site_profile_defaults();
		try {
			$table = $this->dbh->row("SELECT name FROM sqlite_master WHERE type='table' AND name='site_profile'");
			if (empty($table)) {
				return $defaults;
			}
			$row = $this->dbh->row("SELECT * FROM site_profile WHERE id = 1");
		} catch (Exception $e) {
			return $defaults;
		}
		return array_merge($defaults, is_array($row) ? $row : array());
	}

	public function update_site_profile($data = array()) {
		$this->ensure_site_profile_table();
		$defaults = $this->site_profile_defaults();
		$fields = array();
		foreach ($defaults as $key => $default) {
			if ($key === 'updated_at') {
				continue;
			}
			$value = isset($data[$key]) ? (string)$data[$key] : $default;
			$fields[$key] = "'" . $this->dbh->escape($value) . "'";
		}
		$fields['updated_at'] = (string)(int)time();

		$exists = $this->dbh->row("SELECT id FROM site_profile WHERE id = 1");
		if ($exists) {
			$set = array();
			foreach ($fields as $key => $quoted) {
				$set[] = '"' . $key . '" = ' . $quoted;
			}
			return (bool)$this->dbh->exec('UPDATE site_profile SET ' . implode(', ', $set) . ' WHERE id = 1');
		}

		$columns = array('"id"');
		foreach (array_keys($fields) as $key) {
			$columns[] = '"' . $key . '"';
		}
		$sql = 'INSERT INTO site_profile (' . implode(', ', $columns) . ') VALUES (1, ' . implode(', ', array_values($fields)) . ')';
		return (bool)$this->dbh->exec($sql);
	}
}
