'use strict';
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const {test} = require('node:test');
const js = fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne.js'),'utf8');
const css = fs.readFileSync(path.join(__dirname,'../public/css/alumnes-mostrar-alumne.css'),'utf8');

test('other enrollments: only accredited positive amounts visible, unknown stays consultable, no duplicate buttons',()=>{
    const source=js.slice(js.indexOf('    function arrangeOtherWalletLinks('),js.indexOf('    function invalidateRowWallets('));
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
    assert(js.includes("find('.v12-wallet-available:not(.v12-wallet-unknown)')"));
    assert(js.includes("label.textContent=Number.isSafeInteger(value)&&value>0?"));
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
    assert.match(css,/#modalConsultaCertificat \.modal-header \{background:#145680!important/);
    assert(css.includes('#prisma-modal-academic-enrollment:not(.cc9-modal) .modal-dialog'));
});
