// Real PHP HTTP transport + canonical privacy/router code; synthetic tokens only.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const http = require('node:http');
const {spawn} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'pay-privacy-'));
const q = x => "'" + x.replace(/\\/g, '/').replace(/'/g, "\\'") + "'";
const php = process.env.PHP_BINARY || 'php';
fs.writeFileSync(path.join(temp, 'router.php'), `<?php
require ${q(root + '/sif/src/autoload.php')};
require ${q(root + '/web/inc/PayBrowserAccess.php')};
header('Content-Security-Policy: ' . Prisma\\Sif\\Http\\PayBrowserPrivacy::policy(getenv('SIF_ENV')));
header('Referrer-Policy: no-referrer');
header('Cache-Control: private, no-store');
$uri = $_SERVER['REQUEST_URI']; $method = $_SERVER['REQUEST_METHOD'];
$router = new Prisma\\Sif\\Http\\PayWebRouter(require ${q(root + '/sif/config/pay-web-routes.php')});
$route = $router->resolve($uri, $method);
if ($route['status'] !== 200) { http_response_code($route['status']); exit; }
if (Prisma\\Sif\\Http\\PayBrowserPrivacy::exchange($route, $uri, $method)) exit;
if (str_starts_with($route['file'], 'ajax/') && in_array(basename($route['file']), Prisma\\Sif\\Http\\PayBrowserPrivacy::TOKEN_ROUTES, true)) {
    echo PayBrowserAccess::token(basename($route['file'])); exit;
}
echo 'CLEAN_PAGE';
`);
let child;
const request = (port, uri, method = 'GET', body = '', cookie = '', origin) => new Promise((resolve, reject) => {
    const headers = {Host: 'pay-dev.prisma.cat', 'Content-Type': 'application/x-www-form-urlencoded', Cookie: cookie};
    if (origin) headers.Origin = origin;
    const req = http.request({hostname: '127.0.0.1', port, path: uri, method, headers}, res => {
        let body = ''; res.on('data', c => body += c); res.on('end', () => resolve({status:res.statusCode, headers:res.headers, body}));
    }); req.on('error', reject); req.end(body);
});
(async () => {
    child = spawn(php, ['-S', '127.0.0.1:0', path.join(temp, 'router.php')], {env:{...process.env, SIF_ENV:'development'}, stdio:['ignore','pipe','pipe']});
    const port = await new Promise((resolve,reject) => {
        let log = ''; child.stderr.on('data', c => {log += c; const m = log.match(/127\.0\.0\.1:(\d+)\)/); if(m) resolve(Number(m[1]));});
        child.once('error', reject); child.once('exit', code => reject(Error('PHP exited: ' + code + ' ' + log)));
    });
    for (const [prefix, endpoint] of [
        ['confirmacio','mostrar_confirmacio_inscripcio_automatic.php'],
        ['pagament','mostrar_pagina_pagament_automatic.php'],
        ['pagaments','mostrar_pagina_pagament_grup_automatic.php'],
        ['tallers/confirmacio','mostrar_confirmacio_taller_automatic.php'],
        ['regal/confirmacio','mostrar_confirmacio_regal_pagament_automatic.php'],
        ['regal/pagament','mostrar_pagina_pagament_regal_automatic.php'],
        ['bescanvia/confirmacio','mostrar_confirmacio_bescanvia.php'],
    ]) {
        const a = await request(port, '/' + prefix + '/a%2Bb%2Fc%3D?email=synthetic%40example.invalid');
        assert.equal(a.status, 303, prefix); assert.equal(a.body, '');
        assert.match(a.headers.location, new RegExp('^/' + prefix + '/\\?view=[a-f0-9]{16}$'));
        assert.doesNotMatch(a.headers.location, /a%2B|email|example/);
        const ca = a.headers['set-cookie'][0];
        assert.match(ca, /Secure; HttpOnly; SameSite=Strict/i); assert.ok(ca.includes('path=/ajax/' + endpoint));
        assert.doesNotMatch(ca, /Domain=/i);
        const viewA = new URL(a.headers.location, 'https://pay-dev.prisma.cat').search;
        const clean = await request(port, a.headers.location, 'GET', '', ca.split(';')[0]);
        assert.equal(clean.status, 200); assert.equal(clean.body, 'CLEAN_PAGE');
        assert.match(clean.headers['content-security-policy'], /connect-src 'self' https:\/\/web-dev\.prisma\.cat;/);
        assert.doesNotMatch(clean.headers['content-security-policy'], /google|fontawesome|cloudflare|web-pre|www\.prisma/);
        assert.equal(clean.headers['referrer-policy'], 'no-referrer');
        assert.match(clean.headers['cache-control'], /no-store/);
        // A query from an old link must be removed by PHP before HTML renders.
        const dirty = await request(port, '/' + prefix + '/?view=' + viewA.slice(6) + '&email=synthetic%40example.invalid');
        assert.equal(dirty.status, 303);
        assert.equal(dirty.headers.location, a.headers.location);
        assert.equal(dirty.body, '');
        const queryBearer = await request(port, '/' + prefix + '/?keyEncr=LEGACY');
        assert.equal(queryBearer.status, 303);
        assert.equal(queryBearer.headers.location, '/' + prefix + '/');
        const endpointUrl = '/ajax/' + endpoint;
        assert.equal((await request(port, endpointUrl + viewA, 'GET', '', ca.split(';')[0])).body, 'a+b/c=');
        assert.equal((await request(port, endpointUrl + viewA)).status, 400, 'view alone is not a bearer');
        assert.equal((await request(port, endpointUrl + '?keyEncr=a%2Bb')).status, 400, 'query tokens refused');
        const b = await request(port, '/' + prefix + '/', 'POST', 'accessToken=SECOND', '', 'https://pay-dev.prisma.cat');
        assert.equal(b.status, 303);
        const cb = b.headers['set-cookie'][0].split(';')[0];
        const both = ca.split(';')[0] + '; ' + cb;
        const viewB = new URL(b.headers.location, 'https://pay-dev.prisma.cat').search;
        assert.notEqual(viewA, viewB);
        assert.equal((await request(port, endpointUrl + viewA, 'GET', '', both)).body, 'a+b/c=');
        assert.equal((await request(port, endpointUrl + viewB, 'GET', '', both)).body, 'SECOND');
        assert.equal((await request(port, '/' + prefix + '/', 'POST', 'accessToken=BAD', both, 'https://www.prisma.cat')).status, 403);
        assert.equal((await request(port, '/' + prefix + '/', 'POST', 'accessToken=BAD', both)).status, 403);
        assert.equal((await request(port, '/' + prefix + '/', 'POST', 'accessToken[]=BAD', both, 'https://pay-dev.prisma.cat')).status, 400);
        assert.equal((await request(port, '/' + prefix + '/%3Cscript%3E', 'GET', '', both)).status, 400);
        assert.equal((await request(port, endpointUrl + '?view[]=bad', 'GET', '', both)).status, 400);
    }
    const returned = await request(port, '/respostaOkPagamentAutomatic.php?email=synthetic%40example.invalid');
    assert.equal(returned.status, 303); assert.equal(returned.headers.location, '/respostaOkPagamentAutomatic.php');
    assert.equal((await request(port, '/realitzaPagamentAutomatic.php', 'POST', 'Ds_MerchantParameters=SYNTHETIC')).status, 200);
    for (const name of ['pay-browser-privacy.js','jquery-3.5.1.min.js','bootstrap-4.5.0.min.js'])
        assert.equal((await request(port, '/js1619773569/' + name)).status, 200);
    console.log('PASS: real PHP HTTP, 7 token routes, 303, HttpOnly cookies, isolated tabs, replay, origin guards, query refusal, return URL cleaning, callback transport');
})().catch(e => {console.error(e); process.exitCode = 1;}).finally(async () => {
    if (child && child.exitCode === null) await new Promise(resolve => {child.once('exit',resolve);child.kill();});
    fs.rmSync(temp,{recursive:true,force:true});
});
