/* UC-023: fiscal recipient preview and explicit SIF acceptance, never money.
 * Server endpoints remain hard-503. Unknown ACK stays blocked for reconciliation.
 */
(function (root, factory) {
    'use strict';
    var api=factory();
    if (typeof module==='object' && module.exports) module.exports=api;
    if (root) root.PrismaUc023FiscalApproval=api;
})(typeof window!=='undefined'?window:null,function(){
    'use strict';
    var endpoint='/intranet-dev/ajax/alumnes/uc023FiscalApproval.php';
    function mount(host,csrf,fetcher,form,document) {
        if (!host || typeof host.querySelector!=='function'
            || !form || typeof form.readDraft!=='function'
            || typeof csrf!=='string' || !/^[a-f0-9]{64}$/i.test(csrf)
            || typeof fetcher!=='function' || !document
            || typeof document.createElement!=='function') {
            throw new TypeError('UC023 fiscal preview needs a verified Intranet form');
        }
        var lookup=function(name){
            var el=host.querySelector('[data-uc023-'+name+']');
            if (!el) throw new TypeError('Missing UC023 fiscal '+name);
            return el;
        };
        var previewButton=lookup('fiscal-preview-button');
        var approveButton=lookup('fiscal-approve-button');
        var previewPanel=lookup('fiscal-preview-panel');
        var fields=lookup('fiscal-preview-fields');
        var status=lookup('fiscal-approval-status');
        var consent=lookup('fiscal-confirmation');
        var approvedFingerprint=null;
        var immutableIdentity=null;
        var revision=0, dispatchUncertain=false;

        function fiscalInput(draft) {
            var data={
                id_insc:draft.id_insc,
                amount:draft.amount,
                billing_mode:draft.billing_mode
            };
            if (draft.billing_mode==='SAVED_ENTITY') {
                data.billing_entity_id=draft.billing_entity_id;
                data.billing_province=draft.billing_province;
            } else if (draft.billing_mode==='ORIGINAL') {
                data.billing_province=draft.billing_province;
            } else if (draft.billing_mode==='CUSTOM') {
                data.billing_custom=draft.billing_custom;
            } else {
                throw new Error('Mode fiscal no reconegut');
            }
            return data;
        }
        function clearChildren(node) {
            while(node.firstChild) node.removeChild(node.firstChild);
        }
        function invalidate() {
            ++revision;
            approvedFingerprint=null;
            immutableIdentity=null;
            approveButton.disabled=true;
            previewPanel.hidden=true;
            clearChildren(fields);
        }
        async function post(payload) {
            var response=await fetcher(endpoint,{
                method:'POST',credentials:'same-origin',cache:'no-store',
                headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
                body:JSON.stringify(payload)
            });
            if (!response || response.status!==200) {
                throw new Error('Fiscal preview/confirmation unavailable');
            }
            return response.json();
        }
        async function preview() {
            if (dispatchUncertain) return;
            invalidate();
            var serial=revision;
            var draft=form.readDraft();
            var fiscal=fiscalInput(draft);
            var identity=JSON.stringify(fiscal);
            if (!/^[1-9][0-9]*$/.test(String(fiscal.id_insc))
                || !/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/.test(fiscal.amount)) {
                status.textContent='Selecciona una matrícula i un import exacte abans de previsualitzar.';
                return;
            }
            status.textContent='Carregant proposta fiscal autoritzada...';
            try {
                var result=await post({action:'PREVIEW',draft:fiscal});
                if (serial!==revision
                    || identity!==JSON.stringify(fiscalInput(form.readDraft()))) return;
                if (!result || result.ok!==true
                    || result.status!=='SIF_FISCAL_PREVIEW_ONLY'
                    || result.fiscal_approval_recorded!==false
                    || result.creates_invoice!==false
                    || result.creates_payment!==false
                    || !/^[a-f0-9]{64}$/.test(result.fingerprint||'')
                    || !result.billing || !result.product || !result.tax
                    || result.tax.exemption_reason!=='E1') {
                    throw new Error('The server did not return a fiscal proposal');
                }
                approvedFingerprint=result.fingerprint;
                immutableIdentity=identity;
                clearChildren(fields);
                var display=[
                    ['Nom fiscal',result.billing.name],
                    ['NIF/CIF',result.billing.nif],
                    ['Adreça',result.billing.address],
                    ['CP',result.billing.cp],
                    ['Població',result.billing.city],
                    ['Província',result.billing.province],
                    ['País',result.billing.country],
                    ['Curs',result.product.concept],
                    ['Règim fiscal','EXEMPT / E1 (art. 20.Uno.9)']
                ];
                display.forEach(function(pair){
                    if (typeof pair[1]!=='string') throw new Error('Incomplete fiscal preview');
                    var dt=document.createElement('dt');
                    var dd=document.createElement('dd');
                    dt.textContent=pair[0];
                    dd.textContent=pair[1];
                    fields.appendChild(dt);fields.appendChild(dd);
                });
                previewPanel.hidden=false;
                // Operator MUST tick acceptance AFTER seeing this current
                // proposal, never carry over an earlier stale checkbox.
                consent.checked=false;
                if (typeof consent.dispatchEvent==='function'
                    && typeof document.createEvent==='function') {
                    var e=document.createEvent('Event');
                    e.initEvent('change',true,false);
                    consent.dispatchEvent(e);
                }
                approveButton.disabled=false;
                status.textContent='Revisa tots els camps i marca la confirmació explícita abans d’aprovar.';
            } catch(error) {
                if (serial!==revision) return;
                invalidate();
                status.textContent='No s’ha pogut validar la proposta al SIF. No s’ha aprovat cap receptor.';
            }
        }
        async function confirm() {
            if (dispatchUncertain || approveButton.disabled
                || approvedFingerprint===null || immutableIdentity===null) return;
            var draft=form.readDraft();
            var fiscal=fiscalInput(draft);
            if (JSON.stringify(fiscal)!==immutableIdentity
                || draft.fiscal_confirmed_in_ui!==true) {
                invalidate();
                status.textContent='Les dades han canviat o encara no s’han confirmat.';
                return;
            }
            dispatchUncertain=true;
            approveButton.disabled=true;
            status.textContent='Verificant l’aprovació al SIF. No repeteixis la comanda.';
            try {
                var result=await post({
                    action:'CONFIRM',draft:fiscal,
                    expected_fingerprint:approvedFingerprint,
                    confirmed_fiscal_snapshot:true
                });
                if (!result || result.ok!==true
                    || result.status!=='SIF_FISCAL_APPROVAL_RECORDED'
                    || result.fingerprint!==approvedFingerprint
                    || typeof result.uuid_operation!=='string'
                    || !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(result.uuid_operation)
                    || result.fiscal_approval_recorded!==true
                    || result.creates_invoice!==false
                    || result.creates_payment!==false
                    || result.payment_authorized!==false
                    || result.invoice_issued!==false) {
                    throw new Error('Ambiguous or inconsistent fiscal approval ACK');
                }
                status.textContent='Receptor fiscal confirmat al SIF. '
                    +'Encara no s’ha emès cap factura ni registrat cap cobrament.';
                if (typeof window!=='undefined'
                    && typeof window.dispatchEvent==='function'
                    && typeof window.CustomEvent==='function') {
                    window.dispatchEvent(new window.CustomEvent(
                        'prisma:uc023-fiscal-approval-ack',{detail:{
                            uuid_operation:result.uuid_operation,
                            fingerprint:result.fingerprint,
                            fiscal_input:fiscal
                        }}
                    ));
                }
            } catch(error) {
                status.textContent='El resultat de l’aprovació fiscal és incert. '
                    +'Cal conciliar el SIF abans d’enviar una altra ordre.';
            }
        }
        previewButton.addEventListener('click',preview);
        approveButton.addEventListener('click',confirm);
        ['input','change'].forEach(function(event){
            host.addEventListener(event,function(e){
                if (e && e.target!==approveButton && e.target!==previewButton
                    && e.target!==consent) invalidate();
            });
        });
        approveButton.disabled=true;
        return Object.freeze({preview:preview,confirm:confirm});
    }
    return Object.freeze({mount:mount});
});
