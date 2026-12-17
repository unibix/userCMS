<?php 

class controller_component_core_config extends component {
	
	public function action_index() {
    
        if(isset($this->url['params']['success']) && $this->url['params']['success'] == 'edited') {
            $this->data['success'] = 'Настройки сайта обновлены';
        } elseif(isset($this->url['params']['success']) && $this->url['params']['success'] == 'profile_edited') {
            $this->data['success'] = 'Профиль организации и SEO-настройки обновлены';
        } else {
            $this->data['success'] = '';
        }
        $this->data['themes'] = $this->model->get_themes();
        //$config = $this->model->get_config();
        $this->data['errors'] = array();
        
        $this->data['zones'] = DateTimeZone::listIdentifiers();

        if(!$data = $this->model->get_config()) {
            $this->data['errors'][] = 'Не удалось загрузить файл с настройками';
        }
        
        if(isset($_POST['edit_config'])){
        
            if(isset($_POST['site_name']) && !empty($_POST['site_name'])) {
                $data['site_name'] = $_POST['site_name'];
            } else {
                $data['site_name'] = $_POST['site_name'];
            }
            
            if(isset($_POST['site_url']) && !empty($_POST['site_url'])) {
                $data['site_url'] = $_POST['site_url'];
            }
            
            if(isset($_POST['site_slogan']) && !empty($_POST['site_slogan'])) {
                $data['site_slogan'] = $_POST['site_slogan'];
            } else {
                $data['site_slogan'] = '';
            }

            if(isset($_POST['site_address']) && !empty($_POST['site_address'])) {
                $data['site_address'] = $_POST['site_address'];
            } else {
                $data['site_address'] = '';
            }

            if(isset($_POST['site_email']) && !empty($_POST['site_email'])) {
                $data['site_email'] = $_POST['site_email'];
            }

            if(isset($_POST['site_email2']) && !empty($_POST['site_email2'])) {
                $data['site_email2'] = $_POST['site_email2'];
            }

            if(isset($_POST['site_phone']) && !empty($_POST['site_phone'])) {
                $data['site_phone'] = $_POST['site_phone'];
                $data['site_phone_f'] = preg_replace('/[^0-9\+]/', '', $_POST['site_phone']);
            }
           
            if(isset($_POST['site_theme']) && !empty($_POST['site_theme'])) {
                $data['site_theme'] = $_POST['site_theme'];
            } else {
                $data['site_theme'] = 'default';
            }
            
            if(isset($_POST['error_reporting']) && !empty($_POST['error_reporting'])) {
                $data['error_reporting'] = $_POST['error_reporting'];
            } else {
                $data['error_reporting'] = '0';
            }

            if(isset($_POST['timezone']) && !empty($_POST['timezone'])) {
                $data['timezone'] = $_POST['timezone'];
            } else {
                $data['timezone'] = 'Europe/Moscow';
            }
            
            if(isset($_POST['db_error_reporting']) && !empty($_POST['db_error_reporting'])) {
                $data['db_error_reporting'] = $_POST['db_error_reporting'];
            } else {
                $data['db_error_reporting'] = '0';
            }

            if(isset($_POST['maintenance']) && !empty($_POST['maintenance'])) {
                $data['maintenance'] = $_POST['maintenance'];
            } else {
                $data['maintenance'] = '0';
            }
            
            if(!$this->data['errors']) {
                if($this->model->update_config($data)) {
                    $this->redirect(SITE_URL . '/admin/config/success=edited');
                }
            }
        }
        
        $profile = $this->model->get_site_profile();
        if (isset($_POST['edit_profile'])) {
            $posted = $this->model->site_profile_defaults();
            foreach ($posted as $key => $default) {
                if ($key === 'org_type' || $key === 'updated_at') {
                    continue;
                }
                if (isset($_POST[$key])) {
                    $posted[$key] = trim((string)$_POST[$key]);
                }
            }

            $allowed_types = array('Organization', 'LocalBusiness', 'Store', 'OnlineStore', 'ProfessionalService', 'Corporation', 'Person', 'none');
            $org_type = isset($_POST['org_type']) ? (string)$_POST['org_type'] : 'Organization';
            $posted['org_type'] = in_array($org_type, $allowed_types, true) ? $org_type : 'Organization';

            if ($posted['language'] === '' || !preg_match('/^[a-zA-Z]{2,3}([_-][a-zA-Z0-9]{2,8})*$/', $posted['language'])) {
                $posted['language'] = 'ru';
            } else {
                $posted['language'] = strtolower(str_replace('_', '-', $posted['language']));
            }
            if ($posted['locale'] !== '' && !preg_match('/^[a-z]{2,3}(_[A-Z]{2})?$/', $posted['locale'])) {
                $this->data['errors'][] = 'Локаль (og:locale) должна быть в формате ru_RU';
            }
            if ($posted['lat'] !== '' && !is_numeric($posted['lat'])) {
                $this->data['errors'][] = 'Широта должна быть числом';
            }
            if ($posted['lng'] !== '' && !is_numeric($posted['lng'])) {
                $this->data['errors'][] = 'Долгота должна быть числом';
            }
            if (isset($posted['logo']) && $posted['logo'] !== '' && !preg_match('#^(https?://|/)#i', $posted['logo'])) {
                $posted['logo'] = '/' . $posted['logo'];
            }
            if (isset($posted['default_og_image']) && $posted['default_og_image'] !== '' && !preg_match('#^(https?://|/)#i', $posted['default_og_image'])) {
                $posted['default_og_image'] = '/' . $posted['default_og_image'];
            }

            $limits = array(
                'name' => 255, 'legal_name' => 255, 'phone' => 255, 'email' => 255,
                'price_range' => 255, 'twitter_site' => 255, 'twitter_creator' => 255,
                'google_verification' => 255, 'yandex_verification' => 255,
                'tax_id' => 255, 'registration_number' => 255,
                'description' => 2000, 'opening_hours' => 1000, 'same_as' => 4000,
            );
            foreach ($limits as $key => $limit) {
                if (isset($posted[$key]) && mb_strlen($posted[$key], 'UTF-8') > $limit) {
                    $posted[$key] = mb_substr($posted[$key], 0, $limit, 'UTF-8');
                }
            }

            if (!$this->data['errors']) {
                if ($this->model->update_site_profile($posted)) {
                    $this->redirect(SITE_URL . '/admin/config/success=profile_edited');
                } else {
                    $this->data['errors'][] = 'Не удалось сохранить профиль организации';
                }
            }
            $profile = $posted;
        }
        $this->data['profile'] = $profile;
        if (!isset($data['site_url'])) {
            $data['site_url'] = '';
        }
        
        $this->data['config'] = $data;

        // Предупреждаем после смены темы, если в её index.tpl нет обязательных шорткодов.
        $this->load_helper('theme_shortcodes');
        $this->data['theme_shortcode_warning'] = $this->theme_shortcodes_warning_for_theme(
            isset($data['site_theme']) ? (string)$data['site_theme'] : ''
        );
        
        $this->data['bread_crumbs'] = 'Вы на главной странице.';
        $this->data['page_name'] = 'Настройки';

        $page['title'] = 'Настройки';
        $page['keywords'] = 'другие ключи';
        $page['description'] = 'другое описание';
        $page['html'] = $this->load_view();

        return $page;
    }

    /**
     * Проверяет index.tpl темы на наличие [head], [body_end], [component].
     * Возвращает HTML-безопасный текст предупреждения или пустую строку.
     */
    private function theme_shortcodes_warning_for_theme($theme_name) {
        if ($theme_name === '' || strpos($theme_name, '/') !== false || strpos($theme_name, '\\') !== false
            || $theme_name === '.' || $theme_name === '..') {
            return '';
        }
        if (!function_exists('theme_shortcodes_scan')) {
            return '';
        }

        $paths = array(
            ROOT_DIR . '/themes/' . $theme_name . '/index.tpl',
            ROOT_DIR . '/user_cms/themes/' . $theme_name . '/index.tpl',
        );
        $tpl_path = '';
        foreach ($paths as $path) {
            if (is_file($path)) {
                $tpl_path = $path;
                break;
            }
        }
        if ($tpl_path === '') {
            return '';
        }

        $content = @file_get_contents($tpl_path);
        $scan = theme_shortcodes_scan($content === false ? '' : $content);
        $missing = theme_shortcodes_missing_root($scan);
        if (empty($missing)) {
            return '';
        }

        return 'Тема «' . theme_shortcodes_escape_brackets($theme_name) . '»: '
            . theme_shortcodes_warning_html('index.tpl', $missing);
    }
}