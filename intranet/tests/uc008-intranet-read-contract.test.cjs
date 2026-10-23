'use strict';

const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const source = fs.readFileSync(path.join(__dirname, '../js/sif-verifactu.js'), 'utf8');
function extract(first, next) {
    const from = source.indexOf(first);
    const to = source.indexOf(next, from);
    assert.ok(from >= 0 && to > from, 'canonical JS functions not found');
    return source.slice(from, to);
}
const postSource = extract('    async function post(', '    function showAlert(');
const pureSource = extract('    function validSummary(', '    function metricsFrom(');
const {validSummary, validIncidents} = new Function(
    pureSource + '\nreturn {validSummary, validIncidents};'
)();

let passed = 0;
let failed = 0;
async function check(name, action) {
    try {
        await action();
        console.log('[PASS] ' + name);
        ++passed;
    } catch (error) {
        console.log('[FAIL] ' + name + ': ' + error.message);
        ++failed;
    }
}
function postWith(status, body, reject = false) {
    let observed = null;
    const fetch = async (url, options) => {
        observed = {url, options};
        if (reject) throw new Error('network unavailable');
        return {
            ok: status >= 200 && status < 300,
            status,
            json: async () => {
                if (body === 'INVALID_JSON') throw new SyntaxError('JSON');
                return body;
            }
        };
    };
    const post = new Function('fetch', 'csrf', postSource + '\nreturn post;')(
        fetch,
        'synthetic-csrf'
    );
    return {
        request: (url, data) => post(url, data),
        observed: () => observed
    };
}
async function mustReject(status, body, reject = false) {
    const instance = postWith(status, body, reject);
    await assert.rejects(instance.request('/ajax/sif/sifIncidents.php', {action: 'summary'}));
}
(async () => {
    await check('200 ok true reads canonical POST with CSRF', async () => {
        const instance = postWith(200, {ok: true, summary: {total: 0}});
        const data = await instance.request('/ajax/sif/sifIncidents.php', {action:'summary'});
        assert.equal(data.ok, true);
        assert.equal(instance.observed().options.method, 'POST');
        assert.equal(instance.observed().options.credentials, 'same-origin');
        assert.equal(JSON.parse(instance.observed().options.body).csrf_token, 'synthetic-csrf');
    });
    await check('reject JSON missing ok', () => mustReject(200, {summary:{total:0}}));
    await check('reject false ok', () => mustReject(200, {ok:false}));
    await check('reject numeric ok', () => mustReject(200, {ok:1}));
    await check('reject null', () => mustReject(200, null));
    await check('reject JSON array', () => mustReject(200, [{ok:true}]));
    await check('reject string', () => mustReject(200, 'ok'));
    await check('reject boolean', () => mustReject(200, true));
    await check('reject invalid JSON', () => mustReject(200, 'INVALID_JSON'));
    await check('reject HTTP 500 even with ok true', () => mustReject(500, {ok:true}));
    await check('reject HTTP 403 with error', () => mustReject(403, {ok:false,error:'denied'}));
    await check('reject network error', () => mustReject(0, null, true));

    await check('zero incidents legitimate with all counters', () => {
        assert.equal(validSummary({total:0,open_total:0,critical_open:0,by_status:{}}), true);
    });
    await check('accept nonzero correct counters', () => {
        assert.equal(validSummary({total:3,open_total:2,critical_open:1,by_status:{OPEN:2,RESOLVED:1}}), true);
    });
    await check('no summary cannot be cached as zero', () => {
        assert.equal(validSummary(undefined), false);
        assert.ok(source.includes('if (!validSummary(data)) throw new Error'));
    });
    await check('missing totals rejected', () => assert.equal(validSummary({by_status:{}}),false));
    await check('string totals rejected', () =>
        assert.equal(validSummary({total:'0',open_total:0,critical_open:0,by_status:{}}),false));
    await check('negative totals rejected', () =>
        assert.equal(validSummary({total:-1,open_total:0,critical_open:0,by_status:{}}),false));
    await check('critical greater than open rejected', () =>
        assert.equal(validSummary({total:2,open_total:1,critical_open:2,by_status:{OPEN:1}}),false));
    await check('status counts malformed rejected', () =>
        assert.equal(validSummary({total:1,open_total:1,critical_open:0,by_status:{OPEN:'1'}}),false));
    await check('empty incident list is valid', () => assert.equal(validIncidents([], 0),true));
    await check('absent incident list is invalid', () => {
        assert.equal(validIncidents(undefined, 0),false);
        assert.ok(source.includes('if (!validIncidents(list.incidents, list.count)) throw new Error'));
    });
    await check('non-array incident list invalid', () => assert.equal(validIncidents({},1),false));
    await check('null incident list row invalid', () => assert.equal(validIncidents([null],1),false));


    // The backend's summary() guarantees total=sum(by_status) and
    // open_total=OPEN+IN_PROGRESS; list() returns exact count.
    await check('status sum cannot disagree with total', () => {
        assert.equal(validSummary({total:5,open_total:2,critical_open:1,by_status:{OPEN:2,RESOLVED:1}}), false);
    });
    await check('open statuses cannot disagree with open_total', () => {
        assert.equal(validSummary({total:3,open_total:1,critical_open:0,by_status:{OPEN:2,RESOLVED:1}}), false);
    });
    await check('status overflow rejected', () => {
        assert.equal(validSummary({total:Number.MAX_SAFE_INTEGER,open_total:0,critical_open:0,
            by_status:{RESOLVED:Number.MAX_SAFE_INTEGER,DISMISSED:1}}), false);
    });
    const incident = {ID: '42', ESTAT:'OPEN', SEVERITY:'LOW'};
    await check('valid incident row with string DB id', () => assert.equal(validIncidents([incident],1), true));
    await check('missing list count rejected', () => assert.equal(validIncidents([incident]), false));
    await check('wrong list count rejected', () => assert.equal(validIncidents([incident],2), false));
    await check('invalid incident ID rejected', () => assert.equal(validIncidents([{...incident,ID:'0'}],1), false));
    await check('invalid incident status rejected', () => assert.equal(validIncidents([{...incident,ESTAT:'UNKNOWN'}],1), false));
    await check('invalid incident severity rejected', () => assert.equal(validIncidents([{...incident,SEVERITY:'UNKNOWN'}],1), false));

    const cacheSource = extract('    function saveValidatedSummary(', '    function renderUnavailableWithoutCache(');
    const cacheFor = (sessionStorage, key = 'test-uc008-cache') =>
        new Function('sessionStorage','cacheKey','validSummary',
            cacheSource + '\nreturn {saveValidatedSummary,readValidatedSummary};'
        )(sessionStorage,key,validSummary);
    const validData = {total:3,open_total:1,critical_open:0,
        by_status:{OPEN:1,RESOLVED:1,OTHER:1}};
    await check('blocked sessionStorage cannot invalidate live SIF read', () => {
        const blocked = {
            setItem(){throw new Error('denied');},
            getItem(){throw new Error('denied');},
            removeItem(){throw new Error('denied');}
        };
        const cache = cacheFor(blocked);
        assert.doesNotThrow(() => cache.saveValidatedSummary(validData));
        assert.equal(cache.readValidatedSummary(), null);
    });
    await check('cache retains full status distribution', () => {
        let saved = '';
        const storage = {
            setItem(k,v){saved=v;},
            getItem(){return saved;},
            removeItem(){saved='';}
        };
        const cache = cacheFor(storage);
        cache.saveValidatedSummary(validData);
        const restored = cache.readValidatedSummary();
        assert.ok(restored);
        assert.equal(restored.by_status.OTHER, 1);
        assert.equal(restored.total, 3);
    });
    await check('corrupt cache does not become validated summary', () => {
        const storage = {getItem(){return JSON.stringify({total:0,validated_at:'invalid'});},
            removeItem(){}};
        assert.equal(cacheFor(storage).readValidatedSummary(), null);
    });

    await check('no cache scope disables storage read and write', () => {
        const storage = {
            getItem(){throw new Error('must not read');},
            setItem(){throw new Error('must not write');},
            removeItem(){throw new Error('must not remove');}
        };
        const cache = cacheFor(storage, null);
        cache.saveValidatedSummary(validData);
        assert.equal(cache.readValidatedSummary(), null);
    });
    await check('different authenticated sessions never consume each other cache', () => {
        const state = new Map();
        const storage = {
            setItem(key, value){state.set(key, value);},
            getItem(key){return state.get(key) ?? null;},
            removeItem(key){state.delete(key);}
        };
        const sessionA = cacheFor(storage, 'sif-v2-session-a');
        const sessionB = cacheFor(storage, 'sif-v2-session-b');
        sessionA.saveValidatedSummary(validData);
        assert.equal(sessionB.readValidatedSummary(), null);
        assert.equal(sessionA.readValidatedSummary().total, 3);
    });
    await check('cache uses server-provided opaque scope, not CSRF', () => {
        assert.ok(source.includes('dataset.cacheScope'));
        assert.ok(source.includes("'sif-verifactu:last-valid-summary:v2:' + cacheScope"));
        assert.ok(source.includes("const cacheKey = /^[a-f0-9]{32}$/.test(cacheScope)"));
        assert.ok(!source.includes("const cacheKey = 'sif-verifactu:last-valid-summary:v1'"));
    });

    console.log(passed + ' passed, ' + failed + ' failed');
    process.exit(failed ? 1 : 0);
})().catch(error => { console.error(error); process.exit(1); });
