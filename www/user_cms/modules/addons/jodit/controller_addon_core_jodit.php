<?php
class controller_addon_core_jodit extends addon {
	function action_index() {
    // Редактор не нужен для первой отрисовки: стили и скрипты выводим
    // в конце body ([body_end]), скрипт — с defer.
    $this->page['head'] = '';
    $this->page['body_end']  = '<!-- START jodit editor  -->' . "\n\t";
    $this->page['body_end'] .= $this->add_css_file(SITE_URL . '/user_cms/modules/addons/jodit/jodit.min.css'). "\n\t";
    $this->page['body_end'] .= $this->add_js_defer_file(SITE_URL . '/user_cms/modules/addons/jodit/jodit.min.js'). "\n\t";
    $this->page['body_end'] .= $this->add_js(
    "(function () {
		function initJodit() {
			if (typeof Jodit === 'undefined') {
				return;
			}
			var textareas = document.querySelectorAll('textarea.wysiwyg');
			for (var i = 0; i < textareas.length; i++) {
				new Jodit(textareas[i], {
					uploader: {
						url: '" . SITE_URL . "/user_cms/modules/addons/jodit/connector/index.php?action=fileUpload'
					},
					filebrowser: {
						ajax: {
							url: '" . SITE_URL . "/user_cms/modules/addons/jodit/connector/index.php'
						}
					},
					minHeight: 350
				});
			}
		}
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', initJodit);
		} else {
			initJodit();
		}
	 })();"

    ) 

    . "\n\t";
   
    $this->page['body_end'] .= '<!-- END jodit editor -->' . "\n\t";
		return $this->page;
	}

} 
