<?php

declare(strict_types=1);

/**
 * UC-016 PAY preflight regression without MySQL, HTTP, sessions or real money.
 * Assert individual balances, not just aggregate debt: 10+30 total with
 * 20+0 already paid must never offer a seemingly payable 20 EUR receipt.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once dirname(__DIR__) . '/app/inc/GroupBillingScopeReader.php';

$passed = 0;
$failed = 0;
$test = static function (string $name, callable $check) use (&$passed, &$failed): void {
    try {
        $check();
        ++$passed;
    } catch (Throwable $e) {
        ++$failed;
        fwrite(STDERR, 'FAIL ' . $name . ': ' . $e->getMessage() . PHP_EOL);
    }
};
$assert = static function (bool $ok): void {
    if (!$ok) throw new RuntimeException('Expected contract was not met');
};
$reject = static function (callable $check): void {
    try {
        $check();
    } catch (RuntimeException $e) {
        return;
    }
    throw new RuntimeException('Invalid participant balance was accepted');
};

$method = (new ReflectionClass(GroupBillingScopeReader::class))->getMethod('participantBalance');
foreach ([
    'unpaid' => ['200.00', '0.00', [20000, 0]],
    'partially paid' => ['200.00', '80.00', [20000, 8000]],
    'fully paid' => ['50.00', '50.00', [5000, 5000]],
    'free member alongside payable members' => ['0.00', '0.00', [0, 0]],
    'one cent charge' => ['0.01', '0.00', [1, 0]],
    'legacy decimal comma accepted' => ['12,50', '10,25', [1250, 1025]],
    'maximum supported single price' => ['9999999999.99', '9999999999.99', [999999999999, 999999999999]],
] as $name => [$price, $paid, $expected]) {
    $test($name, static function () use ($method, $price, $paid, $expected, $assert): void {
        $assert($method->invoke(null, $price, $paid) === $expected);
    });
}
foreach ([
    'overpaid member despite positive group aggregate' => ['10.00', '20.00'],
    'overpaid by one cent' => ['10.00', '10.01'],
    'zero price already paid' => ['0.00', '0.01'],
    'negative paid' => ['10.00', '-0.01'],
    'negative price' => ['-10.00', '0.00'],
    'third decimal in paid' => ['10.00', '1.001'],
    'exponent in paid' => ['100.00', '1e2'],
    'overlarge price' => ['10000000000.00', '0.00'],
    'nonnumeric paid' => ['10.00', 'not-money'],
] as $name => [$price, $paid]) {
    $test($name, static function () use ($method, $price, $paid, $reject): void {
        $reject(static fn () => $method->invoke(null, $price, $paid));
    });
}

$scope = file_get_contents(dirname(__DIR__) . '/app/inc/GroupBillingScopeReader.php');
$checkout = file_get_contents(dirname(__DIR__) . '/public/pagina_efectuar_pagament_grup_automatic.php');
if (!is_string($scope) || !is_string($checkout)) {
    fwrite(STDERR, 'FAIL source files unavailable' . PHP_EOL);
    exit(1);
}
foreach ([
    'participant invariant wired inside scope read' =>
        substr_count($scope, 'self::participantBalance(') === 1,
    'no GET fallback into bank checkout' =>
        str_contains($checkout, "if ((\$_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')"),
    'canonical IDPAG reader wired before database' =>
        str_contains($checkout, "GroupBillingScopeReader::canonicalIdpag(\$_POST['idPag'] ?? null)"),
    'bounded type classification is used on real mysqli' =>
        str_contains($checkout, 'GroupBillingScopeReader::activePaymentType(')
        && str_contains($checkout, '$preflightDb->connexio, $preflightIdpag'),
    'new classification does not use an unverified duplicate reader' =>
        !str_contains($checkout, '$stmtPreflight->bind_param('),
    'single type SQL limited to 2 distinct values' =>
        str_contains($scope, 'GROUP BY TIPUS_INSC LIMIT 2'),
    'one complete result required' =>
        str_contains($scope, '$stmt->num_rows !== 1')
        && str_contains($scope, '$stmt->fetch() !== true'),
    'IDPAG is bound as integer in type reader' =>
        str_contains($scope, "\$stmt->bind_param('i', \$idpag)"),
    'bank page uses canonical IDPAG without a second legacy query' =>
        str_contains($checkout, '$idPag = $preflightIdpag;')
        && !str_contains($checkout, 'SELECT c.NOM_CURS, c.CURS, i.TIPUS_INSC')
        && !str_contains($checkout, '$connexio = new ConnexioBBDDSTMT();'),
    'display fields never take an untrusted browser POST fallback' =>
        !str_contains($checkout, "(string) (\$_POST['dni'] ?? '')")
        && !str_contains($checkout, "(string) (\$_POST['nom-titular'] ?? '')")
        && !str_contains($checkout, "(string) (\$_POST['import'] ?? '')")
        && !str_contains($checkout, "(string) (\$_POST['importPagat'] ?? '')")
        && !str_contains($checkout, "(string) (\$_POST['email'] ?? '')"),
    'bank form has no legacy mail or unnecessary DB includes' =>
        !str_contains($checkout, 'include("./Mail.php");')
        && !str_contains($checkout, 'include("./ConnexioBBDD_PreparedStatment.php");')
        && str_contains($checkout, "require_once PrismaWebLayout::path('inc/apiRedsys.php');"),
    'SIF GRUP echoed fields are checked without lossy casts' =>
        str_contains($checkout, 'GroupBillingScopeReader::groupIntentEchoMatches(')
        && str_contains($scope, 'public static function groupIntentEchoMatches(')
        && !str_contains($checkout, "(int) (\$validatedGroupIntent['idpag'] ?? 0)")
        && str_contains($checkout, "throw new RuntimeException('GROUP_INTENT_CONTRACT_MISMATCH');"),
    'SIF GRUP terminal, amounts and status compared strictly as strings' =>
        str_contains($scope, "'expected_amount' => \$expectedAmount")
        && str_contains($scope, "'amount' => \$expectedAmount")
        && str_contains($scope, "'terminal' => \$expectedTerminal")
        && str_contains($scope, "'status' => 'PENDING'"),
    'GRUP amount and confirmation fields typed before monetary parser' =>
        str_contains($checkout, 'GroupBillingScopeReader::groupFormFields(')
        && str_contains($checkout, "\$groupFields['amount']")
        && str_contains($checkout, "\$groupFields['checkout_token']")
        && str_contains($checkout, "\$groupFields['billing_nonce']"),
    'no browser POST strings copied into final display' =>
        str_contains($checkout, "\$checkoutDisplayDni = '';")
        && !str_contains($checkout, "(string) (\$_POST['email'] ?? '')"),
    'database connect errors sanitized before intent' =>
        str_contains($checkout, 'PAY shared group/pack DB preflight unavailable:')
        && str_contains($checkout, 'http_response_code(503)'),
    'unknown classification errors cannot fall back to bank form' =>
        str_contains($checkout, '$knownType ? 409 : 503')
        && str_contains($checkout, 'http_response_code($denialStatus);')
        && str_contains($checkout, "exit('Aquest pagament no està disponible. Escriu a suport.informatic@prisma.cat.');"),
    'forbidden Origin retains HTTP 403' =>
        str_contains($checkout, '$exception->getCode() === 403')
        && str_contains($checkout, '? 403 : ($knownType ? 409 : 503)'),
    'no old conditional catch paths with empty type bypass' =>
        !str_contains($checkout, "if (\$groupCutoverEnabled && in_array('G', \$preflightTypes, true)) {\n                \$preflightDb->desconectarBD();"),
    'exact IDPAG parser rejects nonstrings before casting' =>
        str_contains($scope, '!is_string($value)')
        && str_contains($scope, '(string) (int) $value !== $value'),
    'type classification closes cursor on errors' =>
        str_contains($scope, "throw new RuntimeException('PAYMENT_GROUP_TYPE_UNAVAILABLE');")
        && str_contains($scope, '$stmt->close();'),
    'final exclusive SIF intent guard wired before merchant form' =>
        str_contains($checkout, 'GroupBillingScopeReader::assertPreparedIntent(')
        && str_contains($scope, 'public static function assertPreparedIntent(')
        && str_contains($scope, 'GROUPED_PAYMENT_INTENT_UNVERIFIED'),
    'old time-based order entirely retired from this route' =>
        !str_contains($checkout, '$id = time();')
        && !str_contains($checkout, '$order = strval($id);'),
    'old GET callback with personal data no longer constructible' =>
        !str_contains($checkout, 'realitzaPagamentGrupAutomatic.php?idPag='),
    'old merchant code fallback eliminated' =>
        !str_contains($checkout, '11250743')
        && str_contains($checkout, '$fuc = $packMerchantCode;'),
    'DS_ORDER always from confirmed SIF intent' =>
        str_contains($checkout, '$order = $hasPackIntent ? (string) $packOrder : (string) $groupOrder;')
        && str_contains($checkout, 'DS_MERCHANT_ORDER'),
    'receipt hidden field uses validated SIF DS_ORDER' =>
        str_contains($checkout, 'name="rebut" value="<?php echo htmlspecialchars((string) $order,'),
    'both MerchantURLs from verified SIF callback config' =>
        str_contains($checkout, '$url = $groupCallbackUrl;')
        && str_contains($checkout, '$url = $packCallbackUrl;'),
    'verified IDPAG used for bank page' =>
        str_contains($checkout, '$idPag = $preflightIdpag;'),
    'signed SIF group intent retained' =>
        str_contains($checkout, 'new SifRedsysGroupIntentClient()'),
    'signed SIF GRUP callback retained' =>
        str_contains($checkout, '$url = $groupCallbackUrl;'),
] as $name => $ok) {
    $test($name, static fn () => $assert($ok));
}

printf("UC-016 PAY group scope guard: PASS %d / FAIL %d\n", $passed, $failed);
exit($failed === 0 ? 0 : 1);
