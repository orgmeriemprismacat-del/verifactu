'use strict';
// Local Chromium only. PRISMA_BOOTSTRAP points at Bootstrap 5 dist.
// Use the CLI fixture directly or supply its PHP 8.5 WASM output as PRISMA_INFO_FIXTURE.
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const env=process.env;
const local=f=>path.join(__dirname,'..',f);
test('full information modal reads back each exact edit and refreshes the profile on close',{
    skip:!env.PRISMA_CHROMIUM||!env.PRISMA_JQUERY||!env.PRISMA_BOOTSTRAP
},async()=>{
    const steps=JSON.parse(env.PRISMA_INFO_FIXTURE?fs.readFileSync(env.PRISMA_INFO_FIXTURE,'utf8'):
        require('node:child_process').execFileSync('php',[path.join(__dirname,'fixtures/consulta-informacio-flow.php')],{encoding:'utf8'}));
    const {chromium}=require('playwright');
    const browser=await chromium.launch({executablePath:env.PRISMA_CHROMIUM,args:['--no-sandbox']});
    const page=await browser.newPage();
    page.setDefaultTimeout(4000);
    const errors=[],writes=[],reads=[];
    page.on('pageerror',err=>errors.push(err.message));
    const template=fs.readFileSync(local('app/pages/alumnes-mostrar-alumne.php'),'utf8');
    const start=template.indexOf('<div class="modal modal-info" id="prisma-modal-academic-enrollment"');
    assert.ok(start>0);
    const html=`<!doctype html><meta charset="utf-8"><meta name="csrf-token-alumne-consulta" content="local">
        <meta name="prisma-student-edit" content="1"><body data-consulta-alumne-shell="1">
        <div class="mainpanel"><div id="consulta-alumne-content"></div></div>${template.slice(start,template.indexOf('<link',start))}`;
    let pendingAudit=false, step=0, conflict=false, retryRead=false, readOnly=false;
    await page.route('**/*',async route=>{
        const req=route.request(),url=new URL(req.url());
        const send=body=>route.fulfill({contentType:'text/html; charset=utf-8',body});
        if(url.origin!=='https://local.invalid')return route.abort();
        if(url.pathname==='/')return send(readOnly?html.replace('name="prisma-student-edit" content="1"','name="prisma-student-edit" content="0"'):html);
        const action=url.searchParams.get('action');
        if(action==='page')return send('<div id="resultats-cerca"><button class="seleccionar" id="TEST-X">Selecciona</button></div>');
        const input=req.postDataJSON();
        reads.push(action);
        if(req.method()!=='POST'||req.headers()['x-csrf-token']!=='local'||input.dni!=='TEST-X')errors.push('invalid request '+action);
        if(action==='student')return send('<section id="dades-personals"><span id="dni-cercat">TEST-X</span><span id="id-cercat">44</span></section><button class="cns-academic-enrollment" id="info-academic-11">Informació</button>');
        if(input.id!=='11')errors.push('wrong enrollment '+action);
        if(action==='cancellation_context')return send('<section class="pr-baixa">Revisió de la baixa</section>');
        if(action==='enrollment_academic'){
            if(retryRead){retryRead=false;return route.fulfill({status:503,json:{message:'Lectura interrompuda'}});}
            return send(steps[step].html.replace('<!--info-enrollment-', '<button data-resume-baixa>Recupera la baixa pendent</button><!--info-enrollment-'));
        }
        if(action==='personal_fields' && pendingAudit)
            return route.fulfill({status:409,json:{message:'Cal revisar l’auditoria abans de continuar.'}});
        if(action==='personal_fields')return route.fulfill({json:steps[step][input.scope]});
        if(action==='personal_save'){
            writes.push(input);
            if(input.changes.observacions_humanes?.value==='Seguiment 🙂')return route.fulfill({status:422,json:{message:'Revisa el text de les observacions.'}});
            if(conflict)return route.fulfill({status:409,json:{message:'Conflicte de prova'}});
            step++;
            return route.fulfill({json:{ok:true}});
        }
        errors.push(action);
        return route.abort();
    });
    async function openInfo(){
        await page.goto('https://local.invalid/');
        for(const file of [path.join(env.PRISMA_BOOTSTRAP,'css/bootstrap.min.css'),local('public/css/alumnes-mostrar-alumne.css')])
            await page.addStyleTag({path:file});
        for(const file of [env.PRISMA_JQUERY,path.join(env.PRISMA_BOOTSTRAP,'js/bootstrap.bundle.min.js'),local('public/js/consulta-pagament-v3.js'),local('public/js/alumnes-mostrar-alumne.js')])
            await page.addScriptTag({path:file});
        await page.click('.seleccionar');
        await page.click('#info-academic-11');
        await page.waitForSelector('.info-enrollment-tabs');
    }
    try {
        await openInfo();
        const modal=page.locator('#prisma-modal-academic-enrollment');
        for(const [tab,scope,key,value] of [['Dades personals','enrollment','nom','Prova'],['Inscripció','enrollment','comentaris','Seguiment'],['Inscripció','enrollment','observacions_humanes','Revisió vàlida'],['Pagament','payment','pag_observacions','Revisat']]){
            const button=modal.getByRole('button',{name:tab,exact:true});
            await button.click();
            await modal.locator('.prisma-edit-'+scope).click();
            if(key==='observacions_humanes'){
                const draft=modal.locator('#prisma-personal-'+key);
                await draft.fill('');
                await page.keyboard.insertText('🙂'.repeat(4000));
                assert.equal(Array.from(await draft.inputValue()).length,4000);
                await page.keyboard.insertText('à');
                const count=writes.length;
                await modal.locator('#prisma-personal-save').click();
                await modal.getByText(/admeten com a màxim 4.000/).waitFor();
                assert.equal(writes.length,count);
                assert.equal(Array.from(await draft.inputValue()).length,4001);
                await draft.fill('Seguiment 🙂');
                await modal.locator('#prisma-personal-save').click();
                await modal.getByText('Revisa el text de les observacions.',{exact:true}).waitFor();
                assert.equal(await draft.inputValue(),'Seguiment 🙂');
                assert.equal(await draft.isEnabled(),true);
                assert.equal(await modal.locator('#prisma-personal-save').isEnabled(),true);
            }
            await modal.locator('#prisma-personal-'+key).fill(value);
            await modal.locator('#prisma-personal-save').click();
            const field=(scope==='payment'?'#prisma-payment-field-':'#prisma-academic-field-')+key;
            await modal.locator(field).filter({hasText:value}).waitFor();
            assert.equal(await button.getAttribute('aria-pressed'),'true');
            assert.equal(await modal.locator('.alert-success').count(),1);
            const expected={id:'11',dni:'TEST-X',scope,changes:steps[step].change};
            if(scope==='enrollment')expected.edit_token=steps[step-1].enrollment.edit_token;
            assert.deepEqual(writes.at(-1),expected);
            assert.equal(await modal.locator('#prisma-payment-field-idpag').textContent(),'123');
        }
        // A conflict must force a fresh read, never repeat the write.
        conflict=true;
        await modal.locator('.prisma-edit-payment').click();
        await modal.locator('#prisma-personal-reclamat').fill('Revisió');
        await modal.locator('#prisma-personal-save').click();
        const reread=modal.getByRole('button',{name:'Torna a consultar',exact:true});
        await reread.waitFor();
        assert.equal(await modal.locator('.alert-success').count(),0);
        assert.equal(await modal.locator('#prisma-personal-save').isDisabled(),true);
        retryRead=true;
        await reread.click();
        await modal.locator('.alert-danger[role=alert]').waitFor();
        await modal.getByRole('button',{name:'Torna-ho a provar',exact:true}).click();
        await modal.locator('.prisma-edit-payment').click();
        await modal.locator('#prisma-personal-reclamat').fill('Esborrany');
        await modal.locator('[data-resume-baixa]').click();
        assert.equal(await modal.locator('#prisma-personal-reclamat').inputValue(),'Esborrany');
        assert.ok(!reads.includes('cancellation_context'));
        await modal.locator('#prisma-personal-cancel').click();
        await modal.locator('[data-resume-baixa]').click();
        await modal.locator('.pr-baixa').waitFor();
        assert.equal(reads.filter(x=>x==='cancellation_context').length,1);
        await modal.locator('.btn-close').click();
        await modal.waitFor({state:'hidden'});
        await page.waitForSelector('#info-academic-11');
        assert.equal(writes.length,6);
        assert.equal(reads.filter(x=>x==='student').length,2);
        assert.equal(reads.filter(x=>x==='enrollment_academic').length,7);
        await page.evaluate(()=>document.head.insertAdjacentHTML('beforeend','<meta name="prisma-editor-disabled" content="payment">'));
        await page.click('#info-academic-11');
        await modal.getByRole('button',{name:'Pagament',exact:true}).click();
        assert.equal(await modal.locator('.prisma-edit-payment:visible,.info-payment-price:visible').count(),0);
        await modal.getByRole('button',{name:'Inscripció',exact:true}).click();
        assert.equal(await modal.locator('.prisma-edit-enrollment:visible').count(),1);
        pendingAudit=true;
        await modal.locator('.prisma-edit-enrollment').click();
        await modal.getByText('Cal revisar l’auditoria abans de continuar.',{exact:true}).waitFor();
        assert.equal(await modal.locator('#prisma-personal-save').count(),0);
        assert.equal(writes.length,6);
        pendingAudit=false;
        await modal.locator('.prisma-edit-enrollment').click();
        await modal.locator('#prisma-personal-cancel').click();
        await modal.getByRole('button',{name:'Pagament',exact:true}).click();
        assert.equal(await modal.locator('.prisma-edit-payment:visible').count(),0);
        readOnly=true;
        const before=reads.length;
        await openInfo();
        for(const tab of ['Curs','Dades personals','Inscripció','Pagament']){
            await modal.getByRole('button',{name:tab,exact:true}).click();
            assert.equal(await modal.locator('[data-resume-baixa]:visible,.prisma-edit-enrollment:visible,.prisma-edit-payment:visible').count(),0);
        }
        assert.deepEqual(reads.slice(before),['student','enrollment_academic']);
        assert.deepEqual(errors,[]);
    } catch(err) {
        console.error({errors,reads,step});
        throw err;
    } finally {await browser.close();}
});
