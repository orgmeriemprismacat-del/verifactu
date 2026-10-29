'use strict';

// Read-only code/migration inventory for the WEB -> PAY/SIF -> INTRANET release.
// It deliberately does NOT execute SQL, inspect a remote DB or authorize rollout.
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '..');
const manifest = require('../sif/config/uc053-runtime-manifest.cjs')
  .extend(require('../sif/config/uc091-runtime-manifest.cjs')
    .extend(require('../sif/config/pay-domain-deployment.json')));
const sifDeclared = new Set(manifest.sifFiles);
const isolatedUc090 = require('../sif/scripts/lib/uc090-release-isolation.cjs')
  .validate(root,manifest.sifFiles);
const selected = process.argv.slice(2);
if (selected.some(flag => !['--summary','--full','--web-pay-only'].includes(flag))
    || selected.includes('--summary') && selected.includes('--full')
    || new Set(selected).size !== selected.length) {
  process.stderr.write('Usage: node scripts/audit-web-pay-sif-migration-catalog.cjs [--summary|--full] [--web-pay-only]\n');
  process.exit(2);
}
const scopes = [
  {name: 'SIF', directory: 'sif/database/migrations', delivery: 'MigrationRunner and PAY manifest'},
  {name: 'WEB', directory: 'web/database/migrations', delivery: 'WEB DBA-reviewed migration plan'},
  {name: 'INTRANET', directory: 'intranet/database/migrations', delivery: 'INTRA DBA-reviewed migration plan'},
];
const obsolete = 'web/database/migrations/2026_10_17_uc106_verified_campus_binding.sql';
const notificationAlternatives = [
  'intranet/database/migrations/2026_10_11_000003_add_notificacions_and_recipients_dev.sql',
  'intranet/database/migrations/2026_10_11_000003_add_notifications_greenfield.sql',
];
function effectiveSql(sql) {
  return sql.replace(/\/\*[\s\S]*?\*\//g, '')
    .split(/\r?\n/).map(line => line.replace(/--.*$/, '')).join('\n').trim();
}
function inventory(scope) {
  const directory = path.join(root, scope.directory);
  const files = fs.readdirSync(directory).filter(name => name.endsWith('.sql')).sort();
  const source = [];
  const seen = new Set();
  for (const name of files) {
    if (!/^[A-Za-z0-9_.-]+\.sql$/.test(name) || seen.has(name)) {
      throw new Error('INVALID_OR_DUPLICATE_MIGRATION_FILENAME: ' + name);
    }
    seen.add(name);
    const relative = scope.directory + '/' + name;
    const pathname = path.join(root, relative);
    if (!fs.lstatSync(pathname).isFile() || fs.lstatSync(pathname).isSymbolicLink()) {
      throw new Error('NON_REGULAR_MIGRATION: ' + relative);
    }
    const bytes = fs.readFileSync(pathname);
    const active = effectiveSql(bytes.toString('utf8'));
    if (!bytes.length) throw new Error('EMPTY_MIGRATION_FILE: ' + relative);
    if (relative === obsolete && active !== '') {
      throw new Error('OBSOLETE_UC106_SQL_BECAME_EXECUTABLE: ' + relative);
    }
    const isIsolatedUc090 = scope.name === 'SIF' &&
      isolatedUc090.excluded.has('database/migrations/' + name);
    if (scope.name === 'SIF' && !sifDeclared.has('database/migrations/' + name)
        && !isIsolatedUc090) {
      throw new Error('SIF_MIGRATION_UNDECLARED_IN_PAY_RELEASE: ' + name);
    }
    // Duplicated timestamp prefixes are intentional and NOT deduplicated:
    // MigrationRunner's identity is the entire immutable filename.
    source.push({
      path: relative,
      sha256: crypto.createHash('sha256').update(bytes).digest('hex'),
      executable: active !== '',
      classification: isIsolatedUc090 ? 'UC090_ISOLATED_NOT_PART_OF_PAY_RELEASE'
        : relative === obsolete ? 'SUPERSEDED_HISTORICAL_COMMENT_ONLY'
        : notificationAlternatives.includes(relative) ? 'INTRANET_ALTERNATIVE'
        : 'REVIEW_REQUIRED_BEFORE_APPLY',
    });
  }
  return {name: scope.name, delivery: scope.delivery, count: files.length, source};
}
const reports = scopes.filter(scope => !selected.includes('--web-pay-only')
  || scope.name !== 'INTRANET').map(inventory);
const counts = Object.fromEntries(reports.map(x => [x.name, x.count]));
 const output = {
  ok: true,
  counts,
  readOnly: true,
  migrationExecutionAuthorized: false,
  appliedSchemaVerified: false,
  releaseSifManifestCoverage: true,
  isolatedUc090Sql: isolatedUc090.counts.migrationSql,
  shippedSifSql: reports.find(scope=>scope.name==='SIF').source.filter(entry=>
    entry.classification !== 'UC090_ISOLATED_NOT_PART_OF_PAY_RELEASE').length,
  uc090Policy: isolatedUc090.policy,
  obsoleteHistoricalSql: obsolete,
  mutuallyExclusiveIntranetNotifications: notificationAlternatives,
  notes: [
    'SIF SQL files are ordered by full filename; timestamp prefixes may repeat.',
    'UC090 has 26 SHA-pinned SQL migrations in main that are excluded from the WEB/PAY release and cannot be applied by its package.',
    'WEB/INTRANET SQL does not use the SIF MigrationRunner or its ledger.',
    'Intranet notifications incremental DEV and greenfield DDL are alternatives, never one combined batch.',
    'Review physical schemas, hashes and prerequisites before any real database migration.',
  ],
};
if (selected.includes('--full')) output.scopes = reports;
console.log(JSON.stringify(output, null, 2));
