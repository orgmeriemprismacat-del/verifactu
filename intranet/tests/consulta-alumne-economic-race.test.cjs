'use strict';
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');
const path = require('node:path');
const js = fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne-economica-sif.js'),'utf8');
const handlers = new Map(), pending = [], rendered = [];
let id = 'info-academic-42';
const doc = {addEventListener() {}};
function $(selector) {
    const node = {
        on(event, fn) { handlers.set(event, fn); return this; },
        each(fn) { if (id) fn.call({id}); return this; },
        attr() { return this; },
        addClass() { return this; },
        text(value) { this.value = value; return this; },
        append(child) { if (selector === '#resultats-cerca') rendered.push(child.value); return this; },
        remove() { return this; }
    };
    return node;
}
$.ajax = options => {
    const request = {
        options, readyState:1, aborted:false,
        done(fn) { this.success = fn; return this; },
        fail(fn) { this.failure = fn; return this; },
        abort() { this.aborted = true; this.failure({},'abort'); }
    };
    pending.push(request);
    return request;
};
vm.runInNewContext(js, {window: {location:{origin:'https://intranet-dev.prisma.cat'},jQuery:$}, document:doc});
handlers.get('prisma:alumne:loaded')();
assert.equal(JSON.parse(pending[0].options.data).id_insc,42);
id = 'info-academic-43';
handlers.get('prisma:alumne:invalidated')();
assert.equal(pending[0].aborted,true);
handlers.get('prisma:alumne:loaded')();
assert.equal(JSON.parse(pending[1].options.data).id_insc,43);
const before = rendered.length;
pending[0].success({ok:false});
pending[0].failure({status:403});
assert.equal(rendered.length,before,'obsolete success and failure cannot write a new student view');
pending[1].success({ok:true,read_only:true,person:{anchor_enrollment_id:42}});
assert.match(rendered.at(-1),/No s’ha pogut/,'different anchor must fail closed');
id = 'invalid';
handlers.get('prisma:alumne:loaded')();
assert.equal(pending.length,2,'no request for malformed anchor');
assert.match(rendered.at(-1),/ancoratge/);
console.log('Consulta alumne economic race: PASS');
