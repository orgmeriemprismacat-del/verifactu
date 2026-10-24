'use strict';
// UC106 public entrypoint security: exact source contracts (Node, no database).
// Run: node intranet-alumne/tests/uc106_portal_entrypoint_private_root_contract_test.cjs
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

const repo = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(repo, p), 'utf8');
const names = [
  'intranet-alumne/pagaments-cursos.php',
  'intranet-alumne/ajax/cursos/obtenirUrlPagament.php',
  'intranet-alumne/ajax/cursos/contextPagament.php',
];
let pass = 0;
function check(v, label) { assert.ok(v, label); ++pass; }

for (const name of names) {
  const source = read(name);
  const tryAt = source.indexOf('try {');
  const helperAt = source.indexOf("require_once $sessionHelper;");
  const methodAt = source.indexOf("($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET'");
  const rootAt = source.indexOf('$portalRoot = realpath(');
  const privateAt = source.indexOf('str_starts_with($codeRoot, $portalRoot') >= 0
    ? source.indexOf('str_starts_with($codeRoot, $portalRoot')
    : source.indexOf('str_starts_with($root, $portalRoot');
  const firstRealPrivateInclude = name.endsWith('contextPagament.php')
    ? source.indexOf("require_once $payUrlsTarget;")
    : source.indexOf("require_once $privateFiles['inc/Uc106VerifiedCampusAccess.php'];");
  const hostRootAt = source.indexOf("$_SERVER['DOCUMENT_ROOT']");
  check(tryAt > 0 && methodAt > tryAt && helperAt > methodAt,
    name + ': non-GET refused before loading Moodle PHP');
  check(source.includes('!is_file($sessionHelper) || !is_readable($sessionHelper)'),
    name + ': missing Moodle bootstrap is an explicit error');
  check(source.includes("throw new RuntimeException('COURSE_ACCESS_UNAVAILABLE', 503)"),
    name + ': missing dependency is an opaque 503');
  check(rootAt > helperAt && privateAt > rootAt && firstRealPrivateInclude > privateAt,
    name + ': the portal public-root boundary is checked before private PHP load');
  check(hostRootAt > helperAt && hostRootAt < firstRealPrivateInclude
    && source.includes("rtrim($publicRoot, '/') . '/'"),
    name + ': host DocumentRoot includes sibling public directories');
  check(firstRealPrivateInclude > 0
    && (name.endsWith('contextPagament.php')
      ? source.includes("$payUrlsTarget = realpath(")
      : source.includes("$privateFiles[$dependency] = $target;")),
    name + ': PHP include reuses the already validated realpath');
  check(source.includes('$root === $portalRoot') ||
    source.includes('$codeRoot === $portalRoot'),
    name + ': direct DocumentRoot as private root is denied');
  check(source.includes('str_starts_with($root, $portalRoot') ||
    source.includes('str_starts_with($codeRoot, $portalRoot'),
    name + ': descendants/symlinks resolving into public root are denied');
  check(source.includes('catch (Throwable $error)') &&
    source.includes('http_response_code(') && !source.includes('echo $error->getMessage()'),
    name + ': errors never expose internal exception details');
  check(!source.slice(0, tryAt).includes('require_once'),
    name + ': no PHP include outside try/catch');
  if (name.includes('/ajax/')) {
    const fetchAt = source.indexOf("$_SERVER['HTTP_SEC_FETCH_SITE']");
    check(fetchAt > methodAt && fetchAt < helperAt,
      name + ': cross-site request denied before Moodle');
  }
}
const fixture = read('intranet-alumne/tests/uc106_portal_entrypoint_boundary_test.py');
check(fixture.includes('missing Moodle helper denied') &&
      fixture.includes('broken Moodle helper denied'),
  'real PHP fixture includes missing and broken Moodle bootstrap scenarios');
check(fixture.includes('rejects public/missing private root') &&
      fixture.includes('cross-site before bootstrap'),
  'real PHP fixture includes symlink/private-root/cross-site scenarios');
const sql = read('web/database/diagnostics/UC106_LEGACY_ACCOUNT_COLLISIONS_READ_ONLY.sql');
const statements = sql.split('\n').filter(line => !/^\s*--/.test(line)).join('\n')
  .split(';').map(s => s.trim()).filter(Boolean);
check(statements.length === 3, 'exactly three aggregate-only legacy collision checks');
check(statements.every(s => /^SELECT\b/i.test(s)),
  'every legacy diagnostic query is SELECT-only');
check(!/\b(?:UPDATE|DELETE|INSERT|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i
      .test(statements.join(' ')),
  'no mutating operation, migration, or account backfill in diagnostics');
check(sql.includes('COUNT(DISTINCT BINARY DNI) > 1'),
  'ambiguous document-derived owner groups counted, not silently merged');
check(sql.includes('HAVING COUNT(*) > 1'),
  'duplicated IDPAG group counts included');
check(!/\bJOIN\s+mdl_/i.test(sql) && !sql.includes('INSERT INTO uc106_campus_enrollment_binding'),
  'no WEB-to-Moodle join or automatic VERIFIED insert');
console.log('UC106 portal + legacy aggregate diagnostics: ' + pass + ' PASS / 0 FAIL');
