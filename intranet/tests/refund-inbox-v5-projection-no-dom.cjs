// Runs against the actual V5 projection/guard functions, without a DOM engine.
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const item={case_id:'1',reference:'DEV-001',student:'Alumna',dni:'12345678Z',course:'Curs',course_code:'2026CUR-10112',
 origin:'Baixa',age_days:3,decide:true,requested_cents:10000,authorized_cents:4000,confirmed_cents:1000,reserved_cents:5500,state:'REVIEW',
 invoices:[{number:'F-2026/001',type:'F1',cents:10000}],history:[],charges:[{reference:'TPV-91',method:'Redsys',owner:'Titular',cents:10000}]};
const cases=[item,{...item,case_id:'2',reference:'DEV-002',state:'DECISION_REQUIRED',authorized_cents:0,confirmed_cents:0,reserved_cents:10000},
 {...item,case_id:'3',reference:'DEV-003',state:'COMPLETED',projection_status:'ACKNOWLEDGED',authorized_cents:10000,confirmed_cents:10000,reserved_cents:0},
 {...item,case_id:'4',reference:'DEV-004',state:'REQUESTED',authorized_cents:0,confirmed_cents:0,reserved_cents:0},
 {...item,case_id:'5',reference:'DEV-005',state:'FISCAL_REVIEW',requested_cents:0,authorized_cents:0,confirmed_cents:0,reserved_cents:0},
 {...item,case_id:'6',state:'AUTHORIZED',authorized_cents:3500,confirmed_cents:0,reserved_cents:10000},
 {...item,case_id:'7',state:'DECISION_REQUIRED',authorized_cents:3500,confirmed_cents:3500,reserved_cents:6500},
 ...[undefined,'PENDING','REVIEW','UNKNOWN'].map((projection_status,i)=>({...item,case_id:'C'+i,state:'COMPLETED',
    projection_status,authorized_cents:10000,confirmed_cents:10000,reserved_cents:0}))];
const controls=[{disabled:false},{disabled:true},{disabled:false}];
const close={disabled:false},tab={disabled:false};
const dom={cases:{textContent:JSON.stringify(cases)},modal:{querySelectorAll:()=>[...controls,close,tab]},close,tabs:{querySelectorAll:()=>[tab]}};
Object.assign(dom, {cards:{},menu:{},heading:{},q:{value:''},originFilter:{value:''},sort:{selectedIndex:0},
    count:{},amount:{},rows:{},foot:{},inbox:{dataset:{register:'1'}}});
const context={editable:true,document:{getElementById:id=>dom[id]},assert,controls,close,tab,dom,glyph:{}};
const select=source.slice(source.indexOf("const $ ="),source.indexOf('function choice('));
const canSettle=source.slice(source.indexOf('function choice('),source.indexOf('// Guard the entire modal'));
const guard=source.slice(source.indexOf('let activeRequest=null;'),source.indexOf('const canLink='));
vm.runInNewContext("(()=>{" +select+canSettle+guard+`
assert.equal(sum(group(7),7),6500);
assert.equal(sum(group(2),2),35500);
assert.equal(sum(group(6),6),42000);
assert.equal(group(6).length,10);
assert.equal(caseAmountLabel(cases[4],0),'Pendent de revisió');
assert.equal(caseAmountLabel({...cases[4],unallocated_receipt:true},0),eur(0));
assert.equal(caseAmountLabel({...cases[4],usoc_entity_account:true},0),eur(0));
assert.equal(caseAmountLabel({...cases[4],uc004_entity_account:true},0),eur(0));
assert.equal(caseAmountLabel(cases[2],10000),eur(10000));
assert.equal(canDecide(cases[4]),false);
assert.equal(sum(group(4),4),10000);
for (const c of cases.slice(7)) {
 assert.ok(group(6).includes(c)&&!group(4).includes(c)&&!group(7).includes(c));
 assert.equal(c.due,0); assert.equal(c.undecided,0); assert.equal(canSettle(c),false);
 assert.equal(c.g,c.projection_status==='PENDING'?1:3);
}
assert.equal(canSettle(cases[5]),true);
for (const status of [undefined,'PENDING','REVIEW','UNKNOWN','ACKNOWLEDGED']) {
    const partial={...cases[5],state:'PARTIAL',confirmed_cents:1000,projection_status:status,due:2500,g:1};
    assert.equal(canSettle(partial),status==='ACKNOWLEDGED');
}
assert.equal(canSettle(cases[2]),false);
assert.equal(cases[0].undecided,2500);
assert.equal(cases[5].due,3500);
assert.equal(cases[5].undecided,6500);
assert.ok(group(2).includes(cases[5])&&group(7).includes(cases[5]));
assert.equal(cases[6].due,0);
assert.equal(cases[6].undecided,6500);
assert.ok(group(2).includes(cases[6])&&!group(7).includes(cases[6]));
assert.equal(canDecide(cases[1]),true);
assert.equal(canDecide(cases[6]),false);
assert.equal(canDecide({...cases[6],projection_status:'PENDING'}),false);
assert.equal(canDecide({...cases[6],projection_status:'REVIEW'}),false);
assert.equal(canDecide({...cases[6],projection_status:'ACKNOWLEDGED'}),true);
assert.equal(canDecide({...cases[6],projection_status:'ACKNOWLEDGED',decide:false}),false);
assert.ok(cases[0].search.includes('tpv91'));
assert.equal(cases[0].edition,'12/2026');
draw();
assert.ok(dom.cards.innerHTML.includes('refund-summary-card'));
assert.match(dom.cards.innerHTML,/1 en revisió fiscal sense import acreditat/);
assert.ok(dom.rows.innerHTML.includes('<b>Pendent de revisió</b>'));
assert.match(dom.foot.textContent,/no s’inclouen en l’import/);
assert.doesNotMatch(dom.count.textContent,/només consulta/);
// The open list distinguishes read-only cases without excluding them or
// changing their amounts. A settled case needs no read-only badge.
cases[0].decide=false;cases[0].manage=false;
draw();
assert.match(dom.count.textContent,/10 de 10 expedients · 1 només consulta/);
assert.ok(dom.rows.innerHTML.includes('<small>Només consulta</small>'));
assert.equal(sum(group(6),6),42000);
cases[0].decide=true;draw();
Object.assign(cases[0],{manage:false,decide:false,uc004_entity_account:true,entity_terminal_available:true});
draw();assert.doesNotMatch(dom.count.textContent,/només consulta/);
cases[0].entity_terminal_available=false;draw();assert.match(dom.count.textContent,/1 només consulta/);
delete cases[0].uc004_entity_account;delete cases[0].entity_terminal_available;cases[0].decide=true;draw();
assert.ok(!dom.cards.innerHTML.includes(' card'));
assert.ok(dom.rows.innerHTML.includes('<small>Edició: 12/2026</small>'));
const originalCourse=cases[0].course;
cases[0].course=cases[0].course_code;
draw();
assert.ok(dom.rows.innerHTML.includes('<small>'+cases[0].course_code+'</small>'));
assert.ok(!dom.rows.innerHTML.includes(cases[0].course_code+' · '+cases[0].course_code));
cases[0].course=originalCourse;
draw();
dom.q.value='12/2026';draw();
assert.equal(dom.count.textContent,'10 de 10 expedients');
dom.q.value='02/2025';draw();
assert.equal(dom.count.textContent,'0 de 10 expedients');
for (const term of ['12345678z','2026CUR-10112','Alumna','Curs','F-2026/001','TPV-91']) {
 dom.q.value=term;draw();assert.equal(dom.count.textContent,'10 de 10 expedients',term);
}
dom.q.value='DEV-002';draw();assert.equal(dom.count.textContent,'1 de 10 expedients');
dom.q.value='';draw();
assert.ok(cases[0].search.includes('122026'));
assert.equal(courseEdition({course_code:'2025CUR-10102'}),'02/2025');
assert.equal(courseEdition({course_code:'CUR-101',cancelled_edition:'2026:03:CUR-101'}),'03/2026');
for(const code of ['CUR-101','2026CUR-10100','2026CUR-10113','2026CUR-10112A','2026CUR-10112\\n','202612','<script>']) {
    assert.equal(courseEdition({course_code:code}),'');
}
assert.equal(courseEdition({course_code:'2026CUR-10112',cancelled_edition:'2026:13:CUR-101'}),'');
assert.equal(courseEdition({course_code:'2026CUR-10112',cancelled_edition:'2026:12:CUR-101\\n'}),'');
const first=beginCaseRequest(cases[0]);
assert.ok(controls.every(el=>el.disabled)&&close.disabled&&tab.disabled);
assert.equal(beginCaseRequest(cases[1]),null);
endCaseRequest(first,true);
assert.equal(controls[0].disabled,false);
assert.equal(controls[1].disabled,true);
assert.equal(close.disabled,false);
const second=beginCaseRequest(cases[0]);
endCaseRequest(second,false);
assert.equal(beginCaseRequest(cases[0]),null);
assert.equal(staleCases.has(cases[0].case_id),true);
assert.equal(close.disabled,false);
assert.equal(activeRequest,null);
})()`,context);
console.log('PASS FAC044 independent indicators, original reference and modal request guard');

// Presentation contract: avoid shared legacy card margins; optional intake
// stays below the inbox, hidden by default and guarded by the same ACL flags.
const html=fs.readFileSync(__dirname+'/../app/pages/gestio-devolucions.php','utf8');
const css=fs.readFileSync(__dirname+'/../public/css/gestio-devolucions.css','utf8');
assert.match(html,/<div class="refund-summary" id="cards">/);
assert.match(html,/<details id="refund-advanced" hidden>/);
assert.ok(html.indexOf('id="refund-advanced"')>html.indexOf('id="rows"'));
assert.match(css,/#refund-workspace\{width:100%;/);
assert.match(css,/\.refund-summary-card\{[^}]*margin:0;/);
assert.doesNotMatch(css,/#refund-workspace[^{}]*\.card\b/);
assert.doesNotMatch(source,/dataset\.direct|Incorporar petició acreditada|create_direct_request/);
assert.doesNotMatch(html,/data-direct|list_direct_requests|preview_direct_request|create_direct_request/);
assert.match(source,/if\(editable && \$\('inbox'\)\.dataset\.intake==='1'\)/);
assert.equal(source.split("$('refund-advanced-tools').append(box);").length,2);
assert.doesNotMatch(source,/\$\('inbox'\)\.before\(box\)/);
console.log('PASS FAC044 shared workspace, scoped summary cards and gated advanced actions');

