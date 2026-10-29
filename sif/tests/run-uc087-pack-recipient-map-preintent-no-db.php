<?php
declare(strict_types=1);

/**
 * UC087 / DEC-UC088: no browser-supplied fiscal-recipient map can enter
 * Redsys PACK staging. Uses production guard via reflection; no PDO/network.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;

$method = new ReflectionMethod(
    RedsysPackPaymentIntentService::class, 'assertNoUntrustedFiscalRecipients'
);
$checks = 0;
$accept = static function (array $snapshot, string $label) use ($method, &$checks): void {
    $method->invoke(null, $snapshot);
    ++$checks;
    echo "PASS accepts {$label}\n";
};
$reject = static function (array $snapshot, string $label) use ($method, &$checks): void {
    try {
        $method->invoke(null, $snapshot);
    } catch (SifException $error) {
        if ($error->getCode() !== 409) {
            throw new RuntimeException($label . ': unexpected error code', 0, $error);
        }
        ++$checks;
        echo "PASS rejects {$label}\n";
        return;
    }
    throw new RuntimeException('FAIL accepted spoofed PACK recipient: ' . $label);
};

$base = [
    'pack' => ['ID_PACK' => 21],
    'items' => [
        ['ordinal' => 1, 'inscription' => ['ID' => 700, 'IDPAG' => 910]],
        ['ordinal' => 2, 'inscription' => ['ID' => 701, 'IDPAG' => 910]],
    ],
];
$accept($base, 'commercial scope without fiscal overrides');
$withOtherMetadata = $base;
$withOtherMetadata['confirmed_billing'] = ['name' => 'Synthetic recipient'];
$accept($withOtherMetadata, 'single confirmed billing (validated by separate policy)');

foreach ([
    'confirmed_pack_recipients', 'confirmed_recipients',
    'fiscal_recipients', 'billing_by_inscription',
    'recipient_by_inscription', 'billing_recipients',
    'recipient_partitions', 'recipient_map', 'recipients',
] as $field) {
    $injected = $base;
    // Even null is not permission for a caller-provided fiscal override.
    $injected[$field] = null;
    $reject($injected, 'root ' . $field);
}
foreach ([
    'billing', 'billing_recipient', 'fiscal_recipient', 'recipient',
    'recipient_key', 'recipient_map', 'recipient_partitions',
    'billing_recipients', 'fiscal_recipients',
    'billing_by_inscription', 'recipient_by_inscription',
] as $field) {
    $injected = $base;
    $injected['items'][0][$field] = ['nif' => '12345678Z'];
    $reject($injected, 'item ' . $field);
    $nested = $base;
    $nested['items'][1]['inscription'][$field] = ['nif' => '12345678Z'];
    $reject($nested, 'inscription ' . $field);
}
echo "UC087 one recipient per PACK intent before staging: {$checks} PASS (no DB, no Redsys).\n";
