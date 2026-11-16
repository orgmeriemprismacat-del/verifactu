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
check(s.php.includes('if ($this->obtenirFraccionat()) {\n            // Visible label'), 'Accessos ràpids fora del fraccionament');
check(s.php.includes("COURSE_PAYMENT_ALREADY_SETTLED"), 'No es preserva el guard de saldo');
check(s.php.includes("SIF_PAYMENT_ACCESS_OTP_ENABLED"), 'No es preserva el gate OTP');
check(s.php.includes("PrismaPayUrls::url('/confirmarFacturacioAuto/')"), 'No es preserva el checkout fiscal');
check(s.js.includes('const values=[10,20,40].filter(n=>n<pending).concat([pending]);'), 'Imports ràpids no acotats');
check(s.js.includes("input.val(fmt($(this).data('amount'))).trigger('input').trigger('change')"), 'Accessos ràpids no actualitzen el camp');
check(s.js.includes("$('.prisma-pay-otp').addClass('prisma-pay-otp--verified')"), 'Manca estat verificat');
check(s.page.includes('uc014-ui-20261116e'), 'Falta renovació de memòria cau');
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

const revision = 'uc014-20261116e';
const htmlMarker = "data-prisma-payment-ui='" + revision + "'";
const ajaxWeb = read('web/public/ajax/mostrar_pagina_pagament_automatic.php');
const ajaxPay = read(privateRoot + 'ajax/mostrar_pagina_pagament_automatic.php');
const templateWeb = read('web/app/Template.php');
const templatePay = read(privateRoot + 'Template.php');
for (const source of [ajaxWeb, ajaxPay]) {
  check(source.includes('X-Prisma-Course-Payment-UI: '), 'Manca versió HTTP AJAX');
  check(source.includes(htmlMarker), 'AJAX no comprova la marca HTML de CURS');
  check(source.includes("'legacy-template'"), 'Manca diagnòstic de plantilla antiga');
  check(source.includes("new PagamentCursAutomatic($originalIdPag)"), 'Flux CURS canviat');
}
for (const source of [templateWeb, templatePay]) {
  check(source.includes("getTemplate_Pagament_VistaCurs"), 'Template.php sense ruta CURS');
  check(source.includes("templates/vistes/paginaPagaments/curs.php"), 'Template.php carrega una altra plantilla');
}
check(s.tpl.includes(htmlMarker), 'No hi ha marca de versió a WEB');
check(p.tpl.includes(htmlMarker), 'No hi ha marca de versió a PAY');
check(s.php.includes('UC014_PAYMENT_UI_TEMPLATE_MISMATCH'), 'Falta diagnòstic de plantilla antiga');
check(s.js.includes('UC014_PAYMENT_UI_DEPLOYMENT_MISMATCH'), 'Falta avís de checkout obsolet');
check(s.css.includes("data-prisma-payment-ui='" + revision + "'"), 'Falta CSS revisat');
const sourceManifest = JSON.parse(read(privateRoot + 'release-manifest.json'));
for (const relative of ['Template.php', 'ajax/mostrar_pagina_pagament_automatic.php']) {
  const entry = sourceManifest.files.find(item => item.path === relative);
  check(!!entry, 'Falta al manifest privat: ' + relative);
  check(entry.sha256 === crypto.createHash('sha256')
    .update(read(privateRoot + relative), 'utf8').digest('hex'),
    'Hash privat desfasat: ' + relative);
}
const ftp = read('sif/scripts/build-uc014-payment-ui-dual-ftp.cjs');
check(ftp.includes("'web-dev/htdocs/' + item.web"), 'Falta sortida física WEB');
check(ftp.includes("'pay-dev/htdocs/private/checkout-release/' + item.name"), 'Falta sortida física PAY');
check(ftp.includes("src('web/app/Template.php')"), 'No comprova Template.php WEB');
check(ftp.includes("src(privateRoot + 'Template.php')"), 'No comprova Template.php PAY');
check(!ftp.includes("{name:'Template.php'"), 'El paquet no ha de trepitjar Template.php');
check(ftp.includes("'UC014_PRIVATE_RELEASE_MANIFEST_STALE"), 'No valida els hashes');
check(typeof new Function(ftp.replace(/^#![^\n]*\n/, '')) === 'function', 'Builder Node no compila');


// UC014 16/11: import and OTP aligned, accessible error below the field,
// four valid quick selections (including total), no effect on full payments.
check(s.php.includes('prisma-course-installment-checkout'), 'La targeta del CURS no té layout centrat');
check(s.php.includes("for='importPagare'"), 'Camp d’import sense label real');
check(s.php.includes("inputmode='decimal'"), 'No s’obre teclat decimal al mòbil');
check(s.php.includes("aria-describedby='prisma-installment-help import_erroni'"), 'Falten ajuda i error associats al camp');
check(s.php.includes("id='import_erroni' role='alert' aria-live='polite'"), 'Missatge d’error no accessible');
check(s.php.includes("if ($this->obtenirFraccionat()) {\n            // Style only the CURS"), 'Estil fraccionat s’ha aplicat fora de modalitat');
check(!s.php.includes('<h4>Quantitat que vull pagar ara</h4>'), 'Etiqueta duplicada sobre el formulari');
check(s.js.includes("const values=[10,20,40].filter(n=>n<pending).concat([pending]);"), 'Falta import ràpid de 40 €');
const quick = pendent => [10,20,40].filter(n => n < pendent).concat([pendent]);
for (const [pendent, expected] of [[7,[7]],[10,[10]],[25,[10,20,25]],[40,[10,20,40]],[80,[10,20,40,80]]]) {
  check(JSON.stringify(quick(pendent)) === JSON.stringify(expected), 'Opcions ràpides incorrectes per a ' + pendent);
}
check(s.js.includes("id_error === 'import_erroni'") && s.js.includes(".addClass('prisma-installment-error')"), 'Missatge d’error continua a la bafarada');
check(s.js.includes("$('#importPagare').attr('aria-invalid', 'true')"), 'Manca estat invàlid');
check(s.js.includes("$('#importPagare').removeAttr('aria-invalid')"), 'No es neteja l’estat invàlid');
check(s.css.includes(".form-dades.prisma-course-installment-checkout>h3"), 'Capçalera desalineada');
check(s.css.includes(".form-dades.prisma-course-installment-checkout .prisma-installment-amount{box-sizing:border-box;width:100%;max-width:720px;margin:16px auto"), 'Targeta import no centrada');
check(s.css.includes(".form-dades.prisma-course-installment-checkout .prisma-pay-otp{box-sizing:border-box;width:100%;max-width:720px"), 'OTP fora de la columna comuna');
check(s.css.includes("#import_erroni.prisma-installment-error") && s.css.includes("position:static!important"), 'Error continua en posicionament absolut');
check(s.css.includes(".prisma-installment-shortcuts button:last-child{flex:1 1 200px}"), 'Total no s’adapta a l’ample');
check(s.css.includes("@media(max-width:575px){.form-dades.prisma-course-installment-checkout"), 'Adaptació mòbil absent');
check(!ftp.includes("uc014-20261116b"), 'Builder FTP apunta a la versió antiga');


// UC014 16/11 e: corporate-width layout and independent bank transfer when the
// existing validated/no-Alumne-Installment rule permits it.
check(s.tpl.includes('prisma-course-payment-page'), 'Missing shared page wrapper');
check(p.tpl.includes('prisma-course-payment-page'), 'Missing PAY shared wrapper');
check(s.css.includes('#cnt-pagament-inscripcio .prisma-course-payment-page{box-sizing:border-box;width:100%;max-width:1140px;margin:0 auto}'), 'Whole page not centered');
check(s.css.includes('.prisma-course-payment-page .prisma-installment-summary{box-sizing:border-box;width:100%'), 'Summary not in same column');
check(s.css.includes('border-top:3px solid var(--text-blue-link,#496baa)'), 'Falta accent blau PrisMa al resum');
check(!s.css.includes('max-width:940px'), 'S’ha mantingut el límit antic de 940px');
check(s.css.includes('.prisma-course-payment-page .form-dades.prisma-course-installment-checkout .prisma-installment-amount,'), 'Card not within shared width');
check(s.css.includes('.prisma-course-payment-page .prisma-course-bank-transfer{box-sizing:border-box;width:100%'), 'Bank transfer not styled consistently');
check(!s.css.includes('.prisma-course-payment-page .prisma-course-bank-unavailable'), 'Nou avís bancari artificial no eliminat');
check(s.php.includes('$bankTransferAvailable = $this->validDesc == 1'), 'Transfer validation eligibility changed');
check(s.php.includes('!($this->tipusDesc == 1 && $this->obtenirFraccionat())'), 'Alumne installment transfer gate missing');
check(s.php.includes('$this->__mostrarPagamentTransferencia(1)'), 'Bank transfer content removed');
check(s.php.includes('id="prisma-course-bank-transfer"'), 'Bank transfer section lacks navigation target');
check(!s.php.includes('prisma-course-bank-link') && !s.php.includes('També pots pagar per'), 'Paràgraf redundant continua al bloc de targeta');
check(!s.php.includes('prisma-course-bank-unavailable'), 'Avís de transferència no permesa continua a PHP');
const bankEligible=(validDesc,tipusDesc,fracc,jasom=false)=>!jasom && validDesc==1 && !(tipusDesc==1 && fracc);
for(const [valid,type,frac,jasom,expected] of [
  [1,0,false,false,true],[1,0,true,false,true],
  [1,1,false,false,true],[1,1,true,false,false],
  [0,0,true,false,false],[2,0,false,false,false],
  [1,0,true,true,false]
]){
  check(bankEligible(valid,type,frac,jasom)===expected,'Bank transfer eligibility regression');
}
check(ftp.includes("const revision = 'uc014-20261116e'"), 'FTP generator revision outdated');
check(s.page.includes('uc014-ui-20261116e'), 'Checkout public assets cache outdated');

console.log('UC014 checkout payment summary: ' + checks + ' assertions PASS (sense BD/HTTP/SMTP/Redsys)');
