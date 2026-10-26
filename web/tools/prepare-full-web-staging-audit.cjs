#!/usr/bin/env node
'use strict';
// Offline-only WEB-DEV FTP staging preflight. Does not connect to hosting,
// create billing intents, migrate databases, or authorize publication.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');

const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const routes = JSON.parse(read('web/config/full-web-route-dispositions.json'));
const blockers = JSON.parse(read('web/config/full-web-remaining-route-blockers.json'));
const release = JSON.parse(read('sif/config/pay-domain-deployment.json'));
const rewrite = read('web/.htaccess');
const expectedBlocked = [
  'pagina_confirmacio_inscripcio.php',
  'pagina_pagament.php',
  'pagina_efectuar_pagament.php',
  'pagina_descompte_amic.php'
].sort();
// Present in main since 00663c26 (#886), but not in the reviewed transfer
// allowlist. Source presence is not proof of the UC118/UC016 release closure.
const expectedExcluded = ['pagina_descompte_grup.php'];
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
const excluded = (routes.routes || []).filter(route =>
  route.status === 'SOURCE_PRESENT_NOT_PACKAGED');

fail(release.environment === 'development', 'Manifest must target development');
fail(routes.deploymentAuthorized === false && routes.paymentActivationAuthorized === false,
  'Route manifest must not authorize release or payment');
fail(blockers.deploymentAuthorized === false && blockers.mergeAsFullWebAuthorized === false,
  'Blocked route manifest must remain NO-GO');
fail(routes.routes?.length === 29 && new Set(routes.routes.map(r => r.file)).size === 29,
  'Expected 29 distinct route decisions');
fail(staged.length === 24 && pending.length === 4 && excluded.length === 1,
  'Expected 24 staged OFF, 4 missing and 1 source-present excluded route');
fail(staged.length + pending.length + excluded.length === routes.routes.length,
  'Every route must have a recognized disposition');
fail(JSON.stringify(excluded.map(r => r.file).sort()) === JSON.stringify(expectedExcluded),
  'Unexpected source-present release exclusion');
fail(JSON.stringify((blockers.presentButExcluded || []).map(r => r.file).sort()) === JSON.stringify(expectedExcluded),
  'Excluded route status does not match blocker inventory');
fail(JSON.stringify(blocked) === JSON.stringify(expectedBlocked), 'Unexpected blocked route list');
fail(JSON.stringify(pending.map(r => r.file).sort()) === JSON.stringify(expectedBlocked),
  'Blocked route status does not match routing inventory');
fail(new Set(all).size === all.length, 'Duplicate WEB release manifest entry');
fail(all.includes('.htaccess'), 'WEB .htaccess is not included in the release manifest');

const blockedPhpRule = 'RewriteRule ^(?:pagina_confirmacio_inscripcio|pagina_pagament|pagina_efectuar_pagament|pagina_descompte_amic)\\.php(?:/|$) - [R=404,END,NC]';
const blockedLegacyRule = 'RewriteRule ^(?:confirmacio_antic|pagament_antic|efectuarPagament_antic)(?:/|$) - [R=404,END,NC]';
const redirectPosition = rewrite.indexOf('# BEGIN PAY migration');
fail(redirectPosition > 0 && rewrite.indexOf(blockedPhpRule) >= 0 &&
  rewrite.indexOf(blockedPhpRule) < redirectPosition,
  'The four absent PHP handler 404 rules must precede PAY redirects');
// Preserve the separate current-main GRUP direct-request boundary verbatim.
// This is a source contract, not an Apache execution test.
const groupDirectBoundary = String.raw`RewriteCond %{THE_REQUEST} "\\s/+pagina_descompte_grup\\.php(?:[?\\s]|$)" [NC]
RewriteRule ^pagina_descompte_grup\\.php$ - [R=404,END,NC]`;
fail(rewrite.includes(groupDirectBoundary) && rewrite.indexOf(groupDirectBoundary) < redirectPosition,
  'The separate GRUP direct-request boundary must precede PAY redirects');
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
  const absolute = path.join(root, 'web', file);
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
  fail(fs.existsSync(path.join(root, 'web', route.file)),
    'Staged PHP entrypoint absent: ' + route.file);
}
for (const route of pending) {
  fail(!all.includes(route.file), 'Unapproved transactional PHP packaged: ' + route.file);
  fail(!fs.existsSync(path.join(root, 'web', route.file)),
    'Unreviewed transactional handler exists: ' + route.file);
}
for (const route of excluded) {
  fail(!all.includes(route.file), 'Source-only route promoted without owner reconciliation: ' + route.file);
  const absolute = path.join(root, 'web', route.file);
  fail(relativeIsSafe(route.file) && fs.existsSync(absolute) && fs.statSync(absolute).isFile()
    && !fs.lstatSync(absolute).isSymbolicLink()
    && fs.realpathSync(absolute).startsWith(path.join(root, 'web') + path.sep),
    'Source-present exclusion must identify a real canonical file: ' + route.file);
}
const markedEntrypoints = staged.map(route => {
  const absolute = path.join(root, 'web', route.file);
  return {
    php: route.file,
    sha256: fs.existsSync(absolute) ? sha256(absolute) : null,
    sourceOnly: true,
    configuredFlagState: 'NOT_INSPECTED_EXPECT_OFF_IN_DEV',
    phpMysqlBrowserEvidence: 'PENDING'
  };
}).sort((a,b) => a.php.localeCompare(b.php));
const result = {
  schemaVersion: 2,
  scope: 'OFFLINE_STAGING_INVENTORY_ONLY',
  referencePR: 697,
  target: 'web-dev.prisma.cat',
  expectedDatabase: 'web_dev',
  candidates: staged.length,
  unimplementedTransactional: pending.length,
  sourcePresentNotPackaged: excluded.length,
  excludedEntrypoints: excluded.map(route => route.file).sort(),
  trackedRouteDecisions: routes.routes.length,
  fullWebCodeComplete: pending.length === 0 && excluded.length === 0,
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
