'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const vm=require('node:vm');
const shell=fs.readFileSync(path.resolve(__dirname,'../private/checkout-release/js1619773569/pay-billing-confirmation-shell.js'),'utf8');
let scenarios=0;
function model({country="ES",postal="08911",province="",error=false}={}){
 const nodes={};const listeners={};let focused="";
 function el(id,value=""){const e={id,value,hidden:false,inert:false,textContent:"",style:{},dataset:{},attrs:{},addEventListener:(type,fn)=>{(listeners[id+":"+type]??=[]).push(fn)},setAttribute(k,v){this.attrs[k]=v},getAttribute(k){return this.attrs[k]??null},removeAttribute(k){delete this.attrs[k]},focus(){focused=id},checkValidity(){return id!=="bill-email"||this.value.includes("@")},classList:{add(){},remove(){}}};nodes[id]=e;return e}
 const form=el("billing-edit-form");form.attrs["data-billing-input-error"]=error?"1":"0";form.querySelector=s=>s.startsWith("#")?nodes[s.slice(1)]??null:s==='.billing-actions button[type="submit"]'?nodes.submit:null;
 for(const [id,v] of Object.entries({"bill-name":"Fiscal QA","bill-nif":"12345678Z","bill-email":"qa@example.invalid","bill-address":"Carrer QA","bill-cp":postal,"bill-city":"Badalona","bill-country":country,"bill-province":province,"bill-id-type":"NIF","bill-id-country":"ES"}))el(id,v);
 for(const id of ["billing-initial-summary","billing-editable-fields","billing-edit-toggle","billing-edit-message","billing-client-error","billing-summary-province","billing-document-details","submit"])el(id);
 nodes["billing-initial-summary"].hidden=true;nodes["billing-edit-toggle"].hidden=true;
 const document={getElementById:id=>nodes[id]??null,body:{dataset:{prismaShell:"fallback"}}};
 vm.runInNewContext(shell,{document,window:{}});
 function fire(id,type){const event={target:nodes[id],prevented:false,preventDefault(){this.prevented=true}};for(const fn of listeners[id+":"+type]??[])fn(event);return event}
 return{nodes,fire,get focused(){return focused}}
}
const check=assert.ok;
let x=model();check(x.nodes["bill-province"].value==="Barcelona");check(x.nodes["billing-summary-province"].textContent==="Barcelona");check(x.nodes["billing-editable-fields"].hidden&&x.nodes["billing-editable-fields"].inert);check(!x.nodes["billing-initial-summary"].hidden);scenarios++;
x.fire("billing-edit-toggle","click");check(!x.nodes["billing-editable-fields"].hidden&&!x.nodes["billing-editable-fields"].inert&&x.focused==="bill-name");scenarios++;
x.nodes["bill-cp"].value="17001";x.fire("bill-cp","input");check(x.nodes["bill-province"].value==="Girona");scenarios++;
x.nodes["bill-province"].value="Manual QA";x.fire("bill-province","input");x.nodes["bill-cp"].value="25001";x.fire("bill-cp","input");check(x.nodes["bill-province"].value==="Manual QA");scenarios++;
x=model({country:"FR",postal:"75001"});check(x.nodes["bill-province"].value==="");scenarios++;
x=model({province:"Manual QA"});check(x.nodes["bill-province"].value==="Manual QA");scenarios++;
x=model({postal:"00000"});check(x.nodes["bill-province"].value==="");check(x.fire("submit","click").prevented);check(!x.nodes["billing-editable-fields"].hidden&&x.focused==="bill-province");scenarios++;
x=model({error:true});check(!x.nodes["billing-editable-fields"].hidden&&x.nodes["billing-initial-summary"].hidden);scenarios++;
x=model();x.nodes["bill-country"].value="FR";x.fire("bill-country","change");check(x.nodes["bill-province"].value==="");scenarios++;
console.log(scenarios+' scenarios PASS (real shell, simulated DOM; not browser)');
