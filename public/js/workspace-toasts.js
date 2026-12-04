(() => {
    document.querySelectorAll('[data-workspace-toast]').forEach((toast) => {
        const dismiss = toast.querySelector('.workspace-notice-dismiss');
        const timeout = window.setTimeout(() => toast.remove(), 3000);

        dismiss.hidden = false;
        dismiss.addEventListener('click', () => {
            window.clearTimeout(timeout);
            toast.remove();
        });
    });
})();
