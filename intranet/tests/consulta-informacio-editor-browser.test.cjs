'use strict';
// Local DOM/CSS and HTML datetime contract only. No DEV credentials, endpoints,
// student data or writes. The real server-owned editor continues to authorize.
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const asset=p=>path.join(__dirname,'../public',p);
const js=fs.readFileSync(asset('js/alumnes-mostrar-alumne.js'),'utf8');
const css=asset('css/alumnes-mostrar-alumne.css');
const a=js.indexOf('function personalDraftValue('),b=js.indexOf('function savePersonalEdit(',a);
const dateHelper=js.slice(a,b).trim();
const from=js.indexOf("if (scope === 'payment' && key === 'data_reclamacio') {"),to=js.indexOf("if (scope === 'enrollment') control.attr",from);
assert.ok(a>0&&b>a&&from>0&&to>from);
const dateControl=js.slice(from,to).trim();
test('native edit mode has a single visible field, a seconds-preserving date input and the approved buttons',{
    skip: !process.env.PRISMA_CHROMIUM || !process.env.PRISMA_JQUERY
},async()=>{
    const {chromium}=require('playwright');
    const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,args:['--no-sandbox']});
    try {
        const page=await browser.newPage();
        await page.setContent(`<body data-consulta-alumne-shell="1"><div id="prisma-modal-academic-enrollment"><div class="modal-content"><header class="modal-header">Consulta informació</header><main class="modal-body"><nav class="info-enrollment-tabs"><button aria-pressed="true">Pagament</button></nav><section id="prisma-academic-payment" class="info-payment v12-native-panel"><div class="apartat"><section class="v12-field-group"><div class="v12-field-grid"><div class="field-wrap"><p>RECLAMAT</p><p id="prisma-payment-field-reclamat" class="form-control no-edit">—</p></div><div class="field-wrap"><p>DATA RECLAMACIÓ</p><p id="prisma-payment-field-data_reclamacio" class="form-control no-edit">—</p></div></div></section></div><div id="prisma-personal-editor-actions"><button class="btn btn-secondary">Cancel·la</button><button class="btn btn-primary">Desa</button></div></section><section class="v3-enrollment"><div class="apartat"><div class="field-wrap"><p>NOM</p><p class="form-control no-edit" id="prisma-academic-field-nom">—</p></div></div></section></main></div></div></body>`);
        await page.addStyleTag({content:'*, *::before, *::after {box-sizing:border-box}'});
        await page.addStyleTag({path:css});
        await page.addScriptTag({path:process.env.PRISMA_JQUERY});
        await page.addScriptTag({content:dateHelper+`\n(function(){var scope='payment',key='data_reclamacio',field={value:'2026-12-31 13:15:00'},control=$('<input type="text" class="form-control prisma-personal-control">').attr('id','prisma-personal-data_reclamacio');${dateControl};$('#prisma-payment-field-data_reclamacio').addClass('prisma-personal-original').hide().after(control);$('#prisma-academic-field-nom').addClass('prisma-personal-original').hide().after('<input class="form-control prisma-personal-control" aria-label="Nom">');})();`});
        for (const width of [320,390,768,1280]) {
            await page.setViewportSize({width,height:900});
            const state=await page.evaluate(()=>{
                const input=document.querySelector('#prisma-personal-data_reclamacio');
                const css=e=>getComputedStyle(e);
                return {type:input.type,step:input.step,canonical:personalDraftValue({key:'data_reclamacio'},$(input)),
                    original:css(document.querySelector('#prisma-payment-field-data_reclamacio')).display,
                    personal:css(document.querySelector('#prisma-academic-field-nom')).display,
                    inputWidth:input.getBoundingClientRect().width,containerWidth:input.parentElement.getBoundingClientRect().width,
                    primary:css(document.querySelector('.info-payment .btn-primary')).backgroundColor,
                    secondary:css(document.querySelector('.info-payment .btn-secondary')).backgroundColor};
            });
            assert.equal(state.type,'datetime-local');assert.equal(state.step,'1');assert.equal(state.canonical,'2026-12-31 13:15:00');
            assert.equal(state.original,'none');assert.equal(state.personal,'none');
            assert.ok(state.inputWidth>0&&state.inputWidth<=state.containerWidth+1,`date fits at ${width}px`);
            assert.equal(state.primary,'rgb(72, 106, 169)');assert.equal(state.secondary,'rgb(240, 248, 255)');
        }
        await page.locator('#prisma-personal-data_reclamacio').fill('2026-12-31T02:05:19');
        assert.equal(await page.evaluate(()=>personalDraftValue({key:'data_reclamacio'},$('#prisma-personal-data_reclamacio'))),'2026-12-31 02:05:19');
        await page.locator('#prisma-personal-data_reclamacio').fill('');
        assert.equal(await page.evaluate(()=>personalDraftValue({key:'data_reclamacio'},$('#prisma-personal-data_reclamacio'))),'');
        await page.evaluate(()=>$('.prisma-personal-original').removeClass('prisma-personal-original').show());
        assert.equal(await page.locator('#prisma-payment-field-data_reclamacio').evaluate(e=>getComputedStyle(e).display),'block');
        assert.equal(await page.locator('#prisma-academic-field-nom').evaluate(e=>getComputedStyle(e).display),'block');
    } finally {await browser.close();}
});

test('payment mail follows instalments, verified settlement and proposed changes without sending', {
    skip: !process.env.PRISMA_CHROMIUM || !process.env.PRISMA_JQUERY
},async()=>{
    const {chromium}=require('playwright');
    const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,args:['--no-sandbox']});
    try {
        const page=await browser.newPage();
        await page.setContent('<main class="modal-body"><section id="prisma-academic-payment"><span class="v3-preview-source" data-terms="1" data-tariff="100"></span><button class="prisma-edit-payment"></button><span id="prisma-payment-field-fraccionat">No</span><span id="prisma-payment-field-a_pagar">100</span><span id="prisma-payment-field-pagament">100</span><div id="prisma-personal-editor-actions"></div></section></main>');
        await page.addScriptTag({path:process.env.PRISMA_JQUERY});
        await page.addScriptTag({path:asset('js/consulta-pagament-v3.js')});
        await page.addScriptTag({content:js.slice(js.indexOf('function mountTerms('),js.indexOf('function personalContextCurrent('))});
        const result=await page.evaluate(()=>{
            window.personalSaveInFlight=false;
            const section=$('#prisma-academic-payment'),context={section,fields:[]};
            window.PrismaPaymentPreview.mount($,section,f=>mountTerms(context,f),false);
            const [partial,remind]=$('.v3-mail-edit input');
            const send=$('.v3-terms input').last();
            const states=[];
            function read(){states.push([$(remind).is(':visible'),send.is(':visible'),remind.checked,send.prop('checked')]);}
            read();
            $(partial).prop('checked',true).trigger('change');
            $(remind).prop('checked',true).trigger('change');
            send.prop('checked',true).trigger('change');
            read();
            $('.modal-body').data('v12-payment-proof',{status:'SIF_VERIFIED',pending_cents:0});
            $('.v3-proposal').trigger('info:balance');
            read();
            $('.v3-price-edit input').val('120').trigger('input');
            read();
            $(partial).prop('checked',false).trigger('change');
            read();
            return states;
        });
        const off=[false,false,false,false];
        assert.deepEqual(result,[off,[true,true,true,true],off,[true,true,false,false],off]);
    } finally {await browser.close();}
});

test('four information tabs keep the selected panel and the direct reminder respects stored terms', {
    skip: !process.env.PRISMA_CHROMIUM || !process.env.PRISMA_JQUERY
},async()=>{
    const {chromium}=require('playwright');
    const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,args:['--no-sandbox']});
    try {
        const page=await browser.newPage();
        const template=fs.readFileSync(path.join(__dirname,'../app/pages/alumnes-mostrar-alumne.php'),'utf8');
        const start=template.indexOf('<div class="modal modal-info" id="prisma-modal-academic-enrollment"');
        assert.ok(start>=0);
        await page.setContent('<body data-consulta-alumne-shell="1">'+template.slice(start,template.indexOf('<link',start))+'</body>');
        await page.addStyleTag({content:'* {box-sizing:border-box} body{margin:0} .d-none{display:none!important}'});
        await page.addStyleTag({path:css});
        await page.addScriptTag({path:process.env.PRISMA_JQUERY});
        await page.addScriptTag({path:asset('js/consulta-pagament-v3.js')});
        // Exercise the real tab and reminder functions in isolation from remote readers.
        await page.addScriptTag({content:js.slice(js.indexOf('function infoOutlineIcon('),js.indexOf('function decorateStudent('))+
            js.slice(js.indexOf('function enrollmentStateLabel('),js.indexOf('function startReminder('))});
        await page.evaluate(()=>{
            const noop=()=>{};
            Object.assign(window,{canEdit:true,personalEditor:null,academicEnrollmentId:17,mutationBusy:()=>false,
                setV12OutlineIcon:noop,startReminder:noop,paymentSummary:noop,decoratePaymentFields:noop,mountInvoiceEntry:noop,
                refreshPaymentBalance:noop,moneyView:noop,mountPayer:noop});
            $('.modal-body').html(`
                <section id="prisma-academic-course"><p class="titol-apartat">Curs de prova</p></section>
                <section id="prisma-academic-enrollment" class="v12-native-panel"><p class="titol-apartat"></p>
                    <button class="prisma-edit-enrollment">Editar</button><div class="apartat v12-native-academic">
                    <section class="v12-field-group" data-tab="1"><h3>Contacte</h3></section>
                    <section class="v12-field-group" data-tab="2"><h3>Certificat</h3></section></div></section>
                <section id="prisma-academic-payment"><span class="v3-preview-source" data-terms="1"></span>
                    <span id="prisma-payment-field-a_pagar">0,00</span><span id="prisma-payment-field-pagament">0</span>
                    <span id="prisma-payment-field-fraccionat">Sí</span><button class="prisma-edit-payment"></button></section>`);
            academicTabs($('.modal-body'));
        });
        const tabs=page.locator('.info-enrollment-tabs button');
        assert.deepEqual(await tabs.allTextContents(),['Curs','Dades personals','Inscripció','Pagament']);
        for(const width of [320,390,768,1280]){
            await page.setViewportSize({width,height:800});
            await tabs.first().click();
            for(const selector of ['.info-course','[data-tab="1"]','[data-tab="2"]','.info-payment']){
                assert.deepEqual(await page.locator('.info-course:visible,.v12-field-group:visible,.info-payment:visible')
                    .evaluateAll((els,s)=>els.map(el=>el.matches(s)),selector),[true]);
                assert.equal(await page.locator('.info-enrollment-tabs [aria-pressed=true]').evaluate(el=>getComputedStyle(el).color),'rgb(72, 106, 169)');
                await page.keyboard.press('ArrowRight');
            }
        }
        await page.keyboard.press('End');
        assert.equal(await page.locator('.v3-reminder-open').count(),0);
        const states=await page.evaluate(()=>{
            const section=$('.info-payment'), button='.v3-reminder-open';
            const result=[];
            for(const value of ['—','100,00']){
                $('#prisma-payment-field-a_pagar').text(value);
                mountReminder(section);
                result.push($(button).is(':visible'));
            }
            $('.modal-body').data('v12-payment-proof',{status:'SIF_VERIFIED',pending_cents:0});
            $(button).trigger('info:balance');
            return [...result,$(button).is(':visible')];
        });
        assert.deepEqual(states,[false,true,false]);
    } finally {await browser.close();}
});
