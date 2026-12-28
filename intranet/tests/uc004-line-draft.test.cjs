'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8');
const view=fs.readFileSync(path.join(__dirname,'../app/Uc004InvoiceBeforePaymentPageView.php'),'utf8');
const values={};
const ctx=vm.createContext({$:selector=>({text(v){values[selector]=v;return this;},prop(k,v){if(arguments.length===1)return values[selector+':'+k];values[selector+':'+k]=v;return this;},val(v){if(arguments.length===0)return values[selector];values[selector]=v;return this;},each(){return this;},toggleClass(){return this;},length:0}),window:{addEventListener(){}},document:{}});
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
    assert.equal(values['#concepte1'],'Curs Nom complet del curs');
    assert.equal(values['#uc004-line-quantity'],'1');
    assert.equal(values['#uc004-line-total'],'154,10 €');
    assert.equal(values['#preu'],'154,10 €');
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
    assert.match(view,/<textarea[^>]+id='concepte1'/);
    assert.match(view,/<textarea[^>]+id='uc004-participant-detail'/);
    assert.doesNotMatch(view,/Detalls addicionals/);
    assert.match(view,/id='uc004-e-fact-no'[^>]+checked/);
    assert.match(view,/id='uc004-line-unit-price'/);
    assert.match(src,/renderUc004Line\(lines\[0\] \|\| \{\}, context\.participant_detail, totals\.total, isGroup, commercialDiscount,totals,response\.display_lines/);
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
test('matching data can be reviewed while an unqualified multiline issuer stays blocked',()=>{
    const draft={course_discount:'20.00',free_lines:[{concept:'Material',detail:'Detall',amount:'50.00',discount:'10.00',tax:'IVA_21'}]};
    const response={issuance_ready:false,context:{multiline:draft,multiline_ownership:{members:[],entity_lines:[{}]}},
        lines:[{discount_amount:'20.00'},{concept:'Material',detail:'Detall',unit_price:'50.00',discount_amount:'10.00',iva_regim:'TAXABLE',iva_pct:'21.00'}]};
    assert.equal(ctx.uc004MultilinePreviewMatches(response,draft),true);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,issuance_ready:true},draft),true);
    const prospective={...response,fiscal_confirmation_ready:true,issuance_ready:true,context:{...response.context,line_schema:'UC004_MULTILINE_V1'}};
    assert.equal(ctx.uc004PreviewCanIssue(prospective),false);
    assert.equal(ctx.uc004PreviewCanIssue({...prospective,initial_issue_owner:'QUALIFIED_V7'}),true);
    assert.equal(ctx.uc004PreviewCanIssue({...prospective,initial_issue_owner:'QUALIFIED_V7',fiscal_confirmation_ready:false}),false);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,issuance_ready:true,initial_issue_owner:'QUALIFIED_V7'},draft),true);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,issuance_ready:true,initial_issue_owner:'QUALIFIED_V7'}, {...draft,course_discount:'1.00'}),false);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,lines:[response.lines[0],{...response.lines[1],discount_amount:'0.00'}]},draft),false);
});

test('specialist purchases use the V7 owner even without additional lines or discounts',()=>{
    for(const kind of ['PACK','GRUP','USOC']){
        assert.equal(ctx.uc004RequiresSpecialist([row(7,'A','B','10.00',{kind})]),true);
    }
    assert.equal(ctx.uc004RequiresSpecialist([row(7,'A','B','10.00',{kind:'CURS'})]),false);
    assert.throws(()=>ctx.uc004BuildDraftLine([row(7,'A','B','10.00',{kind:'REVIEW'})]));
});
test('fiscal profile is mandatory; permanent-contact ACL is a nonblocking, generation-bound background read',()=>{
    const profile=src.slice(src.indexOf('function loadUc004FiscalProfile()'),src.indexOf('function resetUc004Contact()'));
    const optional=src.slice(src.indexOf('function loadUc004Contact()'),src.indexOf('function recoverUc004Contact()'));
    assert.match(profile,/uc004ProfileReady = true;[\s\S]*loadUc004Contact\(\);/);
    assert.match(optional,/secureUc004Request\(\{action:'contact_detail',entity_id:entity\},true\)/);
    assert.match(optional,/uc004Step!==2\|\|uc004ContactDirty/);
    assert.doesNotMatch(optional,/uc004ContactBusy\s*=\s*true/);
    assert.match(src,/backgroundRead \? \{global:false,timeout:10000\}/);
});
test('search and selected table carry the commercial type; only positive unpaid rows offered',()=>{
    const search=fs.readFileSync(path.join(__dirname,'../app/ajax/alumnes/mostrarInformacioInscripcio_generaFactura.php'),'utf8');
    const renderer=fs.readFileSync(path.join(__dirname,'../app/SifUc004InscriptionSearchHtml.php'),'utf8');
    assert.match(search,/i\.A_PAGAR > 0 AND COALESCE\(i\.PAGAMENT, 0\) = 0/);
    assert.match(search,/i\.DATA_BAIXA/);
    assert.match(search,/i\.TIPUS_INSC, i\.TIPUS_DESC, i\.VALID_DESC, i\.USOC_PAYMENT_MODEL/);
    assert.match(renderer,/self::cell\(\$row, 'kind', \$id\)/);
    assert.match(src,/'apagar','kind'/);
});


test('amount column keeps semantic alignment after commercial type and selection',()=>{
    const renderer=fs.readFileSync(path.join(__dirname,'../app/SifUc004InscriptionSearchHtml.php'),'utf8');
    const css=fs.readFileSync(path.join(__dirname,'../public/css/alumnes-genera-factura-abans-pagar.css'),'utf8');
    assert.match(renderer,/<th class="uc004-money">A PAGAR<\/th>/);
    assert.match(renderer,/\$field === 'apagar' \? ' class="uc004-money"'/);
    assert.match(src,/=== 'apagar'\) \{\s*td \+= "class='uc004-money'/);
    assert.match(css,/\.uc004-inscription-table \.uc004-money\{text-align:right/);
});

test('GRUP original pricing is separate from additional discount; invalid quote is not accepted',()=>{
    const draft={course_discount:'0.00',free_lines:[]};
    const prices=[{id_insc:1,base:'90.00',discount:'13.00',net:'77.00'},{id_insc:2,base:'90.00',discount:'13.00',net:'77.00'}];
    const response={issuance_ready:true,initial_issue_owner:'QUALIFIED_V7',context:{multiline:draft,group_original_pricing:prices,
        multiline_ownership:{members:[{id_insc:1,gross:'77.00'},{id_insc:2,gross:'77.00'}],entity_lines:[]}},
        lines:[{unit_price:'180.00',discount_amount:'26.00',total:'154.00'}]};
    assert.equal(ctx.uc004MultilinePreviewMatches(response,draft),true);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,lines:[{...response.lines[0],discount_amount:'0.00'}]},draft),false);
    assert.equal(ctx.uc004MultilinePreviewMatches({...response,context:{...response.context,group_original_pricing:[prices[0],prices[0]]}},draft),false);
    ctx.renderUc004Line(response.lines[0],'participants','154.00',true,'26.00',{taxable_base:'154.00',iva_import:'0.00'},{quantity:'2.00',unit_price:'90.00',total:'180.00'});
    assert.equal(values['#uc004-line-quantity'],'2');
    assert.equal(values['#uc004-line-unit-price'],'90,00');
    assert.equal(values['#uc004-line-total'],'180,00 €');
    assert.equal(values['#uc004-group-discount'],'26,00');
    assert.equal(values['#uc004-tax-base'],'154,00 €');
    assert.equal(values['#uc004-tax-total'],'0,00 €');
    ctx.renderUc004Line({unit_price:'154.00',total:'154.00'},'participants','154.00',true,null);
    assert.equal(values['#uc004-line-unit-price'],'');
});
test('review is a separate step, and confirmation cannot occur from editing',()=>{
    assert.match(view,/id='genera-factura-pas-4'[\s\S]*?<h2>Previsualització<\/h2>/);
    assert.match(view,/id='genera-factura-pas-5'[\s\S]*?<h2>Factura emesa<\/h2>/);
    assert.match(src,/uc004SetStep\(4\);\s*refreshUc004Preview\(false\)/);
    assert.match(src,/uc004Step !== 4 \|\| uc004IssuedUuid/);
    assert.match(src,/uc004SetStep\(5\)/);
});

test('linked and free concepts use the manual line card rhythm, not the old horizontal header',()=>{
    const css=fs.readFileSync(path.join(__dirname,'../public/css/alumnes-genera-factura-abans-pagar.css'),'utf8');
    const manual=fs.readFileSync(path.join(__dirname,'../public/css/facturacio-crear-factura-manual.css'),'utf8');
    assert.match(manual,/\.manual-line-heading[^{]*\{[^}]*background:#e5eff6/);
    assert.match(css,/\.uc004-concept-heading\{[^}]*background:#e5eff6/);
    assert.match(css,/\.uc004-concept-body\{[^}]*flex-direction:column/);
    assert.match(css,/\.uc004-computed\{[^}]*background:#ededed;color:#424242/);
    assert.doesNotMatch(css,/\.uc004-line-editor|\.uc004-line-cell|\.uc004-free-grid/);
    const linked=view.slice(view.indexOf("id='uc004-linked-line-title'"),view.indexOf("id='uc004-free-lines'"));
    assert.match(linked,/id='concepte1'[\s\S]*id='uc004-participant-detail'[\s\S]*class='uc004-concept-amounts'/);
    assert.match(linked,/<input class='form-control' id='uc004-line-unit-price'/);
    assert.match(src,/uc004-concept-card uc004-free-line/);
});

test('new UI omits additional discount, internal checkbox; quantity and price are inputs',()=>{
    assert.doesNotMatch(view,/Descompte addicional|Emesa abans de pagar/);
    assert.match(view,/<input class='form-control' id='uc004-line-quantity'/);
    assert.match(view,/class='uc004-segmented'/);
    assert.match(view,/data-uc004-developer='1'/);
    ctx.uc004SelectedRows=()=>rows;
    const draft=ctx.uc004BuildDraftLine(rows);
    assert.equal(ctx.uc004DraftTotals(draft,{course_discount:'0.00',free_lines:[],course_units:{quantity:2,unit_price:'77.05'}}).total,'154.10');
    assert.throws(()=>ctx.uc004DraftTotals(draft,{course_discount:'0.00',free_lines:[],course_units:{quantity:2,unit_price:'77.00'}}),/coincidir/);
});

test('editable single group discount preserves accepted minimum',()=>{
    assert.equal(ctx.uc004GroupDiscountReduction('50,00','39.00'),'11.00');
    assert.equal(ctx.uc004GroupDiscountReduction('39,00','39.00'),'0.00');
    assert.throws(()=>ctx.uc004GroupDiscountReduction('38,99','39.00'),/inferior/);
    assert.throws(()=>ctx.uc004GroupDiscountReduction('abc','39.00'),/imports/);
});
