'use strict';
const {chromium} = require('@playwright/test');
const {createHmac,randomUUID} = require('node:crypto');
const assert = require('node:assert/strict');
const url = new URL(process.env.UC008_ATOMIC_HTTP_ORIGIN);
assert.equal(url.protocol,'http:'); assert.ok(['127.0.0.1','localhost'].includes(url.hostname));
assert.equal(url.pathname,'/'); assert.equal(url.username+url.password+url.search+url.hash,'');
const origin = url.origin;
const path = '/sif/incidencies/';
const endpoint = origin+path+'actions.php';
const key = process.env.SIF_PANEL_LAUNCH_KEY_ID || 'uc008-http-test-key';
const secret = process.env.SIF_PANEL_LAUNCH_SECRET || 'uc008-synthetic-http-secret';
const actor = 'atomic-http-'+randomUUID();
let passed = 0;
async function check(name,fn) {await fn(); passed++; console.log('PASS '+name);}
function launch() {
    const timestamp = String(Math.floor(Date.now()/1000)), request_id = randomUUID(), roles = 'SIF_ADMIN';
    const canonical = ['SIF_PANEL_LAUNCH','POST',path,timestamp,request_id,actor,roles].join('\n');
    return {key_id:key,timestamp,request_id,actor_id:actor,roles,signature:createHmac('sha256',secret).update(canonical).digest('hex')};
}
(async()=>{
    const browser=await chromium.launch({headless:true,executablePath:process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH});
    const context=await browser.newContext();
    const second=await browser.newContext();
    const page=await context.newPage();
    const errors=[]; page.on('pageerror',e=>errors.push(e.message));
    let csrf,id,resolveRequest,dropResolve=false,dropOpen=false,resolvePosts=0,openPosts=0;
    await page.route(endpoint,async route=>{
        const body=route.request().postDataJSON();
        if(body.action==='resolve') {
            resolvePosts++;
            if(dropResolve) {
                dropResolve=false; resolveRequest=body;
                const response=await route.fetch(); assert.equal(response.status(),200);
                assert.equal((await response.json()).command_recorded,true);
                return route.abort('failed'); // Deliver to PHP/MySQL, lose only its committed response.
            }
        }
        if(body.action==='open') {openPosts++; if(dropOpen) {dropOpen=false; return route.abort('failed');}}
        return route.continue();
    });
    const send=async(payload,ctx=context,token=csrf)=>{
        const response=await ctx.request.post(endpoint,{data:payload,headers:{'X-CSRF-Token':token}});
        return {status:response.status(),body:await response.json()};
    };
    const command=()=>{const correlation_id=randomUUID();return {action:'open',incident_id:null,type:'ATOMIC_HTTP',message:'Synthetic atomic request',reason_code:'MANUAL_OPEN',correlation_id,idempotency_key:'ATOMIC_HTTP|'+correlation_id};};
    try {
        await check('real signed session enters atomic mode without dispatch',async()=>{
            assert.equal((await context.request.post(origin+path,{form:launch(),maxRedirects:0})).status(),303);
            await page.goto(origin+path); await page.waitForLoadState('networkidle');
            assert.equal(await page.locator('#incident-app').getAttribute('data-atomic-recovery'),'1');
            csrf=await page.locator('#incident-app').getAttribute('data-csrf');
            assert.equal((await send({action:'command_status'})).body.command_status,'READY');
            assert.equal(openPosts,0);
        });
        await check('manual OPEN is prepared and atomically recorded',async()=>{
            await page.locator('#open-form [name=type]').fill('ATOMIC_HTTP');
            await page.locator('#open-form [name=message]').fill('Synthetic browser incident');
            await page.locator('#open-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent==='Incidència oberta.');
            id=Number((await page.locator('#detail-id').textContent()).replace('#',''));
            const status=(await send({action:'command_status'})).body;
            assert.equal(status.command_status,'RECORDED'); assert.equal(status.incident_id,id);
            assert.equal(openPosts,1);
        });
        await check('assignment and evidence use the same server protocol',async()=>{
            await page.locator('#assign-form [name=assignee_id]').fill('synthetic-staff');
            await page.locator('#assign-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent==='Assignació registrada.');
            await page.locator('#evidence-form [name=evidence_ref]').fill('synthetic-proof');
            await page.locator('#evidence-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent==='Evidència registrada.');
            assert.equal((await send({action:'command_status'})).body.command_action,'evidence');
        });
        await check('lost COMMIT response is checked and confirmed without a second RESOLVE',async()=>{
            await page.locator('#close-form [name=closure_criteria]').fill('Synthetic proof checked');
            await page.locator('#close-form [name=resolution_notes]').fill('Synthetic resolution');
            await page.locator('#close-form [name=evidence_ref]').fill('synthetic-proof');
            dropResolve=true;
            await page.locator('#close-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent.includes('L’acció consta registrada'));
            assert.equal(resolvePosts,1);
            const view=(await send({action:'view',incident_id:id})).body;
            assert.equal(view.incident.ESTAT,'RESOLVED');
            assert.equal(view.actions.filter(a=>a.ACTION_TYPE==='RESOLVE').length,1);
        });
        await check('changed original content cannot be confirmed by status',async()=>{
            const result=await send({action:'command_status',command:{...resolveRequest,closure_criteria:'A different criterion'}});
            assert.equal(result.status,409);
            assert.equal((await send({action:'command_status',command:resolveRequest})).body.command_status,'RECORDED');
            assert.equal((await send(resolveRequest)).status,409);
            assert.equal(resolvePosts,1);
        });
        const page2=await second.newPage(); let csrf2;
        await check('another session of the same actor recovers the committed result',async()=>{
            assert.equal((await second.request.post(origin+path,{form:launch(),maxRedirects:0})).status(),303);
            await page2.goto(origin+path); await page2.waitForLoadState('networkidle');
            csrf2=await page2.locator('#incident-app').getAttribute('data-csrf');
            const result=await send({action:'command_status'},second,csrf2);
            assert.equal(result.body.command_status,'RECORDED');
            assert.equal(result.body.command_action,'resolve');
        });
        await check('transport failure before dispatch leaves explicit cancellation, never success',async()=>{
            await page.locator('#open-form [name=type]').fill('ATOMIC_HTTP');
            await page.locator('#open-form [name=message]').fill('This request is not delivered');
            dropOpen=true;
            await page.locator('#open-form button').click();
            await page.locator('#cancel-command').waitFor({state:'visible'});
            assert.equal((await send({action:'command_status'})).body.command_status,'REVIEW_REQUIRED');
            assert.equal((await send({action:'command_status'})).body.cancel_authorized,true);
            const count=openPosts;
            await page.locator('#open-form button').click();
            assert.equal(openPosts,count);
            assert.doesNotMatch(await page.locator('#alert').textContent(),/consta registrada/);
        });
        await check('reload keeps the server block and explicit cancellation preserves input',async()=>{
            await page2.reload(); await page2.waitForLoadState('networkidle');
            await page2.locator('#cancel-command').waitFor({state:'visible'});
            await page.locator('#cancel-command').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent.includes('Ja pots iniciar'));
            assert.equal(await page.locator('#open-form [name=message]').inputValue(),'This request is not delivered');
            await page.locator('#open-form button').click();
            await page.waitForFunction(()=>document.querySelector('#alert').textContent==='Incidència oberta.');
        });
        await check('attempted but failed operation remains blocked and cannot be cancelled',async()=>{
            const bad=command(); bad.uuid_factura=randomUUID();
            assert.equal((await send({action:'command_prepare',command:bad})).status,200);
            assert.equal((await send(bad)).status,404);
            const result=(await send({action:'command_status'})).body;
            assert.equal(result.command_status,'REVIEW_REQUIRED'); assert.equal(result.cancel_authorized,false);
            assert.equal((await send({action:'command_cancel',command_id:result.command_id,reason_code:'USER_NOT_SENT'})).status,409);
            assert.equal((await send({action:'command_prepare',command:command()})).status,409);
        });
        await check('no uncaught JavaScript errors',async()=>assert.deepEqual(errors,[]));
        console.log(`${passed} atomic HTTP/browser checks passed; real PHP/MySQL and deliberate transport loss`);
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
