// node intranet/tests/consulta-alumne-v3-dom.cjs /path/to/jquery.min.js > test.html
// Open the generated local file. All network calls are replaced by Deferreds.
const fs = require('node:fs');
const path = require('node:path');
const src = file => fs.readFileSync(path.join(__dirname, '../public/js', file), 'utf8');
const js = src('alumnes-mostrar-alumne.js');
const start = js.lastIndexOf('    $(function () {');
if (start < 0) throw Error('Missing ready handler');
function exercise() {
    try {
        function check(ok, msg) { if (!ok) throw Error(msg); }
        var pending = [];
        $.ajax = function (opts) {
            var d = $.Deferred();
            d.abort = function () { d.reject(d, 'abort'); };
            pending.push({opts: opts, d: d});
            return d;
        };
        var body = $('.modal-body');
        currentDni = 'TEST';
        academicEnrollmentId = '42';
        academicDetailActive = canEdit = true;
        decorateStudent();
        $('.v3-group .v3-fold').click();
        check($('.v3-rows').prop('hidden'), 'fold');
        $('.v3-group .v3-fold').click();
        $('#dades-personals .v3-profile-fold').click();
        check($('#dades-personals .apartat').prop('hidden') &&
            !$('#mostra-tots-registres').prop('hidden') && $('.prisma-edit-general').length===1, 'profile fold preserves actions');
        $('#dades-personals .v3-profile-fold').click();
        $('#observacions-generals .v3-profile-fold').click();
        check($('#observacions-generals .v3-profile-content').prop('hidden') &&
            $('.afegir-observacio').length===1, 'notes fold preserves action');
        $('#observacions-generals .v3-profile-fold').click();
        loadRefunds();
        academicTabs(body);
        check($('.v3-tabs button').length === 4, 'tabs');
        $('.v3-tabs button').eq(3).click();
        check(pending[0].opts.method === 'POST' && pending[0].opts.url.endsWith('refund_summary'), 'read');
        pending.shift().d.resolve({enabled:true, items:[
            {id:42, reference:'<img>', open:true, label:'Retorn parcial', requested:1500, pending_decision:null, pending_return:1000, authorized:1500, confirmed:500, reserved:1000},
            {id:42, case_id:'12345678-1234-1234-1234-123456789abc', reference:'DEV-2', open:true, label:'Incidència', authorized:78900, confirmed:77700, reserved:null},
            {id:43, reference:'OTHER', open:false, label:'Tancat', reserved:0}
        ]});
        check($('.v3-refund-badge').length === 1 && !$('img').length, 'badge and escaping');
        check($('.v3-refund-panel a[href^="/gestio/devolucions/#cas/"]').text()==='DEV-2', 'case link');
        var detail = $('.v3-refund-panel').text();
        check(detail.includes('Autoritzat 15,00 €') && detail.includes('Retorn confirmat 5,00 €') &&
            detail.includes('Import reservat 10,00 €') && detail.includes('Pendent de retornar 10,00 €') &&
            detail.includes('historial') && !detail.includes('789,00') && !detail.includes('777,00'), 'split case amounts');
        check($('.v3-pending-value').text()==='No acreditat', 'no amount without authoritative payer read');
        $('#prisma-payment-field-pagament').text('80'); // synthetic saved WEB projection for the reminder scenario
        $('.v3-reminder-open').click();
        check(personalEditor && personalEditor.reminderOnly && !$('.prisma-personal-control').length, 'standalone reminder without editing');
        $('.v3-terms button').first().click();
        var reminderPreview=pending.shift();
        var reminder=JSON.parse(reminderPreview.opts.data).command;
        check(reminderPreview.opts.url.endsWith('terms_preview') && reminder.price==='90' &&
            reminder.old_price===9000 && reminder.old_paid===8000 && reminder.partial && reminder.send && reminder.reminder &&
            reminder.reason==='', 'unchanged terms, PAY decides reminder eligibility');
        reminderPreview.d.resolve({ok:true,result:{ticket:'reminder.55.signature',price:9000,pending:1000,partial:true,tariff:9000,
            message:'Recordatori <img>',recipient:'test@example.org'}});
        check($('.v3-terms').text().includes('Recordatori <img>') && !$('.v3-terms img').length, 'server reminder preview escaped');
        $('.v3-terms button').eq(1).click();
        var reminderConfirm=pending.shift();
        check(reminderConfirm.opts.url.endsWith('terms_confirm') && JSON.parse(reminderConfirm.opts.data).ticket==='reminder.55.signature',
            'confirmation uses server ticket');
        reminderConfirm.d.reject({status:409});
        check(!pending.length, 'conflicting reminder does not write again');
        clearPersonalEditor();
        $('#prisma-payment-field-pagament').text('90');
        startPersonalEdit('payment');
        pending.shift().d.resolve({ok:true,id:'42',scope:'payment',fields:[
            {key:'pag_observacions',label:'Obs',value:'',editable:true,max:500,multiline:true}
        ]});
        $('#prisma-personal-pag_observacions').val('Acord');
        var price = $('.v3-proposal details').first();
        price.find('input').val('80').trigger('input');
        check(price.text().includes('PAY revisarà'), 'server review required');
        price.find('textarea').val('Descompte').trigger('input');
        check(!price.text().includes('10,00 €'), 'no independent excess estimate');
        price.find('button').click();
        var view = $('.v3-money');
        check(view.length === 1 && view.text().includes('Expedient compartit') &&
            view.text().includes('10,00 €') && !view.text().includes('OTHER'), 'scope');
        var historyRead=pending.shift();
        check(historyRead.opts.url.endsWith('economic_history') &&
            JSON.parse(historyRead.opts.data).id==='42' && JSON.parse(historyRead.opts.data).dni==='TEST','scoped history');
        historyRead.d.resolve({ok:true,id:42,coverage:'SELECTED_DOCUMENTS_AND_MOVEMENTS',
            documents:[{reference:'DOC <img>',date:'2026-12-19',scope:'document',pending:'12,30'}],
            movements:[{origin:42,destination:44,amount:'1,10',currency:'EUR'}],
            payments:[{type:'CHARGE',state:'CONFIRMED',transaction_amount:'1,10',allocations:[{invoice:'DOC',amount:'1,10'}]}],
            actions:[],fund_movements:[{IMPORT:'OTHER'}]});
        check(!view.text().includes('OTHER') && view.text().includes('12,30 €') &&
            view.text().includes('Import de la transacció completa') && !view.find('img').length,'scoped movements and escaping');
        view.find('button').first().click();
        check(!$('.v3-money').length && $('#prisma-personal-pag_observacions').val()==='Acord' &&
            price.find('textarea').val()==='Descompte' && price.find('input').val()==='80' &&
            $('#prisma-academic-payment .v3-economic-history').text().includes('12,30 €') && !pending.length, 'draft and same history panel');
        $('.v3-refund-panel button').click();
        pending.shift().d.resolve({enabled:false});
        check(!$('.v3-refund-badge').length && !$('.v3-refund-panel').text(), 'permission lost');
        var actions = $('.v3-terms button');
        var approval = $('.v3-terms input').first();
        var send = $('.v3-terms input').last();
        actions.eq(0).click();
        check(!pending.length, 'unsaved observations blocked');
        $('#prisma-personal-pag_observacions').val('').trigger('input');
        price.find('input').val('100').trigger('input');
        approval.prop('checked',true).trigger('change');
        actions.eq(0).click();
        var preview = pending.shift();
        check(preview.opts.url.endsWith('terms_preview') && JSON.parse(preview.opts.data).command.old_paid===9000, 'preview');
        var result = {ok:true,result:{ticket:'test.55.signature',price:10000,pending:1000,partial:true,tariff:9000}};
        preview.d.resolve(result);
        price.find('textarea').val('Nou motiu').trigger('input');
        actions.eq(1).click();
        check(!pending.length, 'discard changed preview');
        send.prop('checked',true).trigger('change');
        approval.prop('checked',true).trigger('change');
        actions.eq(0).click();
        pending.shift().d.resolve(result);
        actions.eq(1).click();
        check(!pending.length, 'missing mail refused');
        actions.eq(0).click();
        result.result.message = 'Text exacte <img>';
        result.result.recipient = 'test@example.org';
        pending.shift().d.resolve(result);
        check($('.v3-terms').text().includes('Text exacte <img>') && !$('.v3-terms img').length, 'server mail escaped');
        actions.eq(1).click();
        pending.shift().d.reject({status:409});
        actions.eq(1).click();
        check(!pending.length && !actions.eq(0).prop('disabled'), 'conflict discards preview');
        actions.eq(0).click();
        pending.shift().d.resolve(result);
        actions.eq(1).click();
        var first = pending.shift();
        check(first.opts.url.endsWith('terms_confirm') && JSON.parse(first.opts.data).ticket==='test.55.signature','confirm');
        first.d.reject({status:503});
        check(!$('#prisma-personal-cancel').prop('disabled') && actions.eq(0).prop('disabled'), 'uncertain result can close but cannot start over');
        actions.eq(1).click();
        var retry = pending.shift();
        check(retry.opts.data===first.opts.data,'same request on retry');
        check(personalSaveInFlight, 'retry in progress');
        window.bootstrap = {Modal:{getOrCreateInstance:function () { return {show:function () {}}; }}};
        retry.d.resolve({ok:true,result:{request:'test',price:10000,partial:true,queued:true,mail_state:'SENT'}});
        check(!personalEditor && pending.length===2 && pending[0].opts.url.endsWith('refund_summary') &&
            pending[1].opts.url.endsWith('enrollment_academic'), 'reload refunds and detail after recovery');
        pending.shift().d.resolve({enabled:true,items:[]});
        pending.shift().d.reject({status:503});
        check(body.text().includes('acceptat pel transport') && !body.text().includes('en cua'), 'receipt survives reload failure');
        loadRefunds();
        navigationVersion++;
        currentDni='ANOTHER';
        pending.shift().d.resolve({enabled:true,items:[{id:42,open:true,label:'STALE'}]});
        check(!$('.v3-refund-badge').length, 'stale reply');
        document.title = 'PASS V3 DOM';
    } catch (e) { document.title = 'FAIL ' + e.message + ' ' + e.stack; }
}
console.log(`<!doctype html><meta charset="utf-8"><meta name="prisma-refund-summary" content="1"><meta name="prisma-economic-history" content="1">
<div id="resultats-cerca"><div id="dades-personals"><div><p class="titol-apartat">Dades personals
<button class="prisma-edit-general">Edita</button></p><button id="mostra-tots-registres">Tots</button></div><div class="apartat">Dades</div></div>
<div id="observacions-generals"><p class="titol-apartat">Observacions generals <button class="afegir-observacio">+</button></p><div>Cap observació</div></div>
<div class="regCursos" id="actius"><p class="titol-apartat">Actives</p>
<table><tbody><tr><td></td><td></td><td></td><td></td><td><span>INSCRIT</span></td><td></td>
<td><button class="cns-academic-enrollment" id="info-academic-42"></button></td></tr></tbody></table></div></div>
<div id="prisma-modal-academic-enrollment"><h2 id="prisma-academic-title"></h2><div class="modal-body">
<div id="prisma-academic-course"><p class="titol-apartat">Curs</p></div>
<div id="prisma-academic-enrollment"><div class="field-wrap"><p>NOM</p></div><div class="field-wrap"><p>DATA INSC</p></div></div>
<div id="prisma-academic-payment"><p class="titol-apartat">Pagament</p><button class="prisma-edit-payment"></button>
<span class="v3-preview-source" data-terms="1" data-course="Curs" data-active="1" data-tariff="90"></span>
<span id="prisma-payment-field-pagament">90</span><span id="prisma-payment-field-a_pagar">90</span>
<span id="prisma-payment-field-fraccionat">Sí</span><span id="prisma-payment-field-pag_observacions"></span>
</div></div></div><script>${fs.readFileSync(process.argv[2],'utf8')}</script>
<script>${src('consulta-pagament-v3.js')}</script><script>${js.slice(0,start)}
(${exercise.toString()})();}(jQuery));</script>`);

