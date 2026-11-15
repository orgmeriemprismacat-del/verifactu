'use strict';
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const source = fs.readFileSync(path.join(__dirname, '..', 'public', 'pay-web.php'), 'utf8');
const required = [
  'PAY_WEB_PRIVATE_CHECKOUT_ROOT_NOT_READY',
  'PAY_WEB_PRIVATE_CHECKOUT_FILE_NOT_READY',
  "PAY checkout failure: "
];
for (const marker of required) assert.ok(source.includes(marker), 'missing ' + marker);
assert.match(source, /if \(\$runtime === false \|\| \$runtime === \$public/);
assert.match(source, /realpath\(\$runtime \. '\/' \. \$route\['file'\]\)/);
assert.match(source, /http_response_code\(503\)/);
assert.ok(!source.includes('error_log($configuredRoot)'));
assert.ok(!source.includes('error_log($runtime)'));
assert.ok(!source.includes('error_log($_POST)'));
assert.ok(source.includes("exit('El servei de pagament no està disponible temporalment. Escriu a suport.informatic@prisma.cat.')"));
console.log('PAY private root diagnostic code PASS (static; no FTP/HTTP)');
