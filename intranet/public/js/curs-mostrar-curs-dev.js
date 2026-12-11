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
    const advanced = document.getElementById('course-advanced');
    const names = {
        TITOL: 'Nom del curs', DATAI: 'Data d’inici', DATAF: 'Data de finalització',
        HORES: 'Hores', CURS_ESCOLAR: 'Curs escolar', GTAF: 'GTAF', FISS: 'FISS',
        DATA_RESOL: 'Data de resolució', DATA_QUAL: 'Data de qualificacions',
        DATA_BLOQUEIG: 'Data de bloqueig', DATA_VALORACIO: 'Data de valoració',
        DATA_VALORACIO_FISS: 'Data de valoració FISS', ESTAT: 'Estat WEB (valor registrat)',
        PUBLIC: 'Publicació WEB (valor registrat)', OBSERVACIONS: 'Observacions',
        CODI_UDG: 'Codi UdG', DATA_REVISIO: 'Data de revisió', DATA_INFORME: 'Data d’informe',
        GTAF_AULA: 'GTAF aula', DATA_RES: 'Data de resolució aula',
        DATA_VALORACIO_AULA: 'Data de valoració aula',
        TUTORS: 'Tutor/a o tutors', TUTOR_STATUS: 'Estat de l’assignació de tutoria'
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
    function openEdition(code) {
        if (!valid.test(code)) return;
        input.value = code;
        // Update the history and invalidate outstanding search immediately.
        // No delayed hashchange may render a previous selection.
        if (window.location.hash !== '#/' + code) history.pushState(null, '', '#/' + code);
        lookup(code);
    }
    function renderList(rows) {
        const section = element('section');
        section.append(element('h2', 'Resultats de la cerca'));
        const table = element('table');
        const head = element('thead');
        const tr = element('tr');
        const columns = [['code','Codi edició'], ['year','Any'], ['month','Mes'], ['course','Curs']];
        const headings = new Map();
        let order = 'code';
        let ascending = true;
        const body = element('tbody');
        function paint() {
            for (const [key, th] of headings) {
                th.setAttribute('aria-sort', key === order ? (ascending ? 'ascending' : 'descending') : 'none');
                th.firstChild.textContent = columns.find(c => c[0] === key)[1] +
                    (key === order ? (ascending ? ' ↑' : ' ↓') : '');
            }
            const sorted = rows.slice().sort((a,b) => {
                const primary = String(a[order]).localeCompare(String(b[order]), 'ca', {numeric: false});
                const tie = a.code < b.code ? -1 : a.code > b.code ? 1 : 0;
                return (primary || tie) * (ascending ? 1 : -1);
            });
            const fragment = document.createDocumentFragment();
            for (const row of sorted) {
                const tr = element('tr');
                for (const [key] of columns) tr.append(element('td', String(row[key])));
                tr.append(element('td', display(row.current ? row.current_title : row.legacy_title)));
                const source = row.current
                    ? (row.legacy_a ? 'Actual i històrica' : row.legacy ? 'Actual i històrica (sense A)' : 'Només actual')
                    : (row.legacy_a ? 'Només històrica' : 'Només històrica (sense A)');
                tr.append(element('td', source), element('td', row.current ? display(row.state) : 'Sense registre actual'));
                const cell = element('td');
                const button = element('button', 'Selecciona');
                button.type = 'button';
                button.setAttribute('aria-label', 'Selecciona ' + row.code);
                button.addEventListener('click', () => openEdition(row.code));
                cell.append(button);
                tr.append(cell);
                fragment.append(tr);
            }
            body.replaceChildren(fragment);
        }
        for (const [key,label] of columns) {
            const th = element('th');
            th.scope = 'col';
            const button = element('button', label);
            button.type = 'button';
            button.classList.add('course-sort');
            button.addEventListener('click', () => {
                ascending = key === order ? !ascending : true;
                order = key;
                paint();
            });
            th.append(button);
            headings.set(key, th);
            tr.append(th);
        }
        for (const label of ['Nom del curs','Font','Estat registrat','Accés']) {
            const th = element('th', label);
            th.scope = 'col';
            tr.append(th);
        }
        head.append(tr);
        table.append(head,body);
        const wrapper = element('div');
        wrapper.classList.add('course-list-scroll');
        wrapper.append(table);
        section.append(wrapper);
        paint();
        detail.replaceChildren(section);
    }
    async function search(filters) {
        const current = ++generation;
        if (pending) pending.abort();
        pending = null;
        if (window.location.hash) history.replaceState(null, '', window.location.pathname);
        detail.replaceChildren();
        if (!Object.keys(filters).length) {
            status.textContent = 'Omple almenys un filtre de cerca.';
            return;
        }
        const controller = new AbortController();
        pending = controller;
        status.textContent = 'Cercant edicions…';
        try {
            const response = await fetch(window.location.pathname, {
                method: 'POST', credentials: 'same-origin', cache: 'no-store', redirect: 'error',
                headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf},
                body: JSON.stringify({filters}), signal: controller.signal
            });
            const payload = await response.json();
            if (current !== generation) return;
            if (!response.ok || payload.ok !== true) {
                status.textContent = typeof payload.message === 'string' ? payload.message : 'Cerca no disponible.';
                return;
            }
            const rows = payload.editions;
            if (!Array.isArray(rows) || rows.length > 2000 ||
                rows.some(row => !row || !valid.test(row.code) || !Number.isInteger(row.year) ||
                    typeof row.month !== 'string' || typeof row.course !== 'string' ||
                    typeof row.current !== 'boolean' || typeof row.legacy !== 'boolean' ||
                    typeof row.legacy_a !== 'boolean') ||
                new Set(rows.map(row => row.code)).size !== rows.length) throw new Error('Invalid response');
            if (!rows.length) { status.textContent = 'No s’han trobat edicions.'; return; }
            if (rows.length === 1) { openEdition(rows[0].code); return; }
            renderList(rows);
            status.textContent = rows.length + ' edicions trobades.';
        } catch (error) {
            if (current === generation && error.name !== 'AbortError') status.textContent = 'No s’ha pogut completar la cerca.';
        } finally {
            if (current === generation) pending = null;
        }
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
        if (!code && !hash) {
            ++generation;
            if (pending) pending.abort();
            pending = null;
            detail.replaceChildren();
            status.textContent = 'Introdueix algun filtre de cerca.';
            return;
        }
        lookup(code);
    }
    form.addEventListener('submit', event => {
        event.preventDefault();
        const code = input.value.trim();
        const filters = {};
        if (code) filters.code = code;
        if (advanced.open) {
            for (const [id,key] of [['course-year','year'],['course-month','month'],['course-kind','course']]) {
                const value = document.getElementById(id).value.trim();
                if (value) filters[key] = value;
            }
        }
        search(filters);
    });
    window.addEventListener('hashchange', fromHash);
    fromHash();
})();