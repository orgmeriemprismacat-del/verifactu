(function () {
    'use strict';
    const el = id => document.getElementById('uc029a-' + id);
    const csrf = document.querySelector('meta[name="uc029a-csrf"]').content;
    let draft = null, busy = false, initialized = false;
    const text = (id, value) => { el(id).textContent = value; };
    function controls() {
        el('fields').disabled = busy || !initialized || draft !== null;
        el('confirm').disabled = busy || !draft || draft.status !== 'PREPARED' || !el('ack').checked;
        el('resume').disabled = busy;
        el('reset').disabled = busy || (draft && draft.status === 'UNCERTAIN');
    }
    async function request(body) {
        const response = await fetch('/ajax/alumnes/compensarSaldo.php', {
            method: 'POST', credentials: 'same-origin', cache: 'no-store',
            headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify(body)
        });
        const result = await response.json();
        if (!response.ok || result.ok !== true) throw new Error('No s’ha pogut completar la petició. Reviseu les dades o repreneu l’ordre pendent.');
        return result;
    }
    function render(result) {
        if (!Object.prototype.hasOwnProperty.call(result, 'draft')) throw new Error('Resposta incompleta. Torneu a consultar l’ordre.');
        draft = result.draft;
        el('review').hidden = !draft;
        if (!draft) { text('notice', 'Introdueix les dades per revisar el saldo.'); controls(); return; }
        const p = draft.preview;
        el('summary').replaceChildren();
        const rows = [['Ordre', draft.id], ['Titular', p.holder_name], ['NIF', p.holder_tax_id || 'No consta'],
            ['Origen', p.source_type], ['Factura d’origen', p.uuid_factura_origen || 'No consta'],
            ['Saldo disponible en revisar', p.import_disponible + ' €'], ['Factura destí', p.num_visible],
            ['Pendent en revisar', p.invoice_outstanding + ' €'], ['Import a aplicar', p.amount + ' €'],
            ['Data del moviment', p.movement_date], ['Observacions', p.notes || 'Sense observacions'],
            ['Matrícula destí', p.target_enrollment_id || 'Sense atribució a matrícula'],
            ['Revisar a partir de', p.review_after || 'Sense data de revisió']];
        if (p.independent_target) rows.splice(7, 0,
            ['Destí econòmic', p.independent_target.kind === 'USOC_ENTITY' ? 'Quota USOC de l’entitat' : 'Línia fiscal lliure'],
            ['Identificador de línia', p.independent_target.line]);
        rows.forEach(([label, value]) => {
            const dt = document.createElement('dt'), dd = document.createElement('dd');
            dt.textContent = label; dd.textContent = String(value); el('summary').append(dt, dd);
        });
        el('old-credit').hidden = !p.review_required;
        el('ack-label').hidden = draft.status !== 'PREPARED';
        el('confirm').hidden = draft.status !== 'PREPARED';
        el('resume').hidden = draft.status !== 'UNCERTAIN';
        el('reset').textContent = draft.status === 'CONFIRMED' ? 'Preparar una altra compensació' : 'Tornar a les dades';
        text('result', draft.result ? 'Pagament: ' + draft.result.uuid_payment + '. Saldo després de confirmar: ' + draft.result.import_disponible + ' €.' : '');
        text('notice', draft.status === 'CONFIRMED' ? 'Compensació confirmada.' : draft.status === 'REJECTED'
            ? 'Compensació rebutjada sense consumir saldo. Revisa les dades i prepara una altra ordre.' : draft.status === 'UNCERTAIN'
            ? 'Resultat pendent de comprovar. Conserva aquesta ordre; la recuperació utilitzarà la mateixa referència i les mateixes dades.'
            : 'Revisa les dades abans de confirmar. Encara no s’ha consumit saldo.');
        controls();
    }
    async function run(action) {
        if (busy) return;
        busy = true; controls();
        try { await action(); }
        catch (error) { text('notice', error.message); }
        finally { busy = false; controls(); }
    }
    el('ack').addEventListener('change', controls);
    el('form').addEventListener('submit', event => {
        event.preventDefault();
        const body = Object.fromEntries(new FormData(el('form')));
        run(async () => {
            render(await request({...body, action: 'prepare'})); el('ack').checked = false;
        });
    });
    async function confirm() {
        const id = draft.id;
        const review = el('ack').checked;
        // A lost HTTP acknowledgement must never unlock a new order locally.
        draft.status = 'UNCERTAIN'; render({draft});
        render(await request({action: 'confirm', draft_id: id, confirmed: true, review_confirmed: review}));
    }
    el('confirm').addEventListener('click', () => run(confirm));
    el('resume').addEventListener('click', () => run(confirm));
    el('reset').addEventListener('click', () => run(async () => { render(await request({action: 'reset'})); el('ack').checked = false; }));
    run(async () => { const current = await request({action: 'current'}); initialized = true; render(current); });
}());
