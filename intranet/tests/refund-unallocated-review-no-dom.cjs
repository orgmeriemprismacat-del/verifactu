const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(__dirname+'/../public/js/gestio-devolucions.js','utf8');
const caseBase={case_id:'1',reference:'1234A',student:'Titular pendent d’acreditar',dni:'',course:'Pack',
 course_code:'PACK 42',origin:'Cobrament sense assignar',age_days:1,manage:false,decide:false,unallocated_receipt:true,
 requested_cents:7200,authorized_cents:0,confirmed_cents:0,reserved_cents:0,state:'REVIEW',
 invoices:[],history:[],charges:[{reference:'1234A',method:'REDSYS',owner:'Titular pendent d’acreditar',cents:7200}]};
const cases=[caseBase,{...caseBase,case_id:'2',reference:'1234B',allocation_status:'ASSIGNED_REVIEW'},
 {...caseBase,unallocated_receipt:false,case_id:'3',state:'AUTHORIZED',authorized_cents:7200,reserved_cents:7200,manage:true},
 {...caseBase,case_id:'4',state:'FISCAL_REVIEW',requested_cents:0,allocation_status:'QUARANTINE_REVIEW',charges:[]},
 {...caseBase,case_id:'5',state:'CANCELLED',requested_cents:0,allocation_status:'HANDED_OFF'},
 {...caseBase,case_id:'6',state:'CANCELLED',requested_cents:0,allocation_status:'CUSTODY_RESOLVED'},
 {...caseBase,case_id:'7',state:'CANCELLED',requested_cents:0,allocation_status:'CUSTODY_RETURNED',custody_returned_cents:7200},
 {...caseBase,case_id:'8',state:'REVIEW',requested_cents:5200,allocation_status:'CUSTODY_OPEN',custody_balance_cents:5200,custody_returned_cents:2000},
 {...caseBase,case_id:'9',state:'CANCELLED',requested_cents:0,allocation_status:'CUSTODY_BALANCE_SETTLED',custody_balance_cents:0,custody_returned_cents:7200}];
const dom={cases:{textContent:JSON.stringify(cases)}};
const context={document:{getElementById:id=>dom[id]},assert,glyph:{}};
const select=source.slice(source.indexOf("const $ ="),source.indexOf('function choice('));
const settlement=source.slice(source.indexOf('const canSettle='),source.indexOf('function draw('));
vm.runInNewContext("(()=>{"+select+settlement+`
assert.equal(group(3).length,4);
assert.equal(group(6).length,5);
assert.equal(sum(group(6),6),7200);
assert.equal(sum(group(7),7),7200);
assert.equal(sum(group(2),2),0);
for(const c of cases.slice(0,2)) {assert.equal(c.due,0);assert.equal(c.undecided,0);assert.equal(canSettle(c),false);assert.equal(canDecide(c),false);}
assert.ok(badge(cases[0]).includes('Sense assignar'));
assert.ok(badge(cases[1]).includes('Assignat · revisió'));
assert.ok(badge(cases[3]).includes('Rebut en quarantena'));
assert.ok(badge(cases[4]).includes('Derivat al circuit econòmic'));
assert.equal(sum(group(5),5),0);
assert.ok(badge(cases[5]).includes('Conciliació acreditada'));
assert.ok(badge(cases[6]).includes('Retorn bancari conciliat'));
assert.equal(canSettle(cases[6]),false);
assert.equal(canDecide(cases[6]),false);
assert.ok(badge(cases[7]).includes('Saldo en custòdia'));
assert.equal(canSettle(cases[7]),false);assert.equal(canDecide(cases[7]),false);
assert.ok(badge(cases[8]).includes('Custòdia retornada'));
})()`,context);
console.log('PASS unauthorised custody receipts remain in incidents, excluded from both balances');
