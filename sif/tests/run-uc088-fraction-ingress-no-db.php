<?php

declare(strict_types=1);

// UC-088: prevent a selected recipient fraction being silently discarded and
// replaced by a full PACK/GRUP Redsys receipt. No DB, banking or HTTP.
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\SharedPaymentFractionIngressBoundary as Boundary;

$checks = 0;
$ok = static function (bool $value, string $label) use (&$checks): void {
    if (!$value) throw new RuntimeException('UC-088 ingress FAIL: ' . $label);
    ++$checks;
};
$reject = static function (array $payload, int $code, string $label) use ($ok): void {
    try {
        Boundary::assertNoIgnoredSelection($payload);
    } catch (SifException $error) {
        $ok($error->getCode() === $code, $label . ' error code');
        return;
    }
    throw new RuntimeException('UC-088 ingress FAIL: accepted ' . $label);
};

// Canonical full-scope PACK/GRUP confirmations must remain unaffected.
$pack = [
    'source_type' => 'PACK', 'idpag' => 71,
    'billing_confirmation' => [
        'pack_scope' => ['idpag' => 71, 'inscription_ids' => [11, 12]],
        'billing' => ['name' => 'Company', 'nif' => 'A11111111'],
        'payer' => ['name' => 'Card holder'],
    ],
    'snapshot' => [
        'confirmed_pack_scope' => ['idpag' => 71, 'inscription_ids' => [11, 12]],
        'items' => [
            ['inscription' => ['ID' => 11], 'course' => ['title' => 'One']],
            ['inscription' => ['ID' => 12], 'course' => ['title' => 'Two']],
        ],
    ],
];
Boundary::assertNoIgnoredSelection($pack);
$ok(true, 'normal full-pack snapshot accepted');
$group = $pack;
$group['source_type'] = 'GRUP';
$group['billing_confirmation']['group_scope'] = ['idpag' => 71, 'inscription_ids' => [11, 12]];
unset($group['billing_confirmation']['pack_scope'], $group['snapshot']['confirmed_pack_scope']);
$group['snapshot']['confirmed_group_scope'] = ['idpag' => 71, 'inscription_ids' => [11, 12]];
Boundary::assertNoIgnoredSelection($group);
$ok(true, 'normal full-group snapshot accepted');

// A selected fiscal fraction cannot disappear at SIF's internal API boundary.
$forbidden = [
    'selected_inscription_ids', 'selected_line_uuids', 'line_allocations',
    'selected_payment_scope', 'confirmed_payment_scope', 'payment_scope',
    'recipient_payment_scope', 'confirmed_recipient_payment_scope', 'payment_recipient_key',
    'receipt_recipient_key', 'fraction_recipient_key',
    'payment_inscription_ids', 'fraction_inscription_ids',
    'fiscal_payment_recipient',
];
foreach ($forbidden as $key) {
    $payload = $pack; $payload[$key] = null;
    $reject($payload, 409, 'top-level ' . $key . ' even when null');
    $payload = $pack; $payload['billing_confirmation'][$key] = [];
    $reject($payload, 409, 'confirmation ' . $key);
    $payload = $pack; $payload['snapshot']['items'][1]['inscription'][$key] = ['11'];
    $reject($payload, 409, 'frozen inscription ' . $key);
}
$payload = $group;
$payload['billing_confirmation']['group_scope']['payment_scope'] = ['recipient' => 'B'];
$reject($payload, 409, 'nested group fiscal payment scope');
$payload = $pack;
$payload['snapshot']['payment']['selected_inscription_ids'] = [11];
$reject($payload, 409, 'frozen payment selection');
$payload = $pack;
$payload['billing_confirmation']['billing']['receipt_recipient_key'] = 'NIF:A11111111';
$reject($payload, 409, 'nested billing recipient selection');

// Empty, unrelated commercial metadata is not a recipient selector.
$payload = $pack;
$payload['snapshot']['items'][0]['course']['metadata'] = ['discount' => '0.00'];
Boundary::assertNoIgnoredSelection($payload);
$ok(true, 'legitimate metadata preserved');
$large = $pack;
$large['snapshot']['items'] = [];
for ($i = 1; $i <= 2000; ++$i) {
    $large['snapshot']['items'][] = [
        'inscription' => ['ID' => $i, 'name' => 'Student'],
        'course' => ['title' => 'Course', 'price' => '100.00'],
    ];
}
Boundary::assertNoIgnoredSelection($large);
$ok(true, 'bounded 2000-item trusted snapshot accepted');

// Optional isolated execution for environments with a minimal exact-blob
// checkout; CI without this flag additionally verifies real service wiring.
if (in_array('--pure-only', $argv ?? [], true)) {
    echo "UC-088 ignored fraction ingress (pure): {$checks} PASS, 0 FAIL (no DB)\n";
    exit(0);
}

// Real integration points must call the guard BEFORE normalization/staging.
$wires = [
    'RedsysPackPaymentIntentService.php' => [
        'public function create(', 'SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);',
        '$snapshot = $input',
    ],
    'RedsysGroupPaymentIntentService.php' => [
        'public function create(', 'SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);',
        '$snapshot = $this->legacySnapshots->loadByIdpag(',
    ],
    'PackBillingConfirmationPolicy.php' => [
        'public static function normalize(', 'SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($raw);',
        'CourseBillingConfirmationPolicy::normalize($raw)',
    ],
    'GroupBillingConfirmationPolicy.php' => [
        'public static function normalize(', 'SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($input);',
        'CourseBillingConfirmationPolicy::normalize($input)',
    ],
    'SharedSingleRecipientWorkerBoundary.php' => [
        'public static function assertSupported(', 'SharedPaymentFractionIngressBoundary::assertNoIgnoredSelection($snapshot);',
        "foreach ([",
    ],
];
foreach ($wires as $filename => [$start, $needle, $after]) {
    $source = file_get_contents(dirname(__DIR__) . '/src/Service/' . $filename);
    $position = is_string($source) ? strpos($source, $needle) : false;
    $ok(is_string($source) && strpos($source, $start) !== false && $position !== false,
        $filename . ' wired');
    $later = strpos((string) $source, $after);
    $ok($later !== false && $position !== false && $later > $position,
        $filename . ' guard precedes commercial staging/normalization');
}
// The PAY SIF bundle must retain the prebank ingress guard, fiscal scope
// policy and the audited first-payment locked reader/planner. Omission would
// make a later SIF route fail at runtime (even if code tests pass).
$manifestPath = dirname(__DIR__) . '/config/pay-domain-deployment.json';
$manifestText = file_get_contents($manifestPath);
$manifest = is_string($manifestText) ? json_decode($manifestText, true) : null;
$files = is_array($manifest) ? ($manifest['sifFiles'] ?? null) : null;
$ok(is_array($files), 'release manifest exposes complete SIF file list');
foreach ([
    'src/Service/SharedPaymentFiscalRecipientScopePolicy.php',
    'src/Service/SharedPaymentFractionIngressBoundary.php',
    'src/Repository/PackRecipientLockedUnbilledScopeRepository.php',
    'src/Service/PackRecipientPaymentSlicePlanner.php',
    'src/Service/PackRecipientScopedPaymentConsentPolicy.php',
] as $required) {
    $ok(is_array($files) && count(array_filter(
        $files, static fn ($item): bool => $item === $required
    )) === 1, 'release includes exactly one ' . $required);
}
echo "UC-088 ignored fraction ingress: {$checks} PASS, 0 FAIL (pure/static, no DB)\n";
