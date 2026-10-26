/* Local browser -> actual PHP HTTP API -> real MySQL/source-schema test.
 * Identity bootstrap is synthetic; the production receipt fence and SQL
 * trigger installation are real but confined to a disposable local schema.
 * No fetch/route mocking, operational configuration, bank or hosting access.
 */
'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const cp = require('node:child_process');
const {chromium} = require(process.env.UC130_PLAYWRIGHT_MODULE || 'playwright-core');
if (process.env.UC130_FULLSTACK_TEST !== '1' || !process.env.UC130_MYSQL_PASSWORD) {
    throw new Error('Explicit UC130_FULLSTACK_TEST=1 and synthetic UC130_MYSQL_PASSWORD required');
}
const repo = path.resolve(__dirname, '../..');
const work = path.resolve(repo, '../work');
fs.mkdirSync(work, {recursive: true});
const temporary = fs.mkdtempSync(path.join(work, 'uc130-fullstack-'));
const container = `uc130-fullstack-${process.pid}-${Date.now()}`;
const docker = (...args) => cp.execFileSync('docker', args, {encoding: 'utf8', maxBuffer: 4 * 1024 * 1024}).trim();
const fixture = (operation, groupId = '') => docker('exec', container, 'php', '/repo/intranet/tests/uc130_fullstack_fixture.php', '/fixture', operation, groupId);
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
let started = false, browser;
let checks = 0;
const check = (condition, name) => { assert.ok(condition, name); ++checks; };
(async () => {
    docker('network', 'inspect', 'uc130-test-net');
    docker('inspect', 'uc130-test-mysql');
    docker('run', '-d', '--rm', '--name', container, '--user', `${process.getuid()}:${process.getgid()}`, '--network', 'uc130-test-net',
        '-p', '127.0.0.1::8080', '-v', `${repo}:/repo:ro`, '-v', `${temporary}:/fixture`,
        '-e', 'UC130_FULLSTACK_TEST=1', '-e', 'UC130_MYSQL_HOST=uc130-test-mysql',
        '-e', `UC130_MYSQL_PASSWORD=${process.env.UC130_MYSQL_PASSWORD}`,
        'verifactu-php:8.4', 'sleep', '600');
    started = true;
    const setup = JSON.parse(fixture('setup'));
    check(setup.fixture_ready, 'exact source schemas and application copy prepared');
    const ports = JSON.parse(docker('inspect', '--format', '{{json .NetworkSettings.Ports}}', container));
    const base = `http://127.0.0.1:${ports['8080/tcp'][0].HostPort}`;
    docker('exec', '-d', '-e', 'SIF_ENV=test', '-e', 'PRISMA_UC130_ENABLED=1',
        '-e', 'PRISMA_UC130_RUNTIME_FILE=/fixture/runtime.php', '-e', `INTRANET_ALLOWED_ORIGINS=${base}`,
        container, 'sh', '-c', 'exec php -d display_errors=0 -S 0.0.0.0:8080 -t /fixture/public > /fixture/http.log 2>&1');
    let ready = false;
    for (let attempt=0;attempt<40;attempt++) {
        try { const response=await fetch(`${base}/uc130-groups.php`); if(response.status===401){ready=true;break;} }
        catch (_) {}
        await sleep(100);
    }
    check(ready, 'actual PHP server rejects unauthenticated page with HTTP401');
    browser = await chromium.launch({executablePath: process.env.UC130_CHROMIUM || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
    const context = await browser.newContext({viewport: {width:1200,height:900}});
    const page = await context.newPage(); page.setDefaultTimeout(15000);
    const errors=[];page.on('pageerror',error=>errors.push(error.message));
    const responses=[];page.on('response',response=>{if(response.url().includes('/ajax/uc130/groups.php'))responses.push(response);});
    const idle=()=>page.waitForFunction(()=>document.getElementById('uc130-app')?.getAttribute('aria-busy')!=='true');
    const api=async(action,body=null,extraHeaders={})=>page.evaluate(async ({action,body,extraHeaders})=>{
        const config=JSON.parse(document.getElementById('uc130-config').textContent);
        const url=new URL(config.api_url,location.href);
        const options={credentials:'same-origin',headers:{Accept:'application/json',...extraHeaders}};
        if(body===null)url.searchParams.set('action',action);
        else {options.method='POST';options.headers['Content-Type']='application/json';options.headers['X-CSRF-Token']=config.csrf_token;Object.assign(options.headers,extraHeaders);options.body=JSON.stringify({action,...body});}
        const response=await fetch(url,options);return {status:response.status,body:await response.json()};
    },{action,body,extraHeaders});
    const get=async(action,fields={})=>page.evaluate(async({action,fields})=>{
        const config=JSON.parse(document.getElementById('uc130-config').textContent);const url=new URL(config.api_url,location.href);url.searchParams.set('action',action);for(const [k,v]of Object.entries(fields))url.searchParams.set(k,String(v));
        const response=await fetch(url,{credentials:'same-origin'});return {status:response.status,body:await response.json()};
    },{action,fields});
    const command=(detail,request,extra={})=>({group_id:detail.group.group_id,group_version:detail.group.commercial_version,draft_version:detail.draft?.draft_version??0,draft_id:detail.draft?.draft_id,request_id:request,...extra});
    await page.goto(`${base}/fixture-login.php`);await idle();
    check((await page.locator('h1').innerText())==='Grups comercials','real authenticated PHP page rendered');
    check((await api('search')).status===200,'actual JSON search and role resolution available');
    check((await api('create',{company_reference:'1',enrollment_ids:[1],label:'forged',request_id:'bad-token'},{'X-CSRF-Token':'0'.repeat(64)})).status===403,'HTTP endpoint rejects invalid CSRF before writes');
    const method=await context.request.delete(`${base}/ajax/uc130/groups.php`);check(method.status()===405,'actual endpoint rejects DELETE');
    await page.locator('button[data-action="create-page"]').click();
    await page.locator('#uc130-company-form input[name=query]').fill('Empresa');
    await page.locator('#uc130-company-form button').click();await idle();
    await page.getByRole('button',{name:'Seleccionar empresa',exact:true}).click();
    await page.locator('#uc130-enrollment-form input[name=query]').fill('Alumne');
    await page.locator('#uc130-enrollment-form button').click();await idle();
    for(const id of [1,2,3])await page.locator(`button[data-action="select:${id}"]`).click();
    const label='Full stack <img src=x onerror=alert(1)>';
    await page.locator('#uc130-create-form input[name=label]').fill(label);
    await page.locator('#uc130-create-form input[name=responsible_reference]').fill('1');
    const createResponse=page.waitForResponse(response=>response.url().includes('/groups.php')&&response.request().method()==='POST'&&response.request().postDataJSON()?.action==='create');
    await page.getByRole('button',{name:'Crear esborrany',exact:true}).click();
    const createdResponse=await createResponse;check(createdResponse.status()===200,'browser create travels through actual API and PDO sources');
    const createCommand=createdResponse.request().postDataJSON();let detail=(await createdResponse.json()).data;const groupId=detail.group.group_id;await idle();
    check(detail.group.members.length===0&&detail.draft.enrollment_ids.length===3,'creation persists draft without effective members');
    check(detail.preview.after_total_cents===28000,'real per-course source tariffs produce80+80+120');
    check(await page.locator('#uc130-view img').count()===0,'HTML-like stored group label is escaped');
    check((await page.locator('#uc130-view').innerText()).includes(label),'escaped label remains visible text');
    let report=JSON.parse(fixture('report',groupId));check(report.groups===1&&report.active_members===0,'direct database read proves create is not a simulated UI state');
    const replay=await api('create',createCommand);check(replay.status===200&&replay.body.data.group.group_id===groupId,'actual HTTP create replay reuses durable result');
    check(JSON.parse(fixture('report',groupId)).groups===1,'replay creates no duplicate group');
    check((await api('stage',command(detail,'forged-actor',{enrollment_ids:[1],actor:'attacker'}))).status===422,'actual HTTP actor tampering rejected');
    await page.locator('#uc130-agreement-form select[name=id_insc]').selectOption('1');
    await page.locator('#uc130-agreement-form input[name=amount]').fill('75,01');
    await page.locator('#uc130-agreement-form input[name=valid_from]').fill('2026-01-01');
    await page.locator('#uc130-agreement-form input[name=valid_until]').fill('2030-01-01');
    await page.locator('#uc130-agreement-form textarea[name=reason]').fill('Synthetic full-stack negotiated price');
    const agreementResponse=page.waitForResponse(response=>response.request().method()==='POST'&&response.url().includes('/groups.php')&&response.request().postDataJSON()?.action==='agreement');
    await page.getByRole('button',{name:'Proposar import pactat',exact:true}).click();check((await agreementResponse).status()===200,'UI pact proposal persists via actual service');await idle();
    detail=(await get('detail',{group_id:groupId})).body.data;
    check(detail.draft.lines[0].candidate_cents===7501&&detail.group.members.length===0,'pact uses exact cents while effective group remains unchanged');
    await page.getByRole('button',{name:'Confirmar membres i preus',exact:true}).click();
    const confirmResponse=page.waitForResponse(response=>response.request().method()==='POST'&&response.url().includes('/groups.php')&&response.request().postDataJSON()?.action==='confirm');
    await page.locator('#uc130-confirm-submit').click();
    const confirmedResponse=await confirmResponse;const confirmedResult=await confirmedResponse.json();check(confirmedResponse.status()===200,'explicit confirmation commits actual MySQL commercial transaction: '+JSON.stringify(confirmedResult.error??{}));
    const confirmedCommand=confirmedResponse.request().postDataJSON();await idle();detail=(await get('detail',{group_id:groupId})).body.data;
    check(detail.group.commercial_version===1&&detail.group.members.length===3&&detail.draft===null,'one confirmed version contains all three members');
    report=JSON.parse(fixture('report',groupId));
    check(report.active_members===3&&Number(report.lines[0].commercial_cents)===7501,'database membership and price published together');
    check(report.invoices===0&&report.payments===0,'commercial confirmation produces no fiscal or bank operations');
    const confirmReplay=await api('confirm',confirmedCommand);check(confirmReplay.status===200&&confirmReplay.body.data.group.commercial_version===1,'confirmation replay returns original committed result');
    check((await get('journal',{group_id:groupId,request_id:confirmedCommand.request_id})).body.data.state==='COMMITTED','durable journal readable over actual HTTP');
    check((await api('stage',command(detail,'stale-version',{group_version:0,enrollment_ids:[1,2,3,4]}))).status===409,'stale version POST rejected by backend');
    await page.getByRole('button',{name:'Membres',exact:true}).click();
    const associations=await get('associations',{group_id:groupId});check(associations.status===200&&associations.body.data.associations.length===0,'new UC107 continuation panel reads real empty persistence through HTTP');
    await page.locator('#uc130-enrollment-form input[name=query]').fill('Alumne 4');await page.locator('#uc130-enrollment-form button').click();await idle();
    const stageResponse=page.waitForResponse(response=>response.request().method()==='POST'&&response.url().includes('/groups.php')&&response.request().postDataJSON()?.action==='stage');
    await page.locator('button[data-action="add:4"]').click();check((await stageResponse).status()===200,'browser adds unassigned existing enrollment through real source scope');await idle();
    detail=(await get('detail',{group_id:groupId})).body.data;check(detail.group.members.length===3&&detail.draft.lines.length===4,'staging still leaves effective members unchanged');
    await page.getByRole('button',{name:'Preus i proposta',exact:true}).click();
    const discardResponse=page.waitForResponse(response=>response.request().method()==='POST'&&response.url().includes('/groups.php')&&response.request().postDataJSON()?.action==='discard');
    await page.getByRole('button',{name:'Descartar esborrany',exact:true}).click();check((await discardResponse).status()===200,'browser discard executes real persistent service');await idle();
    detail=(await get('detail',{group_id:groupId})).body.data;check(detail.draft===null&&detail.group.members.length===3,'discard keeps effective composition and pact intact');
    fixture('receipt');detail=(await get('detail',{group_id:groupId})).body.data;
    check(detail.editor.state==='LOCKED'&&detail.editor.can_edit===false,'actual SIF fixture receipt locks entire group');
    await page.reload();await idle();await page.locator(`button[data-action="open:${groupId}"]`).click();await idle();
    check(await page.getByRole('button',{name:'Afegir participant',exact:true}).isDisabled(),'fresh browser detail disables editing after first confirmed cent');
    check(await page.getByRole('button',{name:'Preparar pagament',exact:true}).isEnabled(),'economic navigation remains available while commercial editor locked');
    const forced=await api('stage',command(detail,'forced-paid-post',{enrollment_ids:[1,2,3,4]}));check(forced.status===409,'forced valid-CSRF paid-group POST denied server side');
    report=JSON.parse(fixture('report',groupId));check(report.active_members===3&&Number(report.group.commercial_version)===1,'rejected paid mutation has no partial persistence');
    await page.getByRole('button',{name:'Preparar pagament',exact:true}).click();await idle();
    const handoffs=await get('payment_handoffs',{group_id:groupId});check(handoffs.status===200&&handoffs.body.data.handoffs.length===0,'new payment snapshot panel reads real empty outbox through HTTP');
    check((await page.locator('#uc130-view a[href]').count())>0,'existing obligations retain delegated payment route');
    const afterPayment=JSON.parse(fixture('report',groupId));check(afterPayment.invoices===1&&afterPayment.payments===1,'viewing payment context creates no new fiscal operation');
    await page.getByRole('button',{name:'Historial',exact:true}).click();await idle();check((await page.locator('#uc130-view').innerText()).includes('fullstack-staff'),'real append-only actor history shown in browser');
    fixture('revoke');check((await get('detail',{group_id:groupId})).status===403,'live DB role revocation denies next actual HTTP request');fixture('restore');
    fixture('revoke_assignment');check((await get('detail',{group_id:groupId})).status===403,'live user assignment revocation overrides stale session role IDs');fixture('restore_assignment');
    await page.setViewportSize({width:390,height:844});check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'production layout fits mobile width');
    check(errors.length===0,'zero production browser JavaScript errors');
    check(responses.some(response=>response.request().method()==='POST'),'real PHP API HTTP responses observed without mocking');
    console.log(JSON.stringify({checks,failed:0,runtime:setup,scope:'Production browser + PHP page/API + MySQL repository and exact INTRA/WEB/SIF source schemas with production receipt/WEB fences; synthetic login bootstrap only; no hosting/bank claim'},null,2));
})().catch(error=>{
    if(fs.existsSync(path.join(temporary,'http.log')))process.stderr.write(fs.readFileSync(path.join(temporary,'http.log'),'utf8'));
    console.error(error);process.exitCode=1;
}).finally(async()=>{
    if(browser)await browser.close();
    if(started){try{fixture('cleanup');}catch(error){console.error('Fixture DB cleanup failed:',error.message);process.exitCode=1;}try{docker('rm','-f',container);}catch(error){console.error(error.message);process.exitCode=1;}}
    fs.rmSync(temporary,{recursive:true,force:true});
});
