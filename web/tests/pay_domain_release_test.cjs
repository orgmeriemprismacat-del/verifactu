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
assert.deepEqual(manifest.hosts,['pay-dev.prisma.cat','web-dev.prisma.cat']);
assert.equal(manifest.readyToActivate,false);
for(const file of manifest.files) {
    assert.match(file.source,/^(web|sif)\//);
    assert.doesNotMatch(file.source,/(?:^|\/)(?:codi-drive|original|tests|database|private)\//);
    const src = fs.readFileSync(path.join(root,file.source));
    const target = fs.readFileSync(path.join(output,file.destination));
    assert.ok(src.equals(target),file.destination);
    assert.equal(crypto.createHash('sha256').update(target).digest('hex'),file.sha256);
}
assert.ok(fs.existsSync(path.join(output,'pay-dev/htdocs/public/.htaccess')));
assert.ok(fs.existsSync(path.join(output,'pay-dev/htdocs/private/checkout-release/inc/PrismaPayUrls.php')));
assert.ok(!fs.existsSync(path.join(output,'pay-dev/htdocs/private/config/runtime-secrets.ini')));
const preflight = (runtime,callback='https://pay-dev.prisma.cat/api/redsys/callback.php') => {
    const result = spawnSync(php,[path.join(root,'sif/scripts/preflight-pay-domain.php')],{
        encoding:'utf8',windowsHide:true,env:{...process.env,SIF_ENV:'development',SIF_PAY_WEB_ROOT:runtime,
            SIF_REDSYS_CALLBACK_URL:callback,SIF_RUNTIME_SECRETS_FILE:path.join(temp,'absent.ini')}
    });
    if (result.error) throw result.error;
    return {code:result.status,...JSON.parse(result.stdout)};
};
const partial = preflight(path.join(output,'pay-dev/htdocs/private/checkout-release'));
assert.equal(partial.code,1);assert.equal(partial.ok,false);
assert.equal(partial.checks.entrypoints_present,true);
assert.ok(partial.missing_runtime_dependencies.includes('ConnexioBBDD_PreparedStatment.php'));
// Presence-only positive fixture: these stand-ins are never executed as application code.
const runtime = path.join(temp,'complete-file-fixture');
fs.cpSync(path.join(output,'pay-dev/htdocs/private/checkout-release'),runtime,{recursive:true});
for(const relative of partial.missing_runtime_dependencies) {
    const target = path.join(runtime,relative);fs.mkdirSync(path.dirname(target),{recursive:true});fs.writeFileSync(target,'<?php // synthetic file-presence fixture');
}
assert.equal(preflight(runtime).code,0);
assert.equal(preflight(runtime,'https://pay.prisma.cat/api/redsys/callback.php').code,1);
fs.unlinkSync(path.join(runtime,'ConnexioBBDD_PreparedStatment.php'));
assert.equal(preflight(runtime).code,1);
console.log(`PAY release: ${manifest.files.length} file hashes, DEV-only destinations and incomplete-runtime rejection PASS`);
} finally {
    fs.rmSync(temp, {recursive:true, force:true});
}
