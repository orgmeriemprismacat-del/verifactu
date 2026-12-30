'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const root = path.resolve(__dirname, '../..');
for (const file of ['web/public/js1619773569/mostrarDescompteGrup.min.js',
    'sif/private/checkout-release/js1619773569/mostrarDescompteGrup.min.js']) {
    const source = fs.readFileSync(path.join(root, file), 'utf8');
    const start = source.indexOf('requestPagina5.fail(function');
    const end = source.indexOf('\n\t\t});', start);
    assert.ok(start !== -1 && end > start);
    const code = source.slice(start + 'requestPagina5.fail('.length, end) + '\n}';
    for (const [status, trace, expectedRef] of [[503,'012345abcdef',true],[0,'<img>',false]]) {
        const ctx = vm.createContext({pagina:5,grupResumPendent:false,grupResumErrorPendent:'',
            grupAltaEstat:'IDLE', calls:0, mostrarPagina(){ctx.calls++;},
            mostrarModalError(){throw new Error('unexpected immediate modal')},
            errorFunction(){throw new Error('legacy blank-screen branch')}});
        const handler = vm.runInContext('(' + code + ')', ctx);
        handler({status,getResponseHeader(name){return name==='X-Prisma-Group-Trace'?trace:null;}},'error','');
        assert.equal(ctx.pagina,4);
        assert.equal(ctx.calls,1);
        assert.equal(ctx.grupAltaEstat,'IDLE');
        assert.match(ctx.grupResumErrorPendent,/alumnes incorporats es conserven/);
        assert.equal(ctx.grupResumErrorPendent.includes('Referència:'),expectedRef);
        assert.ok(!ctx.grupResumErrorPendent.includes('<img>'));
    }
}
console.log('PASS group summary 503 and network recovery, both copies');
