'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8');
const view=fs.readFileSync(path.join(__dirname,'../app/Uc004InvoiceBeforePaymentPageView.php'),'utf8');
const values={};
const ctx=vm.createContext({$:selector=>({text(v){values[selector]=v;return this;}}),window:{addEventListener(){}},document:{}});
vm.runInContext(src,ctx);
ctx.setUc004FieldValue=(selector,v)=>{values[selector]=v;};
const row=(id,nom,cognoms,apagar,changes={})=>({id,nom,cognoms,apagar,any:'2027',mes:'01',curs:'CUR',titol:'Nom complet del curs',...changes});
const rows=[row(23,'Marta','López','77.01'),row(1,'Anna','Garcia','77.02'),row(15,'Pol','Fernandez','0.07',{mes:'1'})];
test('one line, canonical participant ordering and exact integer-cent total',()=>{
    const draft=ctx.uc004BuildDraftLine(rows);
    assert.deepEqual(JSON.parse(JSON.stringify(draft)),{concept:'Nom complet del curs',participantDetail:'Realitzat per: Anna Garcia, Pol Fernandez i Marta López.',quantity:'1.00',unit_price:'154.10',total:'154.10'});
    assert.doesNotMatch(draft.participantDetail,/Convocatòria/);
});
test('draft rejects mixed editions, duplicate IDs and invalid amounts',()=>{
    for(const bad of [row(3,'X','','42',{mes:'02'}),row(3,'X','','42',{curs:'OUT'}),row(1,'X','','42'),row(3,'X','','2.999'),row(3,'X','','0.00')]) {
        assert.throws(()=>ctx.uc004BuildDraftLine([rows[1],bad]));
    }
});
test('reconstruction after invalidation keeps local line visible and not accepted',()=>{
    ctx.uc004SelectedRows=()=>rows;
    ctx.clearUc004PreviewFields();
    assert.equal(values['#concepte1'],'Nom complet del curs');
    assert.equal(values['#uc004-line-quantity'],'1');
    assert.equal(values['#uc004-line-total'],'154.10 €');
    assert.equal(values['#preu'],'154.10 €');
    assert.match(values['#uc004-line-state'],/Pendent de validació fiscal/);
    assert.equal(vm.runInContext('uc004Fingerprint',ctx),'');
});
test('feedback stays within search and invoice status; fiscal summary and editable details remain',()=>{
    assert.match(src,/\$\('#uc004-search-status'\)\.text\('La inscripció s’ha afegit correctament\.'\)/);
    assert.doesNotMatch(view,/id='uc004-feedback'/);
    const step2=view.slice(view.indexOf("id='genera-factura-pas-2'"),view.indexOf("id='genera-factura-pas-3'"));
    assert.match(step2,/id='uc004-entity-address'/);
    for(const field of ['name','nif','street','postal','city']) assert.match(step2,new RegExp("id='uc004-entity-"+field+"'"));
    assert.doesNotMatch(src,/Proposta a partir del codi postal/);
    assert.match(view,/<textarea[^>]+id='uc004-additional-detail'/);
    assert.match(view,/id='uc004-line-unit-price'/);
    assert.match(src,/renderUc004Line\(lines\[0\] \|\| \{\}, context\.participant_detail, totals\.total\)/);
});
test('editable group and independent lines calculate integer-cent totals with VAT',()=>{
    const draft=ctx.uc004BuildDraftLine(rows);
    const calculated=ctx.uc004DraftTotals(draft,{course_discount:'20.00',free_lines:[
        {concept:'Material',detail:'Detall',amount:'50.00',discount:'10.00',tax:'IVA_21'},
        {concept:'Formació',detail:'',amount:'2.99',discount:'0.00',tax:'EXEMPT_E1'}
    ]});
    assert.equal(calculated.line.total,'134.10');
    assert.equal(calculated.total,'185.49');
    assert.equal(ctx.uc004WireMoney('12,3'),'12.30');
    assert.throws(()=>ctx.uc004DraftTotals(draft,{course_discount:'154.10',free_lines:[]}));
    assert.throws(()=>ctx.uc004DraftTotals(draft,{course_discount:'1.001',free_lines:[]}));
    assert.throws(()=>ctx.uc004DraftTotals(draft,{course_discount:'0.00',free_lines:[{concept:'Material',amount:'2.00',discount:'0.00',tax:''}]}));
    assert.equal(ctx.uc004ContractVersion({multiline:{}}),'UC004-V7');
    assert.equal(ctx.uc004ContractVersion({}),'UC004-V5');
});
test('a modified or unexpectedly issuable multiline preview is rejected',()=>{
    const draft={course_discount:'20.00',free_lines:[{concept:'Material',detail:'Detall',amount:'50.00',discount:'10.00',tax:'IVA_21'}]};
    const response={issuance_ready:false,context:{multiline:draft,multiline_ownership:{members:[],entity_lines:[{}]}},
        lines:[{discount_amount:'20.00'},{concept:'Material',detail:'Detall',unit_price:'50.00',discount_amount:'10.00',iva_regim:'TAXABLE',iva_pct:'21.00'}]};
    assert.equal(ctx.uc004MultilinePreviewMatches(response,draft),true);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,issuance_ready:true},draft),false);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,issuance_ready:true,initial_issue_owner:'QUALIFIED_V7'},draft),true);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,issuance_ready:true,initial_issue_owner:'QUALIFIED_V7'}, {...draft,course_discount:'1.00'}),false);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,lines:[response.lines[0],{...response.lines[1],discount_amount:'0.00'}]},draft),false);
});
