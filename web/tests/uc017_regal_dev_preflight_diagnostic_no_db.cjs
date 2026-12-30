'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const root = path.join(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const mirror = 'sif/private/checkout-release/';
const manifest = JSON.parse(read(mirror+'release-manifest.json'));
for (const rel of ['RegalCurs.php','ajax/enviarInscripcioRegal.php']) {
    const web = 'web/'+(rel.startsWith('ajax/')?'public/':'app/')+rel;
    const w=read(web), p=read(mirror+rel);
    for(const s of [w,p]) {
        if(rel==='RegalCurs.php') {
            const start=s.indexOf('// Like CURS/PACK/GRUP');
            const pre=s.slice(start,s.indexOf('// Preserve the original Gestió SMTP profile',start));
            assert.ok(start>0 && start<s.indexOf('INSERT INTO regal ('));
            assert.match(pre,/GIFT_SMTP_DEV_CONFIG_UNAVAILABLE/);
            assert.match(pre,/WEB_DEV_SMTP_TEST_RECIPIENT/);
            assert.ok(pre.includes("['mock','sink','redirect']"));
            assert.match(pre,/FILTER_VALIDATE_EMAIL/);
            assert.doesNotMatch(pre,/putenv\(/);
        } else {
            assert.match(s,/UC017-RESERVATION-20261230-03/);
            assert.match(s,/UC017_GIFT_LINK_SECRET_INVALID/);
            assert.match(s,/GIFT_SMTP_DEV_CONFIG_UNAVAILABLE/);
            assert.match(s,/getSqlState\(/);
            assert.match(s,/in_array\(\$file, \$safeFiles, true\)/);
            // Never disclose the exception message as free text in the log.
            const log=s.slice(s.indexOf("error_log('UC017_GIFT_RESERVATION_FAILURE"),s.indexOf("if ($e instanceof RuntimeException",s.indexOf("error_log('UC017_GIFT_RESERVATION_FAILURE")));
            assert.doesNotMatch(log,/->getMessage\(/);
        }
    }
    const sha=crypto.createHash('sha256').update(fs.readFileSync(path.join(root,mirror+rel))).digest('hex');
    assert.equal(manifest.files.find(f=>f.path===rel).sha256,sha);
}
console.log('REGAL preflight, safe diagnostics and both mirror SHA-256 PASS (source-only)');
