'use strict';

// Static regression guards only. These do not certify a safe fiscal checkout.
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const file = path.join(__dirname, '..', 'pagina_efectuar_pagament_taller_automatic.php');
const source = fs.readFileSync(file, 'utf8');

assert.match(source, /getenv\('REDSYS_MERCHANT_CODE'\)/);
assert.match(source, /getenv\('REDSYS_MERCHANT_KEY'\)/);
assert.match(source, /getenv\('REDSYS_TERMINAL'\)/);
assert.match(source, /getenv\('REDSYS_GATEWAY_URL'\)/);
assert.match(source, /getenv\('SIF_REDSYS_EXPECTED_GATEWAY_HOST'\)/);
assert.match(source, /sis-t\.redsys\.es:25443\/sis\/realizarPago/);
assert.doesNotMatch(source, /\$kc\s*=\s*['"][^'"]{16,}['"]/);
assert.doesNotMatch(source, /\$fuc\s*=\s*["']\d{8,15}["']/);
assert.doesNotMatch(source, /<\?php\s+echo\s+\$_POST\s*\[/);
assert.match(source, /function\s+tallerPayEscape/);
assert.match(source, /htmlspecialchars/);
assert.match(source, /HTTP_HOST|REQUEST_METHOD/);
assert.match(source, /rawurlencode\(\(string\) \$dniTitularPag\)/);
assert.match(source, /action='<\?php echo tallerPayEscape\(\$gatewayUrl\)/);
assert.match(source, /Cache-Control: private, no-store/);
assert.match(source, /Referrer-Policy: no-referrer/);

const outputFields = [
  'codiCurs','titol','dni','nom-titular','nom-alumne',
  'import','importPagat','frac','email',
];
for (const field of outputFields) {
  assert.ok(source.includes("tallerPayEscape($_POST['" + field + "'] ?? '')"),
      'unescaped POST output: ' + field);
}
console.log('TALLER legacy credential/output contract: static review PASS (NO-GO for payment)');
