'use strict';
const {sourcePath} = require('./support/source-tree.cjs');
// Source-only nonce regression gate. Native PHP/Node, sessions, HTTP and SIF
// execution remain deferred. Exports allow isolated V8 with exact source text.
function inspectPayActionContract(sources) {
  const page = sources['web/pagina_confirmar_facturacio_automatic.php'];
  const helper = sources['web/inc/CourseBillingConfirmation.php'];
  const fixture = sources['web/tests/uc087_pay_correction_fixture.php'];
  const runner = sources['web/tests/uc087_pay_correction_no_db.php'];
  const checks = [];
  const check = (label, pass) => checks.push({label, passed: Boolean(pass)});
  check('existing challenge and action presence route corrections rather than begin',
    /\$confirmed = array_key_exists\('billing_csrf', \$posted\)\s*\|\| array_key_exists\('confirmar_facturacio', \$posted\);/.test(page));
  check('only exact string action 1 permits replacement consent',
    page.includes("$confirmationActionValid = ($posted['confirmar_facturacio'] ?? null) === '1';"));
  const callAt = page.indexOf('$result = CourseBillingConfirmation::confirm(');
  check('page passes parsed action validity to the existing session boundary',
    /\$approved, \$checkoutToken, \$billingCsrf, \$input, \$confirmationActionValid\s*\);/.test(page.slice(callAt)));
  check('typed CSRF challenge validation still precedes session confirmation',
    page.indexOf("if (!is_string($billingCsrf)") < callAt
      && page.indexOf("preg_match('/^[a-f0-9]{64}$/D', $billingCsrf)") < callAt);
  check('malformed action is not reflected or treated as recoverable fiscal text',
    !page.includes("$billing = $posted") && !page.includes('billingEscape($confirmationActionValid)')
      && !helper.includes("if ($error->getMessage() === 'BILLING_CONFIRMATION_POST_MALFORMED')"));
  check('existing callers retain their valid default action',
    helper.includes('array $billing, bool $actionValid = true): array'));
  const confirmAt = helper.indexOf('public static function confirm(');
  const endAt = helper.indexOf('public static function requireConfirmed(', confirmAt);
  const confirm = helper.slice(confirmAt, endAt);
  const auth = confirm.indexOf("!hash_equals($entry['csrf'], $csrf)");
  const stale = confirm.indexOf("throw new RuntimeException('BILLING_CONFIRMATION_STALE')");
  const revoke = confirm.indexOf("unset($_SESSION[self::SESSION_KEY]['confirmed']);");
  const action = confirm.indexOf('if (!$actionValid)');
  const normalize = confirm.indexOf('$canonical = self::normalize($billing);');
  const nonce = confirm.indexOf('$nonce = bin2hex(random_bytes(32));');
  check('CSRF failure exits before revoking any previous consent', auth >= 0 && stale > auth && revoke > stale);
  check('scope and expiry still authorize the correction before nonce revocation',
    confirm.includes("!hash_equals($entry['key'], $sessionKey)")
      && confirm.includes("(int) ($entry['expires_at'] ?? 0) <= time()"));
  check('action denial follows authentication and nonce revocation',
    revoke >= 0 && action > revoke);
  check('action denial precedes fiscal normalization and new nonce creation',
    action >= 0 && normalize > action && nonce > normalize);
  check('malformed action has its own refusal instead of synthetic fiscal fields',
    confirm.includes("throw new RuntimeException('BILLING_CONFIRMATION_POST_MALFORMED');")
      && !confirm.includes("$billing['name'] ="));
  check('malformed action is inside the session-closing failure boundary',
    /try \{\s*if \(!\$actionValid\) \{\s*throw new RuntimeException\('BILLING_CONFIRMATION_POST_MALFORMED'\);\s*\}\s*\$canonical = self::normalize\(\$billing\);\s*\} catch \(\\Throwable \$error\) \{\s*session_write_close\(\);/.test(confirm));
  check('only server-held payer is copied into the replacement consent',
    confirm.includes("'payer' => $entry['payer']") && !confirm.includes("$billing['payer']"));
  const cases = [
    ['missing_action', false], ['wrong_action', false], ['array_action', false],
    ['null_action', false], ['integer_action', false],
    ['missing_action_forged_csrf', true], ['array_action_forged_csrf', true],
    ['missing_action_expired', false], ['wrong_action_different_enrollment', true]
  ];
  for (const [name, oldUsable] of cases) {
    check('prepared real-page fixture covers ' + name,
      fixture.includes("case '" + name + "':")
        && runner.includes("'" + name + "' => [409, " + oldUsable + ', false, false]'));
  }
  return checks;
}
function runPayActionContract(sources) {
  const checks = inspectPayActionContract(sources);
  const failed = checks.filter(check => !check.passed);
  if (failed.length) throw new Error('UC087 PAY action contract: ' + JSON.stringify(failed));
  const page = 'web/pagina_confirmar_facturacio_automatic.php';
  const helper = 'web/inc/CourseBillingConfirmation.php';
  const actionBlock = "if (!$actionValid) {\n                throw new RuntimeException('BILLING_CONFIRMATION_POST_MALFORMED');\n            }";
  const mutations = [
    [page, "array_key_exists('billing_csrf', $posted)", 'false'],
    [page, "array_key_exists('confirmar_facturacio', $posted)", 'false'],
    [page, "($posted['confirmar_facturacio'] ?? null) === '1'", "($posted['confirmar_facturacio'] ?? null) == '1'"],
    [page, '$input, $confirmationActionValid', '$input'],
    [helper, 'bool $actionValid = true', 'bool $actionValid = false'],
    [helper, actionBlock, ''],
    [helper, "unset($_SESSION[self::SESSION_KEY]['confirmed']);", ''],
    [helper, "!hash_equals($entry['csrf'], $csrf)", 'false']
  ];
  for (const [file, before, after] of mutations) {
    const changed = {...sources, [file]: sources[file].replace(before, after)};
    if (changed[file] === sources[file] || inspectPayActionContract(changed).every(check => check.passed)) {
      throw new Error('UC087 PAY action contract missed mutation: ' + before);
    }
  }
  return {checks: checks.length, mutations: mutations.length, passed: true};
}
if (typeof module !== 'undefined') module.exports = {inspectPayActionContract, runPayActionContract};
if (typeof require !== 'undefined' && require.main === module) {
  const fs = require('node:fs'), path = require('node:path');
  const root = path.resolve(__dirname, '..', '..');
  const files = ['web/pagina_confirmar_facturacio_automatic.php',
    'web/inc/CourseBillingConfirmation.php', 'web/tests/uc087_pay_correction_fixture.php',
    'web/tests/uc087_pay_correction_no_db.php'];
  const sources = Object.fromEntries(files.map(file => [file, fs.readFileSync(sourcePath(path.join(root, file)), 'utf8')]));
  console.log(JSON.stringify(runPayActionContract(sources)));
}
