'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Exercise the exact production browser price application function with
// synthetic DOM and cent arithmetic. No HTTP, browser, user data or payment.
// PHP PriceGuard/ACUM authority is tested independently; the DOM is not.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const source = fs.readFileSync(sourcePath(path.resolve(__dirname,
  '../js1619773569/mostrarInscripcions.min.js')), 'utf8');
const start = source.indexOf('function aplicarPreuCodiPromocions(');
const finish = source.indexOf('/* Busco el preu de la persona', start);
assert.ok(start > 0 && finish > start, 'actual browser function must be found');
const liveFunction = source.slice(start, finish);
const factory = new Function('$','preuCurs','preuInscripcio','promocioAplicada',
  'promocioATrobadaplicada','tipusPreuAplicat','missPreu',
  'preuPromoPercentatgeCentims','preuPromoImportFixCentims',
  'mostrarError','mostraPreu',
  liveFunction + '\nreturn (data,first) => { '
    + 'const ok=aplicarPreuCodiPromocions(data,first); '
    + 'return {ok,net:preuInscripcio,type:tipusPreuAplicat,'
    + 'coupon:promocioAplicada,meeting:promocioATrobadaplicada}; };');

let checks=0;
const check=(yes,label)=>{assert.ok(yes,label);checks++;};
function preview(fields, prior, displayed) {
  const failures=[],rendered=[];
  const dom=selector=>({
    val:()=> 'AUTUMN10',
    html:()=>null
  });
  const cents=x=>Math.round(Number(x)*100);
  const percent=(basis,pct)=>(cents(basis) -
    Math.floor((cents(basis)*pct+50)/100))/100;
  const amount=(basis,fixed,isFinal)=>
    isFinal ? Number(fixed) : (cents(basis)-cents(fixed))/100;
  const current=displayed || {net:100,type:0};
  const fn=factory(dom,100,current.net,'','',current.type,'',percent,amount,
    (...args)=>failures.push(args),(...args)=>rendered.push(args));
  // Actual endpoint order: exists/active/used/holder/edition/course/pct/
  // calculation mode/absolute reduction/final fixed price/ACUM.
  const data=['1','1','0','','TOTS','TOTS',
    String(fields.pct??10),String(fields.mode??0),
    String(fields.amount??'0.00'),String(fields.fixed??'0.00'),
    String(fields.acum??1)].join('|');
  return {result:fn(data,prior),failures,rendered};
}
const a=preview({acum:1},{type:20,net:80});
check(a.result.ok && a.result.net===72,'ACUM1 10% applies to 80 and pays 72');
check(a.result.type===20,'ACUM1 preserves original temporal type');
check(a.result.coupon==='AUTUMN10|10|0' && a.result.meeting==='',
  'canonical preview code remains unique and excludes meeting');
check(a.rendered.length===1 && a.rendered[0][1].includes('80.00')
  && a.rendered[0][1].includes('72.00'),
  'price confirmation displays first and final nets');
const b=preview({acum:0},null);
check(b.result.ok && b.result.net===90 && b.result.type===0,
  'ACUM0 replaces prior offer and uses original 100 base');
// A previously displayed 80-euro temporal tariff is replaced, not stacked,
 // and the user sees the increase before confirming checkout.
const replaced=preview({acum:0},null,{type:20,net:80});
check(replaced.result.ok && replaced.result.net===90 && replaced.result.type===0,
  'ACUM0 replaces the displayed temporal 80 with sole coupon 90 and type 0');
check(replaced.rendered.length===1 && replaced.rendered[0][2]===true
  && replaced.rendered[0][1].includes('substitueix')
  && replaced.rendered[0][1].includes('80.00')
  && replaced.rendered[0][1].includes('90.00'),
  'ACUM0 price increase disclosed explicitly in the existing confirmation modal');
const type15=preview({acum:1},{type:15,net:80},{type:15,net:80});
check(type15.result.ok && type15.result.net===72 && type15.result.type===15,
  'legacy TYPE15 selected without documentary flags can stack an ACUM1 coupon');
const c=preview({acum:1,mode:1,amount:'5.00'},{type:20,net:80});
check(c.result.ok && c.result.net===75,'AMOUNT5 on temporal 80 yields 75');
const d=preview({acum:1,mode:2,fixed:'50.00'},{type:20,net:80});
check(d.result.ok && d.result.net===50,'FIXED means final 50, not 30');
const e=preview({acum:1,mode:2,fixed:'90.00'},{type:20,net:80});
check(!e.result.ok && e.failures.length===1,
  'do not silently raise preexisting 80 to fixed 90 in ACUM1');
const f=preview({acum:2},{type:20,net:80});
check(!f.result.ok && f.failures.length===1,
  'malformed ACUM refused before any price rendered');
const g=preview({acum:1},null);
check(!g.result.ok && g.failures.length===1,
  'ACUM1 cannot reuse an unidentified prior NET');
const h=preview({acum:1},{type:0,net:100});
check(h.result.ok && h.result.net===90 && h.result.type===0,
  'standalone ACUM1 on original 100 is compatible with one coupon');
console.log('UC020cdRealBrowserPriceSynthetic: '+checks
  +' PASS V8 on actual production function, synthetic DOM/cents only');
