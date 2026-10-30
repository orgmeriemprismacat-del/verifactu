#!/usr/bin/env node
'use strict';
/**
 * Build a complete, inspectable WEB/PAY-DEV FTPS release in one offline step.
 * Never opens a database, executes SQL, uploads, sends payments, enables flags
 * or makes network requests. The operator must separately approve deployment.
 *
 * node sif/scripts/package-web-pay-ftps-dev.cjs \
 *   --output=/absolute/path/to/new-release-dir --expect-source-commit=<40-hex> \
 *   [--double-build]
 */
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const crypto = require('node:crypto');
const {spawnSync} = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const script = name => path.join(root, name);
const node = process.execPath;
const python = process.env.PYTHON_BINARY || (process.platform === 'win32' ? 'python' : 'python3');
const php = process.env.PHP_BINARY || 'php';
const error = reason => { throw new Error('FTPS_RELEASE_NO_GO: ' + reason); };

function parseArgs(argv) {
  const seen = new Set();
  const options = {doubleBuild:false, output:null, expected:null};
  for (const item of argv) {
    if (item === '--double-build' && !seen.has('doubleBuild')) {
      options.doubleBuild = true; seen.add('doubleBuild');
    } else if (item.startsWith('--output=') && !seen.has('output')) {
      options.output = path.resolve(item.slice('--output='.length));seen.add('output');
    } else if (item.startsWith('--expect-source-commit=') && !seen.has('expected')) {
      options.expected = item.slice('--expect-source-commit='.length);seen.add('expected');
    } else {
      error('unknown or duplicated option: ' + item);
    }
  }
  if (!options.output || !/^[a-f0-9]{40}$/.test(options.expected || '')) {
    error('require --output=<new-directory> and --expect-source-commit=<lowercase-40-hex>');
  }
  return options;
}

function command(binary, argv, cwd=root, timeout=180000) {
  const result = spawnSync(binary, argv, {
    cwd, encoding:'utf8', windowsHide:true, timeout, maxBuffer: 8*1024*1024,
    env:{...process.env, SIF_ENV:'development'},
  });
  if (result.error || result.status !== 0) {
    const details = [(result.stderr || '').trim(),(result.stdout || '').trim()]
      .filter(Boolean).map(s=>s.slice(-1600)).join(' | ');
    error([path.basename(binary),...argv,'exit='+result.status,details].join(' '));
  }
  return (result.stdout || '').trim();
}
function shaFile(filename) {
  const hash=crypto.createHash('sha256');
  const fd=fs.openSync(filename, 'r');
  const chunk=Buffer.allocUnsafe(1024*1024);
  try {
    for (;;) {
      const read=fs.readSync(fd,chunk,0,chunk.length,null);
      if (!read) break;
      hash.update(chunk.subarray(0,read));
    }
  } finally {fs.closeSync(fd);}
  return hash.digest('hex');
}
function checkLocation(destination) {
  if (fs.existsSync(destination)) error('output already exists; never overwrite: ' + destination);
  const relative=path.relative(root,destination);
  if (relative === '' || relative === '..' || relative.startsWith('..'+path.sep)) return;
  if (!(relative === '.codex-temp' || relative.startsWith('.codex-temp'+path.sep))) {
    error('inside this repository, output must be in ignored .codex-temp/');
  }
}
function runChecks(log) {
  const checks = [
    ['node','sif/tests/uc090-release-inclusion-no-db.cjs'],
    ['node','sif/tests/release-runtime-inventory-no-db.cjs'],
    ['node','scripts/audit-web-pay-sif-migration-catalog.cjs','--full','--web-pay-only'],
    ['node','web/tools/prepare-full-web-staging-audit.cjs'],
    ['node','web/tests/group-personal-data-transport-release-guard.cjs'],
    ['node','web/tests/group-personal-data-transport-release-guard-no-db.cjs'],
    ['php','web/tests/uc118-group-form-transport-no-db.php'],
    ['node','web/tests/web_full_release_route_plan_test.cjs'],
    ['node','web/tests/pay_domain_release_safety_test.cjs'],
    ['node','sif/tests/prepare-web-pay-ftp-transfer-plan-no-db.cjs'],
    ['node','sif/tests/ftps-transfer-plan-policy-no-db.cjs'],
    ['node','sif/tests/verify-web-pay-ftp-bundle-no-db.cjs'],
    ['node','sif/tests/build-web-pay-ftp-atomic-no-db.cjs'],
    ['node','sif/tests/inspect-staged-php-syntax-no-db.cjs'],
    ['node','sif/tests/package-web-pay-ftps-dev-cli-no-db.cjs'],
    ['node','sif/tests/package-web-pay-ftps-dev-orchestrator-no-db.cjs'],
    ['node','sif/tests/pinned-git-sources-no-db.cjs'],
    ['python','sif/tests/verify-web-pay-ftp-zip-no-db.py'],
  ];
  for (const [runtime,file,...args] of checks) {
    const executable = runtime === 'node' ? node : runtime === 'php' ? php : python;
    const stdout=command(executable,[script(file),...args]);
    log.push({runtime,file,exitCode:0,outputTail:stdout.slice(-350)});
  }
  // PHP is not executed as an application here. This verifies only the CLI
  // availability; the real PHP include/syntax inspectors run in the builder.
  command(php,['-r','if (PHP_SAPI !== "cli" || PHP_VERSION_ID < 80200) exit(2);']);
}

function buildOne(folder, archive) {
  command(node,[script('sif/scripts/build-web-pay-ftp.cjs'),folder],root,360000);
  command(node,[script('sif/scripts/verify-web-pay-ftp-bundle.cjs'),folder],root,180000);
  command(python,[script('sif/scripts/create-web-pay-ftp-zip.py'),folder,archive],root,360000);
  command(python,[script('sif/scripts/verify-web-pay-ftp-zip.py'),archive],root,180000);
  const release=JSON.parse(fs.readFileSync(path.join(folder,'manifest.json'),'utf8'));
  if (release.readyToActivate !== false || release.codeDependenciesComplete !== true ||
      release.sourceWorkingTreeModified !== false || release.missingRuntimeDependencies?.length) {
    error('built release has unexpectedly active or incomplete metadata');
  }
  return {manifest:release,archiveSha256:shaFile(archive)};
}

function main() {
  const options = parseArgs(process.argv.slice(2));
  checkLocation(options.output);
  const head=command('git',['rev-parse','HEAD']);
  if (head !== options.expected) error('checkout commit does not match pinned SHA: '+head);
  if (command('git',['status','--porcelain','--untracked-files=all']) !== '') {
    error('working tree has uncommitted/untracked files; a release requires a clean checkout');
  }
  // Keep the entire release (bundle, ZIP, checksum, evidence) hidden until
  // all checks pass. Atomic rename occurs within one filesystem/parent.
  const parent=path.dirname(options.output);
  fs.mkdirSync(parent,{recursive:true});
  const staging=fs.mkdtempSync(path.join(parent,'.'+path.basename(options.output)+'.building-'));
  let published=false;
  try {
    const checks=[];
    runChecks(checks);
    const bundle=path.join(staging,'bundle');
    const archive=path.join(staging,'web-pay-dev.zip');
    const primary=buildOne(bundle,archive);
    if (primary.manifest.sourceCommit !== options.expected) error('bundle was built from unexpected commit');
    const extracted=path.join(staging,'.verify-extracted');
    command(python,[script('sif/scripts/verify-web-pay-ftp-zip.py'),archive,'--extract-to',extracted],root,300000);
    fs.rmSync(extracted,{recursive:true,force:true});
    let secondSha=null;
    if (options.doubleBuild) {
      const folder=path.join(staging,'.repro-build','bundle');
      const repeatZip=path.join(staging,'.repro-build','repro.zip');
      const repeat=buildOne(folder,repeatZip);
      secondSha=repeat.archiveSha256;
      if (secondSha!==primary.archiveSha256) error('independent builds yielded different ZIP hashes');
      fs.rmSync(path.join(staging,'.repro-build'),{recursive:true,force:true});
    }
    if (command('git',['rev-parse','HEAD']) !== options.expected ||
        command('git',['status','--porcelain','--untracked-files=all']) !== '') {
      error('source checkout changed during packaging');
    }
    const proof={
      schemaVersion:1,
      scope:'OFFLINE_FTPS_DEV_ARTIFACT_ONLY',
      sourceCommit:options.expected,
      hosts:['web-dev.prisma.cat','pay-dev.prisma.cat'],
      outputIncludes:['bundle/','web-pay-dev.zip','web-pay-dev.zip.sha256'],
      sha256:primary.archiveSha256,
      doubleBuildVerified:options.doubleBuild,
      independentZipSha256:secondSha,
      tests:checks,
      fileCount:primary.manifest.files.length,
      codeDependenciesComplete:primary.manifest.codeDependenciesComplete,
      deploymentAuthorized:false,
      databaseMigrationAuthorized:false,
      paymentActivationAuthorized:false,
      readyToActivate:false,
      hostingValidated:false,
    };
    fs.writeFileSync(path.join(staging,'build-evidence.json'),
      JSON.stringify(proof,null,2)+'\n',{flag:'wx'});
    if (fs.existsSync(options.output)) error('output appeared during packaging');
    fs.renameSync(staging,options.output);
    published=true;
    process.stdout.write(JSON.stringify({
      ok:true,dir:options.output,sourceCommit:options.expected,
      zipSha256:primary.archiveSha256,tests:checks.length,
      doubleBuildVerified:options.doubleBuild,readyToActivate:false,
      hostingValidated:false,
    },null,2)+'\n');
  } finally {
    if (!published) fs.rmSync(staging,{recursive:true,force:true});
  }
}
try {main();} catch (exception) {
  console.error(exception instanceof Error ? exception.message : String(exception));
  process.exitCode=1;
}
