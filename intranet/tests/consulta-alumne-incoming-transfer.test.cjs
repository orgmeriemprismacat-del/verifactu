'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
const js=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const form=js.slice(js.indexOf('function withdrawalInputCents'),js.indexOf('function decorateStudent'));
const incoming=js.slice(js.indexOf('function incomingWithdrawalSources'),js.indexOf('function renderRefunds'));
const eligible=Function(form+incoming+';return incomingWithdrawalSources;')();
const source={id:43,case_id:'00000000-0000-0000-0000-000000000001',reference:'REF1',label:'Pendent de decidir',reserved:1500,withdrawal_transfer_version:2};
assert.deepEqual(eligible([source,{...source,id:42},{...source,id:44,reserved:0},{...source,id:45,withdrawal_transfer_version:null},{...source,id:46,case_id:'bad'}],'42'),[source]);
assert.deepEqual(eligible([source],'bad'),[]);
assert.deepEqual(eligible(null,'42'),[]);
const summary=fs.readFileSync(path.join(__dirname,'../app/IntranetEnrollmentRefundSummary.php'),'utf8');
assert.match(summary,/WHERE DNI = \? AND BINARY DNI = BINARY \?/);
assert.match(summary,/bind_param\('ss', \$dni, \$dni\)/);
assert.match(js,/renderIncomingWithdrawal\(panel,items\)/);
assert.match(js,/fixedDestination!==viewId/);
assert.match(js,/reply\.destinations\.filter\(function\(d\)\{return d\.id===fixedDestination;/);
assert.match(js,/destination\(\)!==review\.destination/);
if (!process.env.PRISMA_JQUERY||!process.env.PRISMA_CHROMIUM) {
    console.log('Incoming FAC044: static contracts PASS; Chromium fixture not requested');
} else {
    const {chromium}=require('playwright');
    (async()=>{
        const browser=await chromium.launch({executablePath:process.env.PRISMA_CHROMIUM,headless:true,args:['--no-sandbox']});
        try {
            const page=await browser.newPage();
            await page.setContent('<section class="v3-money"><div id="panel"></div></section>');
            await page.addScriptTag({path:process.env.PRISMA_JQUERY});
            await page.addScriptTag({content:`
                var canEdit=true,academicEnrollmentId='42',currentDni='TEST',academicDetailVersion=1,navigationVersion=1,academicDetailActive=true;
                var calls=[],pending=[],source=${JSON.stringify(source)};
                function mutationBusy(){return false;}
                function read(action,payload){var d=$.Deferred();calls.push([action,payload]);pending.push(d);return d.promise();}
                function write(action,payload){return read(action,payload);}
                function trackModalMutation(p){return p;}
                function reloadRefunds(){}
                window.confirm=()=>true;
                `+form+incoming+';renderIncomingWithdrawal($("#panel"),[source]);'});
            await page.getByText('Prepara traspàs a aquesta matrícula').click();
            assert.deepEqual(await page.evaluate(()=>calls[0]),['withdrawal_transfer_options',{dni:'TEST',id:'43',case_id:source.case_id,version:2}]);
            const options={ok:true,destinations:[{id:'42',label:'Destinació 42'},{id:'44',label:'Una altra destinació'}],lots:[{reference:'deadbeef',cents:1500}]};
            await page.evaluate(r=>pending.shift().resolve(r),{...options,destinations:[options.destinations[1]]});
            assert.match(await page.locator('#panel [role=status]').textContent(),/no és una destinació compatible/);
            assert.equal(await page.locator('#panel select').count(),0);
            await page.getByText('Prepara traspàs a aquesta matrícula').click();
            await page.evaluate(r=>pending.shift().resolve(r),options);
            assert.equal(await page.locator('select').inputValue(),'42');
            assert.equal(await page.locator('select').isDisabled(),true);
            assert.equal(await page.locator('option[value="44"]').count(),0);
            await page.locator('input').fill('12,00');
            await page.getByText('Revisa el traspàs').click();
            const preview=await page.evaluate(()=>calls.at(-1));
            assert.equal(preview[0],'withdrawal_transfer_preview');
            assert.deepEqual(preview[1].selection,[1200]);
            assert.equal(preview[1].destination,'42');
            const reviewed={ok:true,status:'REVIEW',case_id:source.case_id,version:2,origin:43,destination:42,amount_cents:1200,remaining_cents:300,receipt_count:1,source_invoice_count:1,approval_ready:true,scope_sha256:'a'.repeat(64)};
            await page.evaluate(r=>pending.shift().resolve(r),reviewed);
            await page.getByText('Confirma el traspàs').click();
            const confirm=await page.evaluate(()=>calls.at(-1));
            assert.equal(confirm[0],'withdrawal_transfer_confirm');
            assert.deepEqual(confirm[1],{...preview[1],scope_sha256:reviewed.scope_sha256});
            await page.evaluate(()=>{academicDetailVersion++;pending.shift().resolve({ok:true,status:'PROJECTION_PENDING',case_id:source.case_id,version:3});});
            assert.equal(await page.locator('.alert-info').count(),0);
            assert.equal(await page.getByText('Confirma el traspàs').isDisabled(),true);
            console.log('Incoming FAC044: Chromium source, target lock, denied destination, partial review, confirmation and stale response PASS');
        } finally {await browser.close();}
    })().catch(e=>{console.error(e);process.exitCode=1;});
}
