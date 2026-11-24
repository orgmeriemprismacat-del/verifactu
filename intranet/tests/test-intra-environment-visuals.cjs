/* Offline, no DB/HTTP: visual asset wiring by environment. */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const root = path.resolve(__dirname, '..');
const read = relative => fs.readFileSync(path.join(root, relative), 'utf8');

const css = read('public/css/intra-environments.css');
const php = read('app/IntranetDevAccess.php');
const original = read('public/assets/css/access.css');
const originalGeneral = read('public/assets/css/general.min.css');

let checks = 0;
function check(condition, label) { assert.ok(condition, label); checks++; }
check(original.includes('bg-login.jpg'), 'Original login image retained');
check(originalGeneral.includes('/img/sidebar.jpg'), 'Original sidebar image retained');
check(php.includes(' intra-theme--dev'), 'DEV shell has only the DEV theme');
check(php.includes('/css/intra-environments.css'), 'DEV shell loads environment CSS');
check(!php.includes(' intra-theme--pre'), 'DEV shell must not switch to PRE');
check(!php.includes(' intra-theme--prod'), 'PROD behavior untouched');

for (const env of ['dev', 'pre']) {
  check(css.includes('auth-page.intra-theme--' + env), env + ' login theme');
  check(css.includes('portal-page.intra-theme--' + env), env + ' sidebar theme');
  for (const name of ['assets/img/bg-login-' + env + '.svg', 'img/sidebar-' + env + '.svg']) {
    const file = 'public/' + name;
    const svg = read(file);
    check(svg.startsWith('<svg ') && svg.trimEnd().endsWith('</svg>'), file + ' valid SVG wrapper');
    check(!/<script\b|<foreignObject\b|https?:\/\//i.test(svg.replace('http://www.w3.org/2000/svg','')), file + ' self-contained safe artwork');
    check(css.includes('/' + name), file + ' stylesheet reference');
  }
}
for (const [env, accent, hover] of [
  ['dev', '#65529a', '#4c397a'],
  ['pre', '#a56738', '#864b29']
]) {
  const headerMenu = 'body.portal-page.intra-theme--' + env + ' .page-heading #dev-menu-toggle';
  const headerLogout = 'body.portal-page.intra-theme--' + env + ' .page-heading .logout-button';
  check(css.includes(headerMenu + ' {'), env + ' header menu themed');
  check(css.includes(headerLogout + ','), env + ' header logout icon themed');
  check(css.includes('background: ' + accent + ';'), env + ' navigation accent set');
  check(css.includes('color: ' + accent + ';'), env + ' navigation icon accent set');
  check(css.includes('color: ' + hover + ';'), env + ' hover/focus navigation accent set');
  check(css.includes(headerMenu + ':focus-visible'), env + ' visible keyboard focus');
}
check(!css.includes('var(--blauPrisma)'), 'Global PrisMa color tokens are not overridden');
check(!css.includes('.badge') && !css.includes('::before { content:'), 'No environment labels');
console.log('PASS ' + checks + ' visual theme/asset static checks');
