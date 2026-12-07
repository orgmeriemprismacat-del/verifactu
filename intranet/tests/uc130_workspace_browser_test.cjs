/* Browser contract tests for the real UC130 controller; fixture transport only. */
const {chromium} = require(process.env.UC130_PLAYWRIGHT_MODULE || 'playwright-core');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
(async () => {
    const browser = await chromium.launch({executablePath: process.env.UC130_CHROMIUM || '/usr/bin/chromium', headless: true, args: ['--no-sandbox']});
    const page = await browser.newPage({viewport: {width: 1200, height: 900}}); page.setDefaultTimeout(10000);
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.route('https://intranet.test/', route => route.fulfill({contentType: 'text/html', body: '<html lang="ca"><meta charset="utf-8"><div id="uc130-app"><nav id="uc130-nav"></nav><div id="uc130-notice" hidden tabindex="-1"></div><div id="uc130-view"></div></div><script type="application/json" id="uc130-config">{"api_url":"https://intranet.test/api","csrf_token":"csrf-fixture","uc107_url":"https://intranet.test/enroll"}</script><dialog id="uc130-confirm-dialog"><form method="dialog"><div id="uc130-confirm-summary"></div><button value="cancel">Tornar a revisar</button><button id="uc130-confirm-submit" value="confirm">Confirmar conjuntament</button></form></dialog></html>'}));
    await page.goto('https://intranet.test/');
    await page.addStyleTag({content: fs.readFileSync(path.join(__dirname, '../public/css/uc130-groups.css'), 'utf8')});
    await page.evaluate(() => {
        window.commands = [];
        const line = (id, cents, course = 'Curs 1') => ({id_insc:id,display_name:'Alumne '+id,course_edition:course,current_cents:cents,candidate_cents:cents,web_pending_cents:5000,price_basis:'tariff'});
        window.dto = {group:{group_id:'group-1',company_reference:'company-1',label:'Grup de prova',company_label:'Empresa de prova',responsible_reference:'Referent 1',commercial_version:1,members:[line(1,8000),line(2,8000),line(3,12000,'Curs 2')]},draft:null,preview:null,editor:{state:'EDITABLE',can_edit:true}};
        window.company = {company_reference:'company-2',label:'<img src=x onerror=alert(1)>'};
        window.detailUnavailable = false; window.confirmUnknown = false; window.createUnknown = false; window.journalFullResult = false; window.journalState = 'COMMITTED';
        const refresh = () => {
            const before = dto.group.members, after = dto.draft?.lines ?? before;
            dto.preview = {complete:true,before_total_cents:before.reduce((v,r)=>v+r.current_cents,0),after_total_cents:after.reduce((v,r)=>v+r.candidate_cents,0),changes:[...new Set([...before.map(r=>r.id_insc),...after.map(r=>r.id_insc)])].map(id=>({id_insc:id,membership:before.some(r=>r.id_insc===id)?after.some(r=>r.id_insc===id)?'RETAINED':'REMOVED':'ADDED',before:before.find(r=>r.id_insc===id),after:after.find(r=>r.id_insc===id)}))};
        };
        window.fetch = async (raw, options) => {
            const url = new URL(raw), command = options.method==='POST'?JSON.parse(options.body):null, action=command?.action ?? url.searchParams.get('action');
            if(command) window.commands.push({headers:options.headers,body:command});
            let data;
            if(action==='search')data={groups:[{...dto.group,member_count:3}],next_cursor:null};
            if(action==='detail'){if(detailUnavailable)return {ok:false,status:503,json:async()=>({error:{code:'SIF_UNAVAILABLE',message:'Lector no disponible.'}})};data=dto;}
            if(action==='companies')data={companies:[company]};
            if(action==='enrollments')data={enrollments:[line(4,8000)]};
            if(action==='history')data={events:[{event_type:'CONFIRMED',actor:'Secretaria',commercial_version:2,created_at:'2026-10-24T20:00:00Z'}],next_cursor:null};
            if(action==='payment')data={verified:true,pending_cents:12000,entries:[{id_insc:1,pending_cents:4000,recipient_label:'Empresa',state:'PARTIAL'}],links:[{label:'Continuar cobrament',url:'https://pay.test/owner'},{label:'Unsafe',url:'javascript:alert(1)'}]};
            if(action==='journal')data={state:journalState,result:journalFullResult?dto:{group_id:dto.group.group_id}};
            if(action==='stage'){
                dto.draft={draft_id:'draft-1',draft_version:(dto.draft?.draft_version??0)+1,payload_hash:'a'.repeat(64),enrollment_ids:command.enrollment_ids,lines:command.enrollment_ids.map(id=>dto.group.members.find(r=>r.id_insc===id)||line(id,8000))};refresh();data=dto;
            }
            if(action==='agreement'){
                dto.draft??={draft_id:'draft-1',draft_version:1,payload_hash:'a'.repeat(64),enrollment_ids:dto.group.members.map(r=>r.id_insc),lines:structuredClone(dto.group.members)};
                const member=dto.draft.lines.find(r=>r.id_insc===command.id_insc);member.candidate_cents=command.cents;member.suggested_cents=7000;member.price_basis='agreed';member.agreement={reason:command.reason};dto.draft.draft_version++;refresh();data=dto;
            }
            if(action==='recalculate'){dto.draft??={draft_id:'draft-1',draft_version:1,payload_hash:'a'.repeat(64),enrollment_ids:dto.group.members.map(r=>r.id_insc),lines:structuredClone(dto.group.members)};refresh();data=dto;}
            if(action==='discard'){dto.draft=null;dto.preview=null;data=dto;}
            if(action==='confirm'){
                if(confirmUnknown)return {ok:false,status:503,json:async()=>({error:{code:'COMMIT_UNCERTAIN',message:'Cal conciliar el resultat.'}})};
                dto.group.members=dto.draft.lines.map(r=>({...r,current_cents:r.candidate_cents}));dto.group.commercial_version++;dto.draft=null;dto.preview=null;data=dto;
            }
            if(action==='create'){
                dto={group:{group_id:'group-2',company_reference:command.company_reference,company_label:company.label,label:command.label,responsible_reference:command.responsible_reference,commercial_version:0,members:[]},draft:{draft_id:'draft-2',draft_version:1,payload_hash:'b'.repeat(64),enrollment_ids:command.enrollment_ids,lines:command.enrollment_ids.map(id=>line(id,8000))},preview:null,editor:{state:'EDITABLE',can_edit:true}};refresh();data=dto;
                if(createUnknown)return {ok:false,status:503,json:async()=>({error:{code:'COMMIT_UNCERTAIN',message:'Cal comprovar la creació.'}})};
            }
            return {ok:true,status:200,json:async()=>({data:structuredClone(data)})};
        };
    });
    await page.addScriptTag({content: fs.readFileSync(path.join(__dirname, '../public/js/uc130-groups.js'), 'utf8')});
    let checks=0;
    const check = condition => { assert.ok(condition, 'check '+(checks+1)); checks++; };
    const idle = () => page.waitForFunction(() => document.getElementById('uc130-app').getAttribute('aria-busy') === 'false');
    await idle(); await page.getByRole('button',{name:'Consultar',exact:true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('280,00 €'));
    check((await page.locator('#uc130-view').innerText()).includes('50,00 €'));
    await page.getByRole('button',{name:'Afegir participant',exact:true}).click();
    await page.locator('#uc130-enrollment-form input').fill('Alumne'); await page.getByRole('button',{name:'Cercar matrícula',exact:true}).click(); await idle();
    await page.getByRole('button',{name:'Afegir',exact:true}).click(); await idle();
    check((await page.locator('#uc130-view').innerText()).includes('360,00 €'));
    let commands=await page.evaluate(()=>commands);
    check(commands[0].body.action==='stage' && commands[0].body.enrollment_ids.length===4);
    check(commands[0].headers['X-CSRF-Token']==='csrf-fixture');
    check(typeof commands[0].body.request_id==='string' && commands[0].body.request_id.length>20);
    check(commands[0].body.group_version===1 && commands[0].body.draft_version===0);
    await page.getByRole('button',{name:'Preus i proposta',exact:true}).click();
    await page.locator('[name=amount]').fill('75,01'); await page.locator('[name=valid_from]').fill('2026-10-24'); await page.locator('[name=valid_until]').fill('2027-10-24'); await page.locator('[name=reason]').fill('Acord especial');
    await page.getByRole('button',{name:'Proposar import pactat',exact:true}).click(); await idle();
    commands=await page.evaluate(()=>commands);check(commands.at(-1).body.cents===7501);check(commands.at(-1).body.reason==='Acord especial');
    check((await page.locator('#uc130-view').innerText()).includes('75,01 €'));
    check((await page.locator('#uc130-view').innerText()).includes('70,00 €'));
    check((await page.locator('#uc130-view').innerText()).includes('Alternativa de tarifa; no aplicada'));
    await page.getByRole('button',{name:'Confirmar membres i preus',exact:true}).click();check(await page.locator('dialog').isVisible());
    await page.getByRole('button',{name:'Tornar a revisar',exact:true}).click();check(!await page.locator('dialog').isVisible());
    await page.getByRole('button',{name:'Confirmar membres i preus',exact:true}).click();await page.getByRole('button',{name:'Confirmar conjuntament',exact:true}).click();await page.waitForFunction(()=>commands.at(-1)?.body.action==='confirm');await idle();
    commands=await page.evaluate(()=>commands);check(commands.at(-1).body.payload_hash==='a'.repeat(64));
    await page.getByRole('button',{name:'Fitxa',exact:true}).click();check((await page.locator('#uc130-view').innerText()).includes('355,01 €'));
    await page.evaluate(()=>{dto.editor={state:'LOCKED',can_edit:false};});
    await page.getByRole('button',{name:'Cerca',exact:true}).click();await page.getByRole('button',{name:'Consultar',exact:true}).click();await idle();
    check(await page.getByRole('button',{name:'Afegir participant',exact:true}).isDisabled());check(await page.getByRole('button',{name:'Preparar pagament',exact:true}).isEnabled());
    await page.getByRole('button',{name:'Preparar pagament',exact:true}).click();await idle();check(await page.getByRole('link',{name:'Continuar cobrament',exact:true}).count()===1);check(await page.getByRole('link',{name:'Unsafe',exact:true}).count()===0);
    await page.getByRole('button',{name:'Historial',exact:true}).click();await idle();check((await page.locator('#uc130-view').innerText()).includes('Secretaria'));
    await page.evaluate(()=>{dto.editor={state:'EDITABLE',can_edit:true};});
    await page.getByRole('button',{name:'Cerca',exact:true}).click();await page.getByRole('button',{name:'Consultar',exact:true}).click();await idle();
    await page.getByRole('button',{name:'Recalcular preus',exact:true}).click();await idle();await page.evaluate(()=>confirmUnknown=true);
    await page.getByRole('button',{name:'Confirmar membres i preus',exact:true}).click();await page.getByRole('button',{name:'Confirmar conjuntament',exact:true}).click();await page.waitForFunction(()=>document.getElementById('uc130-view').innerText.includes('Resultat pendent de comprovar'));await idle();
    check(await page.getByRole('button',{name:'Comprovar operació',exact:true}).count()===1);check(await page.getByRole('button',{name:'Confirmar membres i preus',exact:true}).isDisabled());
    const confirms=await page.evaluate(()=>commands.filter(c=>c.body.action==='confirm').length);
    await page.getByRole('button',{name:'Comprovar operació',exact:true}).click();await idle();check(await page.evaluate(()=>commands.filter(c=>c.body.action==='confirm').length)===confirms);
    await page.getByRole('button',{name:'Crear agrupació',exact:true}).first().click();await page.locator('#uc130-company-form input').fill('Empresa');await page.getByRole('button',{name:'Cercar empresa',exact:true}).click();await idle();
    await page.getByRole('button',{name:'Seleccionar empresa',exact:true}).click();check(await page.locator('#uc130-view img').count()===0);
    await page.locator('#uc130-enrollment-form input').fill('Alumne');await page.getByRole('button',{name:'Cercar matrícula',exact:true}).click();await idle();await page.getByRole('button',{name:'Seleccionar',exact:true}).click();
    await page.evaluate(()=>{createUnknown=true;journalFullResult=true;});
    await page.locator('#uc130-create-form [name=label]').fill('Grup nou');await page.locator('#uc130-create-form [name=responsible_reference]').fill('Responsable');await page.getByRole('button',{name:'Crear esborrany',exact:true}).click();await idle();
    commands=await page.evaluate(()=>commands);check(commands.at(-1).body.action==='create' && commands.at(-1).body.enrollment_ids.length===1);
    check(await page.getByRole('button',{name:'Comprovar operació',exact:true}).count()===1);
    const creates=commands.filter(c=>c.body.action==='create').length;
    check(!Object.hasOwn(commands.at(-1).body,'group_id'));
    await page.getByRole('button',{name:'Comprovar operació',exact:true}).click();await idle();
    check(await page.evaluate(()=>commands.filter(c=>c.body.action==='create').length)===creates);
    check((await page.locator('#uc130-view').innerText()).includes('Grup nou'));
    await page.evaluate(()=>{detailUnavailable=true;});
    await page.getByRole('button',{name:'Recalcular preus',exact:true}).click();await idle();
    check((await page.locator('#uc130-notice').innerText()).includes('consta registrada'));
    check(await page.getByRole('button',{name:'Confirmar membres i preus',exact:true}).isDisabled());
    check((await page.locator('#uc130-view').innerText()).includes('Editor pendent de revisió'));
    await page.setViewportSize({width:390,height:844});check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
    check(errors.length===0);
    console.log(JSON.stringify({checks,failed:0,scope:'Real production controller with fixture API; no backend, DB or SIF claims',pageErrors:errors},null,2));
    await browser.close();
})().catch(error=>{console.error(error);process.exit(1);});
