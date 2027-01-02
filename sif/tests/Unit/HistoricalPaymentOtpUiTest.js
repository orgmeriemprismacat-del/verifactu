/* Standalone Node regression for the real shared OTP client (DOM/HTTP mocked). */
'use strict';
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../../../web/public/js1619773569/fresh-paid-access-code.js'), 'utf8');
const controller = fs.readFileSync(path.resolve(__dirname, '../../src/Http/HistoricalPaymentAccessController.php'), 'utf8');
const gateway = fs.readFileSync(path.resolve(__dirname, '../../public/pay-web.php'), 'utf8');
assert.ok(!controller.includes('prisma-pay-use-code'));
assert.ok(!source.includes('prisma-pay-use-code'));
const otp = controller.slice(controller.indexOf('public static function otp('));
assert.ok(gateway.includes('ConnectionFactory::makePaymentAccessWebReader($config,'));
assert.ok(otp.includes('ConnectionFactory::makePaymentAccessWebReader($config,'));
assert.ok(otp.includes('self::logHistoricalOutcome('));
assert.ok(otp.includes('self::requestResponse($scope, $result)'));
assert.match(otp, /return \['ok' => true, 'already_verified' => false\]/);
console.log('PASS original historical OTP reader and neutral response');

function element(value = '') {
    return {value, dataset: {}, hidden: false, disabled: false, attrs: {}, events: {},
        addEventListener(name, fn) { this.events[name] = fn; },
        setAttribute(name, val) { this.attrs[name] = val; },
        removeAttribute(name) { delete this.attrs[name]; },
        focus() {}, click() { this.events.click(); }};
}
const tick = () => new Promise(resolve => setImmediate(resolve));
function setup(historical, prefix, results, originalPath = prefix, withCallback = true) {
    const nodes = Object.fromEntries(['checkout_token','prisma-pay-request-code','prisma-pay-verify-code','prisma-pay-code','prisma-pay-code-step','prisma-pay-code-status','prisma-pay-otp-verified','form_enviar_dades'].map(id => ['#' + id, element()]));
    if (historical) {
        nodes['#prisma-pay-code-step'].hidden = true;
    }
    const panel = element();
    panel.dataset.prismaHistoricalAccess = historical ? '1' : '0';
    panel.querySelector = s => nodes[s] || null;
    if (historical) delete nodes['#form_enviar_dades'];
    nodes['#checkout_token'].value = historical ? 'h1.0123456789abcdef' : 'normal-synthetic-token';
    const root = {querySelector: s => s === '.prisma-pay-otp' ? panel : nodes[s] || null};
    const requests = [], navigations = [], canonicalViews = [], history = [];
    const window = {location:{pathname: originalPath, search: originalPath === prefix ? '?view=0123456789abcdef' : '', replace: url => navigations.push(url)},
        history: {replaceState: (_state, _title, url) => history.push(url)}};
    vm.runInNewContext(source, {window, URLSearchParams, fetch: async (url, opts) => {
        requests.push({url, body: Object.fromEntries(new URLSearchParams(opts.body)), opts});
        const result = results.shift();
        assert.ok(result, 'unexpected request');
        return {ok: true, json: async () => result};
    }});
    window.prismaPaidAccessCodeInit(root, prefix, withCallback ? view => canonicalViews.push(view) : undefined);
    return {nodes, panel, root, requests, navigations, canonicalViews, history, window};
}
(async () => {
    for (const prefix of ['/pagament/', '/pagaments/', '/regal/pagament/']) {
        const next = prefix + '?view=1234567890abcdef';
        const t = setup(true, prefix, [{ok:true,verified:false},{ok:true,already_verified:false},{ok:true,verified:true,redirect:next}]);
        await tick();
        assert.deepEqual(t.navigations, []);
        assert.equal(t.nodes['#prisma-pay-code-step'].hidden, false);
        assert.match(t.nodes['#prisma-pay-code-status'].textContent, /Si ja has rebut el codi/);
        const resume = setup(true, prefix, [{ok:true,verified:false},{ok:true,verified:true,redirect:next}]);
        await tick();
        assert.equal(resume.nodes['#prisma-pay-code-step'].hidden, false);
        resume.nodes['#prisma-pay-code'].value = '123456';
        resume.nodes['#prisma-pay-verify-code'].click();
        await tick();
        assert.equal(resume.requests.length, 2);
        assert.equal(resume.requests[1].url, '/verificarCodiPagament/');
        assert.deepEqual(resume.navigations, []);
        assert.deepEqual(resume.canonicalViews, ['1234567890abcdef']);
        assert.deepEqual(resume.history, [prefix]);
        t.nodes['#prisma-pay-request-code'].click();
        await tick();
        assert.deepEqual(t.requests[1].body, {checkout_token:'h1.0123456789abcdef'});
        assert.equal(t.nodes['#prisma-pay-code-step'].hidden,false);
        t.nodes['#prisma-pay-code'].value='123456';
        t.nodes['#prisma-pay-verify-code'].click();
        await tick();
        assert.deepEqual(t.requests[2].body, {checkout_token:'h1.0123456789abcdef',code:'123456'});
        assert.deepEqual(t.navigations, []);
        assert.deepEqual(t.canonicalViews, ['1234567890abcdef']);
        assert.deepEqual(t.history, [prefix]);
        const direct = setup(true, prefix, [{ok:true,verified:true,redirect:next}], prefix + 'synthetic-invitation');
        await tick();
        assert.deepEqual(direct.navigations, []);
        assert.deepEqual(direct.canonicalViews, ['1234567890abcdef']);
        assert.deepEqual(direct.history, []);
    }
    for (const prefix of ['/pagament/', '/pagaments/', '/regal/pagament/']) {
        for (const mask of ['evi****@example.test', '****@example.test', undefined, 'fulladdress@example.test']) {
            const result = {ok:true,already_verified:false,masked_destination:mask};
            const t = setup(true,prefix,[{ok:true,verified:false},result]);
            await tick();
            t.nodes['#prisma-pay-request-code'].click();
            await tick();
            assert.equal(t.nodes['#prisma-pay-code-step'].hidden,false);
            assert.equal(t.nodes['#prisma-pay-otp-verified'].value,'0');
            assert.deepEqual(t.canonicalViews,[]);
            const message = t.nodes['#prisma-pay-code-status'].textContent;
            if (mask && mask.includes('****')) assert.equal(message, 'Consulta el correu ' + mask + ' i introdueix el codi.');
            else assert.match(message, /^Si l’accés és vàlid/);
        }
    }
    for (const route of ['/regal/pagament/', '/confirmacioTaller/']) {
        for (const mask of ['qa****@example.test', undefined, '<img src=x>@example.test']) {
            const t = setup(false, route,[{ok:true,verified:false},{ok:true,already_verified:false,masked_destination:mask}]);
            await tick();
            t.nodes['#prisma-pay-request-code'].click();
            await tick();
            assert.equal(t.nodes['#prisma-pay-code-step'].hidden,false);
            assert.equal(t.nodes['#form_enviar_dades'].dataset.otpLocked,'1');
            assert.equal(t.nodes['#prisma-pay-code-status'].textContent, 'Consulta el correu ' + (mask && mask.includes('****') ? mask : 'autoritzat') + ' i introdueix el codi.');
        }
    }
    console.log('PASS masked and neutral SMTP responses in historical CURS/PACK/GRUP/REGAL and shared ordinary OTP');
    for (const redirect of ['https://evil.example/', '//evil.example/', '/pagaments/?view=1234567890abcdef', '/pagament/?view=1234567890abcdef&x=1', undefined]) {
        const t = setup(true,'/pagament/',[{ok:true,verified:true,redirect}]);
        await tick();
        assert.deepEqual(t.navigations, []);
        assert.equal(t.nodes['#prisma-pay-otp-verified'].value,'0');
        assert.deepEqual(t.canonicalViews, []);
        assert.deepEqual(t.history, []);
    }
    const stale = setup(true, '/pagament/', [{ok:true,verified:true,redirect:'/pagament/?view=1234567890abcdef'}], '/pagament/', false);
    await tick();
    assert.equal(stale.nodes['#prisma-pay-otp-verified'].value, '0');
    assert.deepEqual(stale.navigations, []);
    assert.deepEqual(stale.canonicalViews, []);
    const normal = setup(false,'/regal/pagament/',[{ok:true,verified:true}]);
    await tick();
    assert.equal(normal.nodes['#form_enviar_dades'].dataset.otpLocked,'0');
    assert.equal(normal.nodes['#prisma-pay-otp-verified'].value,'1');
    assert.deepEqual(normal.navigations,[]);
    normal.window.prismaPaidAccessCodeInit(normal.root);
    await tick();
    assert.equal(normal.requests.length,1);
    console.log('PASS 3 historic route flows inline, 5 unsafe redirect denials, stale-client fail closed, normal OTP and repeat initialization');
})().catch(err => {console.error(err); process.exitCode = 1;});

const mirror = path.resolve(__dirname, '../../private/checkout-release');
const manifest = JSON.parse(fs.readFileSync(path.join(mirror, 'release-manifest.json'), 'utf8'));
for (const file of ['ajax/mostrar_footer_2.php', 'js1619773569/fresh-paid-access-code.js',
    'pagina_pagament_automatic.php', 'pagina_pagament_grup_automatic.php', 'pagina_pagament_regal_automatic.php',
    'js1619773569/mostrarPagamentAutomatic.min.js', 'js1619773569/mostrarPagamentGrupAutomatic.min.js', 'js1619773569/mostrarPagamentRegal.min.js']) {
    const data = fs.readFileSync(path.join(mirror, file));
    assert.equal(require('node:crypto').createHash('sha256').update(data).digest('hex'),
        manifest.files.find(f => f.path === file).sha256);
    const original = fs.readFileSync(path.resolve(__dirname, '../../../web/public', file), 'utf8');
    if (file.startsWith('pagina_')) {
        for (const page of [original, data.toString()]) assert.ok(page.includes('fresh-paid-access-code.js?ver=20270102-otp-mask'));
    } else assert.equal(data.toString(), original);
}
const footer = fs.readFileSync(path.join(mirror, 'ajax/mostrar_footer_2.php'), 'utf8');
const split = footer.indexOf('} else {');
assert.ok(split > 0 && footer.slice(0, split).includes('if ($isPayBrowser)'));
assert.ok(!footer.slice(0, split).includes('ConnexioBBDD'));
assert.ok(footer.indexOf('FROM events') > split);
assert.ok(!footer.includes('getMessage()'));
console.log('PASS PAY footer, WEB calendar separation and eight private hashes');

// Exercise the real loader functions, not a second payment renderer. A historic
// fragment stops before binding payment handlers and invokes that same function
// with the new one-use selector. Direct links are not used as AJAX bearer URLs.
for (const [script, route, endpoint] of [
    ['mostrarPagamentAutomatic.min.js', '/pagament/', 'mostrar_pagina_pagament_automatic.php'],
    ['mostrarPagamentGrupAutomatic.min.js', '/pagaments/', 'mostrar_pagina_pagament_grup_automatic.php'],
    ['mostrarPagamentRegal.min.js', '/regal/pagament/', 'mostrar_pagina_pagament_regal_automatic.php']
]) {
    const file = fs.readFileSync(path.join(mirror, 'js1619773569', script), 'utf8');
    const functionSource = file.slice(file.indexOf('function mostrarPaginaPagament('), file.indexOf('\nmostrarPaginaPagament();'));
    const requests = [], callbacks = [];
    const historicalRoot = {querySelector: selector => selector === '[data-prisma-historical-access="1"]' ? ({}) : null, querySelectorAll: () => []};
    const $ = () => ({html() {}, removeClass() { return this; }});
    $.ajax = options => requests.push(options);
    const window = {prismaPayBrowserView:'0123456789abcdef', location:{origin:'https://pay-dev.prisma.cat', search:''},
        prismaPaidAccessCodeInit(root, receivedRoute, render) { callbacks.push({root, receivedRoute, render}); }};
    const context = {window, path:'https://pay-dev.prisma.cat/', document:{body:{getAttribute:()=>''},querySelector:()=>historicalRoot}, $, URLSearchParams, encodeURIComponent};
    vm.runInNewContext(functionSource + '\nmostrarPaginaPagament();', context);
    assert.equal(requests[0].url, 'https://pay-dev.prisma.cat/ajax/' + endpoint + '?view=0123456789abcdef');
    requests[0].success('historical-otp-panel');
    assert.equal(callbacks.length, 1);
    assert.equal(callbacks[0].receivedRoute, route);
    assert.equal(callbacks[0].root, historicalRoot);
    callbacks[0].render('1234567890abcdef');
    assert.equal(requests.length, 2);
    assert.equal(requests[1].url, 'https://pay-dev.prisma.cat/ajax/' + endpoint + '?view=1234567890abcdef');
}
assert.match(controller, /if \(\$method === 'GET'\) \{\s*\$_GET\['view'\] = \$view;\s*return false;/);
assert.ok(gateway.includes('if (!$historicalInline && \\Prisma\\Sif\\Http\\PayBrowserPrivacy::exchange'));
console.log('PASS actual three loader callbacks, direct-GET route and private guard');

// A signed-native course recovers the normal summary before OTP; the CBC
// recovery branch does not get the same access. No alternative fiscal grant.
const historicalRender = controller.slice(controller.indexOf('public static function renderIfHistorical('), controller.indexOf('private static function requestBounded('));
assert.ok(historicalRender.includes("if (self::canPreflight($old, $original))"));
assert.ok(historicalRender.includes("echo self::unavailableHtml();"));
assert.ok(historicalRender.includes("HistoricalPaymentLinkEvidence::originalScope("));
assert.ok(historicalRender.indexOf('$scope = $service->resolve(') < historicalRender.indexOf('self::stageNativeCourseView('));
assert.match(historicalRender, /self\.stageNativeCourseView|self::stageNativeCourseView\(\$view, \$scope\);\s*return false;/);
assert.ok(historicalRender.includes("ConnectionFactory::makePaymentAccessWebReader($config,"));
assert.ok(!historicalRender.includes('->verifiedPayer('));
const normalCourse = fs.readFileSync(path.resolve(__dirname, '../../private/checkout-release/PagamentCursAutomatic.php'), 'utf8');
assert.ok(normalCourse.includes('getTemplate_Pagament_VistaCurs'));
assert.ok(normalCourse.includes('data-otp-locked'));
assert.ok(normalCourse.includes('if (!$otpEnabled)'));
assert.ok(gateway.includes('$service->verifiedPayer($token)'));
console.log('PASS signed native course enters the existing locked summary; legacy privacy and fiscal OTP gate retained');
