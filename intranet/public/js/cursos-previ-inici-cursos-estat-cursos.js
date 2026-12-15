(() => {
    'use strict';
    const form = document.getElementById('course-status-search');
    const status = document.getElementById('course-status-loading');
    if (!form || !status) return;
    const button = form.querySelector('button[type="submit"]');
    const reset = () => { form.removeAttribute('aria-busy'); status.hidden = true; if (button) button.disabled = false; };
    form.addEventListener('submit', () => {
        form.setAttribute('aria-busy', 'true');
        status.hidden = false;
        if (button) button.disabled = true;
    });
    window.addEventListener('pageshow', reset);
})();
