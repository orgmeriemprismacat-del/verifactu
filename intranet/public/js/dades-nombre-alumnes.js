'use strict';
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('student-count-form');
    const result = document.getElementById('resultats-cerca');
    const status = document.getElementById('student-count-status');
    if (!form || !result || !status) return;
    let active = null;
    const selects = form.querySelectorAll('select');
    const markFilters = () => selects.forEach(select => {
        select.classList.toggle('element-cercat-marcat', select.value !== '' && select.value !== 'tots');
    });
    selects.forEach(select => select.addEventListener('change', markFilters));
    markFilters();
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (active) active.abort();
        const controller = new AbortController();
        active = controller;
        result.replaceChildren();
        status.textContent = 'Comprovant els alumnes…';
        form.setAttribute('aria-busy','true');
        try {
            const query = new URLSearchParams(new FormData(form));
            const response = await fetch('/ajax/dades/comprovarNombreAlumnes.php?' + query, {
                credentials:'same-origin', cache:'no-store', signal:controller.signal, redirect:'error'
            });
            const html = await response.text();
            if (active !== controller) return;
            if (!response.ok) { status.textContent = html || 'Consulta no disponible.'; return; }
            result.innerHTML = html; // Fixed same-origin endpoint; all DB values escaped by StudentCountView.
            status.textContent = 'Comprovació finalitzada.';
        } catch (error) {
            if (active === controller && error.name !== 'AbortError') status.textContent = 'No s’ha pogut completar la consulta.';
        } finally {
            if (active === controller) { active = null; form.removeAttribute('aria-busy'); }
        }
    });
});
