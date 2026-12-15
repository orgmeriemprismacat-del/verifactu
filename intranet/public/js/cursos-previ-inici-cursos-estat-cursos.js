(() => {
    'use strict';
    const root = document.getElementById('course-status-content');
    if (!root) return;
    const route = '/cursos/previ-inici-cursos/estat-cursos/';
    let active = null;
    let order = 'codi', asc = '1';
    // Browser-only planning, never an authorization or persisted transition.
    const labels = {'1':'ACTIU','P':'PENDENT','0':'ANUL·LAT','T':'TANCAT'};
    const colors = {'1':'lightGreen','P':'lightOrange','0':'lightRed','T':'lightPurple'};
    const cycle = ['1','P','0'];
    const proposals = new Map();
    let rows = new Map();
    let edition = null;
    const notice = message => {
        const node = root.querySelector('#course-status-selection-notice');
        if (node) node.textContent = message;
    };
    const showPreview = () => {
        const preview = root.querySelector('#course-status-preview');
        const tbody = root.querySelector('#course-status-preview-rows');
        const count = root.querySelector('#course-status-preview-count');
        if (!preview || !tbody || !count) return;
        tbody.replaceChildren();
        for (const [code, change] of proposals) {
            const tr = document.createElement('tr');
            for (const value of [code, labels[change.from], labels[change.to]]) {
                const td = document.createElement('td');
                td.textContent = value; tr.append(td);
            }
            tbody.append(tr);
        }
        count.textContent = proposals.size + ' proposta/es locals · cap canvi desat';
        preview.hidden = proposals.size === 0;
    };
    const paintStates = () => {
        const enabled = root.querySelector('#course-status-simulation')?.checked === true;
        for (const [code, row] of rows) {
            const change = proposals.get(code);
            const state = change?.to ?? row.from;
            const node = document.createElement(enabled && cycle.includes(row.from) ? 'button' : 'span');
            node.className = 'course-status-state ' + colors[state] + (change ? ' course-status-changed' : '');
            node.textContent = labels[state];
            if (node.tagName === 'BUTTON') {
                node.type = 'button'; node.dataset.courseStateCode = code;
                node.setAttribute('aria-label', code + ': ' + labels[state] + '. Canviar proposta local');
            }
            if (change) {
                const tag = document.createElement('small');
                tag.className = 'course-status-original';
                tag.textContent = 'Original: ' + labels[row.from];
                row.cell.replaceChildren(node, tag);
            } else row.cell.replaceChildren(node);
        }
        showPreview();
    };
    const bindRows = result => {
        const next = new Map();
        const duplicates = new Set();
        for (const tr of result.querySelectorAll('tbody tr')) {
            if (tr.cells.length !== 7) continue;
            const code = tr.cells[0].textContent.trim();
            const state = tr.cells[5].textContent.trim();
            const from = Object.keys(labels).find(key => labels[key] === state);
            if (!code || !from) continue;
            if (next.has(code)) duplicates.add(code);
            else next.set(code, {from, cell: tr.cells[5]});
        }
        for (const code of duplicates) next.delete(code);
        let invalid = 0;
        for (const [code, change] of proposals) {
            if (next.get(code)?.from !== change.from) {
                proposals.delete(code); invalid++;
            }
        }
        rows = next;
        if (invalid) notice('S’han descartat propostes perquè el curs o l’estat original ha canviat.');
        paintStates();
    };
    const resetProposals = message => {
        proposals.clear();
        paintStates();
        notice(message);
    };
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
        const requestedEdition = JSON.stringify([data.get('any'), data.get('mes')]);
        if (edition !== requestedEdition) {
            edition = requestedEdition;
            proposals.clear();
            showPreview();
            notice('Edició nova: no es conserven les propostes de l’edició anterior.');
        }
        rows = new Map();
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
            bindRows(result);
            status.textContent = '';
        } catch (error) {
            if (active !== controller || error.name === 'AbortError') return;
            proposals.clear(); rows = new Map(); showPreview();
            notice('No es poden mantenir propostes sense verificar la lectura actual.');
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
        if (event.target.closest('#course-status-reset')) {
            resetProposals('Propostes locals descartades.');
            return;
        }
        const stateButton = event.target.closest('button[data-course-state-code]');
        if (stateButton && root.querySelector('#course-status-simulation')?.checked) {
            const code = stateButton.dataset.courseStateCode;
            const row = rows.get(code);
            if (!row || !cycle.includes(row.from)) return;
            const current = proposals.get(code)?.to ?? row.from;
            const to = cycle[(cycle.indexOf(current) + 1) % cycle.length];
            if (to === row.from) proposals.delete(code);
            else proposals.set(code, {from: row.from, to});
            paintStates();
            return;
        }
        const button = event.target.closest('button[data-course-sort]');
        if (!button) return;
        const next = button.dataset.courseSort;
        if (!['codi','titol','estat'].includes(next)) return;
        asc = next === order && asc === '1' ? '0' : '1'; order = next; search();
    });
    root.addEventListener('change', event => {
        if (event.target.id === 'course-status-simulation') {
            if (!event.target.checked) resetProposals('Simulació desactivada. Cap canvi desat.');
            else { paintStates(); notice('Clica un estat per simular ACTIU → PENDENT → ANUL·LAT → ACTIU.'); }
            return;
        }
        if (!event.target.matches('#course-status-search select')) return;
        active?.abort(); active = null;
        proposals.clear(); rows = new Map(); edition = null; showPreview();
        notice('S’han descartat les propostes locals en canviar l’edició.');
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
