'use strict';

/**
 * Cauce · respuesta inmediata.
 *
 * - Marca el enlace activo y muestra una barra fina antes de navegar.
 * - Pone los formularios en estado de carga y evita envíos dobles.
 * - Prepara las hojas (offcanvas) para que el primer toque no espere.
 */
(() => {
    const root = document.documentElement;
    const main = document.getElementById('app-main');
    let progress = null;

    const ensureProgress = () => {
        if (progress && document.body.contains(progress)) {
            return progress;
        }

        progress = document.createElement('div');
        progress.className = 'nav-progress';
        progress.setAttribute('aria-hidden', 'true');
        document.body.appendChild(progress);

        return progress;
    };

    const startProgress = () => {
        const bar = ensureProgress();
        bar.style.width = '8%';
        bar.classList.add('is-active');

        window.requestAnimationFrame(() => {
            bar.style.width = '72%';
        });
    };

    const finishProgress = () => {
        if (!progress) {
            return;
        }

        progress.style.width = '100%';
        window.setTimeout(() => {
            if (!progress) {
                return;
            }

            progress.classList.remove('is-active');
            progress.style.width = '0';
        }, 180);
    };

    const clearNavigationState = () => {
        root.classList.remove('is-navigating');

        if (main) {
            main.removeAttribute('aria-busy');
        }

        document.querySelectorAll('form[data-submitting="1"]').forEach((form) => {
            delete form.dataset.submitting;
            form.removeAttribute('aria-busy');
        });

        document.querySelectorAll('.is-loading').forEach((element) => {
            element.classList.remove('is-loading');
            element.removeAttribute('aria-disabled');
            element.querySelectorAll(':scope > .spinner-border').forEach((spinner) => spinner.remove());
        });

        finishProgress();
    };

    const markActiveLink = (link) => {
        const nav = link.closest('.app-nav, .app-dock');

        if (nav) {
            nav.querySelectorAll('.is-active').forEach((item) => {
                item.classList.remove('is-active');
                item.removeAttribute('aria-current');
            });
            link.classList.add('is-active');
            link.setAttribute('aria-current', 'page');
        } else if (link.classList.contains('app-sheet-action')) {
            document.querySelectorAll('.app-sheet-action.is-active').forEach((item) => {
                item.classList.remove('is-active');
            });
            link.classList.add('is-active');
        }
    };

    const hideOpenSheet = (link) => {
        const sheet = link.closest('.offcanvas.show');

        if (!sheet || !window.bootstrap || !window.bootstrap.Offcanvas) {
            return;
        }

        const instance = window.bootstrap.Offcanvas.getInstance(sheet);

        if (instance) {
            instance.hide();
        }
    };

    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0
            || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey
        ) {
            return;
        }

        const link = event.target.closest('a[href]');

        if (!link || link.hasAttribute('data-bs-toggle') || link.hasAttribute('download')
            || (link.target && link.target !== '_self')
        ) {
            return;
        }

        const url = new URL(link.getAttribute('href') || '', window.location.href);

        if (url.origin !== window.location.origin
            || (url.hash && url.pathname === window.location.pathname && url.search === window.location.search)
        ) {
            return;
        }

        markActiveLink(link);
        hideOpenSheet(link);
        root.classList.add('is-navigating');

        if (main) {
            main.setAttribute('aria-busy', 'true');
        }

        startProgress();
    });

    document.addEventListener('submit', (event) => {
        if (event.defaultPrevented) {
            return;
        }

        const form = event.target;

        if (!(form instanceof HTMLFormElement) || (form.target && form.target !== '_self')) {
            return;
        }

        if (form.dataset.submitting === '1') {
            event.preventDefault();

            return;
        }

        form.dataset.submitting = '1';
        form.setAttribute('aria-busy', 'true');

        const submitter = event.submitter;

        if (submitter) {
            submitter.classList.add('is-loading');
            submitter.setAttribute('aria-disabled', 'true');

            if (!submitter.querySelector(':scope > .spinner-border')) {
                const spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm me-1';
                spinner.setAttribute('aria-hidden', 'true');
                submitter.prepend(spinner);
            }
        }

        startProgress();
    });

    // Precarga las instancias para que el primer toque solo anime.
    if (window.bootstrap && window.bootstrap.Offcanvas) {
        document.querySelectorAll('.offcanvas').forEach((element) => {
            try {
                window.bootstrap.Offcanvas.getOrCreateInstance(element);
            } catch (error) {
                // Sin Bootstrap la hoja sigue funcionando por el data-api.
            }
        });
    }

    window.addEventListener('pageshow', clearNavigationState);
})();
