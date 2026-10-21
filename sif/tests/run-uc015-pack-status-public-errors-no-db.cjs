'use strict';
// Exercise REAL PACK endpoint, autoload and JsonResponse on loopback.
// Dependency doubles ONLY inject failures; no real DB, HMAC, Redsys or secrets.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const net = require('node:net');
const http = require('node:http');
const { spawn } = require('node:child_process');

const root = path.resolve(__dirname, '..');
const temp = fs.mkdtempSync(path.join(os.tmpdir(), 'uc015-pack-error-contract-'));
function write(name, source) {
  const target = path.join(temp, name);
  fs.mkdirSync(path.dirname(target), { recursive: true });
  fs.writeFileSync(target, source);
}
for (const name of [
  'public/api/redsys/pack-status.php', 'src/autoload.php',
  'src/Http/JsonResponse.php', 'src/Exception/SifException.php'
]) write(name, fs.readFileSync(path.join(root, name)));

write('config/sif.php', "<?php return ['internal_api'=>['key_id'=>'fake','secret'=>'fake']];\n");
write('src/Database/ConnectionFactory.php', [
  '<?php', 'namespace Prisma\\Sif\\Database;',
  'final class ConnectionFactory {',
  '  public static function make(array $config): \\PDO {',
  '    return new class extends \\PDO { public function __construct() {} };',
  '  }',
  '}'
].join('\n'));
write('src/Repository/InternalApiRequestRepository.php', [
  '<?php', 'namespace Prisma\\Sif\\Repository;',
  'final class InternalApiRequestRepository {}'
].join('\n'));
write('src/Service/InternalApiAuthenticator.php', [
  '<?php', 'namespace Prisma\\Sif\\Service;',
  'use Prisma\\Sif\\Exception\\SifException;',
  'final class InternalApiAuthenticator {',
  '  public function __construct(...$args) {}',
  '  public function authenticate(...$args): array {',
  "    $secret = 'CANARY_PASSWORD=NEVER-REFLECT-ME';",
  "    return match ((string) ($_SERVER['HTTP_X_SIMULATE_ERROR'] ?? '500')) {",
  "      '401' => throw SifException::unauthorized($secret),",
  "      '403' => throw SifException::forbidden($secret),",
  "      '404' => throw SifException::notFound($secret),",
  "      '409' => throw SifException::conflict($secret),",
  "      '422' => throw SifException::validation($secret),",
  "      '503' => throw SifException::unavailable($secret),",
  "      'after' => ['roles' => ['PAYMENT_CHANNEL']],",
  "      default => throw new \\RuntimeException('PDO DSN /private/db: ' . $secret),",
  '    };', '  }', '}'
].join('\n'));

// A fake authenticated actor can reach a fake status service that throws.
for (const name of ['RedsysPaymentIntentRepository','RedsysNotificationRepository','RedsysCallbackQueueRepository']) {
  write('src/Repository/'+name+'.php', ['<?php','namespace Prisma\\Sif\\Repository;',
    'final class '+name+' { public function __construct(...$args) {} }'].join('\n'));
}
write('src/Domain/UuidGenerator.php', ['<?php','namespace Prisma\\Sif\\Domain;',
  'final class UuidGenerator {}'].join('\n'));
write('src/Service/RedsysPackPaymentStatusService.php', [
  '<?php','namespace Prisma\\Sif\\Service;',
  'final class RedsysPackPaymentStatusService {',
  '  public function __construct(...$args) {}',
  "  public function status(...$args): array { throw new \\RuntimeException('DB query leaked CANARY_PASSWORD=NEVER-REFLECT-ME'); }",
  '}'].join('\n'));

async function freePort() {
  const server = net.createServer();
  await new Promise((resolve, reject) => {
    server.once('error', reject);
    server.listen(0, '127.0.0.1', resolve);
  });
  const port = server.address().port;
  await new Promise(resolve => server.close(resolve));
  return port;
}
function query(port, method, testcase) {
  return new Promise((resolve, reject) => {
    const req = http.request({
      host: '127.0.0.1', port, path: '/api/redsys/pack-status.php',
      method, timeout: 3000,
      headers: { 'X-Simulate-Error': testcase, 'Content-Type': 'application/json' }
    }, res => {
      let body = '';
      res.setEncoding('utf8');
      res.on('data', x => body += x);
      res.on('end', () => resolve({ status: res.statusCode, body }));
    });
    req.on('timeout', () => req.destroy(new Error('HTTP timeout')));
    req.on('error', reject);
    req.end(method === 'POST' ? (testcase === 'after' ? JSON.stringify({ds_order:'123456789012',idpag:950,uuid_intent:'00000000-0000-4000-8000-000000000004'}) : '{}') : undefined);
  });
}
async function run() {
  const port = await freePort();
  const php = spawn('php', [
    '-d', 'display_errors=0', '-S', '127.0.0.1:' + port,
    '-t', path.join(temp, 'public'),
  ], { stdio: 'ignore', env: { ...process.env, SIF_ENV: 'development', SIF_REDSYS_PACK_RETURN_READ_ENABLED: '1' } });
  let checks = 0;
  try {
    let ready = false;
    for (let i = 0; i < 40; i++) {
      if (php.exitCode !== null) throw Error('PHP exited during startup');
      try { if ((await query(port, 'GET', '401')).status === 405) { ready = true; break; } }
      catch (_) { /* socket starting */ }
      await new Promise(resolve => setTimeout(resolve, 70));
    }
    assert.ok(ready); checks++;
    for (const [id, httpStatus, publicCode] of [
      ['401',401,'ACCESS_DENIED'], ['403',403,'ACCESS_DENIED'],
      ['404',404,'STATUS_NOT_FOUND'], ['409',409,'STATUS_UNAVAILABLE'],
      ['422',422,'INVALID_STATUS_REQUEST'], ['503',503,'STATUS_UNAVAILABLE'],
      ['500',503,'STATUS_UNAVAILABLE'], ['after',503,'STATUS_UNAVAILABLE']
    ]) {
      const result = await query(port, 'POST', id);
      assert.equal(result.status, httpStatus, id); checks++;
      assert.deepEqual(JSON.parse(result.body), { ok: false, error: publicCode }); checks++;
      assert.ok(!result.body.includes('NEVER-REFLECT-ME')
        && !result.body.includes('/private/db'), 'internal diagnostics leaked'); checks++;
      assert.ok(!result.body.includes('<html') && !result.body.includes('Warning:'),
        'raw PHP diagnostics leaked'); checks++;
    }
    console.log('UC015 PACK public status failures (real HTTP): ' + checks + '/' + checks + ' PASS');
  } finally {
    php.kill('SIGTERM');
    await new Promise(resolve => {
      if (php.exitCode !== null) return resolve();
      php.once('exit', resolve);
      setTimeout(resolve, 1000).unref();
    });
    fs.rmSync(temp, { recursive: true, force: true });
  }
}
run().catch(error => {
  console.error('UC015 PACK public error FAIL: ' + error.message);
  process.exitCode = 1;
});
