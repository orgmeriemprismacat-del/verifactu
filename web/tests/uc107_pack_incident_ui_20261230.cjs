'use strict';
const fs=require('node:fs'),path=require('node:path'),vm=require('node:vm'),assert=require('node:assert/strict');
const root=path.resolve(__dirname,'../..');
for (const f of ['web/public/js1619773569/mostrarInscripcioPack.min.js','sif/private/checkout-release/js1619773569/mostrarInscripcioPack.min.js']) {
    const source=fs.readFileSync(path.join(root,f),'utf8');
    const start=source.indexOf('function packEnrollmentIncident('),end=source.indexOf('function respostaConfirmacioPackValida(',start);
    assert.ok(start>=0&&end>start);
    const ctx=vm.createContext({});
    vm.runInContext(source.slice(start,end),ctx);
    assert.equal(ctx.packEnrollmentIncident({getResponseHeader:()=> '0123456789abcdef'}),' Referència: 0123456789abcdef');
    assert.equal(ctx.packEnrollmentIncident({getResponseHeader:()=> '<img onerror=alert(1)>'}),'');
    assert.equal(ctx.packEnrollmentIncident(null),'');
    assert.ok(source.includes('+ packEnrollmentIncident(xhr)'));
    assert.ok(source.includes('+ packEnrollmentIncident(jqXHRMailing)'));
}
console.log('PASS PACK reference display safely on both copies');
