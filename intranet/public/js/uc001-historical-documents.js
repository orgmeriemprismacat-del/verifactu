'use strict';

(() => {
    const form = document.getElementById('historical-search');
    if (!form) return;
    const number = document.getElementById('historical-number');
    const status = document.getElementById('historical-status');
    const results = document.getElementById('historical-results');
    const endpoint = '/intranet-dev/ajax/alumnes/sifDocumentsHistorics.php';
    let generation = 0;
    let active = null;
    let downloading = false;

    async function request(payload, signal) {
        let response;
        try { response = await fetch(endpoint, {
            method: 'POST', credentials: 'same-origin', cache: 'no-store',
            redirect: 'error', signal,
            headers: {'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
            body: JSON.stringify(payload)
        }); } catch (error) {
            if (error.name === 'AbortError') throw error;
            throw new Error('No s’ha pogut connectar amb la consulta. Torna-ho a provar.');
        }
        if (!response.ok) {
            let message = 'La consulta no està disponible. Torna-ho a provar.';
            try {
                const error = await response.json();
                if (typeof error.error === 'string') message = error.error;
            } catch (_) { /* Do not render an upstream HTML error. */ }
            throw new Error(message);
        }
        return response;
    }

    function invalidate() {
        ++generation;
        if (active) active.abort();
        results.replaceChildren();
    }
    number.addEventListener('input', () => {
        invalidate();
        status.textContent = '';
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        invalidate();
        const current = generation;
        active = new AbortController();
        status.textContent = 'Cercant el document…';
        try {
            const response = await request({action: 'find', number: number.value}, active.signal);
            let data;
            try { data = await response.json(); }
            catch (_) { throw new Error('La resposta no permet identificar els documents. Torna-ho a provar.'); }
            if (current !== generation) return;
            if (!data || typeof data !== 'object' || data.ok !== true || typeof data.invoice?.number !== 'string'
                || !Array.isArray(data.documents)
                || data.documents.some(item => !item || !Number.isInteger(item.id)
                    || item.id < 1 || item.id > 2147483647 || item.type !== 'PDF')) {
                throw new Error('La resposta no permet identificar els documents. Torna-ho a provar.');
            }
            status.textContent = data.documents.length ? 'Documents de la factura ' + data.invoice.number
                : 'La factura consta a l’històric, però encara no té un PDF disponible. Cal revisar-ne la custòdia.';
            for (const [index, item] of data.documents.entries()) {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = data.documents.length === 1 ? 'Descarrega el PDF' : 'Descarrega el PDF ' + (index + 1);
                button.addEventListener('click', () => download(data.invoice.number, item.id, button, current));
                results.append(button);
            }
        } catch (error) {
            if (current === generation && error.name !== 'AbortError') status.textContent = error.message;
        }
    });

    async function download(invoiceNumber, id, button, current) {
        if (downloading || current !== generation) return;
        downloading = true;
        button.disabled = true;
        status.textContent = 'Preparant la descàrrega…';
        try {
            const response = await request({action: 'download', number: invoiceNumber, document_id: id});
            if (current !== generation) return;
            if ((response.headers.get('Content-Type') || '').split(';')[0].trim() !== 'application/pdf') {
                throw new Error('No s’ha rebut un PDF vàlid.');
            }
            const blob = await response.blob();
            if (current !== generation) return;
            if (blob.size === 0 || blob.size > 20971520) throw new Error('El PDF no està disponible.');
            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = 'factura-historica-' + id + '.pdf';
            document.body.append(link);
            link.click();
            link.remove();
            setTimeout(() => URL.revokeObjectURL(url), 1000);
            status.textContent = 'Descàrrega del PDF iniciada.';
        } catch (error) {
            if (current === generation) status.textContent = error.message;
        } finally {
            downloading = false;
            button.disabled = false;
        }
    }
})();
