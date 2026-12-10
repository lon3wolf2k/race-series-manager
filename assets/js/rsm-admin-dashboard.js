/* RS Manager admin: accessible tabs (Dashboard + Settings) and copy buttons. */
(function () {
    'use strict';

    function initTabs(root) {
        var tabs = Array.prototype.slice.call(root.querySelectorAll('.rsm-tab[data-rsm-tab]'));
        if (!tabs.length) {
            return;
        }

        var storageKey = 'rsm-tab-' + (root.getAttribute('data-rsm-tabs') || 'page');

        function panelFor(name) {
            return document.getElementById('rsm-tab-' + name);
        }

        function activate(name, opts) {
            opts = opts || {};
            var found = tabs.some(function (tab) {
                return tab.getAttribute('data-rsm-tab') === name;
            });
            if (!found) {
                name = tabs[0].getAttribute('data-rsm-tab');
            }

            tabs.forEach(function (tab) {
                var tabName = tab.getAttribute('data-rsm-tab');
                var isActive = tabName === name;
                var panel = panelFor(tabName);

                tab.classList.toggle('is-active', isActive);
                tab.setAttribute('aria-selected', isActive ? 'true' : 'false');
                tab.setAttribute('tabindex', isActive ? '0' : '-1');

                if (panel) {
                    panel.classList.toggle('is-active', isActive);
                    panel.hidden = false;
                    panel.setAttribute('aria-hidden', isActive ? 'false' : 'true');
                }
            });

            root.setAttribute('data-rsm-active', name);

            try {
                window.sessionStorage.setItem(storageKey, name);
            } catch (e) {}

            if (opts.updateHash && window.history && window.history.replaceState) {
                window.history.replaceState(null, '', '#' + name);
            }

            if (opts.focus) {
                tabs.filter(function (tab) {
                    return tab.getAttribute('data-rsm-tab') === name;
                })[0].focus();
            }
        }

        tabs.forEach(function (tab, index) {
            tab.addEventListener('click', function () {
                activate(tab.getAttribute('data-rsm-tab'), { updateHash: true });
            });

            tab.addEventListener('keydown', function (event) {
                var next = null;
                if (event.key === 'ArrowRight') {
                    next = tabs[(index + 1) % tabs.length];
                } else if (event.key === 'ArrowLeft') {
                    next = tabs[(index - 1 + tabs.length) % tabs.length];
                } else if (event.key === 'Home') {
                    next = tabs[0];
                } else if (event.key === 'End') {
                    next = tabs[tabs.length - 1];
                }
                if (next) {
                    event.preventDefault();
                    activate(next.getAttribute('data-rsm-tab'), { updateHash: true, focus: true });
                }
            });
        });

        // Links elsewhere on the page that open a tab (e.g. the PDF status tile).
        Array.prototype.forEach.call(root.querySelectorAll('[data-rsm-tab-link]'), function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                activate(link.getAttribute('data-rsm-tab-link'), { updateHash: true, focus: true });
            });
        });

        var initial = window.location.hash ? window.location.hash.replace(/^#(rsm-tab-)?/, '') : '';
        if (!initial) {
            try {
                initial = window.sessionStorage.getItem(storageKey) || '';
            } catch (e) {}
        }

        root.classList.add('rsm-tabs-ready');
        activate(initial);
    }

    function initCopyButtons() {
        Array.prototype.forEach.call(document.querySelectorAll('.rsm-copy[data-rsm-copy]'), function (button) {
            var original = button.textContent;

            button.addEventListener('click', function () {
                var text = button.getAttribute('data-rsm-copy');

                function done() {
                    button.textContent = button.getAttribute('data-rsm-copied') || original;
                    button.classList.add('is-copied');
                    window.setTimeout(function () {
                        button.textContent = original;
                        button.classList.remove('is-copied');
                    }, 1600);
                }

                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done, function () {});
                    return;
                }

                var field = document.createElement('textarea');
                field.value = text;
                field.setAttribute('readonly', '');
                field.style.position = 'absolute';
                field.style.left = '-9999px';
                document.body.appendChild(field);
                field.select();
                try {
                    document.execCommand('copy');
                    done();
                } catch (e) {}
                document.body.removeChild(field);
            });
        });
    }

    // Danger zone: the delete button works only once YES is typed (checked again on the server).
    function initResetForms() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-rsm-reset-form]'), function (form) {
            var input = form.querySelector('[data-rsm-reset-input]');
            var submit = form.querySelector('[data-rsm-reset-submit]');
            if (!input || !submit) {
                return;
            }

            function confirmed() {
                return input.value.trim() === 'YES';
            }

            function update() {
                submit.disabled = !confirmed();
            }

            input.addEventListener('input', update);
            form.addEventListener('submit', function (event) {
                if (!confirmed()) {
                    event.preventDefault();
                    input.focus();
                    return;
                }
                // Avoid a second submit while the deletion runs.
                window.setTimeout(function () {
                    submit.disabled = true;
                }, 0);
            });
            update();
        });
    }

    function init() {
        Array.prototype.forEach.call(document.querySelectorAll('[data-rsm-tabs]'), initTabs);
        initCopyButtons();
        initResetForms();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
