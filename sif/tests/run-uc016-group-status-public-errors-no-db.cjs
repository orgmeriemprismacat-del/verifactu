'use strict';
/*
 * Actual UC-016 group-status endpoint over loopback, no real database/network
 * outside localhost, bank, files, keys or fiscal writes. Autoload and
 * JsonResponse are canonical; only unavailable dependencies are doubled.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const http = require('node:http');
const { spawn } = require('node:child_process');

const root = path.resolve(__dirname, '..');
const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'uc016-status-http-'));
function put(name, content) {
  const file = path.join(dir, name);
  fs.mkdirSync(path.dirname(file), { recursive: true });
  fs.writeFileSync(file, content);
}
for (const file of [
  'public/api/redsys/group-status.php', 'src/autoload.php',
  'src/Http/JsonResponse.php', 'src/Exception/SifException.php'
]) put(file, fs.readFileSync(path.join(root, file)));
put('config/sif.php', "<?php return ['internal_api'=>['key_id'=>'fake','secret'=>'fake']];\n");
put('src/Database/ConnectionFactory.php', [
  '<?php', 'namespace Prisma\\Sif\\Database;',
  'final class ConnectionFactory {',
  '  public static function make(array $config): \\PDO {',
  '    return new class extends \\PDO { public function __construct() {} };',
  '  }', '}',
].join('\n'));
put('src/Repository/InternalApiRequestRepository.php', [
  '<?php', 'namespace Prisma\\Sif\\Repository;',
  'final class InternalApiRequestRepository {}'
].join('\n'));
put('src/Service/InternalApiAuthenticator.php', [
  '<?php', 'namespace Prisma\\Sif\\Service;',
  'use Prisma\\Sif\\Exception\\SifException;',
  'final class InternalApiAuthenticator {',
  '  public function __construct(...$args) {}',
  '  public function authenticate(...$args): array {',
  "    $canary = 'CANARY_PASSWORD=NEVER-REFLECT-ME';",
  "    return match ((string) ($_SERVER['HTTP_X_SIMULATE_ERROR'] ?? '500')) {",
  "      '401' => throw SifException::unauthorized($canary),",
  "      '403' => throw SifException::forbidden($canary),",
  "      '404' => throw SifException::notFound($canary),",
  "      '409' => throw SifException::conflict($canary),",
  "      '422' => throw SifException::validation($canary),",
  "      '503' => throw SifException::unavailable($canary),",
  "      'ok', 'after' => ['roles' => ['PAYMENT_CHANNEL']],",
  "      default => throw new \\RuntimeException('PDO DSN /private/db: ' . $canary),",
  '    };', '  }', '}',
].join('\n'));
for (const name of [
  'RedsysPaymentIntentRepository',
  'RedsysNotificationRepository',
  'RedsysCallbackQueueRepository'
]) {
  put('src/Repository/' + name + '.php', [
    '<?php', 'namespace Prisma\\Sif\\Repository;',
    'final class ' + name + ' { public function __construct(...$args) {} }'
  ].join('\n'));
}
put('src/Domain/UuidGenerator.php', [
  '<?php', 'namespace Prisma\\Sif\\Domain;', 'final class UuidGenerator {}'
].join('\n'));
put('src/Service/RedsysGroupPaymentStatusService.php', [
  '<?php', 'namespace Prisma\\Sif\\Service;',
  'final class RedsysGroupPaymentStatusService {',
  '  public function __construct(...$args) {}',
  '  public function status(\\PDO $db, string $order, int $idpag, ?string $uuid = null): array {',
  "    if (($_SERVER['HTTP_X_SIMULATE_ERROR'] ?? '') === 'after') {",
  "      throw new \\RuntimeException('DB leak CANARY_PASSWORD=NEVER-REFLECT-ME');",
  '    }',
  "    return ['ds_order'=>$order,'idpag'=>$idpag,'status'=>'PENDING'];",
  '  }', '}',
].join('\n'));

async function freePort() {
  const s = net.createServer();
  await new Promise((resolve, reject) => {
    s.once('error', reject);
    s.listen(0, '127.0.0.1', resolve);
  });
  const p = s.address().port;
  await new Promise(resolve => s.close(resolve));
  return p;
}
function call(port, method, simulate, body, headers = {}) {
  return new Promise((resolve, reject) => {
    const req = http.request({
      host: '127.0.0.1', port, path: '/api/redsys/group-status.php',
      method, timeout: 4000, headers: {
        'X-Simulate-Error': simulate, 'Content-Type': 'application/json',
        ...headers,
      }
    }, res => {
      let text = '';
      res.setEncoding('utf8');
      res.on('data', c => text += c);
      res.on('end', () => resolve({ status: res.statusCode, body: text }));
    });
    req.on('timeout', () => req.destroy(new Error('HTTP timeout')));
    req.on('error', reject);
    req.end(body);
  });
}
async function main() {
  const port = await freePort();
  const server = spawn('php', [
    '-d', 'display_errors=0', '-S', '127.0.0.1:' + port,
    '-t', path.join(dir, 'public')
  ], { stdio: 'ignore', env: { ...process.env, SIF_ENV: 'development' } });
  let checks = 0;
  const valid = JSON.stringify({
    ds_order: '2026G001', idpag: 950,
    uuid_intent: '11111111-1111-4111-8111-111111111111',
  });
  try {
    let ready = false;
    for (let i = 0; i < 40; i++) {
      if (server.exitCode !== null) throw Error('PHP server exited');
      try {
        if ((await call(port, 'GET', '401')).status === 405) { ready = true; break; }
      } catch (_) { /* PHP startup */ }
      await new Promise(resolve => setTimeout(resolve, 70));
    }
    assert.ok(ready); checks++;
    for (const [body, code] of [
      ['x'.repeat(4097), 413],
      ['{', 422],
      [JSON.stringify({ ds_order: '2026G001', idpag: 950, uuid_intent: ['bad'] }), 422],
      [JSON.stringify({ ds_order: '2026G001', idpag: 950, uuid_intent: null }), 422],
      [JSON.stringify({ ds_order: '2026G001', idpag: 950, uuid_intent: '' }), 422],
    ]) {
      const response = await call(port, 'POST', 'ok', body);
      assert.equal(response.status, code); checks++;
      assert.ok(!response.body.includes('CANARY_PASSWORD')); checks++;
    }
    for (const [simulate, code, publicCode] of [
      ['401', 401, 'ACCESS_DENIED'], ['403', 403, 'ACCESS_DENIED'],
      ['404', 404, 'STATUS_NOT_FOUND'], ['409', 409, 'STATUS_UNAVAILABLE'],
      ['422', 422, 'INVALID_STATUS_REQUEST'], ['503', 503, 'STATUS_UNAVAILABLE'],
      ['500', 503, 'STATUS_UNAVAILABLE'], ['after', 503, 'STATUS_UNAVAILABLE']
    ]) {
      const reply = await call(port, 'POST', simulate, valid);
      assert.equal(reply.status, code, simulate); checks++;
      assert.deepEqual(JSON.parse(reply.body), { ok: false, error: publicCode }); checks++;
      assert.ok(!reply.body.includes('CANARY_PASSWORD') && !reply.body.includes('/private/db')); checks++;
      assert.ok(!reply.body.includes('Warning:') && !reply.body.includes('<html')); checks++;
    }
    const ok = await call(port, 'POST', 'ok', valid);
    assert.equal(ok.status, 200); checks++;
    assert.deepEqual(JSON.parse(ok.body), {
      ok: true, payment: { ds_order: '2026G001', idpag: 950, status: 'PENDING' }
    }); checks++;
    console.log('PASS UC016 group-status real HTTP public error boundary: ' + checks +
      ' assertions; synthetic DB/HMAC and no bank/SMTP');
  } finally {
    server.kill('SIGTERM');
    await new Promise(resolve => {
      if (server.exitCode !== null) return resolve();
      server.once('exit', resolve);
      setTimeout(resolve, 1000).unref();
    });
    fs.rmSync(dir, { recursive: true, force: true });
  }
}
main().catch(e => { console.error('UC016 GROUP STATUS HTTP FAIL:', e.message); process.exitCode = 1; });
