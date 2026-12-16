(function () {
    'use strict';

    function init() {
        var nav = document.getElementById('site-nav');
        var toggle = document.querySelector('.nav-toggle');

        if (nav && toggle) {
            if (!nav.children.length) {
                toggle.hidden = true;
            } else {
                toggle.addEventListener('click', function () {
                    var opened = nav.classList.toggle('is-open');
                    toggle.setAttribute('aria-expanded', opened ? 'true' : 'false');
                });

                document.addEventListener('keydown', function (event) {
                    if (event.key === 'Escape' && nav.classList.contains('is-open')) {
                        nav.classList.remove('is-open');
                        toggle.setAttribute('aria-expanded', 'false');
                        toggle.focus();
                    }
                });
            }
        }

        var layout = document.querySelector('.site-layout');
        var aside = document.querySelector('.site-aside');

        if (layout && aside) {
            var hasAside = aside.children.length > 0;
            aside.hidden = !hasAside;
            layout.classList.toggle('has-aside', hasAside);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
