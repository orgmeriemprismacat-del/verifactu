'use strict';
const test=require('node:test');
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const src=fs.readFileSync(path.join(__dirname,'../public/js/alumnes-genera-factura-abans-pagar.js'),'utf8');
function fixture() {
    const values={'#observacions':'Conserva això','#uc004-additional-detail':'Detall',
        '#uc004-contact-name':'Anna','#uc004-contact-surname':'Garcia','#uc004-contact-email':'nou@example.test'};
    const props={}, texts={}, requests=[], errors=[], renders=[];
    const $=selector=>({
        val(value){if(arguments.length){values[selector]=value;return this;}return values[selector]??'';},
        prop(k,v){props[selector+'|'+k]=v;return this;},
        text(v){texts[selector]=v;return this;},remove(){return this;},is(){return false;}
    });
    const ctx=vm.createContext({$,TextEncoder,window:{addEventListener(){}},document:{getElementById:()=>({checkValidity:()=>true})}});
    vm.runInContext(src,ctx);
    Object.assign(ctx,{
        selectedInscriptionIds:()=>[11,22],uc069DeclaredProvince:()=> 'Girona',
        uc069RecipientFields:()=>({billing_country:'ES',billing_id_type:'NIF'}),
        uc004ElectronicFlag:()=>0,clearUc004PreviewFields:()=>{},
        renderUc004Preview:r=>renders.push(r),showUc004Error:e=>errors.push(e),
        secureUc004Request:payload=>{const r={payload};requests.push(r);return {
            done(fn){r.resolve=fn;return this;},fail(fn){r.reject=fn;return this;},always(fn){r.complete=fn;return this;}
        };}
    });
    const run=code=>vm.runInContext(code,ctx);
    run("uc004EntityId=7;uc004ContactEntity=7;uc004ContactOriginal={name:'Anna',surname:'Garcia',email:'original@example.test'};uc004ContactDirty=true;uc004Step=3;uc004ProfileReady=true;tePermisEdicio=true;");
    const response=()=>({ok:true,contract_version:'UC004-V6',emesa_abans_cobrament:1,e_fact:0,fingerprint:'b'.repeat(64),
        selection:{ids:[11,22]},billing:{entity_id:7,country:'ES',id_type:'NIF',province:'Girona',email:values['#uc004-contact-email'],
            responsible:{name:'Anna',surname:'Garcia',email:values['#uc004-contact-email']}},
        context:{line_schema:'UC004_GROUPED_COURSE_V1',additional_detail:'Detall',course_title:'Curs',participant_detail:'Realitzat per: Anna i Pol.',
            responsible_contact_source:'OPERATOR_DECLARED',billing_country_source:'OPERATOR_DECLARED',billing_province_source:'OPERATOR_DECLARED'},
        lines:[{concept:'Curs',detail:'Realitzat per: Anna i Pol.\nDetall'}]});
    return {values,props,texts,requests,errors,renders,run,response,preview:()=>{run('refreshUc004Preview(false)');return requests.at(-1);}};
}
test('invoice-only contact edits work without permanent writer revision',()=>{
    const f=fixture();f.run('updateUc004ContactControls()');
    assert.equal(f.props['#continue-pas-3|disabled'],false);
    assert.equal(f.props['#uc004-contact-save|disabled'],true);
    const r=f.preview();
    assert.equal(r.payload.responsible_contact.email,'nou@example.test');
    assert.equal(r.payload.action,'preview');
    r.resolve(f.response());
    assert.equal(f.renders.length,1);assert.equal(f.run('uc004Fingerprint'),'b'.repeat(64));
});
test('stale or dropped contact cannot restore an accepted preview',()=>{
    const f=fixture();const r=f.preview();f.values['#uc004-contact-email']='altre@example.test';r.resolve(f.response());
    assert.equal(f.renders.length,0);
    const next=f.preview();const invalid=f.response();invalid.contract_version='UC004-V5';next.resolve(invalid);
    assert.equal(f.run('uc004Fingerprint'),'');assert.equal(f.errors.length,1);
});
test('service error clears authorization and retry retains operator values',()=>{
    const f=fixture();const r=f.preview();r.reject({status:502,responseJSON:{error:'No disponible. Referència: abc123'}});
    assert.equal(f.run('uc004Fingerprint'),'');assert.match(f.texts['#uc004-preview-status'],/abc123/);assert.equal(f.errors.length,0);
    const retry=f.preview();assert.equal(retry.payload.observations,'Conserva això');
    assert.equal(retry.payload.additional_detail,'Detall');assert.equal(retry.payload.responsible_contact.email,'nou@example.test');
    retry.resolve(f.response());assert.equal(f.renders.length,1);
});
