<?php

declare(strict_types=1);

// UC-086 CLI boundary contract. Static source inspection; no includes of the
// scripts being checked and no DB, HTTP, bank, or external side effects.
if (PHP_SAPI !== 'cli') { exit(2); }
$root = dirname(__DIR__);
$checks = [
    'scripts/process-manual-payment.php' => [
        'CREATE', 'sif-cli-manual-payment', 'CLI_MANUAL_PAYMENT',
    ],
    'scripts/process-claim-payment.php' => [
        'LINK_CLAIM_PAYMENT', 'sif-cli-claim-payment', 'CLI_CLAIM_PAYMENT',
    ],
];
$passed = $failed = 0;
foreach ($checks as $path => [$action, $actor, $scope]) {
    $filename = $root . '/' . $path;
    $source = is_file($filename) ? file_get_contents($filename) : false;
    if (!is_string($source)) {
        echo "[FAIL] $path unavailable\n";
        ++$failed;
        continue;
    }
    $assertions = [
        'audited top-level transaction' =>
            str_contains($source, 'new PaymentActionGateway(')
            && str_contains($source, '$gateway->run('),
        'in-transaction business adapter' =>
            str_contains($source, '->registerByUuidInTransaction(')
            && str_contains($source, '->registerByNumVisibleInTransaction(')
            && !str_contains($source, '->registerByUuid(')
            && !str_contains($source, '->registerByNumVisible('),
        'trusted CLI actor and source' =>
            str_contains($source, "'actor_id' => '$actor'")
            && str_contains($source, "\$auditContext['source_channel'] = 'CLI'"),
        'typified action and redacted audit scope' =>
            str_contains($source, "'$action', 'SIF_API'")
            && str_contains($source, "'audit_scope' => '$scope'")
            && str_contains($source, "'invoice_selector_type'")
            && !str_contains($source, "'changeset' => \$input"),
        'production protection retained' =>
            str_contains($source, "if ((\$config['env'] ?? 'local') === 'production')"),
    ];
    foreach ($assertions as $name => $valid) {
        if ($valid) { echo "[PASS] $path: $name\n"; ++$passed; }
        else { echo "[FAIL] $path: $name\n"; ++$failed; }
    }
}
echo "$passed PASS / $failed FAIL (static source contract only)\n";
exit($failed === 0 && $passed === 10 ? 0 : 1);
