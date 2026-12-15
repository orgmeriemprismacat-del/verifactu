(() => {
    'use strict';
    const root = document.getElementById('course-status-content');
    if (!root) return;
    const route = '/cursos/previ-inici-cursos/estat-cursos/';
    let active = null;
    let order = 'codi', asc = '1';
    const fetchHtml = async (path, params, signal) => {
        const response = await fetch(path + '?' + new URLSearchParams(params), {
            method: 'GET', credentials: 'same-origin', cache: 'no-store', signal,
            headers: {'Accept': 'text/html'}
        });
        if (!response.ok || !response.headers.get('content-type')?.includes('text/html')) {
            throw new Error('COURSE_STATUS_UNAVAILABLE');
        }
        return response.text();
    };
    const search = async () => {
        const form = root.querySelector('#course-status-search');
        const result = root.querySelector('#resultats-cerca');
        const status = root.querySelector('#course-status-loading');
        if (!form || !result || !status || !form.reportValidity()) return;
        active?.abort();
        const controller = new AbortController();
        active = controller;
        const data = new FormData(form);
        result.replaceChildren();
        result.setAttribute('aria-busy','true');
        status.textContent = 'Carregant cursos…';
        try {
            const html = await fetchHtml('/ajax/cursos/buscarCursos.php', {
                any: data.get('any'), mes: data.get('mes'), orderBy: order, asc
            }, controller.signal);
            if (active !== controller) return;
            result.innerHTML = html;
            // Keep the original sortable headers, make them keyboard accessible.
            for (const header of result.querySelectorAll('th.sorting')) {
                const key = header.id.replace(/^th-/, '');
                if (!['codi','titol','estat'].includes(key)) continue;
                const button = document.createElement('button');
                button.type = 'button'; button.dataset.courseSort = key;
                button.textContent = header.textContent;
                header.replaceChildren(button);
                if (order === key) header.setAttribute('aria-sort', asc === '1' ? 'ascending' : 'descending');
            }
            for (const info of result.querySelectorAll('.infoCurs')) {
                const placeholder = document.createElement('span');
                placeholder.textContent = 'Detall pendent';
                info.replaceWith(placeholder);
            }
            status.textContent = '';
        } catch (error) {
            if (active !== controller || error.name === 'AbortError') return;
            status.textContent = 'No s’han pogut carregar els cursos. Torna a provar la cerca.';
        } finally {
            if (active === controller) result.removeAttribute('aria-busy');
        }
    };
    root.addEventListener('submit', event => {
        if (event.target.id !== 'course-status-search') return;
        event.preventDefault();
        order = 'codi'; asc = '1'; search();
    });
    root.addEventListener('click', event => {
        const button = event.target.closest('button[data-course-sort]');
        if (!button) return;
        const next = button.dataset.courseSort;
        if (!['codi','titol','estat'].includes(next)) return;
        asc = next === order && asc === '1' ? '0' : '1'; order = next; search();
    });
    root.addEventListener('change', event => {
        if (!event.target.matches('#course-status-search select')) return;
        active?.abort(); active = null;
        const result = root.querySelector('#resultats-cerca');
        result?.replaceChildren(); result?.removeAttribute('aria-busy');
        const status = root.querySelector('#course-status-loading');
        if (status) status.textContent = 'Prem Cerca per actualitzar els resultats.';
    });
    (async () => {
        try {
            root.innerHTML = await fetchHtml('/ajax/mostrarMain.php', {url: route});
            const form = root.querySelector('#course-status-search');
            if (!form) throw new Error('COURSE_STATUS_INVALID_VIEW');
            if (form.elements.any.value && form.elements.mes.value) search();
        } catch {
            root.textContent = 'No s’ha pogut carregar l’apartat. Recarrega la pàgina o comprova els permisos.';
        } finally {
            root.removeAttribute('aria-busy');
        }
    })();
})();
