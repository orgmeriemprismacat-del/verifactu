'use strict';
// Read-only contract: never expose WEB credentials through the protected DEV preflight.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const php = fs.readFileSync(path.join(root, 'sif/scripts/preflight-uc014-dev.php'), 'utf8');
const endpoint = fs.readFileSync(path.join(root, 'sif/public/api/dev-course-preflight.php'), 'utf8');
const bridge = fs.readFileSync(path.join(root, 'sif/src/Http/PayCheckoutWebDatabaseEnvironment.php'), 'utf8');
assert.ok(endpoint.includes("hash_equals($expected, $provided)"), 'probe must remain authenticated by the existing DEV POST token');
assert.ok(endpoint.includes("define('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED', true)"), 'no new public probe');
assert.ok(php.includes("PHP_SAPI !== 'cli' && !defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')"), 'direct HTTP bypass forbidden');
assert.ok(php.includes("'pay_checkout_web_db' => $payCheckoutWebDbProbe"), 'diagnostic is included in existing JSON');
assert.ok(php.includes("'GO_PAY_COURSE_BROWSER_WEB_DB_DEV'"), 'browser checkout has a distinct gate from SIF reader');
assert.ok(php.includes("'web_before_bridge_present'") && php.includes("'web_after_bridge_present'"),
  'diagnostic must distinguish private-INI source from the effective PHP environment');
assert.ok(php.includes("'router_bridge_wired'") && php.includes("PayCheckoutWebDatabaseEnvironment::apply()"));
assert.ok(php.includes("'/inc/WebDatabaseConfig.php'"), 'must inspect the deployed private checkout file');
assert.ok(php.includes("SELECT DATABASE()"), 'connectivity must only query the selected database');
assert.ok(php.includes("WEB_DATABASE_CONFIGURATION_INVALID"), 'retain fixed, secret-free error codes');
assert.ok(bridge.includes("PAY_WEB_DB_RUNTIME_CONFLICT"), 'do not bypass conflicting environment protection');
assert.doesNotMatch(php.slice(php.indexOf('// PAY-DEV browser checkout uses its own WEB DB credentials,'), php.indexOf('// Optional non-mutating connectivity')), 
  /echo\s+\$(?:checkoutWebDbConfig|checkoutError)|print_r|var_dump|SELECT\s+(?!DATABASE\()/i,
  'diagnostic must not disclose config values or execute business SQL');
console.log('PAY checkout WEB DB preflight diagnostics: static security contract PASS (not live hosting).');
