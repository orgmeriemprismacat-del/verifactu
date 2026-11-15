'use strict';

/**
 * Regressió de contracte sense BD/SMTP/Redsys per al resum de curs.
 * Execució: node web/tests/uc014_payment_summary_ui_no_db.cjs
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const read = file => fs.readFileSync(path.join(root, file), 'utf8');
const web = {
  php: 'web/app/PagamentCursAutomatic.php',
  tpl: 'web/app/templates/vistes/paginaPagaments/curs.php',
  css: 'web/public/css1619773569/pagamentInscripcio.min.css',
  js: 'web/public/js1619773569/mostrarPagamentAutomatic.min.js',
  page: 'web/public/pagina_pagament_automatic.php'
};
const privateRoot = 'sif/private/checkout-release/';
const mirror = {
  php: 'PagamentCursAutomatic.php',
  tpl: 'templates/vistes/paginaPagaments/curs.php',
  css: 'css1619773569/pagamentInscripcio.min.css',
  js: 'js1619773569/mostrarPagamentAutomatic.min.js',
  page: 'pagina_pagament_automatic.php'
};

let checks = 0;
const check = (condition, message) => { assert.ok(condition, message); checks++; };
const s = Object.fromEntries(Object.entries(web).map(([k, v]) => [k, read(v)]));
const p = Object.fromEntries(Object.entries(mirror).map(([k, v]) => [k, read(privateRoot + v)]));

for (const key of ['php', 'tpl', 'js', 'page']) {
  check(s[key] === p[key], 'WEB/mirall PAY desincronitzat: ' + key);
}
const section = '/* UC014 installment UX, local PrisMa style */';
check(s.css.includes(section) && p.css.includes(section), 'Manca CSS UC014');
check(s.css.slice(s.css.indexOf(section)) === p.css.slice(p.css.indexOf(section)), 'Regles UC014 CSS divergents');
check(s.tpl.indexOf("if ($fracc)") >= 0, 'Manca distinció de fraccionament');
check(s.tpl.indexOf("$textPreu .= \"<section") > s.tpl.indexOf("if ($fracc)"), 'Resum no compartit');
for (const placeholder of ['[PAY]', '[PRICE_PAY]', '[FALTA_PAY]', '[PERCENT_PAID]', '[PERCENT_PENDING]']) {
  check(s.tpl.includes(placeholder), 'Manca placeholder ' + placeholder);
}
check(!s.tpl.includes("<p class='dades'>Preu:"), 'Resum de preu legacy duplicat');
check(s.php.includes('El resum econòmic apareix tant en pagament complet com fraccionat.'), 'El percentatge ha de servir amb totes dues modalitats');
check(s.php.includes(': 100;'), 'No hi ha protecció amb total zero');
check(s.php.includes('if ($this->obtenirFraccionat()) {\n            $formFracc'), 'Accessos ràpids fora del fraccionament');
check(s.php.includes("COURSE_PAYMENT_ALREADY_SETTLED"), 'No es preserva el guard de saldo');
check(s.php.includes("SIF_PAYMENT_ACCESS_OTP_ENABLED"), 'No es preserva el gate OTP');
check(s.php.includes("PrismaPayUrls::url('/confirmarFacturacioAuto/')"), 'No es preserva el checkout fiscal');
check(s.js.includes('const values=[10,20].filter(n=>n<pending).concat([pending]);'), 'Imports ràpids no acotats');
check(s.js.includes("input.val(fmt($(this).data('amount'))).trigger('input').trigger('change')"), 'Accessos ràpids no actualitzen el camp');
check(s.js.includes("$('.prisma-pay-otp').addClass('prisma-pay-otp--verified')"), 'Manca estat verificat');
check(s.page.includes('uc014-ui-20261115'), 'Falta renovació de memòria cau');
check(s.css.includes('@media(max-width:575px)'), 'Falta adaptació mòbil');
check(s.css.includes('.prisma-installment-figures{display:grid;grid-template-columns:repeat(3,minmax(0,1fr))}'), 'No hi ha tres columnes');
check(typeof new Function(s.js) === 'function', 'JS de checkout amb errors de sintaxi');

const manifest = JSON.parse(read(privateRoot + 'release-manifest.json'));
for (const [key, relative] of Object.entries(mirror)) {
  const entry = manifest.files.find(item => item.path === relative);
  check(!!entry, 'No consta al manifest: ' + relative);
  const sha = crypto.createHash('sha256').update(p[key], 'utf8').digest('hex');
  check(entry.sha256 === sha, 'SHA-256 del manifest incorrecte: ' + relative);
}
console.log('UC014 checkout payment summary: ' + checks + ' assertions PASS (sense BD/HTTP/SMTP/Redsys)');
