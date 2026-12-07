#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');

const originalCss = read('original/web/css1619773569/perfils.min.css');
const restoredCss = read('web/public/css1619773569/perfils.min.css');
assert.equal(restoredCss, originalCss, 'the original profile stylesheet is unchanged');

const original = read('original/web/CursActual.php');
const page = read('web/app/inc/PublicProfilesOriginalLayout.php');
const gate = read('web/app/inc/PublicProfilesReadOnlyPage.php');
const approvedStart = gate.indexOf('private static function readApprovedProfiles(');
const pendingStart = gate.indexOf('private static function readPendingProfiles(');
assert.ok(approvedStart >= 0 && pendingStart > approvedStart, 'independent confirmed and pending queries');
const approvedSource = gate.slice(approvedStart, pendingStart);
assert.ok(approvedSource.includes('FROM perfils p'), 'confirmed source follows the original');
assert.ok(!approvedSource.includes('JOIN curs') && !approvedSource.includes('EXISTS ('),
  'current open edition must not remove approved profiles');
assert.ok(gate.includes('WEB_PROFILES_PENDING_QUERY_FAILED'), 'pending SQL failure logged separately');
assert.ok(gate.includes('WEB_PROFILES_PENDING_READ_FAILED'), 'pending read-stage and MySQL failure diagnostics retained');
assert.ok(gate.includes('reconcilePendingProfiles(') &&
  gate.includes('i.ID_PERFILS_PENDENT'), 'pending reconciliation keeps explicit source');
assert.ok(!page.includes('Les acreditacions pendents no s’han pogut verificar'),
  'no internal SQL warning is injected into public-facing layout');

assert.ok(!gate.includes('WEB_PROFILES_ACADEMIC_QUERY_FAILED'),
  'SQL errors must no longer masquerade as an empty course list');
const js = read('web/public/js1619773569/prisma-perfils.js');
assert.ok(page.includes('prisma-resum.js?ver=6') &&
  page.includes('prisma-perfils.js?ver=2'), 'profile page busts old cached modal scripts');
assert.ok(js.includes("PrismaSummary.open(code, '0', 'profile', trigger)"),
  'profile card requests a validated profile summary, not catalog eligibility');
assert.ok(!js.includes('.then(function (ok)'), 'only shared controller reports expected failures');
const layout = read('web/app/inc/PublicProfilesOriginalLayout.php');
assert.ok(layout.includes('ORDER BY p.ID_PERFIL DESC, c.NOM_CURS LIMIT 501'),
  'historical query uses grouped column, compatible with ONLY_FULL_GROUP_BY');
assert.ok(!layout.includes('ORDER BY p.ID_PERFIL DESC, i.TITOL LIMIT 501'),
  'un-grouped historical ORDER BY eliminated');
assert.ok(layout.includes("'history', static fn(): array => self::readPreviousCourses($db), []"),
  'optional history failures do not crash the whole page');
assert.ok(layout.includes('WEB_PROFILES_READ_STAGE_FAILED'), 'section diagnostics logged safely');
assert.ok(layout.includes('WEB_PROFILES_CMS_MISSING') && layout.includes('WEB_PROFILES_CMS_DUPLICATE_ACTIVE'),
  'missing/duplicated CMS can be diagnosed without a blanket 503');
assert.ok(layout.includes('render_profiles') && layout.includes('render_history'),
  'optional render sections cannot crash CMS');
assert.ok(gate.includes('WEB_PROFILES_UNAVAILABLE_'), 'remaining DEV 503 exposes only a safe phase code');
assert.ok(original.includes('function mostrarCursPerfil()'), 'original source exists');
for (const className of ['curs-perfil-container', 'prisma-perfil-overlay',
  'prisma-perfil-middle', 'titol-perfil', 'event-schedule', 'consulta-edicions']) {
  assert.ok(original.includes(className), 'original card source: ' + className);
  assert.ok(page.includes(className), 'new card retains original class: ' + className);
}
for (const name of ['perfils', 'accord', 'cursos-perfil-anteriors', 'modificacio']) {
  assert.ok(page.includes(name), 'original CMS slot: ' + name);
}
assert.ok(page.includes('readPreviousYearDeadline') && page.includes('visibleYears'),
  'original academic-year policy is restored');
assert.ok(page.includes('readSubsidizedHistory'), 'profile 7 historical source');
assert.ok(page.includes('i.ID_IMG_PERFIL') && page.includes('nivells') &&
  page.includes('perfils_list'), 'original card metadata read from WEB');
assert.ok(page.includes('sanitizeCms('), 'CMS kept and safely normalized');
assert.ok(gate.includes("getenv('WEB_PROFILES_READ_ONLY_ENABLED') !== '1'"),
  'environment protection retained');
assert.ok(gate.includes('PublicPrismaShell::decorate('), 'single canonical header');
assert.ok(gate.includes('frame-src https://www.youtube-nocookie.com'),
  'privacy-enhanced video host allowed on this page');
assert.ok(page.includes('prisma-resum.js') && page.includes('prisma-perfils.js'),
  'shared modal and profile-specific binding included');
new vm.Script(js, {filename: 'prisma-perfils.js'});
assert.ok(js.includes('PrismaSummary.open(code,'), 'shared tastet used');
assert.ok(js.includes("target.closest('#accord"), 'FAQ kept functional');
assert.ok(!js.includes('www.prisma.cat'), 'no cross-env calls');
console.log('WEB profiles original structural parity and JS syntax: PASS (no DB/HTTP)');
