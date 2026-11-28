(() => {
    'use strict';
    const form = document.getElementById('course-search');
    const input = document.getElementById('course-code');
    const status = document.getElementById('course-status');
    const detail = document.getElementById('course-detail');
    const csrf = document.querySelector('meta[name="csrf-token-curs-consulta"]').content;
    const valid = /^[1-9][0-9]{3}[A-Za-z0-9_-]{1,8}(0[1-9]|1[0-2])$/;
    let generation = 0;
    let pending = null;
    const names = {
        TITOL: 'Nom del curs', DATAI: 'Data d’inici', DATAF: 'Data de finalització',
        HORES: 'Hores', CURS_ESCOLAR: 'Curs escolar', GTAF: 'GTAF', FISS: 'FISS',
        DATA_RESOL: 'Data de resolució', DATA_QUAL: 'Data de qualificacions',
        DATA_BLOQUEIG: 'Data de bloqueig', DATA_VALORACIO: 'Data de valoració',
        DATA_VALORACIO_FISS: 'Data de valoració FISS', ESTAT: 'Estat WEB (valor registrat)',
        PUBLIC: 'Publicació WEB (valor registrat)', OBSERVACIONS: 'Observacions',
        CODI_UDG: 'Codi UdG', DATA_REVISIO: 'Data de revisió', DATA_INFORME: 'Data d’informe',
        GTAF_AULA: 'GTAF aula', DATA_RES: 'Data de resolució aula',
        DATA_VALORACIO_AULA: 'Data de valoració aula'
    };
    const states = {
        both: 'Dues fonts disponibles', current_only: 'Només font actual',
        legacy_only: 'Només font històrica', current_without_legacy_a: 'Sense aula A històrica de referència'
    };
    function element(tag, value) {
        const node = document.createElement(tag);
        if (value !== undefined) node.textContent = value;
        return node;
    }
    function display(value) {
        return value === undefined ? '—' : value === null ? '(nul)' :
            value === '' ? '(buit)' : String(value);
    }
    function comparison(parent, title, current, legacy, differences, state) {
        const section = element('section');
        section.append(element('h2', title), element('p', states[state] || 'Estat no disponible'));
        const table = element('table');
        const head = element('thead');
        const heading = element('tr');
        for (const label of ['Camp', 'Actual', 'Històric']) {
            const cell = element('th', label);
            cell.scope = 'col';
            heading.append(cell);
        }
        head.append(heading);
        table.append(head);
        const body = element('tbody');
        for (const [field, label] of Object.entries(names)) {
            if (!(current && Object.hasOwn(current, field)) && !(legacy && Object.hasOwn(legacy, field))) continue;
            const row = element('tr');
            const changed = differences.includes(field);
            const cell = element('th', label + (changed ? ' · discrepància' : ''));
            cell.scope = 'row';
            row.append(cell, element('td', display(current?.[field])), element('td', display(legacy?.[field])));
            if (changed) row.classList.add('difference');
            body.append(row);
        }
        table.append(body);
        section.append(table);
        parent.append(section);
    }
    async function lookup(code) {
        const current = ++generation;
        if (pending) pending.abort();
        pending = null;
        detail.replaceChildren();
        if (!valid.test(code)) {
            status.textContent = code ? 'Codi d’edició no vàlid.' : 'Introdueix el codi d’edició.';
            return;
        }
        const controller = new AbortController();
        pending = controller;
        status.textContent = 'Consultant…';
        try {
            const response = await fetch(window.location.pathname, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf},
                body: JSON.stringify({code}), signal: controller.signal
            });
            const payload = await response.json();
            if (current !== generation) return;
            if (!response.ok || payload.ok !== true) {
                status.textContent = typeof payload.message === 'string' ? payload.message : 'Consulta no disponible.';
                return;
            }
            const data = payload.edition;
            if (!data || data.code !== code || !Array.isArray(data.rooms) || !Array.isArray(data.differences)) {
                throw new Error('Invalid response');
            }
            const fragment = document.createDocumentFragment();
            comparison(fragment, 'Edició ' + code, data.current, data.legacy_reference, data.differences, data.status);
            for (const room of data.rooms) {
                comparison(fragment, 'Aula ' + room.aula, room.current, room.legacy, room.differences, room.status);
            }
            if (!data.rooms.length) fragment.append(element('p', 'No hi ha aules disponibles.'));
            detail.replaceChildren(fragment);
            status.textContent = 'Edició consultada. Les discrepàncies no s’han corregit.';
        } catch (error) {
            if (current === generation && error.name !== 'AbortError') status.textContent = 'No s’ha pogut completar la consulta.';
        } finally {
            if (current === generation) pending = null;
        }
    }
    function fromHash() {
        const hash = window.location.hash;
        const code = hash.startsWith('#/') ? hash.slice(2) : '';
        input.value = code;
        lookup(code);
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        const code = input.value.trim();
        if (!valid.test(code)) { lookup(code); return; }
        if (window.location.hash === '#/' + code) lookup(code);
        else window.location.hash = '/' + code;
    });
    window.addEventListener('hashchange', fromHash);
    fromHash();
})();