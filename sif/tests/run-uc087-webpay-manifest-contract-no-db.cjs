'use strict';

// Release inventory contract only; no PHP/DB/network/FTP/checkout activation.
// Fiscal dependencies came from #1160/#1166. Academic dependencies belong to
// #1307; packaging must include both, without changing checkout activation.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const academic = Object.freeze([
  'inc/GroupEnrollmentConfirmation.php',
  'inc/Uc087EnrollmentDocumentInput.php',
  'inc/Uc087EnrollmentSchemaGuard.php',
  'inc/Uc087GroupStudentDocument.php',
  'inc/Uc087LegacyStudentAccount.php',
  'inc/Uc087StudentDocument.php',
]);
const required = Object.freeze([
  'inc/FiscalRecipientIdentification.php',
  'inc/uc087/AeatRecipientCountryCatalog.php',
  'inc/uc087/FiscalRecipientIdentificationBoundary.php',
  'inc/uc087/SifException.php',
  ...academic,
]);

function validate(manifest, deps, { requireSources = false, sourceRoot = root } = {}) {
  for (const section of ['sifFiles', 'webFiles', 'webRuntimeFiles']) {
    assert.ok(Array.isArray(manifest[section]), 'Missing manifest section: ' + section);
    assert.equal(new Set(manifest[section]).size, manifest[section].length,
      'Duplicate entries in ' + section);
  }
  assert.ok(Array.isArray(deps), 'Missing PAY dependency inventory');
  assert.equal(new Set(deps).size, deps.length, 'Duplicate PAY dependencies');
  // Both WEB groups copy to the same WEB and PAY-private targets; repeating
  // a file would fail the real builder at "Duplicate release destination".
  const collisions = manifest.webFiles.filter(v => manifest.webRuntimeFiles.includes(v));
  assert.deepEqual(collisions, [], 'Duplicate WEB release destinations');
  const absentSources = [];
  for (const rel of required) {
    assert.ok(manifest.webRuntimeFiles.includes(rel), 'Missing WEB runtime: ' + rel);
    assert.ok(!manifest.webFiles.includes(rel), 'Duplicate public WEB declaration: ' + rel);
    assert.ok(deps.includes(rel), 'Missing required PAY include dependency: ' + rel);
    const full = path.join(sourceRoot, 'web', rel);
    let stat;
    try { stat = fs.lstatSync(full); } catch (_) { stat = null; }
    if (!stat || !stat.isFile() || stat.isSymbolicLink()) absentSources.push(rel);
  }
  if (requireSources) assert.deepEqual(absentSources, [], 'Missing reviewed WEB sources');
  // Read only the audited helpers, never evaluate PHP or build a package.
  // Their literal __DIR__ includes must name a regular, declared WEB/PAY
  // source too. This catches a newly added transitive dependency, not only
  // regressions in today's fixed list of helper names.
  let academicIncludeEdges = 0;
  if (requireSources) {
    const webRoot = path.resolve(sourceRoot, 'web');
    const include = /\b(?:require|include)(?:_once)?\s*(?:\(\s*)?__DIR__\s*\.\s*(['"])([^'"\r\n]+\.php)\1\s*\)?\s*;/g;
    for (const rel of academic) {
      const source = fs.readFileSync(path.join(webRoot, rel), 'utf8');
      for (const match of source.matchAll(include)) {
        // PHP concatenates __DIR__ with '/file.php'; a leading slash here is
        // relative to that directory, not a filesystem-root absolute path.
        assert.ok(match[2].startsWith('/'), 'Unsupported academic include path: ' + rel);
        const full = path.resolve(webRoot, path.dirname(rel), '.' + match[2]);
        assert.ok(full.startsWith(webRoot + path.sep), 'Academic include escapes WEB: ' + rel);
        const target = path.relative(webRoot, full).split(path.sep).join('/');
        assert.ok(manifest.webRuntimeFiles.includes(target), 'Undeclared academic WEB include: ' + target);
        assert.ok(!manifest.webFiles.includes(target), 'Duplicate academic public WEB declaration: ' + target);
        assert.ok(deps.includes(target), 'Missing academic PAY include dependency: ' + target);
        const stat = fs.lstatSync(full);
        assert.ok(stat.isFile() && !stat.isSymbolicLink(), 'Unsafe academic include source: ' + target);
        academicIncludeEdges++;
      }
    }
  }
  return {
    required_declarations: required.length,
    sources_present: absentSources.length === 0,
    absent_sources: absentSources,
    academic_include_edges: academicIncludeEdges,
    package_built: false,
    deployment_authorized: false,
  };
}

function throws(fn) {
  try { fn(); } catch (_) { return true; }
  return false;
}

function selfTest() {
  const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc087-manifest-'));
  const base = { sifFiles: [], webFiles: ['inc/PrismaPayUrls.php'],
    webRuntimeFiles: [...required] };
  const deps = [...required];
  const checks = [];
  const yes = (name, ok) => checks.push({ name, pass: Boolean(ok) });
  try {
    yes('all fiscal/academic declarations are accepted, source absence is visible',
      !validate(base, deps, { sourceRoot: temp }).sources_present);
    yes('missing WEB runtime is rejected',
      throws(() => validate({ ...base, webRuntimeFiles: required.slice(1) }, deps)));
    yes('missing PAY dependency inventory entry is rejected',
      throws(() => validate(base, deps.slice(1))));
    yes('duplicate WEB destination is rejected',
      throws(() => validate({ ...base,
        webFiles: [...base.webFiles, required[0]] }, deps)));
    yes('pre-existing PrismaPayUrls double placement is rejected',
      throws(() => validate({ ...base,
        webRuntimeFiles: [...required, 'inc/PrismaPayUrls.php'] }, deps)));
    yes('duplicated dependency is rejected',
      throws(() => validate(base, [...deps, required[0]])));
    yes('missing source closes strict package gate',
      throws(() => validate(base, deps, { sourceRoot: temp, requireSources: true })));
    for (const rel of required) {
      const dest = path.join(temp, 'web', rel);
      fs.mkdirSync(path.dirname(dest), { recursive: true });
      fs.writeFileSync(dest, '<?php // synthetic fixture only\n');
    }
    yes('strict gate accepts all declared files in a synthetic checkout',
      validate(base, deps, { sourceRoot: temp, requireSources: true }).sources_present);
    for (const rel of academic) {
      yes('missing academic declaration is rejected: ' + rel,
        throws(() => validate({ ...base,
          webRuntimeFiles: required.filter(file => file !== rel) }, deps)));
      yes('missing academic PAY dependency is rejected: ' + rel,
        throws(() => validate(base, deps.filter(file => file !== rel))));
      const source = path.join(temp, 'web', rel);
      const contents = fs.readFileSync(source);
      fs.unlinkSync(source);
      yes('missing academic source is rejected: ' + rel,
        throws(() => validate(base, deps, { sourceRoot: temp, requireSources: true })));
      fs.writeFileSync(source, contents);
    }
    const helper = path.join(temp, 'web', academic[0]);
    fs.writeFileSync(helper, "<?php require_once __DIR__ . '/Uc087StudentDocument.php';\n");
    yes('strict gate accepts an existing declared academic include edge',
      validate(base, deps, { sourceRoot: temp, requireSources: true }).academic_include_edges === 1);
    fs.writeFileSync(helper, "<?php require_once __DIR__ . '/Uc087FutureDependency.php';\n");
    yes('new undeclared transitive helper is rejected',
      throws(() => validate(base, deps, { sourceRoot: temp, requireSources: true })));
    const future = 'inc/Uc087FutureDependency.php';
    const extended = { ...base, webRuntimeFiles: [...required, future] };
    const extendedDeps = [...deps, future];
    yes('declared but absent transitive source is rejected',
      throws(() => validate(extended, extendedDeps, { sourceRoot: temp, requireSources: true })));
    const futureSource = path.join(temp, 'web', future);
    fs.writeFileSync(futureSource, '<?php // synthetic transitive source\n');
    yes('declared regular transitive source is accepted',
      validate(extended, extendedDeps, { sourceRoot: temp, requireSources: true }).academic_include_edges === 1);
    fs.unlinkSync(futureSource);
    fs.symlinkSync('./Uc087StudentDocument.php', futureSource);
    yes('declared transitive symlink is rejected',
      throws(() => validate(extended, extendedDeps, { sourceRoot: temp, requireSources: true })));
    fs.writeFileSync(helper, "<?php require_once __DIR__ . '/../../outside.php';\n");
    yes('academic include cannot escape the WEB source tree',
      throws(() => validate(base, deps, { sourceRoot: temp, requireSources: true })));
  } finally {
    fs.rmSync(temp, { recursive: true, force: true });
  }
  for (const check of checks) {
    process.stdout.write((check.pass ? 'PASS ' : 'FAIL ') + check.name + '\n');
  }
  const failed = checks.filter(x => !x.pass);
  process.stdout.write('UC087 WEB/PAY manifest contract: '
    + (checks.length - failed.length) + '/' + checks.length + ' PASS (synthetic)\n');
  if (failed.length) process.exitCode = 1;
}

const args = process.argv.slice(2);
if (args.length === 1 && args[0] === '--self-test') {
  selfTest();
} else if (args.length === 0 || (args.length === 1 && args[0] === '--require-sources')) {
  const manifest = JSON.parse(fs.readFileSync(
    path.join(root, 'sif/config/pay-domain-deployment.json'), 'utf8'));
  const deps = JSON.parse(fs.readFileSync(
    path.join(root, 'sif/config/pay-web-dependencies.json'), 'utf8'));
  try {
    const result = validate(manifest, deps,
      { requireSources: args[0] === '--require-sources' });
    process.stdout.write(JSON.stringify({
      scope: args[0] === '--require-sources'
        ? 'source_closure_no_deploy' : 'declarations_only_not_release_go',
      ...result,
    }, null, 2) + '\n');
  } catch (error) {
    process.stderr.write('UC087 WEB/PAY manifest NOT READY: ' + error.message + '\n');
    process.exitCode = 1;
  }
} else {
  process.stderr.write('Usage: node ' + path.basename(__filename)
    + ' [--self-test|--require-sources]\n');
  process.exitCode = 2;
}
