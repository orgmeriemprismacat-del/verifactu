#!/usr/bin/env node
'use strict';
// Offline-only WEB-DEV FTP staging preflight. Does not connect to hosting,
// create billing intents, migrate databases, or authorize publication.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const {sourcePath}=require('./audit-public-private-layout.cjs');
const source = logical => path.join(root,'web',sourcePath(logical));
const read = p => fs.readFileSync(p.startsWith('web/') ? source(p.slice(4)) : path.join(root,p), 'utf8');
const routes = JSON.parse(read('web/config/full-web-route-dispositions.json'));
const blockers = JSON.parse(read('web/config/full-web-remaining-route-blockers.json'));
const release = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const rewrite = read('web/public/.htaccess');
const expectedBlocked = [
  'pagina_confirmacio_inscripcio.php',
  'pagina_pagament.php',
  'pagina_efectuar_pagament.php',
  'pagina_descompte_amic.php',
  'pagina_descompte_grup.php'
].sort();
const problems = [];
const fail = (condition, message) => { if (!condition) problems.push(message); };
const relativeIsSafe = file =>
  typeof file === 'string' && file !== '' && !file.startsWith('/') &&
  !file.includes('\\') && !file.split('/').some(part => part === '..' || part === '.' || part === '');
const sha256 = file => crypto.createHash('sha256').update(fs.readFileSync(file)).digest('hex');
const all = [...(release.webFiles || []), ...(release.webRuntimeFiles || [])];
const blocked = (blockers.groupings || []).flatMap(group => group.routes || []).sort();
const staged = (routes.routes || []).filter(route =>
  route.status === 'CODE_STAGED_DISABLED_PENDING_DB_AND_BROWSER_E2E');
const pending = (routes.routes || []).filter(route =>
  route.status === 'PENDING_IMPLEMENTATION_AND_E2E');

fail(release.environment === 'development', 'Manifest must target development');
fail(routes.deploymentAuthorized === false && routes.paymentActivationAuthorized === false,
  'Route manifest must not authorize release or payment');
fail(blockers.deploymentAuthorized === false && blockers.mergeAsFullWebAuthorized === false,
  'Blocked route manifest must remain NO-GO');
fail(routes.routes?.length === 29 && new Set(routes.routes.map(r => r.file)).size === 29,
  'Expected 29 distinct route decisions');
fail(staged.length === 24 && pending.length === 5,
  'Expected exactly 24 staged OFF and 5 missing transactional routes');
fail(JSON.stringify(blocked) === JSON.stringify(expectedBlocked), 'Unexpected blocked route list');
fail(JSON.stringify(pending.map(r => r.file).sort()) === JSON.stringify(expectedBlocked),
  'Blocked route status does not match routing inventory');
fail(new Set(all).size === all.length, 'Duplicate WEB release manifest entry');
fail(all.includes('.htaccess'), 'WEB .htaccess is not included in the release manifest');

// The GRUP public form was integrated after the historical 12/10 route ledger.
// Guard its direct PHP URL separately so Apache can serve the reviewed friendly
// route by internal rewrite without changing the historical NO-GO decision.
const reviewedGroupRoute = 'pagina_descompte_grup.php';
const blockedPhpRule = 'RewriteRule ^(?:pagina_confirmacio_inscripcio|pagina_pagament|pagina_efectuar_pagament|pagina_descompte_amic)\\.php(?:/|$) - [R=404,END,NC]';
const groupDirectCond = String.raw`RewriteCond %{ENV:REDIRECT_STATUS} ^$`;
const groupDirectRule = String.raw`RewriteRule ^pagina_descompte_grup\.php(?:/|$) - [R=404,END,NC]`;
const blockedLegacyRule = 'RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]';
const devLegacyCallbackCond = String.raw`RewriteCond %{HTTP_HOST} ^web-dev\.prisma\.cat$ [NC]`;
const devLegacyCallbackRule = String.raw`RewriteRule ^(?:realitzaPagamentAutomatic|realitzaPagamentRegalAutomatic)\.php(?:/|$) - [R=503,END,NC]`;
const redirectPosition = rewrite.indexOf('# BEGIN PAY migration');
fail(redirectPosition > 0 && rewrite.indexOf(blockedPhpRule) >= 0 &&
  rewrite.indexOf(blockedPhpRule) < redirectPosition,
  'Legacy PHP handler 404 guard must precede PAY redirects');
fail(redirectPosition > 0 && rewrite.indexOf(groupDirectCond) >= 0 &&
  rewrite.indexOf(groupDirectRule) > rewrite.indexOf(groupDirectCond) &&
  rewrite.indexOf(groupDirectRule) < redirectPosition,
  'Direct GRUP PHP 404 guard must precede PAY redirects');
fail(rewrite.includes('RewriteRule ^descompte-curs-grup/(.+) /pagina_descompte_grup.php') &&
  rewrite.includes('RewriteRule ^descompte-curs-grup /pagina_descompte_grup.php'),
  'Reviewed GRUP friendly rewrite must remain functional');
fail(redirectPosition > 0 && rewrite.indexOf(devLegacyCallbackCond) >= 0 &&
  rewrite.indexOf(devLegacyCallbackRule) > rewrite.indexOf(devLegacyCallbackCond) &&
  rewrite.indexOf(devLegacyCallbackRule) < redirectPosition,
  'WEB-DEV must reject mutating V1 CURS/REGAL callbacks before any PAY redirect');
fail(redirectPosition > 0 && rewrite.indexOf(blockedLegacyRule) >= 0 &&
  rewrite.indexOf(blockedLegacyRule) < redirectPosition,
  'Legacy URL 404 guard must precede PAY redirects');

const missingSourceFiles = [];
for (const file of all) {
  if (!relativeIsSafe(file) || /(?:^|\/)(?:private|secrets|tests|\.git)(?:\/|$)/.test(file)
      || /(?:\.env|\.ini|\.p12|\.pem|\.key)$/i.test(file)) {
    problems.push('Unsafe WEB source path in FTP manifest: ' + String(file));
    continue;
  }
  const absolute = source(file);
  if (!fs.existsSync(absolute) || !fs.statSync(absolute).isFile() ||
      fs.lstatSync(absolute).isSymbolicLink() ||
      !fs.realpathSync(absolute).startsWith(path.join(root, 'web') + path.sep)) {
    missingSourceFiles.push(file);
  }
}
if (missingSourceFiles.length) problems.push('Manifest WEB source files missing: ' + missingSourceFiles.length);

for (const route of staged) {
  fail(relativeIsSafe(route.file) && /^pagina(?:_[a-z0-9_]+)?\.php$/.test(route.file),
    'Invalid staged entrypoint path: ' + route.file);
  fail((release.webFiles || []).includes(route.file), 'Staged PHP not packaged: ' + route.file);
  fail(fs.existsSync(source(route.file)),
    'Staged PHP entrypoint absent: ' + route.file);
}
for (const route of pending) {
  if (route.file === reviewedGroupRoute) {
    // Historical 12/10 metadata predates UC-118/091 integration on 27/10.
    // Code is packaged, but this is NOT an E2E or activation approval.
    fail(all.includes(route.file) && fs.existsSync(source(route.file)),
      'Integrated GRUP route not packaged: ' + route.file);
    const groupScript = read('web/js1619773569/mostrarDescompteGrup.min.js');
    const groupPage = read('web/pagina_descompte_grup.php');
    for (const source of [
      'ajax/mostrar_pagina_descompte_grup.php',
      'ajax/mosrar_cursos_descompte_grup.php',
      'ajax/mostrar_formulari_dades_contacte.php',
      'ajax/mostrar_formulari_inscripcions_grup.php',
    ]) {
      fail(all.includes(source) && groupScript.includes('/' + source),
        'UC-118 GRUP AJAX dependency not packaged: ' + source);
    }
    fail(all.includes('css1619773569/descompte-grup.min.css') &&
      groupPage.includes('/css1619773569/descompte-grup.min.css'),
      'UC-118 GRUP CSS dependency missing from release');
    fail(all.includes('regal/dompdf/vendor/dompdf/php-font-lib/src/FontLib/Table/Type/prep.php'),
      'Dompdf font table dependency missing from release');
    const groupPost = read('web/ajax/enviaDades_DescompteGrup.php');
    const groupPhp = read('web/DescompteGrup.php');
    fail(groupPost.includes("!== 'POST'") && groupPost.includes('group_enrollment_csrf')
      && groupPost.includes('Uc118Uc091GroupHandoff'),
      'UC-118/091 WEB POST/CSRF/quote handoff missing');
    fail(groupPhp.includes('Uc118GroupCurrentPriceGuard') &&
      groupPhp.includes('obtenirContextComercialUc091'),
      'UC-118/091 frozen group quote absent');
    continue;
  }
  fail(!all.includes(route.file), 'Unapproved transactional PHP packaged: ' + route.file);
  fail(!fs.existsSync(source(route.file)),
    'Unreviewed transactional handler exists: ' + route.file);
}
const markedEntrypoints = staged.map(route => {
  const absolute = source(route.file);
  return {
    php: route.file,
    sha256: fs.existsSync(absolute) ? sha256(absolute) : null,
    sourceOnly: true,
    configuredFlagState: 'NOT_INSPECTED_EXPECT_OFF_IN_DEV',
    phpMysqlBrowserEvidence: 'PENDING'
  };
}).sort((a,b) => a.php.localeCompare(b.php));
const result = {
  scope: 'OFFLINE_STAGING_INVENTORY_ONLY',
  referencePR: 697,
  target: 'web-dev.prisma.cat',
  expectedDatabase: 'web_dev',
  candidates: staged.length,
  unimplementedTransactional: pending.filter(route => route.file !== reviewedGroupRoute).length,
  historicalPendingRouteCount: pending.length,
  reviewedGroupCodeStaged: all.includes(reviewedGroupRoute) ? 1 : 0,
  reviewedGroupCodeStatus: 'INTEGRATED_UC118_UC091_NOT_E2E_OR_ACTIVATION',
  webManifestFiles: all.length,
  missingSourceFiles,
  blockedEntrypoints: expectedBlocked,
  flagRuntimeProof: false,
  browserProof: false,
  phpMyAdminProof: false,
  ftpUploaded: false,
  productionAuthorized: false,
  readyToActivate: false,
  staticInventoryOk: problems.length === 0,
  problems,
  stagedEntrypoints: markedEntrypoints
};
const rendered = JSON.stringify(result, null, 2) + '\n';
const outputFlag = process.argv.slice(2).find(v => v.startsWith('--output='));
if (process.argv.slice(2).some(v => !v.startsWith('--output='))) {
  process.stderr.write('Only --output=<local-json-path> is allowed\n');
  process.exit(2);
}
if (outputFlag) {
  const output = path.resolve(outputFlag.slice('--output='.length));
  if (output.startsWith(path.join(root, 'web') + path.sep) ||
      output.startsWith(path.join(root, 'sif') + path.sep)) {
    process.stderr.write('Refusing to write a report inside a deployable WEB/SIF tree\n');
    process.exit(2);
  }
  fs.mkdirSync(path.dirname(output), {recursive:true});
  fs.writeFileSync(output, rendered);
} else {
  process.stdout.write(rendered);
}
process.exitCode = problems.length ? 1 : 0;
