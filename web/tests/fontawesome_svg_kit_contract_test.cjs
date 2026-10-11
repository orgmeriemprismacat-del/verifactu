'use strict';
// Prova estàtica: no confirma el CDN ni la configuració del Kit al panell.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const web = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(path.join(web, relative), 'utf8');
const pages = fs.readdirSync(web).filter(name =>
  /^pagina_.*\.php$/.test(name) ||
  /^resposta(?:Ok|Ko)Pagament(?:Automatic|Regal)\.php$/.test(name)
);
assert.equal(pages.length, 25, 'Mantenir inventari de pagines WEB/PAY actualitzat');
const kitUrl = 'https://kit.fontawesome.com/4243633f4a.js';
for (const page of pages) {
  const code = read(page);
  const allKits = code.match(/kit\.fontawesome\.com\/[a-z0-9]+\.js/g) || [];
  assert.equal(allKits.length, 1, page + ': un sol Kit');
  assert.ok(code.includes('<script defer src="' + kitUrl + '" crossorigin="anonymous"></script>'),
    page + ': Kit Free SVG+JS amb defer');
  assert.ok(!code.includes('?ver=pay-2'), page + ': JS amb cache antiga');
  assert.match(code, /\/js1619773569\/mostrar[A-Za-z0-9.]+\.js\?ver=pay-3/, page + ': bundle amb cache invalidada');
  assert.equal((code.match(/jquery\/3\.5\.1\/jquery\.min\.js/g) || []).length, 1,
    page + ': conservar jQuery legacy');
  assert.equal((code.match(/bootstrap\/4\.5\.0\/js\/bootstrap\.min\.js/g) || []).length, 1,
    page + ': conservar Bootstrap 4');
  assert.ok(!code.includes('font-awesome-prisma.min.css'),
    page + ': no carregar CSS FA legacy');
}
const jsDir = path.join(web, 'js1619773569');
for (const name of fs.readdirSync(jsDir).filter(f => f.endsWith('.js'))) {
  const code = fs.readFileSync(path.join(jsDir, name), 'utf8');
  assert.ok(!code.includes('font-awesome-prisma.min.css'),
    name + ': no injectar full Font Awesome antic des de JS');
  assert.ok(!code.includes('kit.fontawesome.com/5b3303ad4a'),
    name + ': no injectar Kit antic');
}
for (const name of ['mostrar_footer_2.php', 'mostrar_header_2.php']) {
  const fragment = read('ajax/' + name);
  assert.ok(!fragment.includes('kit.fontawesome.com'),
    name + ': no injectar un segon Kit al fragment AJAX');
}
const footer = read('ajax/mostrar_footer_2.php');
assert.match(footer, /max-width:600px/);
assert.match(footer, /\.prisma-footer \.accordion-footer::after/);
assert.match(footer, /border-right: 2px solid currentColor/);
assert.match(footer, /border-bottom: 2px solid currentColor/);
assert.match(footer, /\.accordion-footer\.active::after/);
console.log('PASS: 25 pàgines amb Kit Font Awesome Free SVG+JS únic, JS sense CSS legacy i fletxes natives (estàtic)');
