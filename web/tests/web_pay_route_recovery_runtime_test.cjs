'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Real PHP templates and loopback HTTP; only metadata is stubbed.
// No database, Redsys, SMTP, production requests or deployment.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const os = require('node:os');
const http = require('node:http');
const net = require('node:net');
const {spawn, spawnSync} = require('node:child_process');
const root = path.resolve(__dirname, '../..');
const php = process.env.PHP_BINARY || 'php';
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'web-pay-route-recovery-'));
let server;
let renders = 0;
let httpCases = 0;
let gatewayConfigurationCases = 0;
const copy = name => {
    const destination = path.join(temp, name);
    fs.mkdirSync(path.dirname(destination), {recursive: true});
    fs.copyFileSync(sourcePath(path.join(root, 'web', name)), destination);
};
copy('PrismaWebLayout.php');
const quote = text => "'" + text.replace(/\\/g, '\\\\').replace(/'/g, "\\'") + "'";
function render(name, env, method = 'GET') {
    const program = `putenv('SIF_ENV=${env}'); $_SERVER['REQUEST_URI']='/cursos/synthetic';`
        + `$_SERVER['DOCUMENT_ROOT']=${quote(temp)}; $_SERVER['REQUEST_METHOD']='${method}';`
        + `$_GET=['status'=>'CONFIRMED','Ds_Response'=>'0000']; $_POST=$_GET;`
        + `chdir(${quote(temp)}); require ${quote(name)};`;
    const result = spawnSync(php, ['-n', '-d', 'display_errors=1', '-r', program], {encoding: 'utf8'});
    assert.ifError(result.error);
    assert.equal(result.status, 0, name + ': ' + result.stderr);
    assert.doesNotMatch(result.stdout, /Fatal error|Warning:|Notice:/);
    renders++;
    return result.stdout;
}
async function freePort() {
    const socket = net.createServer();
    await new Promise(resolve => socket.listen(0, '127.0.0.1', resolve));
    const port = socket.address().port;
    await new Promise(resolve => socket.close(resolve));
    return port;
}
function request(port, uri, method = 'GET', body = '', origin = 'https://pay-dev.prisma.cat',
                 host = 'pay-dev.prisma.cat') {
    return new Promise((resolve, reject) => {
        const headers = {Host: host, Cookie: 'uc015_pack_confirmation=v2.PREVIOUS',
            'Content-Type': 'application/x-www-form-urlencoded',
            'Content-Length': Buffer.byteLength(body)};
        if (origin !== null) headers.Origin = origin;
        const req = http.request({hostname: '127.0.0.1', port, path: uri, method, headers,
            timeout: 2000}, res => {
            let text = '';
            res.setEncoding('utf8');
            res.on('data', chunk => { text += chunk; });
            res.on('end', () => resolve({status: res.statusCode, headers: res.headers, body: text}));
        });
        req.on('error', reject);
        req.on('timeout', () => req.destroy(new Error('Fixture timeout')));
        req.end(body);
    });
}
(async () => {
    try {
        copy('inc/PrismaPayUrls.php');
        copy('inc/CourseRedsysGatewayGuard.php');
        copy('pagina_efectuar_pagament_automatic.php');
        // Exercise the real entrypoint without a DB or bank connection.
        for (const [environment, gateway] of [
            ['unknown', ''],
            ['development', 'https://sis.redsys.es/sis/realizarPago']
        ]) {
            const result = spawnSync(php, ['-n', '-d', 'display_errors=1',
                '-r', "require 'pagina_efectuar_pagament_automatic.php';"], {
                cwd: temp, encoding: 'utf8',
                env: {...process.env, SIF_ENV: environment, REDSYS_GATEWAY_URL: gateway,
                    SIF_REDSYS_PAYMENT_URL: '', SIF_REDSYS_EXPECTED_GATEWAY_HOST: ''}
            });
            assert.ifError(result.error);
            assert.equal(result.status, 0, 'gateway error should be handled');
            assert.match(result.stdout, /La passarel·la de pagament no està disponible\./);
            assert.doesNotMatch(result.stdout, /Fatal error|Warning:|Notice:/);
            gatewayConfigurationCases++;
        }
        const pages = ['index.php', 'pagina_cursos.php', 'pagina_packs.php',
            'pagina_curs.php', 'pagina_pack.php', 'pagina_taller.php'];
        const environments = [['development', 'web-dev.prisma.cat'],
            ['preproduction', 'web-pre.prisma.cat'], ['production', 'www.prisma.cat']];
        for (const name of ['buscarMetaTags.php', 'buscarMetaTagsStmt.php', 'buscarMetaTagsStmtCursos.php'])
            fs.writeFileSync(path.join(temp, 'inc', name), '<?php /* synthetic metadata, no class injection */');
        for (const page of pages) {
            copy(page);
            for (const [env, web] of environments) {
                const html = render(page, env);
                assert.ok(html.includes('https://' + web + '/css1619773569/'), page);
                assert.match(html, /<\/html>/);
                const firstParty = html.match(/https:\/\/(?:www|web-dev|web-pre)\.prisma\.cat/g) || [];
                assert.ok(firstParty.every(url => url === 'https://' + web), page + ' crosses environments');
            }
        }
        // Return pages must work even when all DB-backed metadata is unavailable.
        for (const name of ['buscarMetaTags.php', 'buscarMetaTagsStmt.php', 'buscarMetaTagsStmtCursos.php'])
            fs.unlinkSync(path.join(temp, 'inc', name));
        for (const page of ['respostaOkPagamentAutomatic.php', 'respostaKoPagamentAutomatic.php',
            'respostaOkPagamentRegal.php', 'respostaKoPagamentRegal.php']) {
            copy(page);
            for (const [env, web] of environments) for (const method of ['GET', 'POST']) {
                const html = render(page, env, method);
                assert.doesNotMatch(html, /El pagament s'ha registrat correctament|<h1>Pagament denegat/);
                assert.match(html, /No repeteixis el pagament/);
                assert.ok(html.includes('https://' + web + '/contacte'));
                assert.doesNotMatch(html, /value=['"]CONFIRMED|value=['"]0000/);
            }
        }

        copy('pagina_confirmacio_grup_automatic.php');
        fs.writeFileSync(path.join(temp, 'inc/buscarMetaTags.php'), "<?php echo '<!-- METADATA_REACHED -->';");
        fs.writeFileSync(path.join(temp, 'router.php'),
            "<?php putenv('SIF_ENV=development'); chdir(__DIR__); require 'pagina_confirmacio_grup_automatic.php';");
        const port = await freePort();
        server = spawn(php, ['-n', '-d', 'display_errors=1', '-S', '127.0.0.1:' + port, 'router.php'],
            {cwd: temp, stdio: ['ignore', 'ignore', 'ignore']});
        let started = false;
        for (let i = 0; i < 80; i++) {
            try { await request(port, '/packs/confirmacio/'); started = true; break; }
            catch (_) { await new Promise(resolve => setTimeout(resolve, 25)); }
        }
        assert.ok(started, 'PHP loopback fixture did not start');
        const denied = [
            ['/packs/confirmacio/', 'POST', '', 400],
            ['/packs/confirmacio/', 'POST', 'confirmationToken[]=v2.bad', 400],
            ['/packs/confirmacio/', 'POST', 'confirmationToken=bad', 400],
            ['/packs/confirmacio/', 'POST', 'confirmationToken=v2.' + 'a'.repeat(2050), 400],
            ['/packs/confirmacio/invalid', 'GET', '', 400],
            ['/packs/confirmacio/v2.bad%2Fpayload', 'GET', '', 400],
            ['/packs/confirmacio/v2.' + 'a'.repeat(2050), 'GET', '', 400],
            ['/packs/confirmacio/', 'POST', 'confirmationToken=v2.valid', 403, 'https://www.prisma.cat'],
            ['/packs/confirmacio/', 'POST', 'confirmationToken=v2.valid', 403, 'https://pay-pre.prisma.cat'],
            ['/packs/confirmacio/', 'POST', 'confirmationToken=v2.valid', 403, null]
        ];
        for (const [uri, method, body, status, origin] of denied) {
            const response = await request(port, uri, method, body, origin);
            assert.equal(response.status, status, uri);
            assert.doesNotMatch(response.body, /METADATA_REACHED|<script|PREVIOUS/);
            assert.match(response.body, /No repeteixis/);
            const cookie = (response.headers['set-cookie'] || []).join(';');
            assert.match(cookie, /uc015_pack_confirmation=/);
            assert.match(cookie, /Max-Age=0/);
            assert.equal(response.headers.location, undefined);
            httpCases++;
        }
        // Syntactically valid transport is not a proof of MAC validity, reservation or payment.
        for (const origin of ['https://pay-dev.prisma.cat', 'https://web-dev.prisma.cat']) {
            const response = await request(port, '/packs/confirmacio/', 'POST',
                'confirmationToken=v2.SYNTHETIC', origin);
            assert.equal(response.status, 303);
            assert.equal(response.headers.location, '/packs/confirmacio/');
            const cookie = response.headers['set-cookie'].join(';');
            assert.match(cookie, /HttpOnly/i);
            assert.match(cookie, /secure/i);
            assert.match(cookie, /SameSite=Strict/i);
            assert.match(cookie, /path=\/ajax\/mostrar_pagina_confirmacio_pagament_grup_automatic.php/);
            assert.equal(response.body, '');
            httpCases++;
        }
        const legacyPath = await request(port, '/packs/confirmacio/v2.SYNTHETIC');
        assert.equal(legacyPath.status, 303);
        assert.equal(legacyPath.headers.location, '/packs/confirmacio/');
        httpCases++;
        const transfer = await request(port, '/packs/confirmacio/', 'POST',
            'confirmationToken=v2.SYNTHETIC', 'https://web-dev.prisma.cat', 'web-dev.prisma.cat');
        assert.equal(transfer.status, 200);
        assert.match(transfer.body, /action="https:\/\/pay-dev.prisma.cat\/packs\/confirmacio\/"/);
        assert.equal(transfer.headers['set-cookie'], undefined);
        httpCases++;
        const reload = await request(port, '/packs/confirmacio/');
        assert.equal(reload.status, 200);
        assert.match(reload.body, /METADATA_REACHED/);
        assert.equal(reload.headers['set-cookie'], undefined);
        assert.doesNotMatch(reload.body, /PREVIOUS/);
        httpCases++;
        console.log(JSON.stringify({ok: true, php_template_renders: renders, pack_http_cases: httpCases,
            gateway_configuration_cases: gatewayConfigurationCases,
            database: false, redsys: false, smtp: false, hosting: false}));
    } finally {
        if (server && server.exitCode === null) {
            server.kill();
            await new Promise(resolve => server.once('exit', resolve));
        }
        fs.rmSync(temp, {recursive: true, force: true});
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
