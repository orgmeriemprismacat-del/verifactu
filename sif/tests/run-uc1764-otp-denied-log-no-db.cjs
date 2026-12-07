'use strict';
/**
 * UC-1764: offline source contract for protected OTP 403/409 diagnostics.
 * Does not contact PAY, mail, databases or Redsys.
 */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const pay = fs.readFileSync(path.join(__dirname, '../public/pay-web.php'), 'utf8');
const denied = pay.indexOf('UC1764_OTP_DENIED trace=');
assert.ok(denied > 0, 'PAY must record rejected OTP requests');
const denialBlock = pay.slice(pay.lastIndexOf('} elseif (in_array($status, [403, 409], true)) {', denied),
  pay.indexOf("        echo json_encode(['ok' => false, 'error' => 'ACCESS_UNAVAILABLE'", denied));
assert.ok(denialBlock.startsWith('} elseif'), 'only HTTP 403 and 409 produce denial logs');
for (const reason of [
  'PAYMENT_OTP_CHECKOUT_TOKEN_INVALID', 'PAYMENT_OTP_SCOPE_NOT_PAYABLE',
  'PAYMENT_OTP_LINK_REVOKED', 'PAYMENT_OTP_CONTACT_REVOKED',
  'PAYMENT_OTP_SCOPE_AMBIGUOUS', 'PAYMENT_OTP_CONTACT_CHANGED',
]) assert.ok(denialBlock.includes("'" + reason + "' =>"), 'safe reason for ' + reason);
for (const field of ['trace=', ' action=', ' stage=', ' status=', ' reason=']) {
  assert.ok(denialBlock.includes(field), 'private log must contain ' + field);
}
assert.ok(pay.includes('UC1764_OTP_FAILED trace='), 'existing 503 diagnostics remain');
assert.ok(pay.includes("header('X-Prisma-Payment-Access-Trace: ' . $trace)"),
  'opaque reference remains available in browser diagnostics');
assert.ok(pay.includes("'error' => 'ACCESS_UNAVAILABLE'"), 'public response stays generic');
const logStart = denialBlock.indexOf("error_log('UC1764_OTP_DENIED trace='");
const logStatement = denialBlock.slice(logStart, denialBlock.indexOf(');', logStart) + 2);
assert.ok(logStart >= 0 && logStatement.includes('. $trace'), 'log uses opaque trace');
for (const forbidden of ['$error->getMessage()', '$_POST', '$_COOKIE', '$_SERVER', '$token', '$contact']) {
  assert.ok(!logStatement.includes(forbidden), 'private log must not expose ' + forbidden);
}
console.log('UC-1764 OTP 403/409 safe diagnostic contract: PASS (static only)');
