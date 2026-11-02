'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// UC-020c: executable, read-only comparison with the preserved source trees.
// This is legacy behaviour evidence, NOT permission to trust POST or use old
// insecure enrollment/update code. No SQL/HTTP/Redsys/AEAT and no flags changed.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const read = name => fs.readFileSync(sourcePath(path.join(root, name)), 'utf8');
const original = read('original/web/js1619773569/mostrarInscripcions.min.js');
const drive = read('codi-drive/web-actual/js1619773569/mostrarInscripcions.min.js');
const current = read('web/js1619773569/mostrarInscripcions.min.js');
const originalPrice = read('original/web/ajax/calcularPreu.php');
const drivePrice = read('codi-drive/web-actual/ajax/calcularPreu.php');
const priceGuard = read('web/inc/CourseRegistrationPriceGuard.php');
const couponGuard = read('web/inc/CourseRegistrationPromotionGuard.php');
const writer = read('web/ajax/enviarInscripcio.php');

let checks = 0;
function check(ok, reason) { assert.ok(ok, reason); checks++; }
function bodyOfQuote(source) {
    const first = source.indexOf('function aplicarPreuCodiPromocions(');
    const last = source.indexOf('/* Busco el preu de la persona', first);
    check(first >= 0 && last > first, 'actual source contains quote function');
    return source.slice(first, last);
}
const begin = current.indexOf('function preuPromoPercentatgeCentims(');
const end = current.indexOf('// DEV-only', begin);
check(begin > 0 && end > begin, 'real cent-based pricing helpers retained');
const helpers = current.slice(begin, end);

function executeQuote(source, isCurrent, mode, acum, displayed, prior) {
    // Browser dependencies are deliberately synthetic. The pricing function
    // body is copied verbatim from the corresponding versioned JS file.
    const factory = new Function('fields', 'displayed', 'prior',
      'let preuCurs=100, preuInscripcio=displayed.net, tipusPreuAplicat=displayed.type;\n'
      + "let promocioAplicada='',promocioATrobadaplicada='',missPreu='',shown=null;\n"
      + "const $=sel=>({val:()=> 'AUTUMN10',html:()=>null});\n"
      + 'function mostraPreu(msg,modal,show){shown={modal,show};}\n'
      + 'function mostrarError(code,msg){throw Error(code+\":\"+msg);}\n'
      + (isCurrent ? helpers : '') + '\n'
      + bodyOfQuote(source) + '\n'
      + 'const ret=aplicarPreuCodiPromocions(fields,prior);\n'
      + 'return {net:preuInscripcio,type:tipusPreuAplicat,shown,ret};');
    const [pct,kind,amount,fixed] = mode === 'PERCENT'
       ? ['10','0','0.00','0.00']
       : mode === 'AMOUNT' ? ['0','1','5.00','0.00']
       : ['0','2','0.00','70.00'];
    const data=['1','1','0','','TOTS','TOTS',pct,kind,amount,fixed,acum].join('|');
    return factory(data,displayed,prior);
}
const oldDisplay={type:20,net:80};
for (const [name,source] of [['original',original],['codi-drive',drive]]) {
    const zero = executeQuote(source,false,'PERCENT','0',oldDisplay,null);
    const one = executeQuote(source,false,'PERCENT','1',oldDisplay,null);
    check(zero.net===90 && one.net===90,
      name+' historical preview computed on original 100 regardless of ACUM');
    check(zero.type===20 && one.type===20,
      name+' did not reconcile the temporal category in this quote function');
    check(zero.shown?.show===true && one.shown?.show===true,
      name+' showed an informational price modal, not fiscal provenance');
}
const replacement=executeQuote(current,true,'PERCENT','0',oldDisplay,null);
check(replacement.net===90 && replacement.type===0,
  'ACUM0 replaces the temporal offer and sets the posted discount type to 0');
check(replacement.shown?.show===true && replacement.shown.modal.includes('80.00')
  && replacement.shown.modal.includes('90.00')
  && replacement.shown.modal.includes('substitueix'),
  'a price increase from 80 to 90 is expressly visible before submission');
const stack=executeQuote(current,true,'PERCENT','1',oldDisplay,oldDisplay);
check(stack.net===72 && stack.type===20,
  'ACUM1 is 20 plus 8 and keeps original temporary source for dual snapshot');
const fifteen=executeQuote(current,true,'PERCENT','1',{type:15,net:80},{type:15,net:80});
check(fifteen.net===72 && fifteen.type===15,
  'legacy eligible TYPE15 remains a temporal discount with ACUM1');
check(executeQuote(current,true,'AMOUNT','0',oldDisplay,null).net===95
  && executeQuote(current,true,'AMOUNT','1',oldDisplay,oldDisplay).net===75,
  'fixed reduction applies to the base selected by ACUM');
check(executeQuote(current,true,'FIXED','0',oldDisplay,null).net===70
  && executeQuote(current,true,'FIXED','1',oldDisplay,oldDisplay).net===70,
  'fixed final price is not a percentage nor a second amount reduction');

for (const [name,source] of [['original',originalPrice],['codi-drive',drivePrice]]) {
    check(source.includes('ORDER BY TIPUS DESC')
      && source.includes('>10 && $descomptes[$pos][0] != 15'),
      name+' gives priority to ordinary temporal campaign types above 10');
    const type15 = source.split('\n').find(s=>s.includes('== 15 && !('))||'';
    check(['checkFamNum','checkDiscapacitat','checkFamMono',
      'checkUSOC','checkVictViolencia'].every(s=>type15.includes(s))
      && !type15.includes('checkCarnet'),
      name+' TYPE15 precedence has an explicit documentary-checkbox rule');
}
const type15Guard=priceGuard.slice(priceGuard.indexOf('if ($type === 15)'),
    priceGuard.indexOf('if ($type === 1 || $type === 3)'));
check(['checkUSOC','checkDiscapacitat','checkFamNum','checkFamMono',
    'checkVictViolencia'].every(f=>type15Guard.includes(f))
  && !type15Guard.includes('checkCarnet'),
  'current authoritative PriceGuard preserves source TYPE15 eligibility rule');
check(!couponGuard.includes('COURSE_STACKED_TYPE15_PRECEDENCE_PENDING')
  && couponGuard.includes('validateStackedUnique('),
  'no invented unconditional TYPE15-plus-UNIQUE block remains');
check(writer.includes('CourseTemporalStackedSnapshotEnrollment::insertPair(')
  && writer.includes('CourseRegistrationPromotionGuard::insertPriceSnapshot(')
  && writer.includes('} elseif ($hasPromotion)'),
  'writer has dual proof for ACUM1 and separate single coupon evidence for ACUM0');
check(current.includes('tipusDescompte: tipusPreuAplicat')
  && current.includes('preuDescompte: preuInscripcio')
  && priceGuard.includes('COURSE_PRICE_CHANGED_RECONFIRM'),
  'the UI-posted type and net must match the authoritative WEB price');
console.log('UC020cLegacyContract: '+checks
    +' PASS on preserved original/drive/current sources (offline only)');
