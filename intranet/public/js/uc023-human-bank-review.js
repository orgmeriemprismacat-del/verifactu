/* UC-023 staged signed human-review audit: never creates money.
 * The AJAX endpoint is hard-503 until joint acceptance and fiscal cutover.
 * One click/unknown ACK never causes an automatic second dispatch.
 */
(function (root, factory) {
    'use strict';
    var api=factory();
    if (typeof module === 'object' && module.exports) module.exports=api;
    if (root) root.PrismaUc023HumanBankReview=api;
})(typeof window!=='undefined'?window:null,function(){
    'use strict';
    var endpoint='/intranet-dev/ajax/alumnes/uc023HumanBankReview.php';
    function mount(host,csrf,fetcher,form) {
        if (!host || typeof host.querySelector!=='function'
            || typeof csrf!=='string' || !/^[a-f0-9]{64}$/i.test(csrf)
            || typeof fetcher!=='function' || !form
            || typeof form.readDraft!=='function') {
            throw new TypeError('UC023 review requires authorized form context');
        }
        var button=host.querySelector('[data-uc023-review-submit]');
        var status=host.querySelector('[data-uc023-review-status]');
        if (!button || !status) throw new TypeError('UC023 review controls missing');
        var observed=null;
        var locked=false;
        function invalidate() {
            observed=null;
            button.disabled=true;
        }
        function setObservedScope(value) {
            invalidate();
            if (locked || !value || value.observed_only!==true
                || !Number.isSafeInteger(value.id_insc) || value.id_insc<=0
                || typeof value.amount!=='string'
                || typeof value.invoice_already_issued!=='boolean') return;
            var draft=form.readDraft();
            if (String(value.id_insc)!==draft.id_insc
                || value.amount!==draft.amount
                || draft.payment_origin==='TPV'
                || draft.bank_review_confirmed!==true
                || draft.fiscal_confirmed_in_ui!==true) return;
            observed=Object.freeze({
                id_insc:value.id_insc,amount:value.amount,
                invoice_already_issued:value.invoice_already_issued
            });
            button.disabled=false;
            status.textContent='Context SIF observat. La revisió no emetrà cap factura ni cobrament.';
        }
        async function submit() {
            if (locked || button.disabled || observed===null) return;
            var draft=form.readDraft();
            if (draft.id_insc!==String(observed.id_insc)
                || draft.amount!==observed.amount
                || draft.bank_review_confirmed!==true
                || draft.fiscal_confirmed_in_ui!==true
                || draft.payment_origin==='TPV') {
                invalidate();
                status.textContent='Les dades han canviat; torna a comprovar la matrícula i el banc.';
                return;
            }
            locked=true;
            button.disabled=true;
            observed=null;
            status.textContent='Comprovant la revisió original. No enviïs una segona ordre.';
            try {
                var response=await fetcher(endpoint,{
                    method:'POST',credentials:'same-origin',cache:'no-store',
                    headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
                    body:JSON.stringify({action:'RECORD_BANK_REVIEW',draft:draft})
                });
                if (!response || response.status!==200) {
                    throw new Error('Outcome not confirmed');
                }
                var body=await response.json();
                if (!body || body.ok!==true
                    || body.status!=='BANK_REVIEW_RECORDED'
                    || body.review_recorded!==true
                    || typeof body.uuid_review!=='string'
                    || !/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/i.test(body.uuid_review)
                    || body.bank_provider_signed!==false
                    || body.economic_mutation_performed!==false
                    || body.fiscal_receiver_confirmed!==false
                    || body.payment_authorized!==false) {
                    throw new Error('Response not confirmed');
                }
                status.textContent='Revisió humana registrada al SIF. '
                    +'El cobrament i la factura encara requereixen el circuit fiscal autoritzat.';
                // Browser event is a UI readiness hint, NOT settlement evidence.
                // The terminal SIF route independently reloads UUID_REVIEW
                // and its immutable audit before any fiscal/money mutation.
                if (typeof window!=='undefined'
                    && typeof window.dispatchEvent==='function'
                    && typeof window.CustomEvent==='function') {
                    window.dispatchEvent(new window.CustomEvent(
                        'prisma:uc023-human-review-ack', {detail:{
                            uuid_review:body.uuid_review,
                            id_insc:draft.id_insc,amount:draft.amount,
                            payment_origin:draft.payment_origin,
                            payment_reference:draft.payment_reference,
                            movement_date:draft.movement_date
                        }}
                    ));
                }
            } catch (error) {
                status.textContent='El resultat de la revisió no és segur. '
                    +'Conserva la referència i concilia amb el SIF abans de continuar; '
                    +'no generis una nova ordre.';
            }
        }
        button.addEventListener('click',submit);
        ['input','change'].forEach(function(event){
            host.addEventListener(event,function(e){
                if (e && e.target!==button) invalidate();
            });
        });
        button.disabled=true;
        return Object.freeze({setObservedScope:setObservedScope,submit:submit});
    }
    return Object.freeze({mount:mount});
});
