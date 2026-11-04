#!/usr/bin/env node
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const {spawnSync} = require('node:child_process');

const script = path.resolve(__dirname, '../app/scripts/contacte-smtp-qa-probe.php');
const source = fs.readFileSync(script, 'utf8');
assert.match(source, /PHP_SAPI !== 'cli'/);
assert.match(source, /\['--check', '--send-qa'\]/);
assert.match(source, /WEB_CONTACT_FORM_ENABLED/);
assert.match(source, /WEB_DEV_SMTP_MODE'\) === 'redirect'/);
assert.match(source, /WEB_DEV_SMTP_TEST_RECIPIENT/);
assert.match(source, /WebDatabaseConfig::read\(\)/);
assert.match(source, /PublicContactSmtpCredentials::read\(\$db\)/);
assert.match(source, /PublicContactSubmission::dispatch\(\$data\)/);
assert.match(source, /fopen\(\$marker, 'x'\)/);
assert.match(source, /contacte_smtp_qa_probe_result\.json/);
assert.doesNotMatch(source, /mb_send_mail\(|\bmail\(/);
assert.doesNotMatch(source, /\bputenv\('WEB_DEV_SMTP_MODE/);
// Never launch the actual probe from an integration checkout on the DEV host.
// The negative runtime test is valid only outside the WEB-DEV physical tree.
if (!script.replaceAll('\\', '/').includes('/web-dev.prisma.cat/')) {
for (const arg of ['--check', '--send-qa']) {
    const run = spawnSync('php', [script, arg], {encoding:'utf8', timeout:6000});
    assert.equal(run.status, 1, 'non WEB-DEV physical root must fail closed');
    const result = JSON.parse(run.stdout);
    assert.equal(result.send_attempted, false);
    assert.equal(result.code, 'PRIVATE_OUTPUT_UNAVAILABLE');
    assert.equal(result.status, 'NOT_READY_NO_SEND');
}
}
console.log('Contacte QA CLI safety PASS (wrong-root denial; no DB/SMTP)');
