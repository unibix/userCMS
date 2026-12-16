/**
 * Быстрый доступ к админке: перетаскивание панели и запоминание позиции.
 * Без зависимостей, ES5 (поддержка старых браузеров).
 */
(function (window, document) {
    'use strict';

    var STORAGE_PREFIX = 'uqa_panel_position_';
    var MOVE_THRESHOLD = 2;

    function clamp(value, min, max) {
        if (value < min) {
            return min;
        }
        if (value > max) {
            return max;
        }
        return value;
    }

    function addClass(el, cls) {
        if (el.classList) {
            el.classList.add(cls);
            return;
        }
        if ((' ' + el.className + ' ').indexOf(' ' + cls + ' ') === -1) {
            el.className += (el.className ? ' ' : '') + cls;
        }
    }

    function removeClass(el, cls) {
        if (el.classList) {
            el.classList.remove(cls);
            return;
        }
        el.className = (' ' + el.className + ' ').replace(' ' + cls + ' ', ' ').replace(/^\s+|\s+$/g, '');
    }

    function setupPanel(panel) {
        if (panel.getAttribute('data-uqa-ready') === '1') {
            return;
        }
        panel.setAttribute('data-uqa-ready', '1');

        var handle = panel.querySelector('[data-uqa-handle]');
        if (!handle) {
            return;
        }

        var storageKey = STORAGE_PREFIX + (panel.getAttribute('data-uqa-storage') || 'default');
        var state = {
            positioned: false,
            left: null,
            top: null,
            dragging: false,
            moved: false,
            pointerId: null,
            startX: 0,
            startY: 0,
            startLeft: 0,
            startTop: 0,
            beforePositioned: false,
            beforeLeft: null,
            beforeTop: null
        };

        function viewportSize() {
            var docEl = document.documentElement;
            return {
                width: docEl.clientWidth || window.innerWidth || 0,
                height: docEl.clientHeight || window.innerHeight || 0
            };
        }

        function clampPosition(left, top) {
            var vp = viewportSize();
            var rect = panel.getBoundingClientRect();
            var width = rect.width || panel.offsetWidth || 0;
            var height = rect.height || panel.offsetHeight || 0;
            var maxLeft = Math.max(0, vp.width - width);
            var maxTop = Math.max(0, vp.height - height);

            return {
                left: clamp(left, 0, maxLeft),
                top: clamp(top, 0, maxTop)
            };
        }

        function applyPosition(left, top, persist) {
            var pos = clampPosition(left, top);
            state.positioned = true;
            state.left = pos.left;
            state.top = pos.top;

            panel.style.left = Math.round(pos.left) + 'px';
            panel.style.top = Math.round(pos.top) + 'px';
            panel.style.bottom = 'auto';
            panel.style.transform = 'none';

            if (persist) {
                savePosition();
            }

            return pos;
        }

        function savePosition() {
            if (!state.positioned || state.left === null || state.top === null) {
                return;
            }
            try {
                window.localStorage.setItem(
                    storageKey,
                    '{"left":' + state.left + ',"top":' + state.top + '}'
                );
            } catch (e) {
                // localStorage может быть недоступен (приватный режим, политика браузера).
            }
        }

        function loadPosition() {
            var raw;
            var pos;
            try {
                raw = window.localStorage.getItem(storageKey);
            } catch (e) {
                return null;
            }
            if (!raw) {
                return null;
            }
            try {
                pos = window.JSON ? window.JSON.parse(raw) : null;
            } catch (e) {
                return null;
            }
            if (!pos || typeof pos.left !== 'number' || typeof pos.top !== 'number'
                || !isFinite(pos.left) || !isFinite(pos.top)) {
                return null;
            }
            return pos;
        }

        function resetPosition() {
            state.positioned = false;
            state.left = null;
            state.top = null;
            panel.style.left = '';
            panel.style.top = '';
            panel.style.bottom = '';
            panel.style.transform = '';
            try {
                window.localStorage.removeItem(storageKey);
            } catch (e) {
                // Игнорируем недоступное хранилище.
            }
        }

        function beginDrag(clientX, clientY) {
            var rect = panel.getBoundingClientRect();
            state.dragging = true;
            state.moved = false;
            state.startX = clientX;
            state.startY = clientY;
            state.startLeft = rect.left;
            state.startTop = rect.top;
            state.beforePositioned = state.positioned;
            state.beforeLeft = state.left;
            state.beforeTop = state.top;

            // Переводим панель из CSS-центрирования в абсолютные координаты.
            panel.style.left = rect.left + 'px';
            panel.style.top = rect.top + 'px';
            panel.style.bottom = 'auto';
            panel.style.transform = 'none';
            addClass(panel, 'uqa-dragging');
        }

        function moveDrag(clientX, clientY) {
            if (!state.dragging) {
                return;
            }
            if (!state.moved) {
                if (Math.abs(clientX - state.startX) <= MOVE_THRESHOLD
                    && Math.abs(clientY - state.startY) <= MOVE_THRESHOLD) {
                    return;
                }
                state.moved = true;
            }
            applyPosition(
                state.startLeft + clientX - state.startX,
                state.startTop + clientY - state.startY,
                false
            );
        }

        function finishDrag() {
            if (!state.dragging) {
                return;
            }
            state.dragging = false;
            removeClass(panel, 'uqa-dragging');

            if (state.moved) {
                state.positioned = true;
                savePosition();
            } else if (state.beforePositioned) {
                applyPosition(state.beforeLeft, state.beforeTop, false);
            } else {
                resetPosition();
            }
        }

        function onPointerMove(e) {
            if (!state.dragging || (state.pointerId !== null && e.pointerId !== state.pointerId)) {
                return;
            }
            if (e.cancelable) {
                e.preventDefault();
            }
            moveDrag(e.clientX, e.clientY);
        }

        function onPointerUp(e) {
            if (!state.dragging) {
                return;
            }
            if (state.pointerId !== null && e.pointerId !== undefined && e.pointerId !== state.pointerId) {
                return;
            }
            finishDrag();
            removePointerListeners();
        }

        function onPointerCancel(e) {
            if (!state.dragging) {
                return;
            }
            if (state.pointerId !== null && e.pointerId !== undefined && e.pointerId !== state.pointerId) {
                return;
            }
            finishDrag();
            removePointerListeners();
        }

        function addPointerListeners() {
            window.addEventListener('pointermove', onPointerMove, false);
            window.addEventListener('pointerup', onPointerUp, false);
            window.addEventListener('pointercancel', onPointerCancel, false);
            window.addEventListener('blur', onPointerCancel, false);
        }

        function removePointerListeners() {
            window.removeEventListener('pointermove', onPointerMove, false);
            window.removeEventListener('pointerup', onPointerUp, false);
            window.removeEventListener('pointercancel', onPointerCancel, false);
            window.removeEventListener('blur', onPointerCancel, false);
        }

        if (window.PointerEvent) {
            handle.addEventListener('pointerdown', function (e) {
                if (state.dragging) {
                    return;
                }
                if (e.isPrimary === false) {
                    return;
                }
                if (typeof e.button === 'number' && e.button !== 0) {
                    return;
                }
                state.pointerId = e.pointerId;
                beginDrag(e.clientX, e.clientY);
                try {
                    handle.setPointerCapture(e.pointerId);
                } catch (err) {
                    // В некоторых браузерах захват недоступен — работаем через window.
                }
                addPointerListeners();
            }, false);

            handle.addEventListener('lostpointercapture', function () {
                if (state.dragging) {
                    finishDrag();
                    removePointerListeners();
                }
            }, false);
        } else {
            var onMouseMove = function (e) {
                if (!state.dragging) {
                    return;
                }
                if (e.cancelable) {
                    e.preventDefault();
                }
                moveDrag(e.clientX, e.clientY);
            };
            var onMouseUp = function () {
                if (!state.dragging) {
                    return;
                }
                finishDrag();
                document.removeEventListener('mousemove', onMouseMove, false);
                document.removeEventListener('mouseup', onMouseUp, false);
            };
            var onTouchMove = function (e) {
                if (!state.dragging || !e.touches || !e.touches.length) {
                    return;
                }
                if (e.cancelable) {
                    e.preventDefault();
                }
                moveDrag(e.touches[0].clientX, e.touches[0].clientY);
            };
            var onTouchEnd = function () {
                if (!state.dragging) {
                    return;
                }
                finishDrag();
                document.removeEventListener('touchmove', onTouchMove, false);
                document.removeEventListener('touchend', onTouchEnd, false);
                document.removeEventListener('touchcancel', onTouchEnd, false);
            };

            handle.addEventListener('mousedown', function (e) {
                var button = typeof e.button === 'number' ? e.button : 0;
                if (state.dragging || button !== 0) {
                    return;
                }
                if (e.preventDefault) {
                    e.preventDefault();
                }
                beginDrag(e.clientX, e.clientY);
                document.addEventListener('mousemove', onMouseMove, false);
                document.addEventListener('mouseup', onMouseUp, false);
            }, false);

            handle.addEventListener('touchstart', function (e) {
                if (state.dragging || !e.touches || e.touches.length !== 1) {
                    return;
                }
                beginDrag(e.touches[0].clientX, e.touches[0].clientY);
                document.addEventListener('touchmove', onTouchMove, false);
                document.addEventListener('touchend', onTouchEnd, false);
                document.addEventListener('touchcancel', onTouchEnd, false);
            }, false);
        }

        // Двойной клик по ручке возвращает панель в исходное место.
        handle.addEventListener('dblclick', function (e) {
            if (e.preventDefault) {
                e.preventDefault();
            }
            finishDrag();
            resetPosition();
        }, false);

        // Управление с клавиатуры: стрелки сдвигают панель, Shift — мелкий шаг, Home — сброс.
        handle.addEventListener('keydown', function (e) {
            var key = e.key || '';
            var keyCode = e.keyCode || 0;
            var step = e.shiftKey ? 1 : 10;
            var rect;
            var left;
            var top;
            var handled = true;

            if (key === 'ArrowLeft' || keyCode === 37) {
                rect = panel.getBoundingClientRect();
                left = rect.left - step;
                top = rect.top;
            } else if (key === 'ArrowRight' || keyCode === 39) {
                rect = panel.getBoundingClientRect();
                left = rect.left + step;
                top = rect.top;
            } else if (key === 'ArrowUp' || keyCode === 38) {
                rect = panel.getBoundingClientRect();
                left = rect.left;
                top = rect.top - step;
            } else if (key === 'ArrowDown' || keyCode === 40) {
                rect = panel.getBoundingClientRect();
                left = rect.left;
                top = rect.top + step;
            } else if (key === 'Home' || keyCode === 36) {
                if (e.preventDefault) {
                    e.preventDefault();
                }
                resetPosition();
                return;
            } else {
                handled = false;
            }

            if (!handled) {
                return;
            }
            if (e.preventDefault) {
                e.preventDefault();
            }
            applyPosition(left, top, true);
        }, false);

        var saved = loadPosition();
        if (saved) {
            applyPosition(saved.left, saved.top, false);
        }

        window.addEventListener('resize', function () {
            if (!state.positioned) {
                return;
            }
            var rect = panel.getBoundingClientRect();
            applyPosition(rect.left, rect.top, false);
        }, false);
    }

    function init() {
        var panels = document.querySelectorAll('[data-uqa-panel]');
        var i;
        for (i = 0; i < panels.length; i++) {
            setupPanel(panels[i]);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init, false);
    } else {
        init();
    }
})(window, document);
