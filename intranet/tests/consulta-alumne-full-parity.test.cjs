'use strict';
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const {test} = require('node:test');
const js = fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const css = fs.readFileSync(path.join(__dirname,'../public/css/alumnes-mostrar-alumne.css'),'utf8');

test('other enrollments: only accredited positive amounts visible, unknown stays consultable, no duplicate buttons',()=>{
    const source=js.slice(js.indexOf('    function arrangeOtherWalletLinks('),js.indexOf('    function syncOtherWalletLinks('));
    const arrange=vm.runInNewContext(source+'\narrangeOtherWalletLinks');
    const doc={activeElement:null};
    function list(){return {children:[],appendChild(b){if(b.parentNode)b.parentNode.children.splice(b.parentNode.children.indexOf(b),1);this.children.push(b);b.parentNode=this;}}}
    const positive=list(),review=list(),empty={},disclosure={open:false};
    function button(text){
        const label={textContent:text};
        return {label,ownerDocument:doc,querySelector:s=>s==='[data-other-wallet]'?label:null,focus(){doc.activeElement=this;},click(){return 42;}};
    }
    const a=button('150,00 € disponibles · traspàs a validar'),b=button(''),c=button('');
    [a,b,c].forEach(x=>positive.appendChild(x));
    const section={querySelector:s=>({
        '.v12-other-list[data-other-positive]':positive,'.v12-other-list[data-other-review]':review,
        '.v12-other-empty':empty,'.v12-other-review':disclosure
    })[s],querySelectorAll:()=>[...positive.children,...review.children]};
    arrange(section);
    assert.deepEqual(positive.children,[a]);assert.deepEqual(review.children,[b,c]);
    assert.equal(empty.hidden,true);assert.equal(disclosure.hidden,false);
    // Loss of proof returns the same link to the neutral disclosure, preserving focus.
    doc.activeElement=a;a.label.textContent='';arrange(section);
    assert.equal(positive.children.length,0);assert.equal(empty.hidden,false);
    assert.equal(disclosure.open,true);assert.equal(doc.activeElement,a);assert.equal(a.click(),42);
    b.label.textContent='80,00 € disponibles · traspàs a validar';arrange(section);arrange(section);
    assert.deepEqual(positive.children,[b]);assert.equal(review.children.length,2);
    assert.equal(empty.hidden,true);
    assert(js.includes('snapshotOtherWalletAmount(destination,label.getAttribute'));
    assert(js.includes("label.textContent=text"));
});

test('inline note uses verified ready state and original bounded handler',()=>{
    const compose=js.slice(js.indexOf('    function createNoteEditor('),js.indexOf('    // Original certificate modal'));
    assert(compose.includes('!canEdit || noteActionsBlocked() || personalEditor'));
    assert(compose.includes('.v12-note-list[data-v12-notes-state="ready"]'));
    assert(compose.includes('maxlength="1500"'));
    assert(compose.includes('notes.append($editor)'));
    assert(js.includes("write('add_note', { dni: dni, observacio: note })"));
    assert(js.includes("noteMutationInFlight || noteUncertain || !!personalEditor"));
    assert(css.includes('#observacions-generals:has(.v12-note-composer)'));
});

test('all six action slots remain aligned even if permissions hide individual actions',()=>{
    ['Info','ArrowLeftRight','CircleX','ReceiptText','Award','Wallet'].forEach((icon,i)=>
        assert(css.includes('[data-v12-icon="'+icon+'"] {grid-column:'+(i+1)+'}')));
    assert(css.includes('grid-template-columns:repeat(6,31px)'));
    assert(css.includes('.v3-profile-fold::after {margin-left:auto!important'));
});

test('desktop payment badges are not trapped in a mobile media block; shared modal chrome remains scoped',()=>{
    // Strip comments and string literals before counting CSS block nesting.
    const normalized=css.replace(/\/\*[\s\S]*?\*\//g,'').replace(/"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'/g,'""');
    let depth=0;
    for(const ch of normalized){if(ch==='{')depth++;if(ch==='}')depth--;assert(depth>=0);}
    assert.equal(depth,0,'unbalanced CSS');
    const prefix=css.slice(0,css.indexOf('/* Contextual indicators')).replace(/\/\*[\s\S]*?\*\//g,'').replace(/"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'/g,'""');
    // Zero depth before the contextual styles proves they apply on desktop too.
    assert.equal((prefix.match(/\{/g)||[]).length,(prefix.match(/\}/g)||[]).length);
    assert.match(css,/#prisma-modal-academic-enrollment \.modal-content \.modal-header\s*\{\s*background:#145680!important/);
    assert.match(css,/#modalConsultaCertificat \.modal-header\s*\{\s*background:#486aa9!important/);
    assert(css.includes('#prisma-modal-academic-enrollment:not(.cc9-modal) .modal-dialog'));
});

test('wallet links use the same live IDPAG proof as the list and clear stale accessible amounts',()=>{
    const source=js.slice(js.indexOf('var rowWalletRequests='),js.indexOf('// One scoped summary per student.'));
    const modalNode={}, data={};
    const context=vm.createContext({Intl,currentDni:'TEST',navigationVersion:8,
        $:node=>{assert.equal(node,modalNode);return {data:key=>data[key]};}});
    vm.runInContext(source,context);
    context.rowWalletGeneration=2;
    context.rowWalletSnapshot={generation:2,student:'TEST',navigation:8,
        ids:['1','2','3','4'],available:{'2':5000,'3':8000,'4':1200},scopes:{'1':77,'2':77,'3':88}};
    const doc={activeElement:null};
    const list=()=>({children:[],appendChild(b){if(b.parentNode)b.parentNode.children.splice(b.parentNode.children.indexOf(b),1);this.children.push(b);b.parentNode=this;},
        get firstElementChild(){return this.children[0];}});
    const positive=list(),review=list(),empty={},scope={},disclosure={open:false,hidden:false,ownerDocument:doc,contains:()=>false};
    const button=id=>{
        const attrs={'data-other-label':'Consulta '+id,'aria-label':'Consulta '+id};
        const label={textContent:'',getAttribute:key=>key==='data-other-wallet'?id:null,closest:()=>btn};
        const btn={label,attrs,ownerDocument:doc,querySelector:()=>label,getAttribute:k=>attrs[k],setAttribute:(k,v)=>attrs[k]=v,
            focus(){assert.ok(this.parentNode!==review||!disclosure.hidden);doc.activeElement=this;}};
        return btn;
    };
    const shared=button('2'),independent=button('3'),unknown=button('4');
    [shared,independent,unknown].forEach(b=>positive.appendChild(b));
    const section={getAttribute:()=> '1',closest:()=>modalNode,querySelector:s=>({
        '.v12-other-list[data-other-positive]':positive,'.v12-other-list[data-other-review]':review,
        '.v12-other-empty':empty,'.v12-other-review':disclosure,'.v12-other-scope':scope
    })[s],querySelectorAll:s=>s==='[data-other-wallet]'?[...positive.children,...review.children].map(b=>b.label):[...positive.children,...review.children]};
    data['v12-payment-proof']={id:1,status:'WEB_ONLY',payment_scope_id:77,pending_cents:8000};
    context.syncOtherWalletLinks(section);
    assert.deepEqual(positive.children,[independent]);
    assert.deepEqual(review.children,[shared,unknown]);
    assert.match(independent.attrs['aria-label'],/80,00.*disponibles/);
    assert.equal(shared.label.textContent,'');assert.equal(scope.hidden,false);
    // A changed scope in a more recent selected-matrícula response invalidates the visible offer.
    doc.activeElement=independent;
    data['v12-payment-proof']={id:1,status:'WEB_ONLY',payment_scope_id:99,pending_cents:8000};
    context.syncOtherWalletLinks(section);
    assert.equal(positive.children.length,0);assert.equal(scope.hidden,true);
    assert.equal(independent.attrs['aria-label'],'Consulta 3');assert.equal(doc.activeElement,independent);
    data['v12-payment-proof']={id:1,status:'WEB_ONLY',payment_scope_id:77,pending_cents:8000};
    data['v12-payment-error']=true;context.syncOtherWalletLinks(section);
    assert.equal(positive.children.length,0);
    delete data['v12-payment-error'];context.syncOtherWalletLinks(section);
    assert.deepEqual(positive.children,[independent]);
    context.navigationVersion++;context.syncOtherWalletLinks(section);
    assert.equal(positive.children.length,0);assert.equal(independent.label.textContent,'');
});

test('native change and withdrawal buttons stay grey and disabled across ACL and editing transitions',()=>{
    const source=js.slice(js.indexOf('    function syncEnrollmentMutationActions('),js.indexOf('    function enableVisibleEditors('));
    const button=disabled=>({disabled,attrs:{},attr(k,v){if(arguments.length===1)return this.attrs[k];this.attrs[k]=v;return this;},
        prop(k,v){assert.equal(k,'disabled');if(arguments.length===1)return this.disabled;this.disabled=v;return this;},css(){return this;}});
    const available=button(false),serverDisabled=button(true),controls=[available,serverDisabled];
    const c=vm.createContext({canEdit:false,personalEditor:null,personalSaveInFlight:false,$:arg=>
        typeof arg==='string'?{each:fn=>controls.forEach(b=>fn.call(b))}:arg});
    vm.runInContext(source,c);
    c.syncEnrollmentMutationActions();assert(available.disabled&&serverDisabled.disabled);
    c.canEdit=true;c.syncEnrollmentMutationActions();assert(!available.disabled&&serverDisabled.disabled);
    c.personalEditor={scope:'general'};c.syncEnrollmentMutationActions();assert(available.disabled);
    c.personalEditor=null;c.personalSaveInFlight=true;c.syncEnrollmentMutationActions();assert(available.disabled);
    c.personalSaveInFlight=false;c.syncEnrollmentMutationActions();assert(!available.disabled&&serverDisabled.disabled);
    assert(js.includes('if (!canEdit || this.disabled || personalEditor || personalSaveInFlight || !currentDni) return;'));
});

test('wallet proof and invoice shortcut are not repeated, and secondary footer keeps the native return action',()=>{
    const money=js.slice(js.indexOf('    function moneyView('),js.indexOf('    function decoratePaymentFields('));
    assert(money.includes('class="v12-wallet-proof"'));
    assert(money.includes(".not('.v3-proposal *, .v12-payment-invoice-entry *')"));
    assert(css.includes('.modal-content:has(.v3-money, .payer-v2) > .modal-footer:has(> button[data-bs-dismiss="modal"]:only-child)'));
    assert(css.includes('.modal-header .btn-close {flex:0 0 36px}'));
});
