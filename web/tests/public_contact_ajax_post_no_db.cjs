#!/usr/bin/env node
'use strict';
// Real PHP controller tests without MySQL or SMTP. They exercise JSON AJAX
// success/error responses and the original non-JS POST/Redirect/GET fallback.
const assert = require('node:assert/strict');
const path = require('node:path');
const {spawnSync} = require('node:child_process');
const {sourcePath} = require('./support/source-tree.cjs');

const php = process.env.PHP_BINARY || 'php';
const entry = sourcePath(path.resolve(__dirname, '../pagina_contacte.php'));
const token = 'a'.repeat(64);
const fields = {
  name: 'Núria Prova', email: 'prova@example.org', telf: '678 123 687',
  message: 'Consulta de prova sense enviament real.',
  comprovaSpam: '', csrf_token: token
};
const bootstrap = String.raw`
declare(strict_types=1);
$scenario = json_decode($argv[2], true, 512, JSON_THROW_ON_ERROR);
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['HTTP_HOST'] = 'web-dev.prisma.cat';
$_SERVER['REQUEST_URI'] = '/contacte';
$_SERVER['CONTENT_TYPE'] = 'application/x-www-form-urlencoded;charset=UTF-8';
$_SERVER['HTTP_ORIGIN'] = $scenario['origin'] ?? 'https://web-dev.prisma.cat';
$_SERVER['HTTP_SEC_FETCH_SITE'] = $scenario['fetchSite'] ?? 'same-origin';
$_SERVER['HTTP_ACCEPT'] = $scenario['ajax'] === false ? 'text/html' : 'application/json';
if ($scenario['ajax'] !== false) {
    $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
}
$_POST = $scenario['post'];
$_GET = [];
$_SERVER['CONTENT_LENGTH'] = (string) strlen(http_build_query($_POST));
if (!empty($scenario['session'])) {
    session_name('PRISMA_CONTACT_DEV');
    session_start();
    $_SESSION['prisma_contact_csrf'] = $scenario['sessionToken'] ?? str_repeat('a', 64);
    if (!empty($scenario['recent'])) $_SESSION['prisma_contact_last_submit'] = time();
}
register_shutdown_function(static function (): void {
    $code = http_response_code();
    fwrite(STDERR, "CONTACT_STATUS=" . (is_int($code) ? $code : 0) . PHP_EOL);
});
require $argv[1];
`;
function request(options = {}) {
  const scenario = {
    ajax: true, session: true, post: fields, ...options
  };
  const result = spawnSync(php, ['-d', 'display_errors=1', '-r', bootstrap,
    entry, JSON.stringify(scenario)], {
    encoding: 'utf8', timeout: 8000,
    env: {
      ...process.env, SIF_ENV: 'development',
      WEB_CONTACT_READ_ONLY_ENABLED: '1',
      WEB_CONTACT_FORM_ENABLED: options.formEnabled === false ? '0' : '1',
      WEB_DEV_SMTP_MODE: 'mock'
    }
  });
  if (result.error) throw result.error;
  assert.equal(result.status, 0, 'PHP process exits normally: ' + result.stderr);
  const status = result.stderr.match(/CONTACT_STATUS=(\d+)/);
  assert.ok(status, 'PHP response status captured: ' + result.stderr);
  assert.doesNotMatch(result.stderr, /Warning:|Fatal error:|Notice:/,
    'No PHP warning or fatal');
  assert.ok(!result.stdout.includes(fields.email), 'Do not echo user email');
  assert.ok(!result.stdout.includes(fields.message), 'Do not echo message');
  return {
    status: Number(status[1]),
    body: result.stdout ? JSON.parse(result.stdout) : null
  };
}

const valid = request();
assert.equal(valid.status, 200);
assert.equal(valid.body.ok, true);
assert.equal(valid.body.code, 'MOCK_NOT_SENT');
assert.match(valid.body.message, /No s’ha enviat cap correu/);
assert.match(valid.body.csrf_token, /^[a-f0-9]{64}$/);
assert.notEqual(valid.body.csrf_token, token, 'Rotate CSRF for the still-open page');

const badEmail = request({post: {...fields, email: 'incorrecte'}});
assert.equal(badEmail.status, 422);
assert.equal(badEmail.body.ok, false);
assert.equal(badEmail.body.code, 'WEB_CONTACT_INVALID_REQUEST');

const wrongCsrf = request({sessionToken: 'b'.repeat(64)});
assert.equal(wrongCsrf.status, 403);
assert.equal(wrongCsrf.body.code, 'WEB_CONTACT_CSRF_REJECTED');

const otherOrigin = request({origin: 'https://www.prisma.cat'});
assert.equal(otherOrigin.status, 403);
assert.equal(otherOrigin.body.code, 'WEB_CONTACT_ORIGIN_REJECTED');
assert.ok(!otherOrigin.body.csrf_token, 'Do not leak CSRF token to other origin');

const invalidFetchSite = request({fetchSite: 'cross-site'});
assert.equal(invalidFetchSite.status, 403);
assert.equal(invalidFetchSite.body.code, 'WEB_CONTACT_ORIGIN_REJECTED');

const throttled = request({recent: true});
assert.equal(throttled.status, 429);
assert.equal(throttled.body.code, 'WEB_CONTACT_RATE_LIMITED');

const disabled = request({formEnabled: false});
assert.equal(disabled.status, 405);
assert.equal(disabled.body.code, 'METHOD_NOT_ALLOWED');

const fallback = request({ajax: false});
assert.equal(fallback.status, 303, 'Native POST retains redirect to GET');
assert.equal(fallback.body, null, 'Native POST does not render JSON');

console.log('WEB contact AJAX POST JSON: PASS (8 cases; no DB/SMTP/HTTP)');
