'use strict';
const assert = require('node:assert/strict');
const vm = require('node:vm');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/js/dev-presence.js'), 'utf8');
function browser() {
    let now = 1000000;
    const held = new Set(), channels = new Set(), tabs = [];
    class Channel {
        constructor(name) { this.name = name; channels.add(this); }
        postMessage(data) { for (const other of channels) if (other !== this && other.name === this.name) other.onmessage?.({data}); }
        close() { channels.delete(this); }
    }
    const locks = {async request(name, options, fn) {
        assert.equal(options.ifAvailable,true);
        if (held.has(name)) return fn(null);
        held.add(name);
        try { return await fn({name}); } finally { held.delete(name); }
    }};
    async function flush() { await new Promise(resolve=>setImmediate(resolve)); }
    function tab({group='b'.repeat(64), visible=true, mode='normal', status=204, token='a'.repeat(64)}={}) {
        let calls=0, tick, visibility, reply=status;
        const document={currentScript:{dataset:{presenceToken:token,presenceGroup:group}},visibilityState:visible?'visible':'hidden',addEventListener:(event,fn)=>{visibility=fn;}};
        const navigator=mode==='no-locks'?{}:{locks:mode==='broken-locks'?{request:async()=>{throw Error('blocked');}}:locks};
        vm.runInNewContext(source,{document,navigator,location:{hostname:'intranet-dev.prisma.cat'},BroadcastChannel:mode==='no-channel'?class {constructor(){throw Error('blocked');}}:Channel,AbortController,Date:{now:()=>now},setInterval:fn=>{tick=fn;},setTimeout:()=>0,clearTimeout(){},fetch:async(url,options)=>{calls++;assert.equal(url,'/dev-presence-heartbeat.php');assert.equal(options.headers['X-CSRF-Token'],token);return {status:reply};}});
        const t={get calls(){return calls;},set status(v){reply=v;},async visible(v){document.visibilityState=v?'visible':'hidden';await visibility?.();await flush();},tick:()=>tick?.()};
        tabs.push(t);return t;
    }
    return {tab,flush,async advance(ms){now+=ms;await Promise.all(tabs.map(t=>t.tick()));await flush();}};
}
(async()=>{
    const a=browser(), a1=a.tab(), a2=a.tab(); await a.flush(); assert.equal(a1.calls+a2.calls,1); await a.advance(15000); assert.equal(a1.calls+a2.calls,1); await a.advance(45000); assert.equal(a1.calls+a2.calls,2);
    const b=browser(), b1=b.tab(), b2=b.tab(); await b.flush(); await b1.visible(false); await b.advance(60000); assert.equal(b1.calls,1); assert.equal(b2.calls,1);
    const c=browser(), c1=c.tab({visible:false}); await c.flush(); assert.equal(c1.calls,0); await c1.visible(true); assert.equal(c1.calls,1);
    const d=browser(), d1=d.tab(), d2=d.tab({group:'c'.repeat(64)}); await d.flush(); assert.equal(d1.calls+d2.calls,2);
    for (const mode of ['no-locks','no-channel','broken-locks']) {const e=browser(), e1=e.tab({mode}); await e.flush(); assert.equal(e1.calls,1); await e.advance(15000); assert.equal(e1.calls,1); await e.advance(45000); assert.equal(e1.calls,2);}
    const f=browser(), f1=f.tab({status:503}), f2=f.tab(); await f.flush(); await f.advance(15000); assert.equal(f1.calls,1); assert.equal(f2.calls,1);
    const g=browser(), g1=g.tab({status:401}); await g.flush(); await g.advance(60000); assert.equal(g1.calls,1);
    const h=browser(), h1=h.tab({token:'invalid'}); await h.flush(); await h.advance(60000); assert.equal(h1.calls,0);
    console.log('10 heartbeat scenarios OK (simulated browser, locks, channel and HTTP)');
})().catch(error=>{console.error(error);process.exitCode=1;});
