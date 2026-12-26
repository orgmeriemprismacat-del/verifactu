<?php

declare(strict_types=1);

/** Canonical UC-002 action parser + controller wiring. No session, HTTP, DB or CHARGE. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(2);
}
require_once dirname(__DIR__) . '/Uc002PaymentActionPolicy.php';

$passed = 0;
$failed = 0;
$check = static function (string $label, callable $verify) use (&$passed, &$failed): void {
    try {
        $verify();
        ++$passed;
        echo "PASS {$label}\n";
    } catch (Throwable $error) {
        ++$failed;
        echo "FAIL {$label}: {$error->getMessage()}\n";
    }
};

$check('missing action stays REGISTER_PAYMENT', static function (): void {
    if (Uc002PaymentActionPolicy::normalize([]) !== 'REGISTER_PAYMENT') {
        throw new RuntimeException('Missing action changed behavior');
    }
});
foreach (['REGISTER_PAYMENT', 'register_payment', ' REGISTER_PAYMENT ',
    'ISSUE_AND_PAY', 'issue_and_pay', "\tISSUE_AND_PAY\n"] as $value) {
    $check('valid action ' . var_export($value, true), static function () use ($value): void {
        $expected = strtoupper(trim($value));
        if (Uc002PaymentActionPolicy::normalize(['action' => $value]) !== $expected) {
            throw new RuntimeException('Action changed identity');
        }
    });
}
foreach (['', ' ', 'PAY', 'CHARGE', 'REFUND', 'CLAIM_PAYMENT', 'APPLY_CREDIT',
    'CANCEL', 'DELETE', 'UNKNOWN', null, false, true, 0, 1, [], ['REGISTER_PAYMENT']] as $value) {
    $check('reject action ' . var_export($value, true), static function () use ($value): void {
        try {
            Uc002PaymentActionPolicy::normalize(['action' => $value]);
        } catch (InvalidArgumentException $error) {
            if ($error->getCode() === 422) return;
            throw new RuntimeException('Expected HTTP 422 semantics');
        }
        throw new RuntimeException('Unknown action accepted');
    });
}

$check('controller uses policy before SIF client', static function (): void {
    $controller = file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/efectuarPagament.php');
    if (!is_string($controller)) throw new RuntimeException('Cannot read controller');
    $boot = strpos($controller, 'http_response_code(503);');
    $require = strpos($controller, "require_once \$root . '/Uc002PaymentActionPolicy.php';");
    $guard = strpos($controller, 'Uc002PaymentActionPolicy::normalize($input)');
    $client = strpos($controller, 'new SifInternalApiClient()');
    if ($boot === false || $require === false || $guard === false || $client === false
        || !($boot < $require && $require < $guard && $guard < $client)) {
        throw new RuntimeException('UC-002 action policy not enforced before dispatch');
    }
    if (str_contains($controller, "strtoupper(trim((string) (\$input['action']")) {
        throw new RuntimeException('Unsafe old action fallback remains');
    }
});

printf("UC002 action policy: %d PASS / %d FAIL\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
