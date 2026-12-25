'use strict';
const fs = require('node:fs'), path = require('node:path'), vm = require('node:vm');
const assert = require('node:assert/strict');
const script = fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne-uc111.js'),'utf8');
const handlers = {}, requests = [];
let markup = '';
const document = {};
function $(selector) {
    return {
        is: () => true,
        remove() { if (selector === '#promocio-docent-novell') markup = ''; return this; },
        append(value) { markup += value; return this; },
        html(value) { markup = value; return this; },
        attr: () => 'token',
        off() { return this; },
        on(name, fn) { handlers[name] = fn; return this; }
    };
}
$.ajax = opts => {
    const req = {opts, readyState: 1,
        done(fn) { this.success = fn; return this; }, fail(fn) { this.failure = fn; return this; },
        abort() { this.readyState = 4; this.failure({},'abort'); },
        resolve(result) { this.readyState = 4; this.success(result); },
        reject() { this.readyState = 4; this.failure({},'timeout'); }
    };
    requests.push(req);
    return req;
};
vm.runInNewContext(script, {jQuery:$,document});
handlers['prisma:alumne:loaded.uc111']({},'TEST-A');
assert.match(markup,/Carregant/);
assert.equal(requests[0].opts.timeout,15000);
requests[0].resolve({ok:true, rights:[]});
assert.match(markup,/no té cap dret/);
handlers['prisma:alumne:loaded.uc111']({},'TEST-B');
handlers['prisma:alumne:loaded.uc111']({},'TEST-C');
assert.equal(requests[1].readyState,4);
requests[1].resolve({ok:true,rights:[]});
assert.match(markup,/Carregant/);
requests[2].reject();
assert.match(markup,/no està disponible/);
handlers['prisma:alumne:loaded.uc111']({},'TEST-D');
handlers['prisma:alumne:invalidated.uc111']();
requests[3].resolve({ok:true,rights:[]});
assert.equal(markup,'');
console.log('UC111: valid completion, timeout, cancellation and stale response PASS');
