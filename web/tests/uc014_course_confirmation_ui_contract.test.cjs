'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const pairs = [
  ['web/app/PagamentCursAutomatic.php', 'sif/private/checkout-release/PagamentCursAutomatic.php'],
  ['web/app/templates/vistes/paginaPagaments/html/inputDNI.php', 'sif/private/checkout-release/templates/vistes/paginaPagaments/html/inputDNI.php'],
  ['web/public/css1619773569/confirmacioInscripcio.min.css', 'sif/private/checkout-release/css1619773569/confirmacioInscripcio.min.css'],
  ['web/public/css1619773569/footer.min.css', 'sif/private/checkout-release/css1619773569/footer.min.css'],
  ['web/public/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js', 'sif/private/checkout-release/js1619773569/mostrarConfirmacioInscripcioAutomatic.min.js'],
  ['web/public/ajax/mostrar_footer_2.php', 'sif/private/checkout-release/ajax/mostrar_footer_2.php'],
  ['web/public/pagina_confirmacio_inscripcio_automatic.php', 'sif/private/checkout-release/pagina_confirmacio_inscripcio_automatic.php']
];
let count=0;
for (const [web, pay] of pairs) {
  assert.equal(read(web), read(pay), 'WEB/PAY source parity: ' + web);
  count++;
}
const course=read(pairs[0][0]);
const section=course.split('public function mostrarPaginaConfirmacio()')[1].split('private function __mostrarDatesEdicio')[0];
assert.equal(section.split('getTemplate_Pagament_VistaPagFooter()').length-1,1);count++;
assert.doesNotMatch(section,/Si la inscripció no s'ha realitzat correctament/);count++;
const form=read(pairs[1][0]);
assert.match(form,/aria-expanded='false'/);count++;
assert.match(form,/role='listbox'/);count++;
const css=read(pairs[2][0]);
assert.match(css,/#doc\.select>svg/);count++;
assert.match(css,/:focus-visible/);count++;
const js=read(pairs[4][0]);
assert.match(js,/aria-selected/);count++;
assert.match(js,/keydown/);count++;
assert.match(js,/for='dni'/);count++;
const footer=read(pairs[5][0]);
assert.match(footer,/PrismaPayUrls::webBase\(\).*img\/logo-generalitat\.png/);count++;
assert.doesNotMatch(footer,/identitatcorporativa\.gencat\.cat/);count++;
assert.match(read(pairs[3][0]),/\.xarxes>div>a>svg/);count++;
assert.match(read(pairs[6][0]),/form-svg-20261110/);count++;
console.log('UC014 course confirmation UI source contract PASS '+count+'/'+count);
