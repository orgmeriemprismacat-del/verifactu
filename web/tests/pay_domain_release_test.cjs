// Optional DEV package integrity and fail-closed checks for an incomplete runtime.
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const crypto = require('node:crypto');
const assert = require('node:assert/strict');
const {spawnSync, execFileSync} = require('node:child_process');
const root = path.resolve(__dirname,'../..');
const php = process.env.PHP_BINARY || 'php';
const temp = fs.mkdtempSync(path.join(os.tmpdir(),'prisma-pay-release-'));
try {
const output = path.join(temp,'overlay');
execFileSync(process.execPath,[path.join(root,'sif/scripts/build-pay-dev-overlay.cjs'),output],{stdio:'pipe',windowsHide:true});
const manifest = JSON.parse(fs.readFileSync(path.join(output,'manifest.json'),'utf8'));
assert.equal(manifest.environment,'development');
assert.match(manifest.sourceCommit,/^[a-f0-9]{40}$/);
assert.deepEqual(manifest.hosts,['pay-dev.prisma.cat','web-dev.prisma.cat']);
assert.equal(manifest.readyToActivate,false);
assert.equal(manifest.codeDependenciesComplete,false);
for(const file of manifest.files) {
    assert.match(file.source,/^(web|sif)\//);
    assert.doesNotMatch(file.source,/(?:^|\/)(?:codi-drive|original|tests|private)\//);
    if (file.source.includes('/database/')) assert.match(file.source,/^sif\/database\/migrations\/\d{4}_\d{2}_\d{2}_\d+_[A-Za-z0-9_]+\.sql$/);
    const src = fs.readFileSync(path.join(root,file.source));
    const target = fs.readFileSync(path.join(output,file.destination));
    assert.ok(src.equals(target),file.destination);
    assert.equal(crypto.createHash('sha256').update(target).digest('hex'),file.sha256);
}
assert.ok(fs.existsSync(path.join(output,'pay-dev/htdocs/public/.htaccess')));
assert.ok(fs.existsSync(path.join(output,'pay-dev/htdocs/private/checkout-release/inc/PrismaPayUrls.php')));

// UC-015: no false-positive success from the PHP dependency inventory alone.
// The release must physically contain every gp2 runtime helper on both WEB-DEV
// and private PAY-DEV, never inside PAY's public DocumentRoot.
for (const name of [
    'GroupedPaymentAccessToken.php',
    'GroupedPaymentLegacyCompatibility.php',
    'GroupedPaymentTokenPolicy.php',
]) {
    for (const dest of [
        'pay-dev/htdocs/private/checkout-release/inc/' + name,
        'web-dev/htdocs/inc/' + name,
    ]) {
        assert.ok(fs.existsSync(path.join(output,dest)), 'gp2 not packaged: ' + dest);
        assert.ok(manifest.files.some(file => file.source === 'web/inc/' + name && file.destination === dest),
            'gp2 missing hash manifest entry: ' + dest);
    }
    assert.ok(!fs.existsSync(path.join(output,'pay-dev/htdocs/public/inc/' + name)),
        'gp2 must never be public in PAY');
}

assert.ok(!fs.existsSync(path.join(output,'pay-dev/htdocs/private/config/runtime-secrets.ini')));
// Run the DELIVERED preflight, so missing dependencies in the package cannot
// accidentally be satisfied by this checkout's sif/ directory.
const preflight = (runtime,callback='https://pay-dev.prisma.cat/api/redsys/callback.php') => {
    const result = spawnSync(php,[path.join(output,'pay-dev/htdocs/scripts/preflight-pay-domain.php')],{
        encoding:'utf8',windowsHide:true,env:{...process.env,SIF_ENV:'development',SIF_PAY_WEB_ROOT:runtime,
            SIF_REDSYS_EXPECTED_PAY_HOST:'pay-dev.prisma.cat',
            SIF_REDSYS_RETURN_BASE_URL:'https://pay-dev.prisma.cat',
            SIF_REDSYS_CALLBACK_URL:callback,SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')}
    });
    if (result.error) throw result.error;
    return {code:result.status,...JSON.parse(result.stdout)};
};
const partial = preflight(path.join(output,'pay-dev/htdocs/private/checkout-release'));
assert.equal(partial.code,0);assert.equal(partial.ok,true);
assert.equal(partial.checks.entrypoints_present,true);
assert.equal(partial.checks.pay_host_matches_environment,true);
assert.equal(partial.checks.redsys_return_origin_matches_environment,true);
assert.equal(partial.checks.redsys_callback_origin_matches_environment,true);
assert.deepEqual(partial.missing_runtime_dependencies,[]);
assert.equal(partial.checks.literal_php_includes_resolved,true);
assert.equal(partial.checks.dynamic_php_includes_resolved,true);
assert.equal(partial.checks.release_manifest_integrity,true);
// The delivered frontend must pass its independent security gate.
assert.equal(partial.checks.frontend_scripts_approved,true);
const runtime = path.join(temp,'complete-file-fixture');
fs.cpSync(path.join(output,'pay-dev/htdocs/private/checkout-release'),runtime,{recursive:true});
fs.writeFileSync(path.join(runtime,'ConnexioBBDD_PreparedStatment.php'),'<?php // synthetic file-presence fixture');
const stubs = preflight(runtime);
assert.equal(stubs.checks.minimum_runtime_dependencies_present,true);
assert.equal(stubs.code,1);
assert.equal(stubs.checks.release_manifest_integrity,false);
assert.equal(preflight(runtime,'https://pay.prisma.cat/api/redsys/callback.php').code,1);
fs.unlinkSync(path.join(runtime,'ConnexioBBDD_PreparedStatment.php'));
assert.equal(preflight(runtime).code,1);
const checkedOutput = path.join(temp,'require-complete');
const checked = spawnSync(process.execPath,[path.join(root,'sif/scripts/build-pay-dev-overlay.cjs'),checkedOutput,'--require-complete'],
    {encoding:'utf8',windowsHide:true,env:{...process.env,PHP_BINARY:php}});
assert.equal(checked.status,0);
const report = JSON.parse(fs.readFileSync(path.join(checkedOutput,'dependency-report.json'),'utf8'));
assert.equal(report.code_dependencies_complete,true);
assert.deepEqual(report.missing_required_files,[]);
console.log(`PAY release: ${manifest.files.length} file hashes, DEV-only destinations and incomplete-runtime rejection PASS`);
} finally {
    fs.rmSync(temp, {recursive:true, force:true});
}
