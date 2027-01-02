'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const ctx=vm.createContext({$:()=>{},window:{addEventListener(){}},document:{}});
vm.runInContext(fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8'),ctx);
test('signed original price and generic historical discount reconcile to selected A_PAGAR',()=>{
    const draft={course_discount:'0.00',free_lines:[],course_text:{concept:'Curs Consciència Fonològica',detail:'Realitzat per: Persona Prova.'},presentation_version:2};
    const price={id_insc:11,base:'90.00',discount:'13.00',net:'77.00',source:'CURS_HISTORICAL_TARIFF',components:[{origin:'DESCOMPTE',amount:'13.00'}]};
    const product={...draft.course_text,quantity:'1.00',unit_price:'90.00',import_base:'90.00',discount_amount:'13.00',total:'77.00'};
    const response={context:{original_course_pricing:[price],participant_names:['Persona Prova'],multiline:draft,multiline_ownership:{members:[{id_insc:11,gross:'77.00',discount:'0.00',net:'77.00'}],entity_lines:[]}},
        lines:[product],display_lines:[{...product,discount_amount:'0.00',total:'90.00'},{concept:'Descompte',unit_price:'-13.00',total:'-13.00',quantity:'1.00'}]};
    const rows=[{id:11,nom:'Persona',cognoms:'Prova',apagar:'77.00'}];
    assert.equal(ctx.uc004MultilinePreviewMatches(response,draft),true);
    assert.equal(ctx.uc004PresentationMatches(response,draft,rows),true);
    assert.equal(ctx.uc004PresentationMatches({...response,display_lines:[response.display_lines[0],{...response.display_lines[1],total:'-12.00'}]},draft,rows),false);
    assert.equal(ctx.uc004PresentationMatches(response,draft,[{...rows[0],apagar:'76.00'}]),false);
});
