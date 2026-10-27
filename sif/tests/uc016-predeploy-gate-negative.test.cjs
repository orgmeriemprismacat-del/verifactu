'use strict';

// Negative-only checks for the UC-016 local gate. No network or real deploy.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const source = path.join(root, 'sif/scripts/uc016-predeploy-gate.cjs');

function call(cmd, args, cwd, env = process.env) {
    const r = spawnSync(cmd, args, {cwd, env, encoding:'utf8', timeout:20000, windowsHide:true});
    if (r.error) throw r.error;
    return r;
}
function fixture(initGit, extra = null, env = {}) {
    const base = fs.mkdtempSync(path.join(os.tmpdir(),'uc016-gate-negative-'));
    try {
        fs.mkdirSync(path.join(base,'sif/scripts'), {recursive:true});
        fs.copyFileSync(source,path.join(base,'sif/scripts/uc016-predeploy-gate.cjs'));
        if (initGit) {
            assert.equal(call('git',['init','--quiet'],base).status,0);
            assert.equal(call('git',['add','.'],base).status,0);
            assert.equal(call('git',['-c','user.email=fixture@example.invalid','-c','user.name=Fixture','commit','--quiet','-m','fixture'],base).status,0);
        }
        if (extra) extra(base);
        const res = call(process.execPath,[path.join(base,'sif/scripts/uc016-predeploy-gate.cjs')],base,{...process.env,...env});
        return {status:res.status,stdout:res.stdout,stderr:res.stderr};
    } finally {fs.rmSync(base,{recursive:true,force:true});}
}
function check(name, fn) {
    fn(); console.log('[PASS] '+name); ++passed;
}
let passed=0;
check('No git checkout is fail-closed before any PHP test or bundle', () => {
    const r=fixture(false);
    assert.equal(r.status,1);
    assert.match(r.stderr,/NO-GO: Preflight failed/);
    assert.doesNotMatch(r.stdout,/Strict PAY overlay/);
});
check('Dirty git checkout cannot generate PAY package', () => {
    const r=fixture(true,base=>fs.writeFileSync(path.join(base,'untracked.txt'),'dirty'));
    assert.equal(r.status,1);
    assert.match(r.stderr,/Checkout has no modified\\/untracked files/);
    assert.doesNotMatch(r.stdout,/Strict PAY overlay/);
});
check('Missing PHP binary is fail-closed', () => {
    const r=fixture(true,null,{PHP_BINARY:path.join(os.tmpdir(),'nonexistent-uc016-php')});
    assert.equal(r.status,1);
    assert.match(r.stderr,/PHP 8.4\\+ with PDO/);
    assert.match(r.stderr,/NO-GO: Preflight failed/);
});
check('Clean incomplete checkout fails syntax gate before builder', () => {
    const r=fixture(true);
    assert.equal(r.status,1);
    assert.match(r.stderr,/Syntax gate failed/);
    assert.doesNotMatch(r.stdout,/Strict PAY overlay/);
});
console.log(`UC-016 negative release gate: ${passed}/4 PASS (no package, no deploy)`);
