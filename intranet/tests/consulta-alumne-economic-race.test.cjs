'use strict';
const fs = require('node:fs'), vm = require('node:vm'), assert = require('node:assert/strict'), path = require('node:path');
const js = fs.readFileSync(path.join(__dirname,'../public/js/alumnes-mostrar-alumne-economica-sif.js'),'utf8');
const handlers = new Map(), pending = [], rendered = [], retries = [], classes = [];
let id = 'info-academic-42';
const doc = {addEventListener() {}};
function $(selector) {
    const node = {
        values: [],
        on(event, fn) { if(event==='click') retries.push(fn); else handlers.set(event, fn); return this; },
        each(fn) { if (id) fn.call({id}); return this; },
        attr() { return this; },
        addClass(value) { classes.push(value); return this; },
        text(value) { this.values.push(String(value)); return this; },
        append(child) {
            if (selector === '#resultats-cerca') rendered.push(child.values.join(' '));
            else this.values.push(...(child?.values || []));
            return this;
        },
        remove() { return this; }
    };
    return node;
}
$.ajax = options => {
    const request = {
        options, readyState:1, aborted:false,
        done(fn) { this.success = value => { this.readyState=4; fn(value); }; return this; },
        fail(fn) { this.failure = (xhr,reason) => { this.readyState=4; fn(xhr,reason); }; return this; },
        abort() { this.aborted = true; this.failure({},'abort'); }
    };
    pending.push(request);
    return request;
};
vm.runInNewContext(js, {window: {location:{origin:'https://intranet-dev.prisma.cat'},jQuery:$}, document:doc});
const loaded = () => handlers.get('prisma:alumne:loaded')();
const valid = {
    ok:true,read_only:true,projection:'MINIMAL',person:{anchor_enrollment_id:43},
    summary:{confirmed_charge_total:'0.00',invoice_outstanding_total:null,compensation_total:false,refund_total:[]},
    invoices:[],invoice_rectifications:[],payments:[],payment_allocations:[],fund_movements:[],
    pending_review:{payment_transactions:[],payment_actions:[],reconciliation_items:[],credit_balances:[{}],ledger_integrity:[]}
};
loaded();
assert.equal(JSON.parse(pending[0].options.data).id_insc,42);
assert.equal(pending[0].options.timeout,15000);
assert.equal(pending[0].options.global,false);
id = 'info-academic-43';
handlers.get('prisma:alumne:invalidated')();
assert.equal(pending[0].aborted,true);
loaded();
assert.equal(JSON.parse(pending[1].options.data).id_insc,43);
const before = rendered.length;
pending[0].success({ok:false});
pending[0].failure({status:403});
assert.equal(rendered.length,before,'obsolete success and failure cannot write a new student view');
pending[1].success({...valid,person:{anchor_enrollment_id:42}});
assert.match(rendered.at(-1),/No s’ha pogut/);
retries.at(-1)();
pending[2].success({...valid, payments:undefined});
assert.match(rendered.at(-1),/No s’ha pogut/);
assert.doesNotMatch(rendered.at(-1),/Sense moviments/);
retries.at(-1)();
pending[3].success({...valid,invoices:[{invoice:{},documents:{}}]});
assert.match(rendered.at(-1),/No s’ha pogut/);
retries.at(-1)();
pending[4].success(valid);
assert.match(rendered.at(-1),/Lectura limitada/);
assert.match(rendered.at(-1),/Crèdits pendents de revisió/);
assert.equal((rendered.at(-1).match(/0,00/g)||[]).length,1);
loaded();
pending[5].failure({status:0},'timeout');
const staleRetry=retries.at(-1);
assert.match(rendered.at(-1),/no està disponible/);
id = 'invalid';
loaded();
staleRetry();
assert.equal(pending.length,6,'no request for malformed anchor or old retry');
assert.match(rendered.at(-1),/ancoratge/);
id = 'info-academic-43';
loaded();
pending[6].failure({status:502,responseJSON:{reference:'0123456789abcdef'}},'error');
assert.match(rendered.at(-1),/0123456789abcdef/);
assert.match(classes.at(-2),/v12-reader-warning/);
retries.at(-1)();
pending[7].failure({status:403,responseJSON:{error:'SIF_ROLE_DENIED',reference:'<unsafe>'}},'error');
assert.match(rendered.at(-1),/permís de lectura de Consulta alumne/);
assert.doesNotMatch(rendered.at(-1),/unsafe/);
loaded();
let retryCount=retries.length;
pending[8].failure({status:409,responseJSON:{reference:'0123456789abcdef'}},'error');
assert.match(rendered.at(-1),/discrepància en les dades/);
assert.equal(retries.length,retryCount);
loaded();
retryCount=retries.length;
pending[9].failure({status:401},'error');
assert.match(rendered.at(-1),/comprova la sessió/);
assert.equal(retries.length,retryCount);
loaded();
retryCount=retries.length;
pending[10].failure({status:503,responseJSON:{error:'FEATURE_NOT_READY'}},'error');
assert.match(rendered.at(-1),/no està habilitada/);
assert.equal(retries.length,retryCount);
loaded();
retryCount=retries.length;
pending[11].failure({status:422},'error');
assert.match(rendered.at(-1),/validar la sol·licitud/);
assert.equal(retries.length,retryCount);
console.log('Consulta alumne economic race: malformed data, timeout, retry, limited projection and stale response PASS');
