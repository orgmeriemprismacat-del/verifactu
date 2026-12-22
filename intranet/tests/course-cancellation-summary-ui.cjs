'use strict';
const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const path=require('node:path');
class Element {
    constructor(tag){this.tagName=tag;this.children=[];this.dataset={};this.events={};this.hidden=false;this.value='';}
    append(...nodes){for(const node of nodes){if(typeof node==='string'){this.children.push(node);continue;}node.parent=this;this.children.push(node);}}
    set textContent(v){this.value=String(v);this.children=[];}
    get textContent(){return this.value+this.children.map(n=>typeof n==='string'?n:n.textContent).join(' ');}
    addEventListener(type,fn){this.events[type]=fn;}
    closest(tag){return this.tagName===tag?this:this.parent?.closest(tag);}
    remove(){this.parent.children=this.parent.children.filter(c=>c!==this);}
    replaceWith(node){node.parent=this.parent;const i=this.parent.children.indexOf(this);this.parent.children[i]=node;}
}
const panel=new Element('section'),list=new Element('ul'),save=new Element('button'),root=new Element('div');
panel.append(list);save.dataset.courseStatusConfirmReady='1';
root.querySelector=s=>({'#course-status-operation-results':panel,'#course-status-operation-rows':list,'#guardar-canvis-envia':save})[s];
const source=fs.readFileSync(path.resolve(__dirname,'../public/js/cursos-previ-inici-cursos-estat-cursos.js'),'utf8');
const code=source.slice(0,source.indexOf('    const describeResult ='))+
    'globalThis.test={operationResult,validSummary};})();';
const ctx={document:{getElementById:()=>root,createElement:t=>new Element(t)},Intl,Date};
vm.runInNewContext(code,ctx);
const original={to:'ANUL·LAT',edition:{any:'2026',mes:'12',curs:'ABC'},request_id:'a'.repeat(32)};
const counts=(accepted,qa,pending,review)=>({accepted,qa,pending,review});
const summary={version:1,request_id:original.request_id,edition_id:'2026:12:ABC',
    academic:{edition_commit:'COMMITTED',enrollments_total:8,enrollments_withdrawn:8},
    money:{pending_decision_cases:5,linked_cases:5,reserved_enrollments:5,initial_reserved_cents:62500,children_to_review:0},
    communications:{state:'STAGED',groups:{students:counts(4,4,0,0),tutors:counts(0,0,2,0),archives:counts(0,0,9,0),internal:counts(0,0,2,0)}}};
assert(ctx.test.validSummary(summary,original));
ctx.test.operationResult('ABC','fallback',()=>{}, {summary,status:'OWNER_ACK_PENDING'},original);
assert.match(list.textContent,/Curs anul·lat · comunicacions pendents/);
assert.match(list.textContent,/8\/8 Matrícules donades de baixa/);
assert.match(list.textContent,/4\/8 Alumnes amb avís acceptat/);
assert.match(list.textContent,/625,00/);
assert.match(list.textContent,/5 expedients amb diners per decidir Pendent de decidir/);
assert.match(list.textContent,/4 QA/);
assert.match(list.textContent,/Veure els expedients de devolucions/);
assert.equal(list.children.length,1);
const revised=structuredClone(summary);revised.academic.edition_commit='UNKNOWN';revised.money.initial_reserved_cents=null;revised.money.pending_decision_cases=null;
ctx.test.operationResult('ABC','fallback',null,{summary:revised,status:'OWNER_RESULT_UNKNOWN'},original);
assert.equal(list.children.length,1);
assert.match(list.textContent,/Anul·lació en revisió/);
assert.match(list.textContent,/Import no acreditat/);
assert.match(list.textContent,/Estat actual de la decisió econòmica No acreditat/);
assert.doesNotMatch(list.textContent,/Pendent de decidir/);
assert.doesNotMatch(list.textContent,/Curs anul·lat correctament/);
assert.match(list.textContent,/darrer pas té un resultat incert/);
const resolved=structuredClone(summary);resolved.money.pending_decision_cases=0;
ctx.test.operationResult('ABC','fallback',null,{summary:resolved,status:'OWNER_ACK_PENDING'},original);
assert.match(list.textContent,/Sense decisions pendents/);
assert.doesNotMatch(list.textContent,/Pendent de decidir/);
assert(!ctx.test.validSummary({...summary,money:{...summary.money,pending_decision_cases:6}},original));
const buttons=node=>[...(node.tagName==='button'?[node]:[]),...node.children.filter(x=>typeof x!=='string').flatMap(buttons)];
buttons(list).find(b=>b.textContent==='Tancar resum').events.click();
assert.equal(list.children.length,0);assert(panel.hidden);
assert(!ctx.test.validSummary({...summary,request_id:'b'.repeat(32)},original));
assert(!ctx.test.validSummary({...summary,academic:{...summary.academic,enrollments_withdrawn:9}},original));
ctx.test.operationResult('ABC','resultat no acreditat',null,{summary:{...summary,edition_id:'2026:12:OTHER'}},original);
assert.match(list.textContent,/resultat no acreditat/);
assert.doesNotMatch(list.textContent,/Curs anul·lat/);
console.log('PASS cancellation summary render, QA separation, scope rejection, replace and dismiss');
