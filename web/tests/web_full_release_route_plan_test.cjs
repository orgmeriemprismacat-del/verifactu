'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const {audit} = require('./web_release_route_coverage.cjs');
const config = JSON.parse(fs.readFileSync(path.join(root, 'web/config/full-web-route-dispositions.json'), 'utf8'));
const deployment = JSON.parse(fs.readFileSync(path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
const rules = fs.readFileSync(path.join(root, 'web/.htaccess'), 'utf8');
const fallback = fs.readFileSync(path.join(root, 'web/errors/404.html'), 'utf8');
const inventory = audit(root);
assert.equal(config.routes.length, 29, 'one record per initially missing route');
assert.equal(new Set(config.routes.map(r => r.file)).size, 29, 'no duplicates');
const originallyMissing = config.routes.map(r => r.file);
const currentMissing = new Set(inventory.missingFromWeb);
assert.ok(inventory.missingFromWeb.every(f => originallyMissing.includes(f)), 'all current holes must be tracked');
for (const route of config.routes) {
  const staged = route.status === 'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E';
  if (staged) {
    assert.ok(!currentMissing.has(route.file), 'staged route PHP exists');
    assert.ok(deployment.webFiles.includes(route.file), 'staged PHP must be packaged');
  } else {
    if (route.file === 'pagina_descompte_grup.php') {
      assert.ok(!currentMissing.has(route.file), 'existing GRUP legacy presentation source');
      assert.ok(!deployment.webFiles.includes(route.file), 'legacy GRUP source excluded from DEV release');
    } else {
      assert.ok(currentMissing.has(route.file), 'no untracked code promotion');
    }
  }
}
assert.deepEqual(config.routes.filter(r => r.status === 'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E').map(r=>r.file).sort(),
  ['pagina.php','pagina_autor.php','pagina_autors.php','pagina_cdd.php','pagina_contacte.php','pagina_curs_cdd.php','pagina_cursos_escola_estiu.php','pagina_cursos_nomes_edicions_estiu.php','pagina_cursos_subvencionats.php','pagina_descomptes.php','pagina_descomptes_usoc.php','pagina_docents.php','pagina_jornada.php','pagina_jornades.php','pagina_nofollow.php','pagina_perfil.php','pagina_perfils.php','pagina_sortejos.php','pagina_tallers.php','pagina_tastet.php','pagina_tastets.php','pagina_trobada.php','pagina_trobades.php','pagina_tutor.php']);
assert.equal(config.routes.filter(r => r.sourceGitBlob).length, 27);
assert.equal(config.routes.filter(r => !r.sourceGitBlob).length, 2);
assert.equal(config.routes.filter(r => r.action === 'REPLACE_WITH_PAY_COMPAT_OR_EXPLICIT_RETIRE').length, 3);
const contactRoute = config.routes.find(r => r.file === 'pagina_contacte.php');
assert.equal(contactRoute.status, 'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
const contactClass = fs.readFileSync(path.join(root,'web/inc/PublicContactPage.php'),'utf8');
assert.match(contactClass, /WEB_CONTACT_READ_ONLY_ENABLED/);
assert.match(contactClass, /getenv\('SIF_ENV'\) !== 'development'/);
assert.match(contactClass, /web-dev\.prisma\.cat/);
assert.match(contactClass, /SELECT ADRECA, CP, POBLE, FIX, MBL, EMAIL, HORARI, HESTIU FROM contacte WHERE ESTAT = 1 LIMIT 2/);
assert.doesNotMatch(contactClass, /gtag|googletagmanager|<script|<form|Ds_Merchant_|https:\/\/www\.prisma\.cat/i);
assert.ok(deployment.webFiles.includes('pagina_contacte.php'), 'contact entrypoint packaged');
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicContactPage.php'), 'contact renderer packaged');
for (const file of ['pagina_cdd.php','pagina_cursos_subvencionats.php']) {
 assert.ok(deployment.webFiles.includes(file), 'gated catalog entrypoint packaged: '+file);
 assert.equal(config.routes.find(r=>r.file===file).status, 'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
for(const f of ['pagina_autors.php','pagina_docents.php']){
  assert.ok(deployment.webFiles.includes(f),'people list included: '+f);
  assert.equal(config.routes.find(r=>r.file===f).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicPeopleListPage.php'),'people class included');
const peopleClass = fs.readFileSync(path.join(root,'web/inc/PublicPeopleListPage.php'),'utf8');
assert.match(peopleClass, /WEB_PEOPLE_LIST_ENABLED/);
assert.match(peopleClass, /getenv\('SIF_ENV'\) !== 'development'/);
assert.match(peopleClass, /web-dev\.prisma\.cat/);
assert.match(peopleClass, /FROM personal p/);
assert.match(peopleClass, /FROM honoraris h/);
assert.doesNotMatch(peopleClass, /gtag\(|googletagmanager|Ds_Merchant_|https:\/\/www\.prisma\.cat/);
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicCatalogReadOnlyPage.php'), 'catalog class packaged');
const catalogClass = fs.readFileSync(path.join(root,'web/inc/PublicCatalogReadOnlyPage.php'),'utf8');
assert.match(catalogClass, /WEB_CATALOG_READ_ONLY_ENABLED/);
assert.match(catalogClass, /getenv\('SIF_ENV'\) !== 'development'/);
assert.match(catalogClass, /c\.CDD <> 0/);
assert.match(catalogClass, /i\.TIPUS_CURS = 'S'/);
assert.doesNotMatch(catalogClass, /googletagmanager|gtag\(|Ds_Merchant_|https:\/\/www\.prisma\.cat/);


assert.ok(deployment.webFiles.includes('pagina_perfils.php'), 'profiles entrypoint packaged');
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicProfilesReadOnlyPage.php'), 'profiles renderer packaged');
const profilesClass = fs.readFileSync(path.join(root,'web/inc/PublicProfilesReadOnlyPage.php'),'utf8');
assert.match(profilesClass, /WEB_PROFILES_READ_ONLY_ENABLED/);
assert.match(profilesClass, /c\.PUBLIC = 1/);
assert.match(profilesClass, /getenv\('SIF_ENV'\) !== 'development'/);
assert.match(profilesClass, /web-dev\.prisma\.cat/);
assert.doesNotMatch(profilesClass, /gtag\(|googletagmanager|Ds_Merchant_|https:\/\/www\.prisma\.cat/);

for(const route of ['pagina_cursos_nomes_edicions_estiu.php','pagina_cursos_escola_estiu.php','pagina_sortejos.php']){
 assert.ok(deployment.webFiles.includes(route),'staged content PHP packaged: '+route);
 assert.equal(config.routes.find(r=>r.file===route).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
for(const cls of ['inc/PublicSummerCatalogPage.php','inc/PublicContestsReadOnlyPage.php'])
 assert.ok(deployment.webRuntimeFiles.includes(cls),'read-only class packaged: '+cls);
const summerClass=fs.readFileSync(path.join(root,'web/inc/PublicSummerCatalogPage.php'),'utf8');
const contestClass=fs.readFileSync(path.join(root,'web/inc/PublicContestsReadOnlyPage.php'),'utf8');
assert.match(summerClass,/WEB_SUMMER_CATALOG_READ_ONLY_ENABLED/);
assert.match(summerClass,/c\.PUBLIC = 1/);
assert.match(summerClass,/c\.DATAI >= CURRENT_DATE\(\)/);
assert.match(contestClass,/WEB_CONTESTS_READ_ONLY_ENABLED/);
assert.match(contestClass,/PublicGenericContentPage::sanitize/);
assert.match(contestClass,/TIPUS = 6/);
for(const cls of [summerClass,contestClass]){
 assert.match(cls,/getenv\('SIF_ENV'\) !== 'development'/);
 assert.match(cls,/web-dev\.prisma\.cat/);
 assert.doesNotMatch(cls,/gtag\(|googletagmanager|Ds_Merchant_|https:\/\/www\.prisma\.cat/);
}

for(const target of ['pagina_trobada.php','pagina_trobades.php']){
 assert.ok(deployment.webFiles.includes(target),'meeting entrypoint packaged: '+target);
 assert.equal(config.routes.find(r=>r.file===target).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicMeetingsReadOnlyPage.php'));
const meetingClass=fs.readFileSync(path.join(root,'web/inc/PublicMeetingsReadOnlyPage.php'),'utf8');
assert.match(meetingClass,/WEB_MEETINGS_READ_ONLY_ENABLED/);
assert.match(meetingClass,/getenv\('SIF_ENV'\) !== 'development'/);
assert.match(meetingClass,/web-dev\.prisma\.cat/);
assert.match(meetingClass,/t\.ESTAT = 1/);
assert.match(meetingClass,/a\.URL = \?/);
assert.doesNotMatch(meetingClass,/DNI_PONENT|gtag\(|googletagmanager|Ds_Merchant_|https:\/\/www\.prisma\.cat/);

for(const file of ['pagina_curs_cdd.php','pagina_perfil.php','pagina_tutor.php']){
 assert.ok(deployment.webFiles.includes(file),'staged gated PHP must be packaged '+file);
 assert.equal(config.routes.find(r=>r.file===file).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
for(const file of ['inc/PublicAccreditationDetailPage.php','inc/PublicTutorDetailPage.php']){
 assert.ok(deployment.webRuntimeFiles.includes(file),'read-only PHP class must be packaged '+file);
 const php=fs.readFileSync(path.join(root,'web',file),'utf8');
 assert.match(php,/getenv\('SIF_ENV'\) !== 'development'/);
 assert.match(php,/web-dev\.prisma\.cat/);
 assert.doesNotMatch(php,/googletagmanager|gtag\(|Ds_Merchant_|https:\/\/www\.prisma\.cat/);
}
const accreditationClass=fs.readFileSync(path.join(root,'web/inc/PublicAccreditationDetailPage.php'),'utf8');
assert.match(accreditationClass,/WEB_ACCREDITATION_DETAIL_ENABLED/);
assert.match(accreditationClass,/c\.PUBLIC = 1/);
assert.match(accreditationClass,/c\.CDD <> 0/);
const tutorClass=fs.readFileSync(path.join(root,'web/inc/PublicTutorDetailPage.php'),'utf8');
assert.match(tutorClass,/WEB_TUTOR_DETAIL_READ_ONLY_ENABLED/);
assert.match(tutorClass,/EXISTS \(SELECT 1 FROM honoraris/);
assert.match(tutorClass,/p\.ESTAT = 1/);
assert.match(tutorClass,/h\.CURS NOT LIKE '%0%'/);
assert.match(accreditationClass,/p\.hores = c\.HORES/);
assert.match(accreditationClass,/ORDER BY c\.CURS_ESCOLAR DESC/);

for(const file of ['pagina_tastet.php','pagina_tastets.php']){
 assert.ok(deployment.webFiles.includes(file),'tastets PHP packaged');
 assert.equal(config.routes.find(r=>r.file===file).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicTastetsReadOnlyPage.php'));
const tastetsClass=fs.readFileSync(path.join(root,'web/inc/PublicTastetsReadOnlyPage.php'),'utf8');
assert.match(tastetsClass,/WEB_TASTETS_READ_ONLY_ENABLED/);
assert.match(tastetsClass,/FROM reptes r/);
assert.match(tastetsClass,/r.ESTAT = 1/);
assert.match(tastetsClass,/getenv\('SIF_ENV'\) !== 'development'/);
assert.doesNotMatch(tastetsClass,/googletagmanager|gtag\(|Ds_Merchant_|https:\/\/www\.prisma\.cat/);

for(const file of ['pagina_descomptes.php','pagina_descomptes_usoc.php']){
 assert.ok(deployment.webFiles.includes(file),'discount info entrypoint packaged '+file);
 assert.equal(config.routes.find(r=>r.file===file).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicDiscountInformationPage.php'),'informational renderer packaged');
const discountClass=fs.readFileSync(path.join(root,'web/inc/PublicDiscountInformationPage.php'),'utf8');
assert.match(discountClass,/WEB_DISCOUNT_INFO_ENABLED/);
assert.doesNotMatch(discountClass,/href=\\?"\/descompte-amic|href=\\?"\/descompte-curs-grup/);
assert.match(discountClass,/getenv\('SIF_ENV'\) !== 'development'/);
assert.match(discountClass,/web-dev\.prisma\.cat/);
assert.doesNotMatch(discountClass,/SELECT |INSERT |UPDATE |DELETE |<script|<form|Ds_Merchant_|googletagmanager|gtag\(/i);
for(const file of ['pagina_descompte_amic.php','pagina_descompte_grup.php'])
 assert.equal(config.routes.find(r=>r.file===file).action,'REPLACE_WITH_SIF_SAFE_FLOW_OR_EXPLICIT_RETIRE');

const pendingDecisionLedger=JSON.parse(fs.readFileSync(path.join(root,'web/config/full-web-remaining-route-blockers.json'),'utf8'));
assert.equal(pendingDecisionLedger.decisionStatus,'PENDING');
assert.equal(pendingDecisionLedger.deploymentAuthorized,false);
assert.equal(pendingDecisionLedger.groupings.flatMap(g=>g.routes).length,5);
for(const f of pendingDecisionLedger.groupings.flatMap(g=>g.routes))
 assert.equal(config.routes.find(r=>r.file===f).status,'PENDING_IMPLEMENTATION_AND_E2E');

assert.ok(deployment.webFiles.includes('pagina_tallers.php'),'workshops list PHP packaged');
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicWorkshopsListPage.php'),'workshops list renderer packaged');
assert.equal(config.routes.find(r=>r.file==='pagina_tallers.php').status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
const workshopsClass=fs.readFileSync(path.join(root,'web/inc/PublicWorkshopsListPage.php'),'utf8');
assert.match(workshopsClass,/WEB_WORKSHOPS_READ_ONLY_ENABLED/);
assert.match(workshopsClass,/getenv\('SIF_ENV'\) !== 'development'/);
assert.match(workshopsClass,/web-dev\.prisma\.cat/);
assert.match(workshopsClass,/i.TIPUS_CURS = 'T'/);
assert.match(workshopsClass,/t.DATAI >= CURRENT_DATE\(\)/);
assert.doesNotMatch(workshopsClass,/googletagmanager|gtag\(|Ds_Merchant_|https:\/\/www\.prisma\.cat/);

assert.ok(deployment.webFiles.includes('pagina_autor.php'),'public author name PHP packaged');
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicAuthorDetailPage.php'),'public author name class packaged');
const authorClass=fs.readFileSync(path.join(root,'web/inc/PublicAuthorDetailPage.php'),'utf8');
assert.match(authorClass,/WEB_AUTHOR_DETAIL_READ_ONLY_ENABLED/);
assert.match(authorClass,/getenv\('SIF_ENV'\) !== 'development'/);
assert.match(authorClass,/web-dev\.prisma\.cat/);
assert.match(authorClass,/h.PERFIL IN \('autor','duo'\)/);
assert.doesNotMatch(authorClass,/googletagmanager|gtag\(|Ds_Merchant_|https:\/\/www\.prisma\.cat/);

for(const file of ['pagina_jornada.php','pagina_jornades.php']){
 assert.ok(deployment.webFiles.includes(file));
 assert.equal(config.routes.find(x=>x.file===file).status,'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
}
assert.ok(deployment.webRuntimeFiles.includes('inc/PublicJornadesReadOnlyPage.php'));
const jornadasClass=fs.readFileSync(path.join(root,'web/inc/PublicJornadesReadOnlyPage.php'),'utf8');
assert.match(jornadasClass,/WEB_JORNADES_READ_ONLY_ENABLED/);
assert.match(jornadasClass,/SIF_ENV'\) !== 'development'/);
assert.match(jornadasClass,/j.ESTAT = 1/);
assert.match(jornadasClass,/j.DATAI >= CURRENT_DATE\(\)/);
assert.doesNotMatch(jornadasClass,/googletagmanager|gtag\(|Ds_Merchant_|https:\/\/www\.prisma\.cat/);

assert.match(rules, /^ErrorDocument 404 \/errors\/404\.html$/mi);
assert.ok(deployment.webRuntimeFiles.includes('errors/404.html'));
assert.match(fallback, /<meta name="robots" content="noindex, nofollow, noarchive">/);
assert.doesNotMatch(fallback, /<script\b|<form\b|https?:\/\/|<\?php/i);
const renderer = fs.readFileSync(path.join(root, 'web/inc/PublicGenericContentPage.php'), 'utf8');
assert.match(renderer, /WEB_GENERIC_PAGES_ENABLED/);
assert.match(renderer, /getenv\('SIF_ENV'\) !== 'development'/);
assert.match(renderer, /web-dev\.prisma\.cat/);
assert.match(renderer, /WEB_GENERIC_PAGE_NOT_READY/);
assert.match(renderer, /WEB_PAGE_DYNAMIC_DEPENDENCIES_NOT_READY/);
assert.match(renderer, /SELECT p\.TITOL, c\.CONTINGUT/);
assert.match(renderer, /bind_param\('s', \$path\)/);
assert.doesNotMatch(renderer, /sis(?:-t)?\.redsys\.es|Ds_Merchant_|merchantparameters|https:\/\/www\.prisma\.cat/i);
const sections = fs.readFileSync(path.join(root, 'web/inc/PublicGenericContentSections.php'), 'utf8');
assert.match(sections, /APARTAT = 0 OR APARTAT IS NULL/);
assert.match(sections, /FISS IS NOT NULL/);
assert.match(sections, /GROUP BY i\.CODI_CURS/);
assert.match(renderer, /PublicGenericContentSections::read/);
assert.doesNotMatch(renderer, /mostrarPagina\.min\.js|<script|<form/i);
assert.ok(!deployment.webRuntimeFiles.includes('js1619773569/mostrarPagina.min.js'));
for(const route of ['pagina.php', 'pagina_nofollow.php']) {
  const content = fs.readFileSync(path.join(root, 'web',route), 'utf8');
  assert.match(content, /PublicGenericContentPage::render/);
  assert.ok(!/www\.prisma\.cat|gtag|\$_POST|Redsys/.test(content));
}
const styles = fs.readFileSync(path.join(root,'web/css1619773569/estructura.min.css'),'utf8');
const referencedCss = [...styles.matchAll(/@import\s+url\(([^)]+)\)/g)].map(m => m[1].split('?')[0]);
for (const css of referencedCss) {
  assert.match(css, /^[a-zA-Z0-9_.-]+\.css$/);
  assert.ok(fs.existsSync(path.join(root, 'web/css1619773569', css)), 'CSS import exists: ' + css);
  assert.ok(deployment.webRuntimeFiles.includes('css1619773569/' + css), 'CSS import packaged: ' + css);
}
assert.ok(referencedCss.includes('variables.min.css'), 'structure variables explicitly tracked');
for(const asset of ['css1619773569/variables.min.css','css1619773569/pagina.min.css','css1619773569/paginaNoFollow.min.css','css1619773569/perfil.min.css','inc/PublicGenericContentSections.php','inc/PublicGenericContentPage.php']) {
 assert.ok(fs.existsSync(path.join(root,'web',asset)), 'exists ' + asset);
 assert.ok(deployment.webRuntimeFiles.includes(asset), 'packaged ' + asset);
}
for (const file of ["database/migrations/2026_10_12_000006_create_enrollment_payment_flow_lock.sql","src/Repository/EnrollmentPaymentFlowLockRepository.php","src/Repository/InvoiceBeforePaymentRedsysGuardRepository.php"]) {
 assert.ok(deployment.sifFiles.includes(file), 'new SIF concurrency guard dependency in release: ' + file);
}
assert.equal(config.deploymentAuthorized, false);
assert.ok(rules.includes(String.raw`RewriteRule ^(?:pagina_confirmacio_inscripcio|pagina_pagament|pagina_efectuar_pagament|pagina_descompte_amic)\.php(?:/|$) - [R=404,END,NC]`),'Four legacy transaction handler guards required');
assert.ok(rules.includes(String.raw`RewriteCond %{THE_REQUEST} "\s/+pagina_descompte_grup\.php(?:[?\s]|$)" [NC]`),'GRUP THE_REQUEST guard required');
assert.ok(rules.includes(String.raw`RewriteRule ^pagina_descompte_grup\.php$ - [R=404,END,NC]`),'GRUP direct PHP rewrite denial required');
assert.ok(rules.includes(String.raw`RewriteCond %{HTTP_HOST} ^web-dev\.prisma\.cat$ [NC]` + '\n' +
    String.raw`RewriteRule ^descompte-curs-grup/?$ - [R=404,END,NC]`),
  'WEB DEV legacy GRUP page root blocked');
assert.ok(rules.includes(String.raw`RewriteRule ^descompte-curs-grup/(?!confirmacio(?:/|$)).+ - [R=404,END,NC]`),
  'WEB DEV legacy GRUP slugs blocked while canonical PAY confirmation preserved');
assert.ok(rules.includes("RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]"), 'legacy URL source guard required');
assert.ok(rules.indexOf("RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]") < rules.indexOf('# BEGIN PAY migration'), 'do not redirect old untrusted tokens');
assert.equal(config.paymentActivationAuthorized, false);
console.log('WEB generic pages staged: STATIC CONTRACT PASS (DEV flag OFF, E2E not run)');
if (process.argv.includes('--require-full-web-ready')) process.exitCode = 1;
