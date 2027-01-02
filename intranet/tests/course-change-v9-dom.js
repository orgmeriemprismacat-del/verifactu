/* Load after alumnes-canvi-curs.js in an isolated test document. No network. */
(function () {
    'use strict';
    const body=document.createElement('main');
    document.body.append(body);
    const assert=(test,label)=>{if(!test)throw new Error(label);};
    const source={id:7,kind:'I',year:2027,month:'01',course:'EE',group:'A',state:'1',
        original_context:{title:'EE <img onerror=alert()>',days_elapsed:4,history:[],tutor:'Anna',cancellation_reason:'Motiu anterior'},
        legacy_projection:{a_pagar:'80.00',pagament:'30',split:true},academic_review:{course_access:'CHECK_MOODLE'},
        economic_evidence:{status:'DOCUMENTS_ONLY',incomplete:false,rows:[{direct:true,before_payment:false,exclusive:true,historical:false,corrects:[],
            number:'F1-A',type:'F1',total:'30',pdf:[],allocations:[{type:'CHARGE',amount:'30'}],lines:[{label:'EE',amount:'30'}]}]}};
    const catalog=['AC','AD'].map(course=>({course,year:2027,month:'02',title:course}));
    const pending=[];
    let commandPreview=false;
    function request(target,draft) {
        const response={source,review_version:'abc',target:{...target,title:target.course},status:'NOT_AUTHORIZED',
            commercial_preview:{status:'ESTIMATE_ONLY',rule:'FORMER_STUDENT',origin_price_cents:8000,standard_cents:9000,
                target_price_cents:8000,projected_difference_without_fee_cents:5000,origin_management_fee_cents:1500}};
        if (commandPreview) response.confirmation={enabled:true,status:'NONE',can_resume:false,can_confirm:!!draft,execution_runtime_present:false,execution_capabilities:{native_preparation_dispatch:true,unpaid_fence:false,paid_fence:false}};
        if(draft) {
            assert(draft.version==="abc"&&draft.price===8000&&draft.fee===1500&&draft.paid===3000,'draft');
            for (const field of ['consent','destination_consent','destination_consent_service','CourseDestinationConsent']) {
                assert(!Object.prototype.hasOwnProperty.call(draft,field),'no consent payload: '+field);
            }
            response.review={...draft,treatment:'',fee_prior:0,fee_increment:1500,notice:[],due:6500,adjustment:0,refund:0,excess:0,pending:6500,destination_paid:3000,reserved_at_origin:0,kept_at_destination:0,mail:[{role:'tutor-origen',subject:'Tutor',html:'<p>Text</p>'}]};
        }
        return {done(fn){pending.push(()=>fn(response));return this;},fail(){return this;}};
    }
    const change=(e,v)=>{e.value=v;e.dispatchEvent(new Event('change'));};
    const input=(e,v)=>{e.value=v;e.dispatchEvent(new Event('input'));};
    const btn=t=>Array.from(body.querySelectorAll('button')).find(b=>b.textContent===t);
    window.PrismaCourseChange.mount(body,{source,catalog},()=>true,request,()=>{});
    const [year,month,course,kind]=body.querySelectorAll('select');
    change(year,'2027');change(month,'02');change(course,'AC');change(course,'AD');
    pending.pop()();pending.pop()();
    change(kind,'4');
    const go=btn('Continuar per previsualitzar');
    assert(!go.disabled&&!body.querySelector('img')&&body.textContent.includes('65,00'),'fee and escaping');
    assert(body.textContent.includes('Rectificativa')&&body.textContent.includes('Motiu anterior'),'documents');
    go.click();pending.shift()();
    const review=body.children[1];
    assert(!review.hidden&&review.textContent.includes('Moodle')&&review.textContent.includes('Tutoria')&&review.textContent.includes('Accés a PAY')&&review.textContent.includes('AD')&&!review.textContent.includes('AC ·'),'minimal review and race');
    assert(review.querySelector('iframe[sandbox]')&&review.querySelector('button[disabled]'),'isolated mail and gate');
    assert(!review.textContent.includes('Consta l’acord de conservació'),'no consent requirement in review');
    // Real confirm command is wired only when the server says the gate is enabled.
    // Preview cannot execute the operation; duplicate clicks are suppressed.
    const activePanel=document.createElement('main');let confirmed=[];
    commandPreview=true;
    // One ordinary partial-payment prior F1, from the first review through
    // all mocked checkpoint replies of the SAME request. No server effects.
    const receiptOnly=source.economic_evidence.rows[0];
    source.economic_evidence.rows[0]={...receiptOnly,before_payment:true,total:'80',
        lines:[{label:'EE',amount:'80'}]};
    const confirmCommand=(action,payload)=>({done(fn){confirmed.push({action,payload,fn});return this;},fail(){return this;}});
    window.PrismaCourseChange.mount(activePanel,{source,catalog,confirmation:{enabled:true,status:'NONE',can_resume:false}},
        ()=>true,request,()=>{},confirmCommand);
    const [ay,am,ac,ak]=activePanel.querySelectorAll('select');
    change(ay,'2027');change(am,'02');change(ac,'AD');pending.shift()();change(ak,'4');
    const activeBtn=t=>Array.from(activePanel.querySelectorAll('button')).find(b=>b.textContent===t);
    activeBtn('Continuar per previsualitzar').click();pending.shift()();
    const confirm=activeBtn('Confirma el canvi');
    assert(confirm&&!confirm.disabled,'confirmation enabled when server authorizes');
    assert(activePanel.textContent.includes('La preparació es demana al SIF')
        &&!activePanel.textContent.includes('El circuit privat d’execució no està disponible'),
        'native dispatch works without legacy provider; evidence remains required');
    confirm.click();confirm.click();
    assert(confirmed.length===1&&confirmed[0].action==='confirm'&&confirmed[0].payload.target.course==='AD'
        &&confirmed[0].payload.draft.price===8000,'one exact reviewed command');
    assert(!Object.prototype.hasOwnProperty.call(confirmed[0].payload.draft,'consent'),'no consent on confirmation');
    confirmed[0].fn({ok:true,enabled:true,status:'AWAITING_EVIDENCE',can_resume:true});
    assert(activePanel.querySelector('.cc-to').hidden&&activePanel.textContent.includes('Sol·licitud confirmada'),
        'confirmation is not reported as completed');

    const ordinaryWork={origin_id:7,destination_id:12,course_cents:8000,fee_cents:1500,total_cents:9500,
        paid_cents:3000,transfer_cents:3000,pending_cents:6500,reserved_at_origin_cents:0};
    const checkpoints=[
        {status:'PAID_PREPARED',label:'Canvi preparat'},
        {status:'PAID_PAY_BLOCKED',label:'Enllaç original bloquejat'},
        {status:'PAID_DESTINATION_STAGED',target_id:12,manual_fiscal_review:true,paid_fiscal_work:ordinaryWork,label:'Facturació pendent'},
        {status:'PAID_MOODLE_PENDING',target_id:12,label:'Pendent confirmar Moodle'},
        {status:'PAID_MOODLE_ACKNOWLEDGED',target_id:12,label:'Pendent tancament UC071 i comunicacions'},
        {status:'COMPLETE',target_id:12,can_resume:false,label:'Canvi completat i verificat',
            result:{origin_id:7,origin_paid_cents:0,destination_id:12,destination_course:'AD',destination_year:2027,
                destination_month:'02',destination_state:'0',destination_price_cents:9500,destination_paid_cents:3000,
                destination_pending_cents:6500,destination_excess_cents:0,course_price_cents:8000,fee_prior_cents:0,fee_increment_cents:1500}}
    ];
    for(const checkpoint of checkpoints) {
        const resume=activeBtn('Reprèn el canvi'),before=confirmed.length;
        assert(resume&&!resume.disabled,'ordinary recovery '+checkpoint.status);
        resume.click();resume.click();
        assert(confirmed.length===before+1&&confirmed[before].action==='resume'
            &&Object.keys(confirmed[before].payload).length===0,'one resume, no new amounts '+checkpoint.status);
        confirmed[before].fn({ok:true,enabled:true,can_resume:true,...checkpoint});
        assert(activePanel.querySelector('.cc-to').hidden&&activePanel.textContent.includes(checkpoint.label),
            'ordinary checkpoint '+checkpoint.status);
        assert(activePanel.textContent.includes('Resultat actual a la intranet (WEB)')===(checkpoint.status==='COMPLETE'),
            'no premature terminal receipt '+checkpoint.status);
        if(checkpoint.status==='PAID_DESTINATION_STAGED') assert(activePanel.textContent.includes('65,00')
            &&activePanel.textContent.includes('Pendent de despeses de gestió'),'ordinary remaining tuition and fees');
    }
    assert(!activeBtn('Reprèn el canvi')&&!activeBtn('Confirma el canvi')&&activePanel.textContent.includes('95,00')
        &&activePanel.textContent.includes('30,00')&&activePanel.textContent.includes('65,00'),
        'one ordinary request finished: original 0, dest 30 of 95, due 65');
    assert(confirmed.filter(c=>c.action==='confirm').length===1,'ordinary change cannot be initiated twice');
    console.log('PASS ordinary UC071 same-request preview-confirm-resume-Moodle-notice-terminal DOM (mocked responses)');
    source.economic_evidence.rows[0]=receiptOnly;
    commandPreview=false;
    btn('Tornar a editar').click();
    const [price,fee,why]=body.querySelectorAll('.cc-adjustments input');
    input(fee,'20');assert(go.disabled&&!why.parentElement.hidden,'fee-only increase requires justification');
    input(why,'Despeses excepcionals');assert(!go.disabled,'fee-only adjustment justified');
    input(why,'');input(fee,'0');assert(go.disabled,'fee waiver requires justification');
    input(fee,'');assert(!go.disabled,'original fee requires no additional reason');
    input(price,'10');assert(go.disabled,'missing justification');
    input(why,'Justificació');assert(!go.disabled,'justified without payer consent');
    assert(!body.textContent.includes('Consta l’acord de conservació'),'no consent checkbox');
    input(price,'91');assert(go.disabled,'above tariff');
    input(price,'80');change(course,'AC');assert(go.disabled,'stale target');
    source.refund_review=true;
    source.refunds=[{reference:'R-123',label:'En tramitació',reserved:500,authorized:100,confirmed:0}];
    pending.shift()();
    assert(go.disabled && body.textContent.includes('R-123') && !body.textContent.includes('Rectificativa'),'existing refund');
    source.refund_review=false; source.refunds=[]; source.charge_check='DIRECT_CHARGE';
    change(course,'AC'); pending.shift()();
    assert(go.disabled && body.textContent.includes('Pendent de conciliació'),'SIF charge and WEB zero');
    delete source.charge_check;
    source.payment_attribution='REVIEW';
    change(course,'AD');pending.shift()();
    assert(go.disabled && body.textContent.includes('a quina inscripció'),'ambiguous attribution');
    const queuedBefore=pending.length;
    go.click();
    assert(pending.length===queuedBefore,'ambiguous attribution cannot request preview without consent');
    source.payment_attribution='MATCH';
    source.terms_history=['Canvi a fraccionat · <img src=x>'];
    const f=source.economic_evidence.rows[0];
    source.economic_evidence.rows=['A','B'].map(number=>({...f,number,total:'15',lines:[{label:'EE',amount:'15'}],allocations:[{type:'CHARGE',amount:'15'}]}));
    change(course,'AC');pending.shift()();change(kind,'1');
    assert(body.textContent.includes('Canvi a fraccionat')&&!body.querySelector('img'),'safe terms');
    assert(body.textContent.includes('2 factures cobrades')&&body.textContent.includes('Cal verificar que el concepte'),'two fractions');
    source.economic_evidence.rows[1].allocations[0].amount='14';
    change(course,'AD');pending.shift()();change(kind,'1');
    assert(!body.textContent.includes('Cal verificar que el concepte'),'unreconciled fraction');
    for (const phase of ['CANCELLATION','CANCELLED','PAY_PENDING','MOODLE_PENDING','COMPLETE','REVIEW','UNAVAILABLE']) {
        const panel=document.createElement('main');
        const record={...source,refund_review:false,change_progress:phase};
        window.PrismaCourseChange.mount(panel,{source:record,catalog},()=>true,request,()=>{});
        assert(panel.querySelector('.cc-to').hidden===(phase!=='UNAVAILABLE'),'progress '+phase);
        assert(panel.querySelector('.cc-submit').disabled,'no repeat '+phase);
        if(phase.startsWith('CANCEL')) assert(panel.textContent.includes('baixa'),'cancellation warning');
        if(phase==='MOODLE_PENDING') assert(panel.textContent.includes('No repeteixis'),'Moodle warning');
    }
    const pendingPanel=document.createElement('main');
    let commands=[];
    const cmd=(action,payload)=>({done(fn){commands.push({action,payload,fn});return this;},fail(){return this;}});
    window.PrismaCourseChange.mount(pendingPanel,{source:{...source,change_progress:null},catalog,
        confirmation:{enabled:true,status:'AWAITING_EVIDENCE',can_resume:true}},()=>true,request,()=>{},cmd);
    assert(pendingPanel.querySelector('.cc-to').hidden,'confirmed intent blocks a second change');
    const resume=Array.from(pendingPanel.querySelectorAll('button')).find(b=>b.textContent==='Reprèn el canvi');
    assert(resume&&!resume.disabled,'recovery available');
    resume.click();resume.click();
    assert(commands.length===1&&commands[0].action==='resume'&&Object.keys(commands[0].payload).length===0,'recover original without posted money');
    commands[0].fn({ok:true,enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12});
    assert(pendingPanel.textContent.includes('Destí preparat')&&pendingPanel.querySelector('.cc-to').hidden,'staged is not completed');
    // A fiscal plan can stage an actual fenced destination, but never
    // present it as a transferred payment or a completed course change.
    const manualPanel=document.createElement('main');
    window.PrismaCourseChange.mount(manualPanel,{source:{...source,change_progress:null},catalog,
        confirmation:{enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12,manual_fiscal_review:true}},
        ()=>true,request,()=>{},cmd);
    assert(manualPanel.textContent.includes('circuit fiscal controlat')&&manualPanel.querySelector('.cc-to').hidden,
        'manual fiscal resolution still pending before transfer');
    for (const rectification_required of [false,true]) {
        const panel=document.createElement('main');
        const work={origin_id:7,destination_id:12,rectification_required,course_cents:8000,fee_cents:1500,total_cents:9500};
        window.PrismaCourseChange.mount(panel,{source:{...source,change_progress:null},catalog,
            confirmation:{enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12,manual_fiscal_review:true,unpaid_fiscal_work:work}},
            ()=>true,request,()=>{},cmd);
        assert(panel.textContent.includes('Facturació pendent')&&panel.textContent.includes('Destí · matrícula 12')
            &&panel.textContent.includes('Despeses de gestió acumulades')&&panel.textContent.includes('Total pendent'),
            'staged fiscal work shows the actual required document and separate fees');
        assert(panel.textContent.includes('Rectificar la factura anterior')===rectification_required,
            'no fictional rectification when original invoice absent');
        assert(panel.querySelector('.cc-to').hidden,'staged fiscal work does not reopen editor');
    }
    const unpaidMultiPanel=document.createElement('main');
    window.PrismaCourseChange.mount(unpaidMultiPanel,{source:{...source,change_progress:null},catalog,
        confirmation:{enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12,manual_fiscal_review:true,
            unpaid_fiscal_work:{origin_id:7,destination_id:12,rectification_required:true,rectification_count:3,
                course_cents:8000,fee_cents:0,total_cents:8000}}},()=>true,request,()=>{},cmd);
    assert(unpaidMultiPanel.textContent.includes('Rectificar les 3 factures anteriors')
        &&unpaidMultiPanel.textContent.includes('Nova factura del curs abans del cobrament')
        &&unpaidMultiPanel.querySelector('.cc-to').hidden,'multi-F1 unpaid scope requires all originals and only one destination');
    const partialMultiPanel=document.createElement('main');
    window.PrismaCourseChange.mount(partialMultiPanel,{source:{...source,change_progress:null},catalog,
        confirmation:{enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12,manual_fiscal_review:true,
            paid_fiscal_work:{origin_id:7,destination_id:12,rectification_count:3,course_cents:8000,fee_cents:1500,total_cents:9500,
                paid_cents:8500,transfer_cents:8500,pending_cents:1000,reserved_at_origin_cents:0}}},()=>true,request,()=>{},cmd);
    assert(partialMultiPanel.textContent.includes('Rectificar les 3 factures anteriors')
        &&partialMultiPanel.textContent.includes('Nova factura abans del cobrament')
        &&partialMultiPanel.textContent.includes('Pendent de despeses de gestió')
        &&partialMultiPanel.querySelector('.cc-to').hidden,'paid multi-F1 scope shows rectifications, new obligation and remaining fee');
    const mixedPanel=document.createElement('main');
    window.PrismaCourseChange.mount(mixedPanel,{source:{...source,change_progress:null},catalog,
        confirmation:{enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12,manual_fiscal_review:true,
            paid_fiscal_work:{origin_id:7,destination_id:12,rectification_count:3,unfunded_count:2,course_cents:8000,fee_cents:1500,total_cents:9500,
                paid_cents:8500,transfer_cents:8500,pending_cents:1000,reserved_at_origin_cents:0}}},()=>true,request,()=>{},cmd);
    assert(mixedPanel.textContent.includes('2 de les factures anteriors no aporten diners al traspàs')
        &&mixedPanel.textContent.includes('Rectificar les 3 factures anteriors')
        &&mixedPanel.querySelector('.cc-to').hidden,'mixed family displays fiscal work separately from money');
    for (const paid of [3000,8500,9500,12000]) {
        const panel=document.createElement('main');
        const total=9500,transfer=Math.min(paid,total);
        const work={origin_id:7,destination_id:12,course_cents:8000,fee_cents:1500,total_cents:total,
            paid_cents:paid,transfer_cents:transfer,pending_cents:total-transfer,reserved_at_origin_cents:paid-transfer};
        window.PrismaCourseChange.mount(panel,{source:{...source,change_progress:null},catalog,
            confirmation:{enabled:true,status:'PAID_DESTINATION_STAGED',can_resume:true,target_id:12,
                manual_fiscal_review:true,paid_fiscal_work:work}},()=>true,request,()=>{},cmd);
        assert(panel.textContent.includes('Facturació pendent')&&panel.textContent.includes('Traspàs previst')
            &&panel.textContent.includes('Pendent de cobrament')&&panel.textContent.includes('Import ja cobrat'),
            'paid fiscal work shows the reviewed monetary partition, not a terminal result');
        assert(panel.textContent.includes('Excés a tractar a l’origen')===(paid>total),'show excess only when present');
        assert(panel.textContent.includes('Pendent del curs')===(paid<total)&&panel.textContent.includes('Pendent de despeses de gestió')===(paid<total),
            'staged fee work shows course-first pending components only while pending');
        assert(panel.textContent.includes('No emetis ni rectifiquis documents pel teu compte'),
            'staged fiscal work never directs independent duplicate effects');
        assert(panel.querySelector('.cc-to').hidden,'paid staged work remains pending');
    }
    const donePanel=document.createElement('main');body.append(donePanel);
    let reloads=0;
    window.PrismaCourseChange.mount(donePanel,{source,catalog,confirmation:{enabled:true,status:'COMPLETE',
        can_resume:false,target_id:12,result:{origin_id:7,origin_paid_cents:0,destination_id:12,
            destination_course:'AC',destination_year:2027,destination_month:'02',destination_state:'0',
            destination_price_cents:10000,destination_paid_cents:8000,destination_pending_cents:2000,destination_excess_cents:0}}},
        ()=>true,request,()=>{},cmd,()=>{++reloads;});
    assert(donePanel.textContent.includes('Resultat actual a la intranet (WEB)')&&donePanel.textContent.includes('Pendent al destí'),
        'terminal result uses actual current WEB amounts');
    const feeDone=document.createElement('div');document.body.append(feeDone);
    window.PrismaCourseChange.mount(feeDone,{source,catalog,confirmation:{enabled:true,status:'COMPLETE',
        can_resume:false,target_id:12,result:{origin_id:7,origin_paid_cents:0,destination_id:12,
            destination_course:'AC',destination_year:2027,destination_month:'02',destination_state:'0',
            destination_price_cents:10000,destination_paid_cents:10000,destination_pending_cents:0,destination_excess_cents:0,
            course_price_cents:8000,fee_prior_cents:1000,fee_increment_cents:1000}}},
        ()=>true,request,()=>{},cmd,()=>{});
    assert(feeDone.textContent.includes('Despeses de gestió anteriors')&&feeDone.textContent.includes('Noves despeses de gestió')
        &&feeDone.textContent.includes('Despeses de gestió acumulades'),'terminal fee breakdown');
    assert(!donePanel.textContent.includes('Inscripció d’origen')&&donePanel.querySelector('.cc-to').hidden,
        'terminal result does not display stale preview');
    const refresh=[...donePanel.querySelectorAll('button')].find(x=>x.textContent==='Actualitza Consulta alumne');
    assert(refresh,'terminal can refresh Consulta alumne');refresh.click();assert(reloads===1,'existing reload callback');

    console.log('PASS course-change-v9-dom');
}());
