<?php

declare(strict_types=1);

/** UC-023 source contract only: no SIF DB, HTTP or payment registration. */
$source = file_get_contents(dirname(__DIR__, 2) . '/sif/public/api/payments/installment.php');
if (!is_string($source)) {
    fwrite(STDERR, "Missing canonical UC023 installment entrypoint\n");
    exit(2);
}
$passed = 0;
$check = static function (bool $condition, string $description) use (&$passed): void {
    if (!$condition) {
        throw new RuntimeException('UC023 postcommit boundary regression: ' . $description);
    }
    ++$passed;
};
try {
    token_get_all($source, TOKEN_PARSE);
    $gatewaySource=file_get_contents(dirname(__DIR__).'/src/Service/InternalInstallmentPaymentGateway.php');
    token_get_all($gatewaySource,TOKEN_PARSE);
    $check(substr_count($source, '$gateway->register(') === 1,
        'exactly one financial registration call');
    $commitPoint = strpos($source, '$result=$gateway->register($db,$actor,$payload,$guard,$postCommit);');
    $closure = strpos($source, '$postCommit=static function');
    $guard = strpos($source, "if ((\$result['ok'] ?? null) === true)", $closure ?: 0);
    $autoload = strpos($source, 'class_exists(Uc023WebPaymentProjectionRuntime::class)', $guard ?: 0);
    $projection = strpos($source, "->afterCommit(\$db, \$config, \$payload, \$result)", $autoload ?: 0);
    $check($commitPoint !== false && $closure !== false && $guard !== false && $autoload !== false && $projection !== false
        && $closure < $guard && $guard < $autoload && $autoload < $projection && $projection < $commitPoint,
        'projection is the confirmed-payment-only callback passed to the gateway');
    $after=strpos($gatewaySource,'return $postCommit!==null?$postCommit($result):$result;');
    $nativeBranches=array_map(static fn(string $method)=>strpos($gatewaySource,'$result=$this->installments->'.$method.'('),
        ['registerWorkspaceByUuid','registerByUuid','registerByNumVisible']);
    $check($after!==false && !in_array(false,$nativeBranches,true) && max($nativeBranches)<$after,
        'each native financial branch returns before the postcommit callback');
    $check(str_contains($gatewaySource,'return $editionGuard($expectedInvoice,fn($verify)=>$run($verify,$expectedInvoice));')
        && str_contains($source,'CourseCancellationIngressFence::withInvoiceDebt('),
        'DEV guard wraps financial registration and postcommit together');
    $verifyPoint=strpos($gatewaySource,'$verifyCoverage($transactionDb);');
    $auditPoint=strpos($gatewaySource,'$this->audit->succeeded(');
    $check($verifyPoint!==false && $auditPoint!==false && $verifyPoint<$auditPoint
        && str_contains($gatewaySource,'findByNumVisible($transactionDb,$numVisible,true)'),
        'transactional coverage and visible invoice binding verified before successful audit');
    $prefix = substr($source, $guard, $autoload - $guard);
    $check(str_contains($prefix, 'try {'), 'optional class autoload protected by catch');
    $check(str_contains(substr($source, $autoload), "'UC023_WEB_PROJECTION_DEPENDENCY_NOT_INSTALLED'"),
        'missing dependency returns PENDING');
    $check(str_contains(substr($source, $projection), "'UC023_WEB_FAMILY_PROJECTION_PENDING_OR_REVIEW'"),
        'projection error returns PENDING');
    $check(str_contains($source, "'retry_payment' => false"),
        'postcommit never requests payment replay');
    $check(str_contains($source, 'JsonResponse::send($result);'),
        'original confirmed ACK is returned');
    printf("UC023 SIF postcommit bridge source boundary: %d PASS / 0 FAIL (static, no DB)\n", $passed);
} catch (Throwable $failure) {
    fwrite(STDERR, $failure->getMessage() . "\n");
    exit(1);
}
