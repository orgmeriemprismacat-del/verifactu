'use strict';

// Executes exact sections of app.js in a synthetic DOM/HTTP/storage environment.
// NO MySQL, HTTP network, credentials or real incident mutation.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const source = fs.readFileSync(path.join(__dirname, '../public/sif/incidencies/app.js'), 'utf8');

function slice(start, end) {
    const a = source.indexOf(start), b = source.indexOf(end, a);
    assert.ok(a >= 0 && b > a, 'UC-008 canonical function missing');
    return source.slice(a, b);
}
const transport = slice('    async function rawCall(payload) {', '    function showAlert(');
const pending = slice('    const pendingScope = ', '    const esc = ');
const refresh = slice('    async function refreshAll() {', '    rows.addEventListener(');
const mutation = slice('    async function runMutation(', '    // Summary and list shapes');

const tests = [];
const test = (name, fn) => tests.push([name, fn]);

function api(enabled, prepareResponse = {ok:true,prepared:true,reused:false,retry_authorized:false}) {
    const requests = [];
    const fetch = async (_url, options) => {
        const body = JSON.parse(options.body);
        requests.push(body);
        const response = body.action === 'prepare' ? prepareResponse
            : {ok:true,incident_id:7,uuid_action:'synthetic-action'};
        return {ok:response.ok !== false,status:response.ok === false ? 503 : 200,
            json:async()=>response};
    };
    const make = new Function('fetch', 'csrf', 'endpoint', 'durablePrepare', 'commandTypes',
        transport + '\nreturn call;');
    return {
        call:make(fetch,'synthetic-token','./actions.php',enabled,
            {assign:'ASSIGN',evidence:'ADD_EVIDENCE',resolve:'RESOLVE',dismiss:'DISMISS',reopen:'REOPEN'}),
        requests
    };
}
const command = {
    action:'assign',incident_id:7,correlation_id:'12345678-1234-4234-9234-123456789abc',
    idempotency_key:'PANEL|ASSIGN|7|12345678-1234-4234-9234-123456789abc',
    reason_code:'TRIAGE',assignee_id:'synthetic-operator'
};
test('OFF keeps existing single POST without a preparatory write', async () => {
    const f = api(false);
    await f.call(command);
    assert.equal(f.requests.length,1);
    assert.deepEqual(f.requests[0],command);
});
test('DEV enabled prepares EXACT payload before original write', async () => {
    const f = api(true);
    await f.call(command);
    assert.equal(f.requests.length,2);
    assert.equal(f.requests[0].action,'prepare');
    assert.deepEqual(f.requests[0].command,command);
    assert.deepEqual(f.requests[1],command);
});
test('missing preparation acknowledgement blocks the mutation', async () => {
    const f = api(true,{ok:true,prepared:false,reused:false,retry_authorized:false});
    await assert.rejects(f.call(command),/preparació durable/);
    assert.equal(f.requests.length,1);
});
test('503 preparation denial never sends original write', async () => {
    const f = api(true,{ok:false,error:'Synthetic unavailable'});
    await assert.rejects(f.call(command));
    assert.equal(f.requests.length,1);
    assert.equal(f.requests[0].action,'prepare');
});
test('a false retry-authorized receipt cannot be broadened', async () => {
    const f=api(true,{ok:true,prepared:true,reused:false,retry_authorized:true});
    await assert.rejects(f.call(command));
    assert.equal(f.requests.length,1);
});

test('reused identical durable reservation is NOT a permit to send the mutation', async () => {
    const f = api(true,{ok:true,prepared:true,reused:true,retry_authorized:false});
    await assert.rejects(f.call(command),/preparació durable/);
    assert.deepEqual(f.requests.map(request => request.action),['prepare']);
});
test('missing or malformed reused field fails closed before the mutation', async () => {
    for (const value of [undefined, null, 'false', 0]) {
        const receipt={ok:true,prepared:true,retry_authorized:false};
        if (value !== undefined) receipt.reused=value;
        const f=api(true,receipt);
        await assert.rejects(f.call(command),/preparació durable/);
        assert.equal(f.requests.length,1);
        assert.equal(f.requests[0].action,'prepare');
    }
});
test('acknowledged fresh reservation requires literal reused=false', async () => {
    const f=api(true,{ok:true,prepared:true,reused:false,retry_authorized:false});
    await f.call(command);
    assert.deepEqual(f.requests.map(req=>req.action),['prepare','assign']);
});

test('duplicate prepare holds the original local marker through the full mutation handler', async () => {
    const requests = [], warnings = [], map = new Map(), scope = 'a'.repeat(32);
    const storage = {
        get length(){return map.size},
        key(i){return [...map.keys()][i] ?? null},
        getItem(k){return map.get(k) ?? null},
        setItem(k,v){map.set(k,v)},
        removeItem(k){map.delete(k)}
    };
    const fetch = async (_url, options) => {
        const packet=JSON.parse(options.body);
        requests.push(packet);
        if (packet.action!=='prepare') throw Error('Unsafe mutation POST was sent');
        return {
            ok:true,status:200,
            json:async()=>({ok:true,prepared:true,reused:true,retry_authorized:false})
        };
    };
    const runner = new Function('app','canManage','sessionStorage','fetch',
        'showAlert','hideAlert','refreshAll','verifyMutationReceipt','csrf','endpoint',
        'durablePrepare',
        'let durableServerBlocked=false;let mutationNeedsReview=false;'
        + 'let mutationInFlight=false;let reviewIncidentId=null;'
        + 'let currentIncidentId=7;'
        + pending + transport + mutation
        + '\nreturn {runMutation, persistPendingOperation, call, state:()=>({mutationNeedsReview,pendingOperation,mutationInFlight})};');
    const panel = runner({dataset:{pendingScope:scope}},true,storage,fetch,
        (message,type)=>warnings.push({message,type}),()=>{},async()=>true,async()=>true,
        'synthetic-csrf','./actions.php',true);
    await panel.runMutation(() => {
        panel.persistPendingOperation(command);
        return panel.call(command);
    },'Unexpected success');
    assert.deepEqual(requests.map(p=>p.action),['prepare']);
    assert.equal(panel.state().mutationNeedsReview,true);
    assert.equal(panel.state().mutationInFlight,false);
    assert.equal(panel.state().pendingOperation.incident_id,7);
    assert.equal(map.size,1);
    assert.match(warnings.at(-1).message,/preparació durable/);
});

function browserStatus(enabled, result, manage=true, localMarker=null, recovery=null) {
    const requests=[], alerts=[];
    const scope='a'.repeat(32), previousScope='b'.repeat(32);
    const data=new Map();
    if (localMarker) {
        const key='sif:incident:pending:v1:'+(localMarker.previousSession?previousScope:scope);
        data.set(key,JSON.stringify({version:1,incident_id:7,action:'assign',
            correlation_id:command.correlation_id,idempotency_key:command.idempotency_key}));
    }
    const store={
        get length(){return data.size},
        key:i=>[...data.keys()][i] ?? null,
        getItem:key=>data.get(key) ?? null,
        setItem:(key,value)=>data.set(key,value),
        removeItem:key=>data.delete(key)
    };
    const rawCall=async input => {
        requests.push(input);
        if (input.action==='recover') return recovery;
        return typeof result==='function' ? result() : result;
    };
    const compiled=new Function('app','canManage','sessionStorage','rawCall','call',
        'showAlert','hideAlert','loadSummary','loadList','loadDetail','durablePrepare',
        'let durableServerBlocked=durablePrepare && canManage;let durableStatusSerial=0;let mutationNeedsReview=durableServerBlocked;let reviewIncidentId=null;'
        + 'let mutationInFlight=false;let currentIncidentId=null;'
        + pending + refresh
        + '\nreturn {refreshAll,state:()=>({mutationNeedsReview,reviewIncidentId,pendingOperation,pendingStorageError})};');
    const inst=compiled({dataset:{pendingScope:scope}},manage,store,rawCall,rawCall,
        (msg,type='error')=>alerts.push({msg,type}),()=>{},async()=>{},async()=>{},async()=>true,enabled);
    return {...inst,requests,alerts,data};
}
test('server READY unlocks a clean new session only after status check', async () => {
    const f=browserStatus(true,{ok:true,status:'READY',retry_authorized:false});
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.state().mutationNeedsReview,false);
    assert.deepEqual(f.requests,[{action:'prepared_status'}]);
});
test('server REVIEW_REQUIRED blocks after apparently successful summary/list', async () => {
    const f=browserStatus(true,{ok:true,status:'REVIEW_REQUIRED',retry_authorized:false,incident_id:7});
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(f.state().reviewIncidentId,7);
    assert.match(f.alerts[0].msg,/sense confirmació/);
});
test('server status failure cannot unlock', async () => {
    const f=browserStatus(true,()=>{throw Error('Synthetic DB unavailable')});
    assert.equal(await f.refreshAll(),false);
    assert.equal(f.state().mutationNeedsReview,true);
});
test('unknown server status cannot unlock', async () => {
    const f=browserStatus(true,{ok:true,status:'UNKNOWN',retry_authorized:false});
    assert.equal(await f.refreshAll(),false);
    assert.equal(f.state().mutationNeedsReview,true);
});
test('confirmed local journal cannot release distinct unresolved server reservation', async () => {
    const journal={ok:true,recovery_status:'RECORDED',retry_authorized:false,
        incident_id:7,command_action:'assign',uuid_action:'12345678-1234-4234-9234-123456789abc'};
    const f=browserStatus(true,{ok:true,status:'REVIEW_REQUIRED',
        incident_id:9,retry_authorized:false},true,{previousSession:false},journal);
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.data.size,0);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(f.state().reviewIncidentId,9);
    assert.equal(f.alerts.at(-1).type,'error');
    assert.deepEqual(f.requests.map(r=>r.action),['prepared_status','recover']);
});
test('prior-session recovered marker cannot cancel a distinct server lock', async () => {
    const journal={ok:true,recovery_status:'RECORDED',retry_authorized:false,
        incident_id:7,command_action:'assign',uuid_action:'12345678-1234-4234-9234-123456789abc'};
    const f=browserStatus(true,{ok:true,status:'REVIEW_REQUIRED',
        incident_id:9,retry_authorized:false},true,{previousSession:true},journal);
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.data.size,0);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(f.alerts.at(-1).type,'error');
    assert.deepEqual(f.requests.map(r=>r.action),['prepared_status','recover']);
});
test('a later server read failure re-locks a previously READY session', async () => {
    let count=0;
    const f=browserStatus(true,()=>++count===1
        ?{ok:true,status:'READY',retry_authorized:false}
        :(()=>{throw Error('Unreachable ledger')})());
    assert.equal(await f.refreshAll(),true);
    assert.equal(f.state().mutationNeedsReview,false);
    assert.equal(await f.refreshAll(),false);
    assert.equal(f.state().mutationNeedsReview,true);
});

test('stale READY cannot clear a newer REVIEW_REQUIRED server lock', async () => {
    const controls=[];
    const first=new Promise(resolve=>controls[0]=resolve);
    const second=new Promise(resolve=>controls[1]=resolve);
    const promises=[first,second];
    const f=browserStatus(true,()=>promises.shift());
    const older=f.refreshAll(),newer=f.refreshAll();
    controls[1]({ok:true,status:'REVIEW_REQUIRED',retry_authorized:false,incident_id:9});
    assert.equal(await newer,true);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(f.state().reviewIncidentId,9);
    controls[0]({ok:true,status:'READY',retry_authorized:false});
    assert.equal(await older,false);
    assert.equal(f.state().mutationNeedsReview,true);
    assert.equal(f.state().reviewIncidentId,9);
    assert.equal(f.requests.length,2);
});
test('obsolete status transport failure cannot overwrite latest READY', async () => {
    const controls=[];
    const olderStatus=new Promise((resolve,reject)=>controls[0]=reject);
    const newerStatus=new Promise(resolve=>controls[1]=resolve);
    const promises=[olderStatus,newerStatus];
    const f=browserStatus(true,()=>promises.shift());
    const older=f.refreshAll(),newer=f.refreshAll();
    controls[1]({ok:true,status:'READY',retry_authorized:false});
    assert.equal(await newer,true);
    assert.equal(f.state().mutationNeedsReview,false);
    controls[0](new Error('Obsolete transport failure'));
    assert.equal(await older,false);
    assert.equal(f.state().mutationNeedsReview,false);
    assert.equal(f.alerts.length,0);
});

test('feature disabled does not consult missing ledger', async () => {
    const f=browserStatus(false,{ok:true,status:'REVIEW_REQUIRED',retry_authorized:false});
    assert.equal(await f.refreshAll(),true);
    assert.deepEqual(f.requests,[]);
    assert.equal(f.state().mutationNeedsReview,false);
});
test('read-only actor needs no durable reservation endpoint', async () => {
    const f=browserStatus(true,{ok:true,status:'REVIEW_REQUIRED'},false);
    assert.equal(await f.refreshAll(),true);
    assert.deepEqual(f.requests,[]);
});

(async()=> {
    let failed=0;
    for(const [name,fn] of tests){
        try {await fn();console.log('PASS '+name)}
        catch(e){failed++;console.error('FAIL '+name+': '+e.message)}
    }
    console.log((tests.length-failed)+' PASS / '+failed+' FAIL / '+tests.length+' cases');
    process.exitCode=failed?1:0;
})().catch(e=>{console.error(e);process.exitCode=1});
