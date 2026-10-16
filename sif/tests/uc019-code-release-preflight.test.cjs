'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const {inspect, coreSif, coreWeb, secretarySif} = require('../scripts/preflight-uc019-code-release.cjs');

const root = fs.mkdtempSync(path.join(os.tmpdir(), 'uc019-release-test-'));
let passed = 0;
const check = (value, msg) => { assert.ok(value, msg); ++passed; };
const write = (relative, value = '') => {
    const target = path.join(root, relative);
    fs.mkdirSync(path.dirname(target), {recursive:true});
    fs.writeFileSync(target, value);
};
const manifest = {sifFiles: coreSif.slice(), webFiles: coreWeb.slice(), webRuntimeFiles: []};
const setManifest = () => write('sif/config/pay-domain-deployment.json', JSON.stringify(manifest));
try {
    for (const item of coreSif) write('sif/' + item, '<?php');
    for (const item of coreWeb) write('web/' + item, '<?php');
    setManifest();

    let result = inspect(root);
    check(result.core_ready === true, 'all core files are packaged');
    check(result.operational_go === false, 'never claim operational GO');
    check(result.checked === coreSif.length + coreWeb.length + secretarySif.length, 'complete manifest checklist');
    check(result.required_failures.length === 0, 'no false missing when complete');
    check(result.entries.every(row => row.group !== 'core' || row.status === 'READY_IN_SOURCE'), 'core ready per path');
    check(result.entries.filter(row => row.group === 'secretary_staged').every(row => row.status === 'NOT_IN_MAIN'), 'staged source distinguished');

    manifest.webFiles.splice(manifest.webFiles.indexOf('inc/UsocFinancingTariff.php'), 1);
    setManifest();
    result = inspect(root);
    check(result.core_ready === false, 'missing WEB helper blocks core readiness');
    check(result.required_failures.some(x => x.path === 'web/inc/UsocFinancingTariff.php'
        && x.status === 'MISSING_MANIFEST'), 'specific missing web file');
    let cli = spawnSync(process.execPath, [path.resolve(__dirname, '../scripts/preflight-uc019-code-release.cjs'),
        '--root', root, '--strict'], {encoding:'utf8'});
    check(cli.status === 1, 'strict mode exits one for a missing core file');
    check(JSON.parse(cli.stdout).required_failures.length === 1, 'strict output remains actionable JSON');

    fs.unlinkSync(path.join(root, 'sif', coreSif[0]));
    result = inspect(root);
    check(result.required_failures.some(x => x.path === 'sif/' + coreSif[0]
        && x.status === 'MISSING_SOURCE'), 'source not found distinguished from unpackaged');

    write('sif/' + secretarySif[0], '<?php');
    result = inspect(root);
    check(result.staged_unpacked.some(x => x.path === 'sif/' + secretarySif[0]), 'staged code lacking manifest reported');
    check(result.secretary_ready === false, 'secretary status never inferred when optional');
    const strict = inspect(root, true);
    check(strict.required_failures.filter(x => x.group === 'secretary_staged').length === secretarySif.length,
        'requiring secretary includes all eight named runtime dependencies');

    manifest.sifFiles = 'not an array';
    setManifest();
    assert.throws(() => inspect(root), /Invalid PAY\/WEB release manifest/); ++passed;
    cli = spawnSync(process.execPath, [path.resolve(__dirname, '../scripts/preflight-uc019-code-release.cjs'),
        '--root', root, '--strict'], {encoding:'utf8'});
    check(cli.status === 2 && cli.stderr.includes('UC019_RELEASE_PREFLIGHT_FAILED'), 'malformed manifest rejected');
    console.log('UC019 release preflight: ' + passed + ' PASS / 0 FAIL');
} finally {
    fs.rmSync(root, {recursive:true, force:true});
}
