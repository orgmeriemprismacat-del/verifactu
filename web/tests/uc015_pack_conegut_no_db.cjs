'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.join(__dirname, '../public/js1619773569/mostrarInscripcioPack.min.js'), 'utf8');
new vm.Script(source);
const start = source.indexOf('function validarConegut() {');
const end = source.indexOf('function validarMailing() {', start);
assert.ok(start >= 0 && end > start);
let selected = '', other = '', hasOther = true;
const choices = [
  {text: "Me l'han recomanat", id: 'conegut-recomenacio'},
  {text: 'He rebut el butlletí electronic (Newsletter)', id: 'conegut-mailing'},
  {text: "Altres (indica'ns com)", id: 'conegut-altres'}
];
const ctx = {
  $(selector) {
    if (selector === '#comConegut .element-selected') return {text: () => selected};
    if (selector === '#listComConegut li') return {filter(fn) {
      const match = choices.filter(item => fn.call(item));
      return {length: match.length, attr: () => match[0]?.id};
    }};
    if (selector === '#c_altres') return {length: hasOther ? 1 : 0, val: () => other};
    return {text: () => selector.text};
  },
  mostrarError() {}, eliminarError() {},
  validacioCampBuit() {return other.trim() ? '' : 'Camp obligatori';}
};
vm.createContext(ctx);
vm.runInContext(source.slice(start, end), ctx);
for (const value of ['', 'Tria una opció*', 'Com has conegut aquest curs? Tria una opció*', 'invented']) {
  selected = value; assert.notEqual(ctx.validarConegut(), '');
}
for (const item of choices.slice(0, 2)) {
  selected = item.text; assert.equal(ctx.validarConegut(), '');
}
selected = choices[2].text;
hasOther = false; assert.notEqual(ctx.validarConegut(), '');
hasOther = true; other = ''; assert.notEqual(ctx.validarConegut(), '');
other = '<b>HTML</b>'; assert.notEqual(ctx.validarConegut(), '');
other = 'Una companya'; assert.equal(ctx.validarConegut(), '');
assert.ok(source.includes('conegut =  $("#comConegut .element-selected").text().trim()'));
console.log('PACK CONEGUT JS: 11 PASS / 0 FAIL');
