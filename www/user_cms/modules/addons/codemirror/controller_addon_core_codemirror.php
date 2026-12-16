<?php


class controller_addon_core_codemirror extends addon  {

	public function action_index() {

		$this->page['head']  = "\t\t<!-- START codemirror -->\n";
		
		$this->page['head'] .= $this->add_css_file('https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.58.2/codemirror.min.css') ;
		$this->page['head'] .= $this->add_js_file ('https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.58.2/codemirror.min.js') ;
		$this->page['head'] .= $this->add_css_file('https://codemirror.net/theme/blackboard.css') ;
		$this->page['head'] .= $this->add_js_file ('https://codemirror.net/mode/xml/xml.js') ;
		$this->page['head'] .= $this->add_js('

			(function () {
				function initCodeMirror() {
					var textarea = document.getElementById("code_editor");
					if (!textarea || typeof CodeMirror === "undefined") {
						return;
					}
					CodeMirror.fromTextArea(textarea, {
						mode: "text/html",
						theme: "blackboard",
						lineNumbers: true
					});
				}
				if (document.readyState === "loading") {
					document.addEventListener("DOMContentLoaded", initCodeMirror);
				} else {
					initCodeMirror();
				}
			})();

		') ;

		$this->page['head']  .= "\t\t<!-- END codemirror -->\n";
		return $this->page;
	}

}
