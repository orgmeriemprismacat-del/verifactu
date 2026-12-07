<?php
declare(strict_types=1);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\RecipientScopedCheckoutEndpoint as Api;
use Prisma\Sif\Service\RecipientScopedPaymentRuntimePolicy as Runtime;

$count = 0;
$check = static function (bool $ok, string $label) use (&$count): void {
    if (!$ok) throw new RuntimeException($label);
    ++$count;
};
$deny = static function (callable $operation, string $label) use ($check): void {
    try { $operation(); } catch (SifException $error) {
        $check(in_array($error->getCode(), [409, 422], true), $label);
        return;
    }
    throw new RuntimeException('Unexpectedly accepted: ' . $label);
};
$scope = ['source_type' => 'PACK', 'idpag' => 71];
Api::validateRequest('scope', $scope); $check(true, 'Only an authoritative source selector is required for preview');
foreach (['items','snapshot','billing','created_by','uuid_operation','recipient_map','ds_order'] as $field) {
    $deny(fn() => Api::validateRequest('scope', $scope + [$field => null]), 'Preview cannot accept ' . $field);
}
foreach (['71', 0, -1, 71.0, null] as $idpag) {
    $deny(fn() => Api::validateRequest('scope', ['source_type'=>'PACK','idpag'=>$idpag]), 'IDPAG is a positive JSON integer');
}
foreach (['CURS', 'pack', '', null, []] as $source) {
    $deny(fn() => Api::validateRequest('scope', ['source_type'=>$source,'idpag'=>71]), 'Only canonical active shared sources');
}
$status = $scope + ['ds_order' => '1234ABCD', 'uuid_intent' => '11111111-1111-4111-8111-111111111111'];
Api::validateRequest('status', $status); $check(true, 'Status binds the original source, IDPAG, intent and bank order');
$deny(fn() => Api::validateRequest('status', $scope), 'Status cannot select only a shared IDPAG');
$deny(fn() => Api::validateRequest('status', $status + ['uuid_payment' => 'external']), 'Status cannot nominate economic results');
$deny(fn() => Api::validateRequest('unknown', $scope), 'No caller-selected endpoint action');
$oldEnv = getenv('SIF_ENV'); $oldFlag = getenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED');
try {
    putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=1');
    foreach (['production','', 'unknown'] as $environment) {
        putenv('SIF_ENV=' . $environment);
        $deny(fn() => (new Runtime())->assertEnabled(), 'Production/unidentified environments stay disabled');
    }
    putenv('SIF_ENV=test'); (new Runtime())->assertEnabled(); $check(true, 'Explicit isolated test opt-in');
    putenv('SIF_ENV=preproduction'); (new Runtime())->assertEnabled(); $check(true, 'Explicit PRE opt-in');
    putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=0');
    $deny(fn() => (new Runtime())->assertEnabled(), 'Disabled by default before connections or nonce writes');
} finally {
    $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV=' . $oldEnv);
    $oldFlag === false ? putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED') : putenv('SIF_UC088_RECIPIENT_PAYMENTS_ENABLED=' . $oldFlag);
}
echo "UC088 authenticated recipient API contracts: {$count} PASS (no DB/network).\n";
