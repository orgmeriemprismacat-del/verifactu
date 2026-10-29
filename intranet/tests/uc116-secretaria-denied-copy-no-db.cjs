'use strict';
// Keep Secretary copy aligned with the signed 26/10 decision:
 // denied documentary discount recalculates the tariff; no reacceptance.
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const page=fs.readFileSync(path.join(__dirname,'../uc116-justificants.php'),'utf8');
assert.ok(page.includes('es recalcula la tarifa aplicable sense demanar una nova acceptació'));
assert.ok(page.includes('no es genera cap cobrament automàtic'));
assert.equal(page.includes('exigeix acceptar una nova oferta'),false);
console.log(JSON.stringify({ok:true,cases:3,scope:'SECRETARIA_TEXT_ONLY_NO_DB'}));
