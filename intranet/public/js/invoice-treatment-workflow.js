(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    if (root) root.InvoiceTreatmentWorkflow = api;
}(typeof window === 'object' ? window : null, function () {
    'use strict';
    var ENDPOINT = '/intranet-dev/ajax/alumnes/sifTractamentFacturaAccio.php';
    function mount(panel, options) {
        options = options || {};
        var doc = panel.ownerDocument, win = doc.defaultView;
        var fetcher = options.fetch || win.fetch.bind(win);
        var confirm = options.confirm || win.confirm.bind(win);
        var uuid = options.uuid, csrf = null, viewToken = null, phase = 'NONE', busy = false, serial = 0, canExecute = false, uncertainForNavigation = false;
        var fields = {}, buttons = {};
        var factsNode = options.facts || doc.getElementById('treatment-facts');
        function el(tag, text) { var n = doc.createElement(tag); if (text !== undefined) n.textContent = text; return n; }
        var title = el('h4', 'Rectificació fiscal');
        var help = el('p', 'Pots reprendre una rectificació ja aprovada per UC-074 o sol·licitar una proposta de correcció del destinatari. El SIF valida tipus, mode, imports i font; cada emissió requereix confirmació expressa.');
        panel.append(title, help);
        [['name','Nom o raó social'],['nif','NIF'],['address','Adreça fiscal'],['cp','Codi postal'],
            ['city','Població'],['province','Província'],['country','País'],['email','Correu']].forEach(function (item) {
            var label = el('label', item[1]), input = el('input');
            input.type = item[0] === 'email' ? 'email' : 'text'; input.maxLength = 180;
            input.id = 'treatment-billing-' + item[0]; label.htmlFor = input.id;
            input.value = (options.billing || {})[item[0]] || (item[0] === 'country' ? 'ES' : '');
            input.autocomplete = 'off'; fields[item[0]] = input;
            input.addEventListener('input', invalidate); panel.append(label, input);
        });
        var message = el('p', 'Comprovant les accions autoritzades…'); message.setAttribute('role','status');
        var summary = el('div'); summary.className = 'treatment-proposal-summary';
        panel.append(message, summary);
        function enabled() {
            Object.keys(fields).forEach(function (key) { fields[key].disabled = busy; });
            if (factsNode) factsNode.disabled = busy;
            buttons.propose.disabled = busy || !csrf || phase === 'UNKNOWN';
            buttons.approve.disabled = busy || phase !== 'PROPOSED';
            buttons.preview.disabled = busy || phase !== 'APPROVED' || !canExecute;
            buttons.confirm.disabled = busy || phase !== 'PREVIEWED' || !canExecute;
            buttons.status.disabled = busy || !csrf;
            buttons.load_approved.disabled = busy || !csrf || phase === 'UNKNOWN';
        }
        var initialBilling = {};
        Object.keys(fields).forEach(function (key) { initialBilling[key] = fields[key].value; });
        function invalidate() {
            serial++; phase = 'NONE'; summary.textContent = '';
            var changed = (factsNode && factsNode.value !== '') || Object.keys(fields).some(function (key) { return fields[key].value !== initialBilling[key]; });
            if (options.dirty) options.dirty(Boolean(changed));
            enabled();
        }
        function render(data) {
            phase = data.state; canExecute = data.can_execute === true;
            if (phase === 'UNKNOWN') uncertainForNavigation = true;
            if (phase === 'COMMITTED') uncertainForNavigation = false;
            summary.textContent = '';
            function row(label, value) { if (value !== undefined && value !== null && value !== '') summary.appendChild(el('p',label + ': ' + String(value))); }
            var classification = data.classification || {}, billing = data.billing || {}, totals = data.totals || {};
            row('Estat', ({NONE:'Sense proposta vigent',PROPOSED:'Proposta pendent de confirmació',APPROVED:'Classificació aprovada',PREVIEWED:'Rectificativa previsualitzada',COMMITTED:'Rectificativa registrada',EXPIRED:'Proposta caducada',UNKNOWN:'Resultat incert'})[phase] || phase);
            row('Tractament proposat pel SIF', classification.decision === 'RECTIFICATION' ? 'Factura rectificativa' : classification.decision);
            row('Tipus fiscal', classification.invoice_type); row('Mode', classification.rectification_mode === 'SUBSTITUCIO' ? 'Per substitució' : classification.rectification_mode);
            row('Fets de la proposta registrada', data.facts);
            row('Destinatari', billing.name); row('NIF', billing.nif);
            row('Adreça fiscal', [billing.address,billing.cp,billing.city,billing.province,billing.country].filter(Boolean).join(', '));
            row('Total fiscal aprovat', totals.total);
            if (data.preview) {
                row('Total de la rectificativa', (data.preview.totals || {}).total);
                row('Efecte fiscal net, separat de devolucions', (data.preview.fiscal_effect || {}).amount);
            }
            if (data.execution) row('Rectificativa registrada', data.execution.num_visible || data.execution.uuid_factura_rectificativa);
            message.textContent = phase === 'COMMITTED' ? 'Rectificativa registrada. Consulta els documents i l’estat del SIF; això no acredita un enviament o devolució.'
                : phase === 'EXPIRED' ? 'La proposta ha caducat. Sol·licita’n una de nova.'
                    : 'Estat retornat pel servei fiscal. Cada pas següent requereix una acció expressa.';
            if (phase === 'COMMITTED' && options.dirty) options.dirty(false);
        }
        async function request(action, extra) {
            if (busy) return;
            busy = true; var requestSerial = serial; enabled();
            try {
                var response = await fetcher(ENDPOINT, {method:'POST',credentials:'same-origin',cache:'no-store',
                    headers:{'Content-Type':'application/json','Accept':'application/json','X-Requested-With':'XMLHttpRequest',
                        'X-CSRF-Token':csrf || ''},body:JSON.stringify(Object.assign({action:action,uuid_factura:uuid},extra || {}))});
                var data = await response.json();
                if (panel.isConnected === false || (requestSerial !== serial && action !== 'context')) return;
                if (!response.ok || !data || data.ok !== true) {
                    var upstreamError = new Error(data && typeof data.error === 'string' ? data.error : 'El servei fiscal no ha confirmat el resultat.');
                    upstreamError.safe = true; throw upstreamError;
                }
                if (['NONE','PROPOSED','APPROVED','PREVIEWED','COMMITTED','EXPIRED','UNKNOWN'].indexOf(data.state) === -1) throw new Error('Invalid state');
                if (action === 'context') {
                    if (typeof data.csrf !== 'string' || !/^[a-f0-9]{64}$/.test(data.csrf)) throw new Error('No hi ha autorització de sessió vigent.');
                    csrf = data.csrf;
                }
                if (typeof data.view_token !== 'string' || !/^[a-f0-9]{64}$/.test(data.view_token)) throw new Error('Invalid review token');
                viewToken = data.view_token;
                render(data);
            } catch (error) {
                if (panel.isConnected === false || (requestSerial !== serial && action !== 'context')) return;
                if (action === 'confirm') { phase = 'UNKNOWN'; uncertainForNavigation = true; }
                message.textContent = (error.safe === true ? error.message : 'No s’ha pogut confirmar la resposta del servei fiscal.') + ' No es reenvia automàticament; consulta l’estat.';
            } finally { busy = false; enabled(); }
        }
        [['load_approved','Revisar rectificació ja aprovada per UC-074'],['propose','Sol·licitar proposta de destinatari'],['approve','Confirmar classificació'],['preview','Previsualitzar rectificativa'],
            ['confirm','Confirmar i emetre'],['status','Consultar estat / reprendre']].forEach(function (item) {
            var b = el('button',item[1]); b.type = 'button'; b.id = 'treatment-workflow-' + item[0]; buttons[item[0]] = b; panel.appendChild(b);
        });
        buttons.load_approved.addEventListener('click',function () { request('load_approved'); });
        buttons.propose.addEventListener('click',function () {
            var billing = {}; Object.keys(fields).forEach(function (key) { billing[key] = fields[key].value.trim(); });
            request('propose',{billing:billing,facts:factsNode ? factsNode.value : ''});
        });
        buttons.approve.addEventListener('click',function () { if (confirm('Confirmes la classificació i les dades de la proposta retornada pel SIF?')) request('approve',{confirmed:true}); });
        buttons.preview.addEventListener('click',function () { request('preview'); });
        buttons.confirm.addEventListener('click',function () { if (confirm('Confirmes l’emissió de la rectificativa previsualitzada? No implica cap devolució bancària.')) request('confirm',{confirmed:true}); });
        buttons.status.addEventListener('click',function () { request('status'); });
        if (factsNode) factsNode.addEventListener('input',invalidate);
        enabled(); request('context');
        function discard() {
            if (busy) return false;
            serial++; phase = 'NONE'; summary.textContent = '';
            Object.keys(fields).forEach(function (key) { fields[key].value = initialBilling[key]; });
            message.textContent = 'Esborrany descartat. Les propostes ja registrades al SIF es poden consultar amb l’acció d’estat.';
            enabled(); return true;
        }
        return {buttons:buttons,fields:fields,message:message,summary:summary,request:request,discard:discard,
            canLeave:function () { return !busy && !uncertainForNavigation && phase !== 'UNKNOWN'; }};
    }
    return {mount:mount};
}));
