'use strict';
// UC-020/020a POST preview propagation. Source contract, no HTTP or PII access.
// In this staged rollout the server retains legacy GET support until all
// consumers have been inventoried. This test MUST NOT claim full GET closure.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '..');
const php = fs.readFileSync(path.join(root, 'ajax/calcularPreu.php'), 'utf8');
const js = fs.readFileSync(path.join(root, 'js1619773569/mostrarInscripcions.min.js'), 'utf8');
const test = fs.readFileSync(path.join(root, 'tests/uc020_preview_error_http_503_offline.php'), 'utf8');
const begin = js.indexOf('url: path + "ajax/calcularPreu.php"');
assert.ok(begin > -1, 'pricing endpoint is wired');
const end = js.indexOf('dataType: "html"', begin);
assert.ok(end > begin, 'pricing endpoint AJAX request closed');
const request = js.slice(begin, end);
assert.match(request, /method:\s*"POST"/, 'UI does not send document in GET query');
assert.doesNotMatch(request, /method:\s*"GET"/, 'no fallback to GET in maintained UI');
assert.ok(request.includes('doc : doc'), 'document included in POST form body');
assert.ok(php.includes("$previewMethod === 'POST' ? $_POST : $_GET"), 'server reads the POST form first');
assert.ok(php.includes("header('Cache-Control: private, no-store, max-age=0')"), 'private response not cached');
assert.ok(php.includes("header('Referrer-Policy: no-referrer')"), 'preview forbids referrer forwarding');
assert.ok(php.includes("header('X-Content-Type-Options: nosniff')"), 'preview content type is restricted');
assert.ok(test.includes("foreach (['POST', 'GET'] as $method)") &&
          test.includes("$_POST = $method === 'POST' ? $request : []") &&
          test.includes("$_GET = $method === 'GET' ? $request : []"),
          'full endpoint test covers POST and legacy GET with isolated inputs');
assert.ok(php.includes("['GET', 'POST']"), 'legacy GET is intentional and remains a TODO');
console.log('UC020 preview POST privacy source contract: 10 PASS; GET removal pending inventory');
