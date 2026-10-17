'use strict';
// UC116 metadata-only enhancement of the original student consultation modal
// and of the historical discount validation list. No permission to decide.
(() => {
    const meta = document.querySelector('meta[name="csrf-token-uc116-discount-summary"]');
    if (!meta) return;
    const csrf = meta.content || '';

    async function request(action, more = {}) {
        const body = new URLSearchParams({action, csrf, ...more});
        const response = await fetch('/ajax/alumnes/uc116ResumDescompte.php', {
            method: 'POST', credentials: 'same-origin', redirect: 'error',
            cache: 'no-store', headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8',
                'Accept': 'application/json'
            }, body
        });
        const data = await response.json().catch(() => null);
        if (!response.ok || data?.ok !== true || !data.result) {
            throw new Error('UC116_DISCOUNT_READ_UNAVAILABLE');
        }
        return data.result;
    }
    const el = (tag, text) => {
        const node = document.createElement(tag);
        if (text !== undefined) node.textContent = text;
        return node;
    };
    function content(entry) {
        const wrapper = el('div');
        wrapper.className = 'uc116-discount-metadata';
        const title = el('strong', 'Descompte de la inscripció');
        wrapper.append(title);
        const lines = [
            ['Tipus registrat', entry.discount_label],
            ['Estat registrat', entry.validation_label],
            ['Preu de matrícula al WEB', entry.payable_recorded === null ? 'No disponible' : entry.payable_recorded + ' €'],
        ];
        for (const [key, value] of lines) {
            const line = el('p');
            line.append(el('span', key + ': '), el('strong', value));
            wrapper.append(line);
        }
        wrapper.append(el('small',
            'Informació històrica del WEB. No acredita per si sola la custòdia documental SIF, una nova aprovació ni autoritza cap cobrament.'));
        return wrapper;
    }
    const directForm = document.getElementById('uc116-discount-direct-form');
    const directResult = document.getElementById('uc116-discount-direct-result');
    const readOnlyDialog = document.getElementById('uc116-discount-readonly-dialog');
    const readOnlyDetail = document.getElementById('uc116-discount-readonly-detail');
    // Do not reuse #modalConsultaInformacio: UC002/UC106 legacy consumers attach
    // payment/navigation behaviour there, unrelated to UC116 metadata access.
    let directVersion = 0;
    directForm?.addEventListener('submit', async event => {
        event.preventDefault();
        const raw = document.getElementById('uc116-discount-direct-id')?.value?.trim();
        if (!/^[1-9][0-9]{0,9}$/.test(raw || '') || Number(raw) > 2147483647 || !directResult) return;
        const version = ++directVersion;
        if (readOnlyDialog?.open) readOnlyDialog.close();
        readOnlyDetail?.replaceChildren();
        directResult.replaceChildren(el('p', 'Consultant el descompte de la matrícula…'));
        try {
            const result = await request('detail', {id_insc: raw});
            if (version === directVersion) {
                const summary = content(result.entry);
                if (readOnlyDialog && readOnlyDetail && typeof readOnlyDialog.showModal === 'function') {
                    const openDetail = el('button', 'Obrir fitxa de consulta');
                    openDetail.type = 'button';
                    openDetail.className = 'btn btn-outline-secondary btn-sm';
                    openDetail.addEventListener('click', () => {
                        if (version !== directVersion) return;
                        readOnlyDetail.replaceChildren(content(result.entry));
                        readOnlyDialog.showModal();
                    });
                    directResult.replaceChildren(summary, openDetail);
                } else {
                    directResult.replaceChildren(summary);
                }
            }
        } catch (_error) {
            if (version === directVersion) directResult.replaceChildren(
                el('p', 'El descompte registrat no es pot consultar en aquest moment.'));
        }
    });
    readOnlyDialog?.addEventListener('close', () => {
        readOnlyDetail?.replaceChildren();
    });
    let modalRequest = 0;
    async function showModal(modal) {
        if (!modal || modal.id !== 'modalConsultaInformacio') return;
        const body = modal.querySelector('.modal-body');
        const id = body?.querySelector('#id-insc')?.textContent?.trim();
        if (!body || !/^[1-9][0-9]{0,9}$/.test(id || '')) return;
        let region = body.querySelector('#uc116-discount-summary');
        if (!region) {
            region = el('section');
            region.id = 'uc116-discount-summary';
            region.setAttribute('aria-live', 'polite');
            region.className = 'border rounded p-3 my-3';
            body.append(region);
        }
        const version = ++modalRequest;
        region.replaceChildren(el('p', 'Consultant el descompte registrat…'));
        try {
            const result = await request('detail', {id_insc: id});
            if (version !== modalRequest || !region.isConnected) return;
            region.replaceChildren(content(result.entry));
        } catch (_error) {
            if (version === modalRequest && region.isConnected) {
                region.replaceChildren(el('p', 'No es pot consultar ara el resum del descompte.'));
            }
        }
    }
    // Original legacy JS injects modal content via AJAX and then shows a
    // Bootstrap modal. Hook only the completed modal, not its shared writer.
    document.addEventListener('shown.bs.modal', event => showModal(event.target));
    document.addEventListener('hidden.bs.modal', event => {
        if (event.target?.id === 'modalConsultaInformacio') ++modalRequest;
    });

    const list = document.getElementById('uc116-historic-list');
    if (!list) return;
    const status = document.getElementById('uc116-historic-status');
    const next = document.getElementById('uc116-historic-next');
    const refresh = document.getElementById('uc116-historic-refresh');
    let cursor = null, busy = false, generation = 0;
    async function load(reset = false) {
        if (busy) return;
        busy = true;
        const token = ++generation;
        if (refresh) refresh.disabled = true;
        if (next) next.disabled = true;
        if (reset) { cursor = null; list.replaceChildren(); }
        if (status) status.textContent = 'Consultant inscripcions històriques…';
        try {
            const result = await request('history', cursor ? {before: cursor} : {});
            if (token !== generation || !Array.isArray(result.entries)) throw new Error('INVALID');
            for (const entry of result.entries) {
                const item = el('li');
                item.append(el('strong', 'Inscripció ' + entry.id_insc + ' · ' + entry.discount_label),
                    el('span', ' — ' + entry.validation_label + ' · ' + entry.course + ' · ' + entry.edition));
                list.append(item);
            }
            cursor = result.next_before;
            if (next) next.hidden = !result.has_more || !cursor;
            if (status) status.textContent = result.entries.length
                ? 'Registres WEB disponibles (només consulta, sense validació automàtica).'
                : 'No hi ha més inscripcions documentals en aquest tram.';
        } catch (_error) {
            if (status) status.textContent = 'No s’ha pogut consultar l’històric de descomptes.';
        } finally {
            busy = false;
            if (refresh) refresh.disabled = false;
            if (next) next.disabled = false;
        }
    }
    refresh?.addEventListener('click', () => load(true));
    next?.addEventListener('click', () => load());
    load(true);
})();
