'use strict';
// Run: node intranet/tests/test-uc004-p06-browser.cjs
// Simulated browser only: no HTTP, session, DB or production verification.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '../js/alumnes-genera-factura-abans-pagar.js'), 'utf8');
new Function(source);
const uuidA = '11111111-1111-4111-8111-111111111111';
const uuidB = '22222222-2222-4222-8222-222222222222';
const ready = (uuid, id) => ({ok:true,json:async()=>({ok:true,uuid_factura:uuid,document_status:'READY',download_available:true,document_id:id})});
const drain = async () => {for(let i=0;i<10;i++) await Promise.resolve();};

function setup() {
    const els=new Map(), requests=[], timers=[], events={};
    const get=s=>{if(!els.has(s))els.set(s,{text:'',visible:false,attrs:{}});return els.get(s)};
    function $(sel) {
        const o=get(typeof sel==='string'?sel:'global');
        return {
            bind(){return this},on(){return this},addClass(){return this},prop(){return this},find(){return this},
            text(v){if(v===undefined)return o.text;o.text=v;return this},
            hide(){o.visible=false;return this},show(){o.visible=true;return this},
            attr(k,v){if(v===undefined)return o.attrs[k];o.attrs[k]=v;return this},
            removeAttr(k){delete o.attrs[k];return this}
        };
    }
    $.ajax=()=>({done(){return this},fail(){return this}});
    class Abort {constructor(){this.signal={aborted:false}} abort(){this.signal.aborted=true}}
    const document={
        getElementById(id){return id==='uc004-document-status'?{}:null},
        body:{appendChild(){}},
        createElement(){return{click(){},remove(){}}}
    };
    const window={
        location:{pathname:'/alumnes/genera-factura-abans-pagar/'},
        setTimeout(fn){timers.push(fn);return timers.length},
        clearTimeout(id){timers[id-1]=null},
        addEventListener(name,fn){events[name]=fn},
        URL:{createObjectURL(){return 'blob:test'},revokeObjectURL(){}}
    };
    const fetch=(url,opts)=>new Promise((resolve,reject)=>requests.push({url,opts,resolve,reject}));
    const noop=()=>{};
    const factory=new Function('window','document','$','fetch','AbortController',
        'afegirHeaderModalError','afegirTextModalError','mostrarModalError',
        source+'\nreturn {setToken(v){uc004CsrfToken=v},start:startUc004DocumentTracking,stop:stopUc004DocumentTracking};');
    const app=factory(window,document,$,fetch,Abort,noop,noop,noop);
    app.setToken('a'.repeat(64));
    return {app,get,requests,timers,events};
}

const tests = [
    async function avoidCrossEnvironmentAjax() {
        assert.equal(source.includes('https://intranet.prisma.cat/ajax/'), false);
        assert.equal(source.includes('let path = "/ajax/";'), true);
        assert.equal(source.includes('encodeURIComponent(urlPagina)'), true);
    },
    async function rejectStaleFirstInvoice() {
        const h=setup();h.app.start(uuidA);h.app.start(uuidB);
        assert.equal(h.requests[0].opts.signal.aborted,true);
        h.requests[0].resolve(ready(uuidA,10));await drain();
        assert.equal(h.get('#uc004-download-document').visible,false);
        h.requests[1].resolve(ready(uuidB,20));await drain();
        assert.equal(h.get('#uc004-download-document').visible,true);
        assert.equal(h.get('#uc004-download-document').attrs['data-document-id'],20);
    },
    async function rejectMismatchedUuidResponse() {
        const h=setup();h.app.start(uuidA);
        h.requests[0].resolve(ready(uuidB,99));await drain();
        assert.equal(h.get('#uc004-download-document').visible,false);
        assert.match(h.get('#uc004-document-status').text,/resposta no vàlida/);
    },
    async function stopOnForbidden() {
        const h=setup();h.app.start(uuidA);
        h.requests[0].resolve({ok:false,status:403});await drain();
        assert.equal(h.timers.filter(Boolean).length,0);
        assert.match(h.get('#uc004-document-status').text,/no autoritzada/);
    },
    async function cancelOnPageHide() {
        const h=setup();h.app.start(uuidA);h.events.pagehide();
        assert.equal(h.requests[0].opts.signal.aborted,true);
        h.requests[0].resolve(ready(uuidA,10));await drain();
        assert.equal(h.get('#uc004-download-document').visible,false);
    },
    async function pendingSchedulesSingleRetry() {
        const h=setup();h.app.start(uuidA);
        h.requests[0].resolve({ok:true,json:async()=>({ok:true,uuid_factura:uuidA,document_status:'PENDING',download_available:false,document_id:null})});
        await drain();
        assert.equal(h.timers.filter(Boolean).length,1);
        assert.equal(h.get('#uc004-download-document').visible,false);
        h.app.stop();
        assert.equal(h.timers.filter(Boolean).length,0);
    }
];
(async()=>{for(const fn of tests){await fn();console.log('[PASS] '+fn.name)}console.log(tests.length+' UC-004 P06 JS simulation tests passed')})()
.catch(e=>{console.error('[FAIL] '+e.stack);process.exitCode=1});
