<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\Uc116EnrollmentFailureDiagnostic;
use Prisma\Sif\Service\Uc020bEnrollmentEvidenceBridge;

$names = [
    'SIF_ENV', 'SIF_UC020B_INTAKE_DEV_ENABLED',
    'SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED',
    'SIF_UC020B_INTAKE_REQUEST_ROLES_JSON',
    'SIF_UC020B_INTAKE_PENDING_STATES_JSON',
    'SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON',
    'SIF_UC020B_INTAKE_RULES_JSON',
];
$original = [];
foreach ($names as $name) $original[$name] = getenv($name);
$checks = 0;
$check = static function(bool $ok, string $label) use (&$checks): void {
    if (!$ok) throw new RuntimeException('UC020b shape regression: '.$label);
    ++$checks;
};
$defaults = [
    'SIF_UC020B_INTAKE_REQUEST_ROLES_JSON' => '["WEB_SUBMIT"]',
    'SIF_UC020B_INTAKE_PENDING_STATES_JSON' => '["PENDING_VALIDATION"]',
    'SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON' => '["BENEFICIARY"]',
    'SIF_UC020B_INTAKE_RULES_JSON' =>
        '{"5":{"rule_code":"UC020B_DISCOUNT_5","rule_version":"v1","product_codes":["TOTS"]}}',
];
$load = static function(array $overrides = []) use ($defaults): array {
    foreach (array_merge($defaults, $overrides) as $name => $value) {
        putenv($name.'='.$value);
    }
    return require dirname(__DIR__).'/config/uc020b-intake.php';
};
$reject = static function(array $overrides, string $expected) use ($load, $check): void {
    try { $load($overrides); }
    catch (RuntimeException $error) {
        $check($error->getCode() === 503 && $error->getMessage() === $expected, $expected);
        return;
    }
    throw new RuntimeException('Malformed intake policy accepted: '.$expected);
};
try {
    putenv('SIF_ENV=development');
    putenv('SIF_UC020B_INTAKE_DEV_ENABLED=1');
    putenv('SIF_UC020B_ENROLLMENT_EVIDENCE_DEV_ENABLED=1');

    $policy = $load();
    $check($policy['rules'][5]['product_codes'] === ['TOTS'], 'valid reference policy');
    $check($policy['request_roles'] === ['WEB_SUBMIT'], 'role list retained');

    $reject(['SIF_UC020B_INTAKE_REQUEST_ROLES_JSON'=>'{"WEB_SUBMIT":true}'],
        'UC020B_INTAKE_REQUEST_ROLES_INVALID');
    $reject(['SIF_UC020B_INTAKE_REQUEST_ROLES_JSON'=>'["web submit"]'],
        'UC020B_INTAKE_REQUEST_ROLES_INVALID');
    $reject(['SIF_UC020B_INTAKE_PENDING_STATES_JSON'=>'{"state":"PENDING_VALIDATION"}'],
        'UC020B_INTAKE_PENDING_STATES_INVALID');
    $reject(['SIF_UC020B_INTAKE_BENEFICIARY_ROLES_JSON'=>'{"role":"BENEFICIARY"}'],
        'UC020B_INTAKE_BENEFICIARY_ROLES_INVALID');
    $reject(['SIF_UC020B_INTAKE_RULES_JSON'=>'[{"rule_code":"X"}]'],
        'UC020B_INTAKE_RULES_INVALID');
    $reject(['SIF_UC020B_INTAKE_RULES_JSON'=>'{"5":"invalid"}'],
        'UC020B_INTAKE_RULES_INVALID');
    $reject(['SIF_UC020B_INTAKE_RULES_JSON'=>
        '{"5":{"rule_code":"UC020B_DISCOUNT_5","rule_version":"v1","product_codes":"TOTS"}}'],
        'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID');
    $reject(['SIF_UC020B_INTAKE_RULES_JSON'=>
        '{"5":{"rule_code":"UC020B_DISCOUNT_5","rule_version":"v1","product_codes":{"TOTS":true}}}'],
        'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID');
    $reject(['SIF_UC020B_INTAKE_RULES_JSON'=>
        '{"5":{"rule_code":"UC020B_DISCOUNT_5","rule_version":"v1","product_codes":["bad product"]}}'],
        'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID');

    foreach ([
        'UC020B_INTAKE_REQUEST_ROLES_INVALID',
        'UC020B_INTAKE_RULES_INVALID',
        'UC020B_INTAKE_RULE_PRODUCT_CODES_INVALID',
    ] as $reason) {
        $check(Uc116EnrollmentFailureDiagnostic::reason(new RuntimeException($reason, 503)) === $reason,
            'allowlisted '.$reason);
    }
    $check(Uc116EnrollmentFailureDiagnostic::reason(new TypeError('private type details')) === 'PHP_TYPE_ERROR',
        'type error redacted');
    $check(Uc116EnrollmentFailureDiagnostic::reason(
        new Error('Class "Prisma\\Sif\\Service\\MissingClass" not found')
    ) === 'PHP_CLASS_NOT_DEPLOYED', 'missing class redacted');
    $check(Uc116EnrollmentFailureDiagnostic::reason(
        new Error('Call to undefined method Prisma\\Sif\\Service\\Bridge::method()')
    ) === 'PHP_METHOD_NOT_FOUND', 'missing method redacted');

    // Direct callers cannot bypass the configuration loader's shape checks.
    $fake = new class extends PDO {
        public function __construct() {}
        public function inTransaction(): bool { return false; }
        public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
            throw new RuntimeException('Should never touch a database on invalid policy');
        }
    };
    $invalid = $policy;
    $invalid['request_roles'] = 'WEB_SUBMIT';
    try {
        (new Uc020bEnrollmentEvidenceBridge($invalid))->stage(
            $fake, $fake, 42, 712, str_repeat('a',64),
            'WEB_UC116_BRIDGE', 'WEB_SUBMIT', 3600
        );
        throw new RuntimeException('Direct service accepted invalid shape');
    } catch (SifException $error) {
        $check($error->getCode() === 503, 'direct service fails closed before DB');
    }
} finally {
    foreach ($original as $name => $old) {
        $old === false ? putenv($name) : putenv($name.'='.$old);
    }
}
$manifest = json_decode(
    file_get_contents(dirname(__DIR__).'/config/pay-domain-deployment.json'),
    true, 512, JSON_THROW_ON_ERROR
);
$check(in_array('src/Http/Uc116EnrollmentFailureDiagnostic.php',
    $manifest['sifFiles'] ?? [], true), 'PAY-DEV manifest has UC116 diagnostics');
echo 'UC020b intake policy shapes: '.$checks.' PASS (pure, no DB/HTTP)'.PHP_EOL;
