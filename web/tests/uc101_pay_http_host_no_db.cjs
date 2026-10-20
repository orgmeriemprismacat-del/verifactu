// UC-101: real PHP built-in HTTP boundary, loopback only, no DB/TLS/Redsys.
// It tests checkout Host/SIF_ENV isolation; Apache and native SIF APIs require
// their own independent acceptance evidence.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const http = require('node:http');
const net = require('node:net');
const os = require('node:os');
const path = require('node:path');
const {spawn} = require('node:child_process');

const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const hosts = {
    development: 'pay-dev.prisma.cat',
    test: 'pay-test.prisma.cat',
    preproduction: 'pay-pre.prisma.cat',
    production: 'pay.prisma.cat',
};
const tmp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc101-pay-http-'));
const router = path.join(tmp, 'router.php');
fs.writeFileSync(router, `<?php require ${JSON.stringify(path.join(root, 'sif/public/pay-web.php'))};`);
let passed = 0;
const check = (condition, label) => { assert.ok(condition, label); ++passed; };
const freePort = async () => {
    const s = net.createServer();
    await new Promise(resolve => s.listen(0, '127.0.0.1', resolve));
    const n = s.address().port;
    await new Promise(resolve => s.close(resolve));
    return n;
};
const request = (port, host, uri, method = 'GET', extraHeaders = {}, body = '') => new Promise((resolve, reject) => {
    const headers = {Host: host, 'Content-Type': 'application/x-www-form-urlencoded',
        'Content-Length': Buffer.byteLength(body), ...extraHeaders};
    const req = http.request({hostname:'127.0.0.1', port, path:uri, method, headers}, res => {
        let received = '';
        res.setEncoding('utf8');
        res.on('data', c => received += c);
        res.on('end', () => resolve({status:res.statusCode, headers:res.headers, body:received}));
    });
    req.setTimeout(3000, () => req.destroy(new Error('HTTP test timed out')));
    req.on('error', reject);
    req.end(body);
});
const sleep = ms => new Promise(resolve => setTimeout(resolve, ms));
const run = async (environment, host) => {
    const port = await freePort();
    let log = '';
    const child = spawn(php, ['-S', '127.0.0.1:' + port, router], {
        env: {...process.env, SIF_ENV:environment, SIF_PAY_WEB_ROOT:'',
            SIF_RUNTIME_SECRETS_FILE:path.join(tmp, 'not-a-secret.ini')},
        stdio:['ignore','pipe','pipe'], windowsHide:true,
    });
    child.stdout.on('data', c => log += c);
    child.stderr.on('data', c => log += c);
    try {
        let ready = false;
        for (let attempt = 0; attempt < 40; attempt++) {
            try { await request(port, host, '/not-a-checkout-route'); ready = true; break; }
            catch { await sleep(100); }
        }
        check(ready, 'PHP server starts: ' + environment + ' ' + log.slice(-400));
        const correct = await request(port, host, '/not-a-checkout-route');
        check(correct.status === 404, environment + ': correct host reaches router');
        check(correct.headers['cache-control']?.includes('no-store') === true, 'no-store');
        check(correct.headers['x-robots-tag']?.includes('noindex') === true, 'noindex');
        const uppercase = await request(port, host.toUpperCase(), '/not-a-checkout-route');
        check(uppercase.status === 404, environment + ': DNS host case allowed');
        const forwarded = await request(port, host, '/not-a-checkout-route', 'GET', {
            'X-Forwarded-Host': 'pay.prisma.cat', 'X-Forwarded-Proto': 'https',
        });
        check(forwarded.status === 404, 'untrusted forwarded host cannot replace actual Host');
        const inactiveCheckout = await request(port, host, '/ajax/mostrar_footer_2.php');
        check(inactiveCheckout.status === 503, 'incomplete private checkout fails without writes');
        for (const invalid of [host + ':443', host + '.evil.invalid', 'other.invalid',
            ...Object.values(hosts).filter(other => other !== host)]) {
            const denied = await request(port, invalid, '/confirmacio/SENSITIVE_TOKEN');
            check(denied.status === 421, environment + ': wrong PAY Host rejected: ' + invalid);
            check(denied.headers.location === undefined, 'no cross-host redirect');
            check(denied.headers['set-cookie'] === undefined, 'no checkout token cookie');
            check(!denied.body.includes('SENSITIVE_TOKEN'), 'token not reflected');
            const deniedPost = await request(port, invalid, '/confirmacio/', 'POST', {},
                'accessToken=SENSITIVE_TOKEN');
            check(deniedPost.status === 421, 'wrong host POST rejected before cookies');
            check(deniedPost.headers['set-cookie'] === undefined, 'no POST cookie');
        }
    } finally {
        if (child.exitCode === null && child.signalCode === null) {
            child.kill();
            await Promise.race([new Promise(resolve => child.once('exit', resolve)), sleep(2000)]);
        }
    }
};
(async () => {
    try {
        for (const [env, host] of Object.entries(hosts)) await run(env, host);
        console.log('UC-101 checkout PHP HTTP: ' + passed + ' PASS, 0 FAIL (loopback, no DB/TLS)');
    } finally {
        fs.rmSync(tmp, {recursive:true, force:true});
    }
})().catch(e => {console.error(e);process.exitCode = 1;});
