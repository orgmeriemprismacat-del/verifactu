'use strict';
// UC118 visual integration gate. Uses only repository sources, never HTTP,
// credentials, sessions, academic writes, SMTP, Redsys or AEAT.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');
const sha = text => crypto.createHash('sha256').update(text, 'utf8').digest('hex');
let count = 0;
const check = (condition, label) => { assert.ok(condition, label); count += 1; };
const page = read('web/public/pagina_confirmacio_inscripcio_grup.php');
const pageMirror = read('sif/private/checkout-release/pagina_confirmacio_inscripcio_grup.php');
const academic = read('web/public/js1619773569/mostrarConfirmacioInscripcioGrup.js');
const academicMirror = read('sif/private/checkout-release/js1619773569/mostrarConfirmacioInscripcioGrup.js');
const shell = read('web/public/js1619773569/prisma-group-confirmation-shell.js');
const shellMirror = read('sif/private/checkout-release/js1619773569/prisma-group-confirmation-shell.js');
const routes = read('sif/config/pay-web-routes.php');
const deploy = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
const legacy = read('web/public/js1619773569/uc020b-pending-confirmation.js');

check(page === pageMirror, 'confirmation PHP exact private PAY mirror');
check(academic === academicMirror, 'academic receipt reader JS exact private PAY mirror');
check(shell === shellMirror, 'PrisMa layout JS exact private PAY mirror');
for (const [file, source] of [
  ['pagina_confirmacio_inscripcio_grup.php', page],
  ['js1619773569/mostrarConfirmacioInscripcioGrup.js', academic],
  ['js1619773569/prisma-group-confirmation-shell.js', shell]
]) {
  const list = manifest.files.filter(item => item.path === file);
  check(list.length === 1 && list[0].sha256 === sha(source),
    file + ' present with correct release SHA256');
}
check(deploy.webFiles.includes('js1619773569/prisma-group-confirmation-shell.js'),
  'both WEB and PAY include original header/footer shell in FTP build');
check(routes.includes("'prisma-group-confirmation-shell.js'"),
  'PAY public router serves layout script from private checkout');
check(page.includes('/css1619773569/estructura.min.css') &&
      page.includes('/css1619773569/header_wind.min.css') &&
      page.includes('/css1619773569/header_mbl.min.css') &&
      page.includes('/css1619773569/footer.min.css'),
  'original full WEB responsive CSS reused');
check(page.includes('id="prisma-group-header"') &&
      page.includes('id="prisma-group-footer"') &&
      page.includes('id="cnt-inscripcio"'),
  'full original header/main/footer shell');
check(page.includes('prisma-group-confirmation-shell.js?ver=20261117') &&
      page.includes('mostrarConfirmacioInscripcioGrup.js?ver=uc118-pack-confirmation-layout-20261118'),
  'cache-busted scripts render the published version');
check(shell.includes("'/ajax/mostrar_header_2.php'") &&
      shell.includes("'/ajax/mostrar_footer_2.php'") &&
      shell.includes("'same-origin'") &&
      shell.includes("'no-referrer'"),
  'same-origin real PrisMa fragments, no bearer in fetch URL');
check(shell.includes("querySelectorAll('script,iframe,object,embed')") &&
      shell.includes("name.startsWith('on')") &&
      shell.includes("target.replaceChildren(template.content)"),
  'trusted static shell sanitized before insertion');
check(shell.includes("querySelector('#modalLoginForm')?.remove()") &&
      shell.includes("querySelector('.form-footer')") &&
      !shell.includes('mailingNou.php'),
  'PAY receipt never embeds CAMPUS credentials or a dead newsletter form');
check(shell.includes("'.navbar-toggle'") &&
      shell.includes("'#boto-tancar'") &&
      shell.includes("'.accordion-footer'"),
  'mobile site navigation and original footer toggles wired');
const packPage = read('web/public/pagina_confirmacio_grup_automatic.php');
const packTemplate = read('web/app/templates/vistes/paginaPagamentVistaHeader.php');
check(page.includes('pagamentGrup.min.css') && packPage.includes('pagamentGrup.min.css') &&
      packTemplate.includes("<h1 class='mb-4'>[TITOL_PAGE]</h1>") &&
      page.includes('<h1 class="mb-4">Confirmació de la inscripció</h1>') &&
      page.includes('class="d-flex flex-column"') &&
      page.includes('class="form-dades prisma-group-payment"') &&
      page.includes('Vull pagar ara') &&
      !page.includes('pgc-academic') && !page.includes('id="group-course"') &&
      !page.includes('id="group-year"') && !page.includes('id="group-contact"'),
  'GRUP reuses PACK confirmation style and structure, without enrollment detail rows');
check(page.includes('data-group-confirmation-view') &&
      page.includes("header('Location: ' . $route . $token, true, 303)") &&
      academic.includes('details.hidden = false') && !academic.includes('textContent = academic.course'),
  'original hash-path/access journal and text-safe receipt stay intact');
check(page.includes("header('Referrer-Policy: no-referrer')") &&
      page.includes('noindex, nofollow, noarchive') &&
      page.includes('Content-Security-Policy:'),
  'privacy headers preserved');
check(!/\/(?:pagaments|pagamentReceptor|efectPagGrupsAuto)\/|SifPaymentIntent|Redsys|issueInvoice|registerPayment/i.test(shell),
  'branding script never accesses financial operations');
check(legacy.includes('/ajax/mostrar_header_2.php') &&
      legacy.includes('/ajax/mostrar_footer_2.php'),
  'same real PrisMa fragments already used in another confirmation');
new vm.Script(shell, {filename:'prisma-group-confirmation-shell.js'});
new vm.Script(academic, {filename:'mostrarConfirmacioInscripcioGrup.js'});
count += 2;
console.log('UC118 PrisMa GRUP original layout PASS ' + count + '/' + count +
  ' (static + JS syntax; HTTP/PHP/DB not run)');
