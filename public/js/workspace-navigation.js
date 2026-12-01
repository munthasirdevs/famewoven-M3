(() => {
    'use strict';

    const shell = document.querySelector('[data-workspace-shell]');
    if (!shell) return;

    const sidebar = shell.querySelector('[data-workspace-sidebar]');
    const toggle = shell.querySelector('[data-workspace-toggle]');
    const dismiss = shell.querySelector('[data-workspace-dismiss]');
    const backdrop = shell.querySelector('[data-workspace-backdrop]');
    const main = shell.querySelector('[data-workspace-main]');
    const skipLink = shell.querySelector('.workspace-skip-link');
    if (!sidebar || !toggle || !dismiss || !backdrop || !main) return;

    const desktop = window.matchMedia('(min-width: 1024px)');
    const sidebarRole = sidebar.getAttribute('role');
    const focusable = 'a[href], button, input:not([type="hidden"]), select, textarea, [tabindex]';
    let open = false;
    let lastFocused = document.activeElement;

    function drawerControls() {
        return [...sidebar.querySelectorAll(focusable)].filter((control) => (
            control.tabIndex >= 0 && !control.matches(':disabled') && !control.closest('[inert]')
            && control.getClientRects().length && getComputedStyle(control).visibility === 'visible'
        ));
    }

    function setDrawer(visible) {
        open = visible;
        shell.toggleAttribute('data-workspace-open', open);
        toggle.setAttribute('aria-expanded', String(open));
        sidebar.inert = !desktop.matches && !open;
        main.inert = open;
        if (skipLink && !main.contains(skipLink)) skipLink.inert = open;
        document.documentElement.classList.toggle('workspace-navigation-open', open);

        if (open) {
            sidebar.setAttribute('role', 'dialog');
            sidebar.setAttribute('aria-modal', 'true');
        } else {
            if (sidebarRole) {
                sidebar.setAttribute('role', sidebarRole);
            } else {
                sidebar.removeAttribute('role');
            }
            sidebar.removeAttribute('aria-modal');
        }
    }

    function closeDrawer() {
        if (!open) return;
        setDrawer(false);
        toggle.focus({ preventScroll: true });
    }

    toggle.addEventListener('click', () => {
        if (desktop.matches) return;
        setDrawer(true);
        dismiss.focus();
    });
    dismiss.addEventListener('click', closeDrawer);
    backdrop.addEventListener('click', closeDrawer);

    document.addEventListener('focusin', (event) => {
        lastFocused = event.target;
    });

    document.addEventListener('keydown', (event) => {
        if (!open || document.querySelector('dialog[open]')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer();
            return;
        }
        if (event.key !== 'Tab') return;

        const controls = drawerControls();
        if (!controls.length) return;
        const first = controls[0];
        const last = controls[controls.length - 1];
        const active = document.activeElement;
        if (!controls.includes(active) || active === (event.shiftKey ? first : last)) {
            event.preventDefault();
            (event.shiftKey ? last : first).focus();
        }
    });

    desktop.addEventListener('change', () => {
        // The browser can blur a control as soon as the breakpoint hides it.
        const active = document.activeElement === document.body ? lastFocused : document.activeElement;
        const wasOpen = open;
        setDrawer(false);

        if (desktop.matches) {
            if (active === toggle || active === dismiss || (wasOpen && !sidebar.contains(active))) {
                const destination = drawerControls()[0] || main.querySelector('#workspace-main');
                destination?.focus({ preventScroll: true });
            }
        } else if (sidebar.contains(active)) {
            toggle.focus({ preventScroll: true });
        }
    });

    shell.setAttribute('data-workspace-enhanced', '');
    setDrawer(false);
})();
