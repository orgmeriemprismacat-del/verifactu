'use strict';
const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
const assert = require('node:assert/strict');
const script = fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne-uc111.js'),'utf8');
const handlers = {}, requests = [], retries = [];
let markup = '', id = 'info-academic-42';
const document = {};
function $(selector) {
    return {
        length: selector === '#uc042-sif-economic-panel' ? 1 : 0,
        is: () => true,
        each(fn) { if (id) fn.call({id}); return this; },
        remove() { if (selector === '#promocio-docent-novell') markup = ''; return this; },
        append(value) { markup += typeof value === 'string' ? value : String(value.source || ''); return this; },
        insertBefore() { markup += selector; return this; },
        html(value) { markup = value; return this; },
        attr: () => 'token',
        off() { return this; },
        source: selector,
        on(name, fn) { if (name === 'click') retries.push(fn); else handlers[name] = fn; return this; }
    };
}
$.ajax = opts => {
    const req = {opts, readyState: 1,
        done(fn) { this.success = fn; return this; }, fail(fn) { this.failure = fn; return this; },
        abort() { this.readyState = 4; this.failure({},'abort'); },
        resolve(result) { this.readyState = 4; this.success(result); },
        reject(status = 0, responseJSON) { this.readyState = 4; this.failure({status,responseJSON},'timeout'); }
    };
    requests.push(req);
    return req;
};
vm.runInNewContext(script, {jQuery:$,document});
const result = rights => ({ok:true,read_only:true,anchor_enrollment_id:42,rights});
const loaded = dni => handlers['prisma:alumne:loaded.uc111']({},dni);
loaded('TEST-A');
assert.match(markup,/Carregant/);
assert.doesNotMatch(markup,/v12-reader-warning/);
assert.equal(requests[0].opts.timeout,15000);
assert.equal(requests[0].opts.data.id_insc,42);
assert.equal(requests[0].opts.global,false);
requests[0].resolve(result([]));
assert.match(markup,/no té cap dret/);
assert.doesNotMatch(markup,/v12-reader-warning/);
loaded('TEST-B');
loaded('TEST-C');
assert.equal(requests[1].readyState,4);
requests[1].resolve(result([]));
assert.match(markup,/Carregant/);
requests[2].reject();
assert.match(markup,/no està disponible/);
assert.match(markup,/Torna a consultar/);
retries.at(-1)();
assert.equal(requests[3].opts.data.dni,'TEST-C');
requests[3].resolve({ok:true,read_only:true,anchor_enrollment_id:42});
assert.match(markup,/acreditar/);
assert.doesNotMatch(markup,/no té cap dret/);
retries.at(-1)();
requests[4].resolve(result([{origin:{},applications:{}}]));
assert.match(markup,/acreditar/);
retries.at(-1)();
requests[5].resolve(result([{origin:{},applications:[],original_amount:null,applied_amount:'0.00',reserved_amount:false,available_amount:[]}]));
assert.match(markup,/Historial d’ús/);
assert.match(markup,/0,00/);
assert.equal((markup.match(/0,00/g)||[]).length,1);
assert.doesNotMatch(markup,/JASOM/);
loaded('TEST-D');
requests[6].resolve({...result([]),anchor_enrollment_id:41});
assert.match(markup,/acreditar/);
const staleRetry=retries.at(-1);
handlers['prisma:alumne:invalidated.uc111']();
staleRetry();
assert.equal(requests.length,7);
assert.equal(markup,'');
id = 'invalid';
loaded('TEST-E');
assert.match(markup,/ancoratge/);
assert.equal(requests.length,7);
id = 'info-academic-42';
loaded('TEST-F');
requests[7].reject(403,{error:'SIF_ROLE_DENIED',reference:'0123456789abcdef'});
assert.match(markup,/permís de lectura de Consulta alumne/);
assert.match(markup,/0123456789abcdef/);
loaded('TEST-G');
requests[8].reject(502,{reference:'<unsafe>'});
assert.doesNotMatch(markup,/unsafe/);
assert.match(markup,/Torna a consultar/);
assert.match(markup,/v12-reader-warning/);
loaded('TEST-H');
requests[9].reject(401,{reference:'0123456789abcdef'});
assert.match(markup,/comprova la sessió/);
assert.doesNotMatch(markup,/Torna a consultar/);
loaded('TEST-I');
requests[10].reject(503,{error:'FEATURE_NOT_READY'});
assert.match(markup,/no està habilitada/);
assert.doesNotMatch(markup,/Torna a consultar/);
loaded('TEST-J');
requests[11].reject(404);
assert.match(markup,/validar la sol·licitud/);
assert.doesNotMatch(markup,/Torna a consultar/);
console.log('UC111: anchored response, malformed payloads, null amounts, retry, timeout and stale response PASS');
