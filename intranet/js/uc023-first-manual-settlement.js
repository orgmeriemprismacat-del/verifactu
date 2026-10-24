/* UC-023 terminal F1+CHARGE command, staged hard-503 in INTRANET and PAY.
 * Browser readiness hints NEVER authorize money or prove a fiscal recipient:
 * server accepts only immutable UUID_REVIEW and SIF rechecks under locks.
 */
(function (root,factory) {
    'use strict';
    var api=factory();
    if (typeof module==='object' && module.exports) module.exports=api;
    if (root) root.PrismaUc023FirstManualSettlement=api;
})(typeof window!=='undefined'?window:null,function(){
    'use strict';
    var endpoint='/ajax/alumnes/uc023FirstManualSettlement.php';
    function mount(host,csrf,fetcher,form,events) {
        if (!host || typeof host.querySelector!=='function'
            || typeof csrf!=='string' || !/^[a-f0-9]{64}$/i.test(csrf)
            || typeof fetcher!=='function'
            || !form || typeof form.readDraft!=='function'
            || !events || typeof events.addEventListener!=='function') {
            throw new TypeError('UC023 terminal requires an authorized original form');
        }
        var button=host.querySelector('[data-uc023-final-settlement-button]');
        var status=host.querySelector('[data-uc023-final-settlement-status]');
        if (!button || !status) throw new TypeError('UC023 terminal controls missing');
        var bank=null, fiscal=null, attempted=false;
        function fiscalFromDraft(d) {
            var value={id_insc:d.id_insc,amount:d.amount,billing_mode:d.billing_mode};
            if (d.billing_mode==='ORIGINAL') {
                value.billing_province=d.billing_province;
            } else if (d.billing_mode==='SAVED_ENTITY') {
                value.billing_entity_id=d.billing_entity_id;
                value.billing_province=d.billing_province;
            } else if (d.billing_mode==='CUSTOM') {
                value.billing_custom=d.billing_custom;
            }
            return value;
        }
        function ready() {
            if (attempted || !bank || !fiscal) return false;
            var draft=form.readDraft();
            if (!draft || draft.payment_origin==='TPV'
                || draft.bank_review_confirmed!==true
                || draft.fiscal_confirmed_in_ui!==true
                || draft.id_insc!==bank.id_insc
                || draft.amount!==bank.amount
                || draft.payment_origin!==bank.payment_origin
                || draft.payment_reference!==bank.payment_reference
                || draft.movement_date!==bank.movement_date) return false;
            return JSON.stringify(fiscalFromDraft(draft))
                ===JSON.stringify(fiscal.fiscal_input)
                && fiscal.fiscal_input.id_insc===draft.id_insc
                && fiscal.fiscal_input.amount===draft.amount;
        }
        function update() { button.disabled=!ready(); }
        function onBank(event) {
            var d=event&&event.detail;
            bank=null;
            if (d && typeof d.uuid_review==='string'
                && /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(d.uuid_review)
                && typeof d.id_insc==='string' && typeof d.amount==='string'
                && ['BBVA','CAIXA'].includes(d.payment_origin)
                && typeof d.payment_reference==='string'
                && typeof d.movement_date==='string') {
                bank={
                    uuid_review:d.uuid_review.toLowerCase(),
                    id_insc:d.id_insc, amount:d.amount,
                    payment_origin:d.payment_origin,
                    payment_reference:d.payment_reference,
                    movement_date:d.movement_date
                };
            }
            update();
        }
        function onFiscal(event) {
            var d=event&&event.detail;
            fiscal=null;
            if (d && typeof d.uuid_operation==='string'
                && /^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(d.uuid_operation)
                && typeof d.fingerprint==='string'
                && /^[a-f0-9]{64}$/.test(d.fingerprint)
                && d.fiscal_input && typeof d.fiscal_input==='object') {
                fiscal=d;
            }
            update();
        }
        async function submit() {
            if (!ready() || button.disabled || attempted) return;
            var review=bank.uuid_review;
            attempted=true;
            button.disabled=true;
            status.textContent='Enviant la comanda fiscal original. '
                +'No generis una segona ordre encara que es perdi la resposta.';
            try {
                var response=await fetcher(endpoint,{
                    method:'POST',credentials:'same-origin',cache:'no-store',
                    headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
                    body:JSON.stringify({action:'ISSUE_FIRST_MANUAL_F1',uuid_review:review})
                });
                if (!response || response.status!==200) throw new Error('Commit outcome unknown');
                var result=await response.json();
                if (!result || result.ok!==true
                    || result.status!=='SIF_F1_CHARGE_COMMITTED'
                    || result.invoice_issued!==true
                    || result.payment_registered!==true
                    || result.retry_payment!==false
                    || result.safe_to_repeat_settlement!==false
                    || !['VERIFIED','PENDING_OR_REVIEW'].includes(result.web_summary_status)
                    || typeof result.uuid_factura!=='string'
                    || typeof result.uuid_payment!=='string'
                    || !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(result.uuid_factura)
                    || !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(result.uuid_payment)
                    || !['PROJECTED','PENDING_OR_REVIEW'].includes(result.web_projection_status)
                    || !['QUEUED','PENDING','PENDING_OR_REVIEW','NOT_REQUESTED'].includes(result.notification_status)) {
                    throw new Error('Commit receipt is ambiguous');
                }
                status.textContent='F1 i cobrament confirmats al SIF. '
                    +'Projecció WEB: '+String(result.web_projection_status||'PENDING')+'. '
                    +'Resum fiscal: '+String(result.web_summary_status||'PENDING')+'. '
                    +'Notificació: '+String(result.notification_status||'PENDING')+'. '
                    +'No tornis a registrar aquest moviment.';
            } catch(error) {
                status.textContent='El COMMIT podria haver estat confirmat al SIF. '
                    +'Cal conciliar la factura i el CHARGE originals; '
                    +'no repeteixis el cobrament ni emetis una segona F1.';
            }
        }
        events.addEventListener('prisma:uc023-human-review-ack',onBank);
        events.addEventListener('prisma:uc023-fiscal-approval-ack',onFiscal);
        ['change','input'].forEach(function(name) {
            host.addEventListener(name,update);
        });
        button.addEventListener('click',submit);
        update();
        return Object.freeze({
            submit:submit, update:update,
            onBank:onBank, onFiscal:onFiscal
        });
    }
    return Object.freeze({mount:mount});
});
