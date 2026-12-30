'use strict';
// Offline release and browser contract only; no PHP HTTP, MySQL or SMTP.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const crypto = require('node:crypto');
const root = path.resolve(__dirname, '../..');
const read = p => fs.readFileSync(path.join(root,p),'utf8');
const manifest = JSON.parse(read('sif/private/checkout-release/release-manifest.json'));
for (const [phpPath, jsPath] of [
    ['web/public/ajax/enviarInscripcioPack.php','web/public/js1619773569/mostrarInscripcioPack.min.js'],
    ['sif/private/checkout-release/ajax/enviarInscripcioPack.php','sif/private/checkout-release/js1619773569/mostrarInscripcioPack.min.js']
]) {
    const php = read(phpPath);
    const preflight = php.indexOf("$uc107PackStage = 'PAYMENT_LINK_PREFLIGHT';");
    const releaseGuard = php.indexOf("throw new RuntimeException('GROUPED_LINK_RELEASE_OUTDATED');",preflight);
    assert.ok(preflight >= 0 && releaseGuard > preflight && releaseGuard < php.indexOf('$uc107Attempted = true;',preflight));
    const marker = php.indexOf("header('X-Prisma-Enrollment-Result: PREFLIGHT_LINK_NOT_CREATED');");
    const match = php.slice(marker-600,marker);
    for(const term of ["$uc107PackStage === 'PAYMENT_LINK_PREFLIGHT'",'!$uc107Attempted',
        '$uc107Batch === null','!$idPagReserved','!$packTransactionStarted',
        '!$packCommitAttempted','!$packEnrollmentCommitted','!$uc107CleanupFailed']) assert.ok(match.includes(term),term);
    assert.ok(php.indexOf("if ($packEnrollmentCommitted && !$uc107Acknowledged)") < marker);
    assert.ok(php.indexOf("else if ($packCommitAttempted && !$packEnrollmentCommitted)") < marker);
    const js = read(jsPath);
    const start = js.indexOf('sendInscr.fail(function(jqXHRMailing');
    const end = js.indexOf('\n\t});', start);
    assert.ok(start >= 0 && end > start);
    const callback = js.slice(start,end+5);
    for (const [status,header,expectRetry] of [
        [503,'PREFLIGHT_LINK_NOT_CREATED',true],[503,null,false],
        [409,'PREFLIGHT_LINK_NOT_CREATED',false],[0,null,false],[500,null,false]
    ]) {
        let captured, restored = false, blocked = false, shown = false;
        const context = {
            sendInscr:{fail:f=>{captured=f}}, inscripcioPackEnviant:true,
            $:()=>({prop:(k,v)=>{if(k==='disabled'&&v===false)restored=true},modal:()=>{}}),
            packEnrollmentIncident:()=>'', mostrarModalError:()=>{shown=true},
            bloquejarReintentPack:()=>{blocked=true}
        };
        vm.runInNewContext(callback,context);
        captured({status,getResponseHeader:()=>header});
        assert.equal(restored,expectRetry);assert.equal(shown,expectRetry);
        assert.equal(blocked,!expectRetry);assert.equal(context.inscripcioPackEnviant,!expectRetry);
    }
    for (const file of [phpPath,jsPath].filter(p=>p.startsWith('sif/private/checkout-release/'))) {
        const rel=file.replace('sif/private/checkout-release/','');
        assert.equal(manifest.files.find(e=>e.path===rel).sha256,
            crypto.createHash('sha256').update(fs.readFileSync(path.join(root,file))).digest('hex'));
    }
}
console.log('PASS PACK mixed-release guard, verified preflight retry, uncertain outcomes remain blocked, mirror checksums');
