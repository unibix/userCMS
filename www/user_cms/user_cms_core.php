<?php

define('USER_CMS_VERSION', '3.0.3');


/**
* main core class
* основной класс ядра 
*/
class user_cms_core {
	
	public $html; // общий html код сайта
	public $config; // общие настройки
	public $url; // массив с частями урла
	public $component; // массив с настройками компонента
	public $theme; // массив с настройками темы
	public $page; // массив с настройками темы (заголовок, тайтл, мета теги и пр)
	public $head; // html код для тега head
	public $favicon_head = ''; // html код ссылок favicon из config.ini темы
	public $body_end; // html код для шорткода [body_end] (скрипты/стили в конце body)
	public $dbh; // db handle
	public $profile = array(); // профиль организации (таблица site_profile)
	
	function __construct() {
       	
		session_start();

       	$this -> html = '';
		$this -> config = parse_ini_file(ROOT_DIR . '/config.ini');
		if (!isset($this->config['site_url'])) {
			// определяем схему с учётом reverse-proxy, а не жёстко http:// (иначе за балансировщиком site_url уходит в http и ядро даёт «Error #1»)
			$scheme = 'http';
			if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strcasecmp($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') === 0) {
				$scheme = 'https';
			} elseif (!empty($_SERVER['HTTPS']) && strcasecmp($_SERVER['HTTPS'], 'off') !== 0) {
				$scheme = 'https';
			} elseif (!empty($_SERVER['REQUEST_SCHEME']) && strcasecmp($_SERVER['REQUEST_SCHEME'], 'https') === 0) {
				$scheme = 'https';
			}
			$this->config['site_url'] = $scheme . '://' . $_SERVER['HTTP_HOST'];
		}

		date_default_timezone_set($this->config['timezone']);

		define('SITE_URL', $this->config['site_url']);
		define('SITE_NAME', $this->config['site_name']);
        define('SITE_SLOGAN', $this->config['site_slogan']);
        define('SITE_EMAIL', $this->config['site_email']);
        define('SITE_EMAIL2', $this->config['site_email2']);
        define('SITE_PHONE', $this->config['site_phone']);
        define('SITE_PHONE_F', $this->config['site_phone_f']);
        define('SITE_ADDRESS', $this->config['site_address']);

		if (is_dir(ROOT_DIR . '/user_cms/themes/' . $this->config['site_theme'])) {
			define('THEME_URL', SITE_URL . '/user_cms/themes/' . $this->config['site_theme']);
	            $logo = '/user_cms/themes/'.$this->config['site_theme'].'/images/logo.png';
		} else {
				define('THEME_URL', SITE_URL . '/themes/' . $this->config['site_theme']);
	            $logo = '/themes/'.$this->config['site_theme'].'/images/logo.png';
		}

        if (file_exists(ROOT_DIR.$logo)) define('SITE_LOGO', '<img src="'.$logo.'" alt="Логотип '.SITE_NAME.'">');
        else define('SITE_LOGO', SITE_NAME);


		$this -> set_error_reporting();
		$this -> url = $this -> parse_url();

        if ($this->config['maintenance'] == 1) {
            if (END_NAME == 'front_end' && (!isset($_SESSION['auth']) || $_SESSION['auth'] == 0 || $_SESSION['access'] < 2)) {
               exit(
                '<div style="margin:20% auto;font-size:200%;padding:30px;max-width:900px;text-align:center;">
			Внимание! В данный момент сайт обновляется.
		</div>'
               );
            }
            else {
            	$this -> page['html_maintanance']   = '
            	<div style="position:absolute; top:10px;left:10px;background:rgba(234, 100, 100,0.7);padding:20px;border:1px solid red;" id="user_maintenance">
			Сайт виден только для вас. Не забудьте <a href="'.SITE_URL.'/admin/config" target="_blank">включить</a> его. <a href="javascript:void(0)" onclick="document.getElementById(\'user_maintenance\').style.display=\'none\'">Скрыть это уведомление</a>
		</div>';
            }
        }

		// задаем по умолчанию 
		$this -> component['name']     = 'pages'; 
		$this -> component['action']   = 'index'; 
		$this -> component['view']     = 'index';
		$this -> component['html']     = '';
		$this -> component['dir_core'] = ROOT_DIR . '/user_cms/modules/components/' . END_NAME . '/pages';
		$this -> component['dir']      = ROOT_DIR .          '/modules/components/' . END_NAME . '/pages';
		$this -> component['info']     = array();

		$this -> theme['name']         = $this -> config['site_theme'];
		$this -> theme['file']         = 'index';
		$this -> theme['url_core']     = SITE_URL . '/user_cms/themes/' . $this -> theme['name']  ;
		$this -> theme['url']          = SITE_URL .          '/themes/' . $this -> theme['name']  ;
		$this -> theme['dir_core']     = ROOT_DIR . '/user_cms/themes/' . $this -> theme['name']  ;
		$this -> theme['dir']          = ROOT_DIR .          '/themes/' . $this -> theme['name']  ;


		$this -> page['title']         = '';
		$this -> page['keywords']      = '';
		$this -> page['description']   = '';
		$this -> page['html']          = '';
		$this -> page['seo']           = array();
		$this -> page['json_ld']       = array();

		$this -> head    		       = '';
		$this -> body_end             = '';
		
		$this -> dbh = $this -> db_connect();

		$this -> profile = $this -> load_site_profile();
		$site_lang = (isset($this->profile['language']) && preg_match('/^[a-zA-Z]{2,3}([_-][a-zA-Z0-9]{2,8})*$/', (string)$this->profile['language'])) ? str_replace('_', '-', strtolower((string)$this->profile['language'])) : 'ru';
		define('SITE_LANG', $site_lang);
		$site_locale = (isset($this->profile['locale']) && preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', (string)$this->profile['locale'])) ? (string)$this->profile['locale'] : '';
		if ($site_locale === '') {
			$locale_map = array('ru' => 'ru_RU', 'en' => 'en_US', 'uk' => 'uk_UA', 'de' => 'de_DE', 'fr' => 'fr_FR', 'es' => 'es_ES', 'it' => 'it_IT', 'pl' => 'pl_PL', 'kk' => 'kk_KZ', 'be' => 'be_BY', 'tr' => 'tr_TR', 'zh' => 'zh_CN', 'ja' => 'ja_JP');
			$base_lang = strtolower(substr($site_lang, 0, 2));
			$site_locale = isset($locale_map[$base_lang]) ? $locale_map[$base_lang] : $base_lang . '_' . strtoupper($base_lang);
		}
		define('SITE_LOCALE', $site_locale);
		
		$this->set_global_data();
		$this->get_component_data();
    }

	function load_addons($position) {
        // загружаем аддоны в позиции
        $end_name = (END_NAME == 'back_end') ? "AND back_end = '1'" : "AND back_end='0'";
        $sql = "SELECT * FROM activated_modules WHERE type='addon' AND position = '" . $this->dbh->escape($position) . "' ".$end_name." ORDER BY sort ASC";
   		$list_addons = $this->dbh->query($sql);
   		$html = '';
		
   		foreach($list_addons as $addon) {
			if ($this->validate_sections($addon['sections'])) {
				$a = $this->load_addon($addon);
				if (is_array($a)) {
					$this->head .= isset($a['head']) ? $a['head'] : '';
					$this->body_end .= isset($a['body_end']) ? $a['body_end'] : '';
					$html .= isset($a['html']) ? $a['html'] : '';
				}
			}
   		}
   		return $html;
   	}
	
	protected function set_global_data() {
		// добавляем инфу о пользователе если вошел
		if (isset($_SESSION['auth']) && $_SESSION['auth'] > 0 && isset($_SESSION['login'])) {
			$user = $this->dbh->row("SELECT * FROM users WHERE login = '" . $this->dbh->escape($_SESSION['login']) . "' AND active > 0");
			if ($user) {
				module::set_global_data('user', $user);
			} else {
				unset($_SESSION['auth']);
				unset($_SESSION['login']);
				$this->redirect(SITE_URL . $this->url['request_uri']);
			}
		}
	}
	
	function get_component_data() {
   		if (!empty($this->url['our_component_name'])) {
    		if (END_NAME == 'front_end') {
	    		$sql = "SELECT * FROM `main` WHERE `url` = '" . $this->url['our_component_name'] . "'";
		    	$count = $this->dbh->query_count($sql);
				
		    	if ($count == 0) {
		    		$this -> component['name']   = 'pages';
		    		$this -> component['action'] = '404';
		    	} else {
		    		$row = $this->dbh->row($sql);
					
					$this->component['info'] = $row;
					$this->component['view'] = $row['view'] ? $row['view'] : 'index';
					$this->theme['file']     = $row['theme_view'] ? $row['theme_view'] : 'index';
					
		    		$front_component = $row['component'];
					$front_controller_exists = is_file(ROOT_DIR . '/modules/components/' . $front_component . '/front_end/controller_component_' . $front_component . '.php')
						|| is_file(ROOT_DIR . '/user_cms/modules/components/' . $front_component . '/front_end/controller_component_' . $front_component . '.php')
						|| is_file(ROOT_DIR . '/modules/components/' . $front_component . '/front_end/controller_component_core_' . $front_component . '.php')
						|| is_file(ROOT_DIR . '/user_cms/modules/components/' . $front_component . '/front_end/controller_component_core_' . $front_component . '.php');
					if ($row['component'] == 'pages' || !$front_controller_exists) {
		    			$this->component['name']   = 'pages';
		    			$this->component['action'] = $front_controller_exists ? 'else' : '404';
						
						if ($this->url['actions'][0] != 'index') { // TODO : сделать нормальный сбор инфы о компоненте
							$last_action = (count($this->url['actions'])-1);
							$page = $this->dbh->row("SELECT * FROM main WHERE url = '" . $this->url['actions'][$last_action] . "'");
							if ($page) {
								$this->component['info'] = $page;
								$this->component['view'] = $page['view'] ? $page['view'] : 'index';
								$this->theme['file']     = $page['theme_view'] ? $page['theme_view'] : 'index';
							}
						}
		    		} else {
		    			$this->component['name']   = $row['component'];
						
						if (method_exists('controller_component_' . $this -> component['name'], 'action_' . $this->url['actions'][0])) {
							$this->component['action'] = $this->url['actions'][0];
						} else if (method_exists('controller_component_core_' . $this -> component['name'], 'action_' . $this->url['actions'][0])) {
							$this->component['action'] = $this->url['actions'][0];
						} else {
							$this->component['action'] = 'else';
						}
						
						$this->page['title'] = $row['title'];
						$this->page['keywords'] = $row['keywords'];
						$this->page['description'] = $row['description'];
		    		}
		    	}
    		} else {
    			// загружаем компоненты из админки (активация им не требуется)
    			$this->component['name']   = $this->url['our_component_name'];

                if (method_exists('controller_component_' . $this -> component['name'], 'action_' . $this->url['actions'][0])) {
                    $this->component['action'] = $this->url['actions'][0];
                } else if (method_exists('controller_component_core_' . $this -> component['name'], 'action_' . $this->url['actions'][0])) {
                    $this->component['action'] = $this->url['actions'][0];
                } else {
                    $this->component['action'] = 'else';
                }
				
				$component_info = $this->dbh->row("SELECT * FROM main WHERE component = '" . $this->component['name'] . "' ORDER BY id ASC LIMIT 1");
				if ($component_info) {
					$this->component['info'] = $component_info;
				}
    		}
    	}
	}
	
   	function load_component() {
		if(END_NAME == 'back_end' && ((!isset($_SESSION['auth']) || $_SESSION['auth']===0) || (isset($_SESSION['access']) && $_SESSION['access'] < 1))){
			if($this->url['our_component_name'] != 'users' ||  ($this->url['our_component_name']=='users' && $this->url['actions'][0] != 'login')) {
                $scheme = 'http';
                if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strcasecmp($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') === 0) {
                    $scheme = 'https';
                } elseif (!empty($_SERVER['HTTPS']) && strcasecmp($_SERVER['HTTPS'], 'off') !== 0) {
                    $scheme = 'https';
                } elseif (!empty($_SERVER['REQUEST_SCHEME']) && strcasecmp($_SERVER['REQUEST_SCHEME'], 'https') === 0) {
                    $scheme = 'https';
                }
                $subject = $scheme . '://' . $_SERVER['SERVER_NAME'] . $_SERVER['REQUEST_URI'];
				$_SESSION['backend_route'] = str_replace(SITE_URL, '', $subject); // будет использоваться в компоненте users для редиректа пользователя после авторизации.
				
				header('HTTP/1.1 301 Moved Permanently');
				header('Location: ' . $this->config['site_url'] . '/admin/users/login'); 
				exit();
			}
		}

   		$component_full_name = 'controller_component_' . $this -> component['name'];
   		//$model_component_full_name = 'model_component_' . $this -> component['name'];
   		$component_full_name_core = 'controller_component_core_' . $this -> component['name'];
   		//$model_component_full_name_core = 'model_component_core_' . $this -> component['name'];
   		//core::print_r ($component_full_name,'component_full_name');
		//if ((class_exists($component_full_name, true)) && (class_exists($model_component_full_name, true))) {
		if (class_exists($component_full_name, true)) {
			$c = new $component_full_name($this -> config, $this -> url,$this -> component, $this -> dbh);
		} else {
			if(!class_exists($component_full_name_core, true)) {
				$contoller_text = '<?php class controller_component_core_' . $this->component['name'] . ' extends component {
					public function action_index() {
						$this->data["page_name"] = "' . $this->component['name'] . '";
						$this->page["title"] = "' . $this->component['name'] . '";
						$this->page["keywords"] = "' . $this->component['name'] . '";
						$this->page["description"] = "' . $this->component['name'] . '";
						$this->page["html"]  = $this->load_view();
						return $this->page;
					}
				}';
	
				$model_text = '<?php class model_component_core_' . $this->component['name'] . ' extends model {}';
				if(!file_exists(ROOT_DIR . '/user_cms/modules/components/' . $this->component['name'] . '/back_end/views')) {
					mkdir(ROOT_DIR . '/user_cms/modules/components/' . $this->component['name'] . '/back_end/views', 0777, true);
				}
				file_put_contents(ROOT_DIR . '/user_cms/modules/components/' . $this->component['name'] . '/back_end/views/index.tpl', '<main id="main" class="main"><p>Управление недоступно</p></main>');
				file_put_contents(ROOT_DIR . '/user_cms/modules/components/' . $this->component['name'] . '/back_end/' . $component_full_name_core . '.php', $contoller_text);
				file_put_contents(ROOT_DIR . '/user_cms/modules/components/' . $this->component['name'] . '/back_end/' . 'model_component_core_' . $this->component['name'] . '.php', $model_text);
			} 
			
			$c = new $component_full_name_core($this -> config, $this -> url,$this -> component, $this -> dbh);			
		}
		$component_action_name = 'action_' . $this -> component['action'];
		//echo 'zzz' . 'action_' . $this -> component['action'] . '_zzz<br>';
		//core::print_r ($component_action_name,'component_action_name');
		$page = $c -> $component_action_name();
		
		$this->head               .= isset($page['head']) ? $page['head'] : '';
		$this->body_end           .= isset($page['body_end']) ? $page['body_end'] : '';
		$this->page['title']       = (isset($page['title']) && !empty($page['title'])) ? $page['title'] : $this->page['title'];
		$this->page['keywords']    = (isset($page['keywords']) && !empty($page['keywords'])) ? $page['keywords'] : $this->page['keywords'];
		$this->page['description'] = (isset($page['description']) && !empty($page['description'])) ? $page['description'] : $this->page['description'];
		$this->page['html']        = (isset($page['html']) && !empty($page['html'])) ? $page['html'] : $this->page['html'];

		if (isset($page['page_id'])) {
			$this->page['page_id'] = (int)$page['page_id'];
		}

		if (isset($page['seo']) && is_array($page['seo'])) {
			$this->page['seo'] = array_merge(is_array($this->page['seo']) ? $this->page['seo'] : array(), $page['seo']);
		}
		if (isset($page['json_ld']) && is_array($page['json_ld'])) {
			$this->page['json_ld'] = array_merge(is_array($this->page['json_ld']) ? $this->page['json_ld'] : array(), $page['json_ld']);
		}
		
		if (is_array($page)) {		
			foreach($this->theme as $key => $value) {
				if (isset($page['theme'][$key])) {
					$this->theme[$key] = $page['theme'][$key];
				}
			}
		}
   	}
	
	function load_theme() {
		if(END_NAME == 'back_end') {
			$this->theme['name'] = 'default_admin';
		}
		$this->favicon_head = '';
		$theme['url']            = SITE_URL .          '/themes/' . $this->theme['name'] ;	
		$theme['url_core']       = SITE_URL . '/user_cms/themes/' . $this->theme['name'] ;	
		$theme['full_name']      = ROOT_DIR .          '/themes/' . $this->theme['name'] . '/' . $this->theme['file'] . '.tpl';	
		$theme['full_name_core'] = ROOT_DIR . '/user_cms/themes/' . $this->theme['name'] . '/' . $this->theme['file'] . '.tpl';	
		$theme['config']         = ROOT_DIR .          '/themes/' . $this->theme['name'] . '/config.ini';	
		$theme['config_core']    = ROOT_DIR . '/user_cms/themes/' . $this->theme['name'] . '/config.ini';	


		if (file_exists($theme['full_name'])) {
			ob_start();
	        	include $theme['full_name'];
	        	$this->html = ob_get_clean();

		} elseif (file_exists($theme['full_name_core'])) {
			ob_start();
	        	include $theme['full_name_core'];
	        	$this->html = ob_get_clean();
		}
		else {
			exit('Error 32942: нет файла темы ' . $theme['full_name']);
		}
		// загружаем css и js файлы из конфига темы
		
		if (file_exists($theme['config'])) {
			$config_file = $theme['config'];
			$theme_url = $theme['url'];
		} elseif (file_exists($theme['config_core'])) {
			$config_file = $theme['config_core'];
			$theme_url = $theme['url_core'];
		}

		$usercms_css = null;
		if (isset($config_file)) {
			$conf = parse_ini_file($config_file);
			foreach ($conf as $key => $value) {
				if ($key == 'usercms_css') {
					// Базовые стили компонентов: 1 — файл ядра, 0 — отключить,
					// иначе — файл (или список файлов) относительно папки темы.
					$usercms_css = trim((string)$value);
				}
				if ($key == 'js') {
					// JS темы по умолчанию выводится в [body_end] с defer — не блокирует
					// разбор HTML и отрисовку (нужен шорткод [body_end], иначе скрипты
					// будут добавлены ядром перед </body>).
					$js = '';
					$js_files = explode(',', $value);
					foreach ($js_files as $filename) {
						if(trim($filename) !== '') {
							$js .= "\t\t" . '<script src="' . $theme_url . '/' . trim($filename) . '" defer></script>' . "\n";
						}
					}
					
					$this->body_end .= $js;
				}

				if ($key == 'js_async') {
					// Асинхронные скрипты темы (в [body_end], не блокируют загрузку).
					$js = '';
					$js_files = explode(',', $value);
					foreach ($js_files as $filename) {
						if(trim($filename) !== '') {
							$js .= "\t\t" . '<script src="' . $theme_url . '/' . trim($filename) . '" async></script>' . "\n";
						}
					}

					$this->body_end .= $js;
				}

				if ($key == 'js_head') {
					// Скрипты, которым необходимо быть в <head> (блокирующие).
					$js = '';
					$js_files = explode(',', $value);
					foreach ($js_files as $filename) {
						if(trim($filename) !== '') {
							$js .= "\t\t" . '<script src="' . $theme_url . '/' . trim($filename) . '"></script>' . "\n";
						}
					}

					$this->head .= $js;
				}

				if ($key == 'favicon') {
					// Список favicon темы через запятую. Пути без ведущего /
					// считаются от папки темы, с ведущим / — от корня сайта.
					$favicon_types = array(
						'ico'  => 'image/x-icon',
						'svg'  => 'image/svg+xml',
						'png'  => 'image/png',
						'gif'  => 'image/gif',
						'webp' => 'image/webp',
						'avif' => 'image/avif',
					);
					$favicon_list = explode(',', $value);
					foreach ($favicon_list as $filename) {
						$filename = trim((string)$filename);
						if ($filename === '') {
							continue;
						}
						if (substr($filename, 0, 1) === '/') {
							$favicon_url = rtrim(SITE_URL, '/') . '/' . ltrim($filename, '/');
						} else {
							$favicon_url = rtrim($theme_url, '/') . '/' . ltrim($filename, '/');
						}
						$favicon_path = parse_url($filename, PHP_URL_PATH);
						$favicon_ext = strtolower(pathinfo((string)$favicon_path, PATHINFO_EXTENSION));
						$favicon_type = isset($favicon_types[$favicon_ext]) ? $favicon_types[$favicon_ext] : '';
						$this->favicon_head .= "\t\t" . '<link rel="icon" href="' . htmlspecialchars($favicon_url, ENT_QUOTES, 'UTF-8') . '"' . ($favicon_type !== '' ? ' type="' . $favicon_type . '"' : '') . '>' . "\n";
					}
				}
				
				if ($key == 'css') {
					$css = '';
					$css_files = explode(',', $value);

					foreach ($css_files as $filename) {
						if (trim($filename) !== '') {
							$css .= "\t\t" . '<link href="' . $theme_url . '/' . trim($filename) . '" rel="stylesheet"  type="text/css" >' . "\n";
						}
					}
					
					$this->head .= $css; 
				}

				if ($key == 'css_footer') {
					// Необязательные стили темы: выводятся в конце body (в [body_end]).
					$css = '';
					$css_files = explode(',', $value);

					foreach ($css_files as $filename) {
						if (trim($filename) !== '') {
							$css .= "\t\t" . '<link href="' . $theme_url . '/' . trim($filename) . '" rel="stylesheet" type="text/css" >' . "\n";
						}
					}

					$this->body_end .= $css;
				}
			}
		}

		// Единые базовые стили (хлебные крошки, уведомления, кнопки) для
		// публичной части и админки. Подключаются до CSS темы, чтобы тема
		// могла переопределить любые правила через #main / .main без !important.
		if ($usercms_css === null) {
			$usercms_css = '1';
		}
		$usercms_files = array();
		$usercms_off = array('', '0', 'false', 'off', 'no');
		if (!in_array(strtolower($usercms_css), $usercms_off, true)) {
			$usercms_on = array('1', 'true', 'on', 'yes');
			if (in_array(strtolower($usercms_css), $usercms_on, true)) {
				$usercms_files = array(SITE_URL . '/user_cms/css/usercms.css');
			} else {
				foreach (explode(',', $usercms_css) as $filename) {
					$filename = trim($filename);
					if ($filename !== '') {
						$usercms_files[] = $theme_url . '/' . ltrim($filename, '/');
					}
				}
			}
		}

		$usercms_head = '';
		foreach ($usercms_files as $filename) {
			$usercms_head .= "\t\t" . '<link href="' . htmlspecialchars($filename, ENT_QUOTES, 'UTF-8') . '" rel="stylesheet" type="text/css">' . "\n";
		}
		if ($usercms_head !== '') {
			$this->head = $usercms_head . $this->head;
		}
	}

	function load_blocks() {
	    // загружаем блоки
		$list_positions = $this->parse_html_for_positions();
		$end_name = (END_NAME == 'back_end') ? "AND back_end = '1'" : "AND back_end='0'";
	    foreach ($list_positions as $position) {
		    $html = '';
		    $sql = "SELECT * FROM activated_modules WHERE type='block' AND position = '" . $this->dbh->escape($position) . "' " . $end_name . " ORDER BY sort ASC";
		    $list_blocks = $this->dbh->query($sql);
		    foreach($list_blocks as $block) {
				if ($this->validate_sections($block['sections'])) {
					$b = $this->load_block($block);
					$this -> head .= isset($b['head']) ? $b['head'] : '';
					$this -> body_end .= isset($b['body_end']) ? $b['body_end'] : '';
					$html .= $b['html'];
				}
		    }
			
			if ($position == 'before_component') {
				$this->page['html'] = $html . $this->page['html'];
			} elseif ($position == 'after_component') {
				$this->page['html'] .= $html;
			} else {
				$this->html = str_replace('[position='.$position.']', $html, $this->html);
			}
	   }
	}
	
   	function load_plugins() {
       	// загружаем плагины
		$list_plugins_positions = $this->parse_html_for_plugins();
		$plugins_count = isset($list_plugins_positions[0]) ? count($list_plugins_positions[0]) : 0;

   		for ($i = 0; $i < $plugins_count; $i++) {
   			$plugin_position = $list_plugins_positions[1][$i];
   			$run_params = $list_plugins_positions[2][$i];
   			$html = '';
   			$sql = "SELECT * FROM activated_modules WHERE type='plugin' AND position = '" . $this->dbh->escape($plugin_position) . "' ORDER BY sort ASC";
   			$list_plugins = $this->dbh->query($sql);
   			
   			foreach($list_plugins as $plugin) {
	   			if ($this->validate_sections($plugin['sections'])) {
					$p = $this->load_plugin($plugin, $run_params);
					$this -> head .= isset($p['head']) ? $p['head'] : '';
					$this -> body_end .= isset($p['body_end']) ? $p['body_end'] : '';
					if (isset($p['json_ld']) && is_array($p['json_ld'])) {
						if (!isset($this->page['json_ld']) || !is_array($this->page['json_ld'])) {
							$this->page['json_ld'] = array();
						}
						$this->page['json_ld'] = array_merge($this->page['json_ld'], $p['json_ld']);
					}
					$html .= $p['html'];
				}
   			}
   			
   			// Заменяем только одно вхождение шорткода за вызов плагина:
   			// одинаковые шорткоды на странице должны получать собственные id/схемы.
   			$needle = '{plugin:'.$plugin_position.'=' . $run_params . '}';
   			$pos = strpos($this->html, $needle);
   			if ($pos !== false) {
   				$this->html = substr_replace($this->html, $html, $pos, strlen($needle));
   			} else {
   				$pos = strpos($this->page['html'], $needle);
   				if ($pos !== false) {
   					$this->page['html'] = substr_replace($this->page['html'], $html, $pos, strlen($needle));
   				}
   			}
   		}
   	}
	
	function load_pre_echo() {
		$title = isset($this->page['title']) ? (string)$this->page['title'] : '';
		$favicon_head = trim($this->favicon_head);
		if ($favicon_head === '') {
			$favicon_head = '<link rel="icon" href="' . htmlspecialchars(rtrim($this->config['site_url'], '/') . '/favicon.ico', ENT_QUOTES, 'UTF-8') . '" type="image/x-icon">';
		}
		$head = '
		<title>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</title>
		<meta charset="utf-8">
		<meta http-equiv="X-UA-Compatible" content="IE=edge">
    	<meta name="viewport" content="width=device-width, initial-scale=1">
		' . $favicon_head;

		$seo_meta = '';
		$json_ld = '';
		$faq_html = '';
		if (END_NAME == 'front_end' && defined('ROOT_DIR') && file_exists(ROOT_DIR . '/user_cms/modules/helpers/helper_schema.php')) {
			require_once(ROOT_DIR . '/user_cms/modules/helpers/helper_schema.php');
			$schema = new helper_schema($this->profile, $this->config);
			$seo = (isset($this->page['seo']) && is_array($this->page['seo'])) ? $this->page['seo'] : array();
			$is_404 = isset($this->component['action']) && $this->component['action'] == '404';
			$noindex = $is_404 || !empty($seo['noindex']);
			$robots = !empty($seo['robots']) ? $seo['robots'] : ($noindex ? 'noindex, follow' : helper_schema::ROBOTS_DEFAULT);
			$request_path = (isset($this->url['request_uri']) && $this->url['request_uri'] !== '') ? $this->url['request_uri'] : '/';
			if (array_key_exists('canonical', $seo)) {
				$canonical = $seo['canonical'];
			} elseif ($is_404) {
				$canonical = '';
			} else {
				$canonical = rtrim(SITE_URL, '/') . ($request_path === '/' ? '/' : $request_path);
			}

			$image = '';
			if (!empty($seo['image'])) {
				$image = $schema->abs_url($seo['image']);
			} elseif (isset($this->profile['default_og_image']) && trim((string)$this->profile['default_og_image']) !== '') {
				$image = $schema->abs_url($this->profile['default_og_image']);
			} elseif (isset($this->profile['logo']) && trim((string)$this->profile['logo']) !== '') {
				$image = $schema->abs_url($this->profile['logo']);
			}
			$image_alt = !empty($seo['image_alt']) ? $seo['image_alt'] : $title;
			$image_ext = $image !== '' ? strtolower(pathinfo((string)parse_url($image, PHP_URL_PATH), PATHINFO_EXTENSION)) : '';
			$image_types = array('jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif');
			$image_type = isset($image_types[$image_ext]) ? $image_types[$image_ext] : '';

			$meta_data = array(
				'title'          => !empty($seo['og_title']) ? $seo['og_title'] : $title,
				'description'    => !empty($seo['og_description']) ? $seo['og_description'] : (isset($this->page['description']) ? $this->page['description'] : ''),
				'keywords'       => isset($this->page['keywords']) ? $this->page['keywords'] : '',
				'robots'         => $robots,
				'canonical'      => $canonical,
				'url'            => $canonical,
				'site_name'      => SITE_NAME,
				'locale'         => defined('SITE_LOCALE') ? SITE_LOCALE : 'ru_RU',
				'type'           => !empty($seo['type']) ? $seo['type'] : 'website',
				'image'          => $image,
				'image_alt'      => $image_alt,
				'image_width'    => isset($seo['image_width']) ? $seo['image_width'] : '',
				'image_height'   => isset($seo['image_height']) ? $seo['image_height'] : '',
				'image_type'     => $image_type,
				'twitter_site'   => isset($this->profile['twitter_site']) ? $this->profile['twitter_site'] : '',
				'twitter_creator'=> isset($this->profile['twitter_creator']) ? $this->profile['twitter_creator'] : '',
				'verification'   => array(
					'google-site-verification' => isset($this->profile['google_verification']) ? $this->profile['google_verification'] : '',
					'yandex-verification'      => isset($this->profile['yandex_verification']) ? $this->profile['yandex_verification'] : '',
				),
			);
			foreach (array('published_time', 'modified_time', 'article_author', 'article_section', 'article_tags', 'price_amount', 'price_currency', 'availability', 'condition') as $key) {
				if (isset($seo[$key])) {
					$meta_data[$key] = $seo[$key];
				}
			}
			$seo_meta = $schema->render_meta($meta_data);

			$nodes = array();
			$nodes[] = $schema->organization_node();
			$nodes[] = $schema->website_node();
			if (isset($this->page['json_ld']) && is_array($this->page['json_ld'])) {
				foreach ($this->page['json_ld'] as $node) {
					$nodes[] = $node;
				}
			}

			$page_schema_type = '';
			$page_schema_data = array();
			$page_id = isset($this->page['page_id']) ? (int)$this->page['page_id'] : 0;
			if ($page_id > 0 && $this->dbh) {
				try {
					$schema_table = $this->dbh->row("SELECT name FROM sqlite_master WHERE type='table' AND name='page_schema'");
					if (!empty($schema_table)) {
						$schema_row = $this->dbh->row("SELECT schema_type, data FROM page_schema WHERE main_id = " . $page_id);
						if (is_array($schema_row)) {
							$page_schema_type = isset($schema_row['schema_type']) ? trim((string)$schema_row['schema_type']) : '';
							$schema_decoded = isset($schema_row['data']) ? json_decode($schema_row['data'], true) : null;
							if (is_array($schema_decoded)) {
								$page_schema_data = $schema_decoded;
							}
						}
					}
				} catch (Exception $e) {
					$page_schema_type = '';
					$page_schema_data = array();
				}
			}
			$faq = isset($page_schema_data['faq']) ? $page_schema_data['faq'] : array();
			$page_context = array(
				'url' => $canonical,
				'title' => $title,
				'description' => isset($this->page['description']) ? (string)$this->page['description'] : '',
				'image' => $image,
				'published_time' => isset($seo['published_time']) ? $seo['published_time'] : '',
				'modified_time' => isset($seo['modified_time']) ? $seo['modified_time'] : '',
			);
			if ($page_schema_type !== '' && $page_schema_type !== 'none') {
				if ($page_schema_type === 'FAQPage') {
					$faq_node = $schema->faq_node($faq, $page_context);
					if ($faq_node) {
						$nodes[] = $faq_node;
					}
				} else {
					$page_node = $schema->build_page_node($page_schema_type, $page_schema_data, $page_context);
					if ($page_node) {
						$nodes[] = $page_node;
					}
					if (!empty($faq)) {
						$faq_node = $schema->faq_node($faq, $page_context);
						if ($faq_node) {
							$nodes[] = $faq_node;
						}
					}
				}
			} elseif (!empty($faq)) {
				$faq_node = $schema->faq_node($faq, $page_context);
				if ($faq_node) {
					$nodes[] = $faq_node;
				}
			}
			if (!empty($faq)) {
				$faq_html = $schema->faq_html($faq);
			}
			$json_ld = $schema->render_json_ld($nodes);
		} else {
			if (!empty($this->page['description'])) {
				$seo_meta .= '<meta name="description" content="' . htmlspecialchars((string)$this->page['description'], ENT_QUOTES, 'UTF-8') . '">';
			}
			if (!empty($this->page['keywords'])) {
				if ($seo_meta !== '') {
					$seo_meta .= "\n\t\t";
				}
				$seo_meta .= '<meta name="keywords" content="' . htmlspecialchars((string)$this->page['keywords'], ENT_QUOTES, 'UTF-8') . '">';
			}
		}

		if ($seo_meta !== '') {
			$head .= "\n\t\t" . $seo_meta;
		}
		$head .= "\n" . $this -> head;
		if ($json_ld !== '') {
			$head .= "\n\t\t" . $json_ld;
		}
		if ($faq_html !== '' && isset($this->page['html'])) {
			$this->page['html'] .= "\n" . $faq_html;
		}
		$this->html = str_replace('[head]', $head, $this->html);
		$this->html = str_replace('[component]', $this -> page['html'], $this->html);

		// Шорткод [body_end] — отложенные/асинхронные скрипты и стили в конце body.
		// Если шорткода в шаблоне нет, выводим их перед </body>, чтобы ничего не потерялось.
		if (strpos($this->html, '[body_end]') !== false) {
			$this->html = str_replace('[body_end]', $this -> body_end, $this->html);
		} elseif ($this -> body_end !== '' && strpos($this->theme['file'], 'ajax') !== 0) {
			$body_end_pos = stripos($this->html, '</body>');
			if ($body_end_pos !== false) {
				$this->html = substr($this->html, 0, $body_end_pos) . $this -> body_end . substr($this->html, $body_end_pos);
			} else {
				$this->html .= $this -> body_end;
			}
		}
		if (strpos($this->theme['file'], 'ajax') !== 0) {
			$this->html .= "\n<!-- UserCms " . USER_CMS_VERSION . " - " . date('d.m.Y H:i') . " -->";
		}
		if (isset($this -> page['html_maintanance']  )) {
			$this->html .= $this -> page['html_maintanance'] ;
		}

	}

	protected function load_site_profile() {
		if (!$this->dbh) {
			return array();
		}
		try {
			$table = $this->dbh->row("SELECT name FROM sqlite_master WHERE type='table' AND name='site_profile'");
			if (empty($table)) {
				return array();
			}
			$row = $this->dbh->row("SELECT * FROM site_profile WHERE id = 1");
			return is_array($row) ? $row : array();
		} catch (Exception $e) {
			return array();
		}
	}

     function __destruct() {
       	// закрываем соединение с базой
   		$this -> db_close();
    }

   	//////////////// вспомогательные функции

	protected function parse_url() {
		$url = array();
		$url['our_component_name'] = '';
		$url['actions'] = array();
		$url['params'] = array();
		
        // Определяем схему запроса с учётом reverse-proxy: за балансировщиком HTTPS приходит как http,
        // реальный протокол отдаёт X-Forwarded-Proto (nginx/apache за прокси). По умолчанию http.
        $protocol = 'http://';
        if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strcasecmp($_SERVER['HTTP_X_FORWARDED_PROTO'], 'https') === 0) {
            $protocol = 'https://';
        } elseif (!empty($_SERVER['HTTPS']) && strcasecmp($_SERVER['HTTPS'], 'off') !== 0) {
            $protocol = 'https://';
        } elseif (!empty($_SERVER['REQUEST_SCHEME']) && strcasecmp($_SERVER['REQUEST_SCHEME'], 'https') === 0) {
            $protocol = 'https://';
        }

        $pre = $protocol . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];

        // Убираем site_url из текущего URL без учёта схемы (http/https за прокси могут отличаться
        // от записанного в config.ini — это НЕ ошибка, урл "совпадает"; раньше здесь был exit('Error #1 ...')).
        if (!empty($this->config['site_url'])) {
            $siteHostPath = rtrim(preg_replace('#^https?://#i', '', $this->config['site_url']), '/');
            $currentHostPath = rtrim(preg_replace('#^https?://#i', '', $pre), '/');
            if ($siteHostPath !== '' && stripos($currentHostPath, $siteHostPath) === 0) {
                $stripped = substr($currentHostPath, strlen($siteHostPath));
                $pre = ($stripped === false ? '' : $stripped);
            } else {
                // config действительно не совпал (другой хост/путь после миграции) — не убиваем сайт,
                // работаем от REQUEST_URI
                $pre = $_SERVER['REQUEST_URI'];
            }
        }
        // если в начале всё же осталась схема (site_url с другим протоколом) — срезаем её, не фаталим
        if (preg_match('#^https?://[^/]+#i', $pre)) {
            $pre = preg_replace('#^https?://[^/]+#i', '', $pre);
        }
        if ($pre === '' || $pre === false) {
            $pre = '/';
        }
		
		// обрезаем слэши в конце урла
		$default_pre_len = $current_pre_len = mb_strlen(str_replace('//', '/', $pre), 'UTF-8');
		while($current_pre_len > 1 && mb_substr($pre, -1) == '/') {
			$pre = mb_substr($pre, 0, $current_pre_len-1, 'UTF-8');
			$current_pre_len = mb_strlen($pre, 'UTF-8');
		}
		if($default_pre_len !== $current_pre_len || strpos($pre, '//') !== false) { // убрали минимум 1 слэш - редиректим на новый урл
			while (strpos($pre, '//') !== false) {
				$pre = str_replace('//', '/', $pre);
			}
			$target = $this->config['site_url'] . $pre;
			header('HTTP/1.1 301 Moved Permanently');
			header('Location: ' . str_replace('&amp;', '&', $target));
			exit();
		}
		
        $pos = strpos($pre, '?');
        if ($pos !== false) $pre = substr($pre, 0, $pos);

		$url['request_uri'] = $pre;
        define('IS_MAIN_PAGE', $pre == '/');
		
		$pre = explode('/', $pre);


		// разная разбивка URL в зависимости от того находимся ли мы в админ панели или нет
		if($pre[1] == 'admin') {
			define('END_NAME', 'back_end');
			if( ! isset($pre[2])) {
				$url['our_component_name']='pages';
			} else {
				$url['our_component_name'] = $pre[2];
			}
			$i=3;
		} else {
			define('END_NAME', 'front_end');
			if (strpos($pre[1], '=') === false) {
				$url['our_component_name'] = $pre[1];
				$i=2;
			} else {
				$i=1;
			}
		}
		
		while($i <= count($pre)) {
			if(!empty($pre[$i])) {
				if(strpos($pre[$i], '=') !== false) {
					$pre2 = explode('=', $pre[$i]);
					$url['params'][$pre2[0]] = $pre2[1];
				} 
				else {
					$url['actions'][] = $pre[$i];
				}
			}
			$i++; 
		}
		if(count($url['actions'])==0) {
			$url['actions'][0]='index';
		}
		// склеиваем index.php, index.html, index.htm, index c /
		if($url['our_component_name'] == 'index.php' or $url['our_component_name'] == 'index.html' or $url['our_component_name'] == 'index.htm' or $url['our_component_name'] == 'index' ) {
			header('HTTP/1.1 301 Moved Permanently');
			header('Location: ' . $this->config['site_url']); 
			exit();
		}

		return $url;
	}

	function db_connect() {
		$helper_path = '';
		if(file_exists(ROOT_DIR . '/modules/helpers/sqlite_pdo.php')) {
			$helper_path = ROOT_DIR . '/modules/helpers/sqlite_pdo.php';
		} else {
			$helper_path = ROOT_DIR . '/user_cms/modules/helpers/sqlite_pdo.php';
		}
		require_once($helper_path);
		$dbh = new DB("sqlite:". ROOT_DIR ."/db.sqlite");
		if($this->config['db_error_reporting']){
			$dbh->error = true;
		}

    	return $dbh;
	}
	function db_close() {
		$this -> dbh = NULL;
	}

	function set_error_reporting() {
        $constants = array(
            'E_ERROR' => E_ERROR,
            'E_WARNING' => E_WARNING,
            'E_PARSE' => E_PARSE,
            'E_NOTICE' => E_NOTICE,
            'E_CORE_ERROR' => E_CORE_ERROR,
            'E_CORE_WARNING' => E_CORE_WARNING,
            'E_COMPILE_ERROR' => E_COMPILE_ERROR,
            'E_COMPILE_WARNING' => E_COMPILE_WARNING,
            'E_USER_ERROR' => E_USER_ERROR,
            'E_USER_WARNING' => E_USER_WARNING,
            'E_USER_NOTICE' => E_USER_NOTICE,
            'E_STRICT' => E_STRICT,
            'E_RECOVERABLE_ERROR' => E_RECOVERABLE_ERROR,
            'E_USER_DEPRECATED' => E_USER_DEPRECATED,
            'E_ALL' => E_ALL
        );
        $total_value = 0;
        foreach ($constants as $name => $value) {
            if (strpos($this->config['error_reporting'], $name) !== false) $total_value = $total_value | $value;
        }
		error_reporting($total_value);
	}
	
	function load_addon($addon) {
		$full_name = 'controller_addon_' . $addon['module_dir'];
		$full_name_core = 'controller_addon_core_' . $addon['module_dir'];
		if (class_exists($full_name, true)) {
			$a = new $full_name($this->config, $this->url, $addon['module_dir'], $this->dbh);
		} else {
			$a = new $full_name_core($this->config, $this->url, $addon['module_dir'], $this->dbh);
		}
		return $a->action_index($addon);
	}
	
	function load_block($block, $action='index') {
        $full_name = 'controller_block_' . $block['module_dir'];
        $full_name_core = 'controller_block_core_' . $block['module_dir'];
		if (class_exists($full_name, true)) {
			$b = new $full_name($this->config, $this->url, $block['module_dir'], $this->dbh);
		} else {
			$b = new $full_name_core($this->config, $this->url, $block['module_dir'], $this->dbh);			
		}
        $full_action_name = 'action_' . $action;
        return $b->$full_action_name($block);
    }
	
	function load_plugin($plugin, $run_params='') {
		$full_name = 'controller_plugin_' . $plugin['module_dir'];
		$full_name_core = 'controller_plugin_core_' . $plugin['module_dir'];
		if (class_exists($full_name, true)) {
			$p = new $full_name($this->config, $this->url, $plugin['module_dir'], $this->dbh);
		} else {
			$p = new $full_name_core($this->config, $this->url, $plugin['module_dir'], $this->dbh);			
		}
		$p->run_params = $run_params; // добавляем объекту свойство, содержащее строку с параметрами, передаваемыми в шаблоне
		return $p->action_index($plugin);
	}

	function parse_html_for_positions() {
		preg_match_all("/\[position\=(.*)\]/U", $this->html ,  $out); 
		$positions = $out[1];
		$positions[] = 'before_component';
		$positions[] = 'after_component';
		return $positions;
	}

	function parse_html_for_plugins() {
		if(strpos($this->page['html'],'<textarea') !== false) {
            $html = $this->html.preg_replace('/<textarea(?!<\/textarea>)[\s\S]+?<\/textarea>/', '', $this->page['html']);
		} else {
			$html = $this->html . $this->page['html'];
		}
		preg_match_all("/\{plugin:(.*)\=(.*)\}/U", $html ,  $out); 
		return $out;
	}
	
	
	public function validate_sections($sections) {
		if (!$sections) {
			return true;
		}
		
		$sections = unserialize($sections);
		
		if (empty($this->url['our_component_name'])) { // главная
			$main_id = 1;			
		} elseif (($this->component['name'] == 'pages' && $this->component['action'] == 404) || !$this->component['info']) {
			$main_id = 0;
		} else {
			$main_id = $this->component['info']['id'];
		}

		if ($sections['type'] == 'choosed') { // на выбранных
			return in_array($main_id, $sections['values']);
		} else { // на всех, кроме выбранных
			return !in_array($main_id, $sections['values']);
		}
	}
}

function out($var, $var_name = '') {
	echo '<pre style="outline: 1px dashed red;padding:5px;margin:10px;color:white;background:black;">';
	if( ! empty($var_name)) {
		echo '<h3>' . $var_name . '</h3>';
	}
	if(is_string($var)){
		$var = htmlspecialchars($var);
	}
	print_r($var);
	echo '</pre>';
}

function out2($var, $var_name = '') {
	echo '<pre style="outline: 1px dashed red;padding:5px;margin:10px;color:white;background:black;">';
	if( ! empty($var_name)) {
		echo '<h3>' . $var_name . '</h3>';
	}
	var_dump($var);
	echo '</pre>';
}



function autoloader($class_name) {
	$core_dir        = '/user_cms';
	$module_type_dir = '/components';
	$module_name_dir = '/pages';
	$end_name        = '';
    if (in_array($class_name, array('component', 'model', 'addon', 'block', 'plugin', 'module'))) {
        require_once(ROOT_DIR . '/user_cms/modules/' . $class_name . '.php');
    }
    elseif(strpos($class_name, 'controller_') === 0 OR strpos($class_name, 'model_') === 0) {
    	$file_name =  str_replace( array('controller_','model_'), '', $class_name);
        
  		if(strpos($file_name, 'component_') === 0) {
  			$module_type_dir = '/components';
  			$end_name        = '/' . END_NAME;
  		}
  		elseif(strpos($file_name, 'addon_') === 0) {
  			$module_type_dir = '/addons';
  		}
  		elseif(strpos($file_name, 'plugin_') === 0) {
  			$module_type_dir = '/plugins';
  		}
  		elseif(strpos($file_name, 'block_') === 0) {
  			$module_type_dir = '/blocks';
  		}
  		$module_name_dir =  str_replace(array('component_', 'addon_', 'plugin_', 'block_'), '', $file_name);
  		$core_dir = (strpos($module_name_dir, 'core_') === 0) ? '/user_cms' : '';
  		$module_name_dir =  str_replace('core_', '', $module_name_dir);

  		$f = ROOT_DIR . $core_dir .  '/modules' . $module_type_dir . '/' . $module_name_dir . $end_name . '/' . $class_name . '.php';
		//echo $f. '<br>';
    	if(  file_exists($f)) {
           	require_once($f);
        }
    }
} 

spl_autoload_register('autoloader');
