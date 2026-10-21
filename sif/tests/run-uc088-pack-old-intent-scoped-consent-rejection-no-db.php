<?php

declare(strict_types=1);

/**
 * DEC-UC088: existing PACK single-recipient writer must never silently
 * ignore a caller's selected per-recipient payment scope.
 * Real production class methods and fake PDO, no database or Redsys.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;

final class Uc088DeniedLegacyPdo extends PDO
{
    public int $queries = 0;
    public function __construct() {}
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        ++$this->queries;
        throw new RuntimeException('Unsafe DB call before UC088 selector rejection');
    }
}

$checks = 0;
function expectUc088Rejected(callable $call, string $case): void
{
    global $checks;
    try {
        $call();
    } catch (SifException $e) {
        if ($e->getCode() !== 409) {
            throw new RuntimeException($case . ' returned wrong code ' . $e->getCode(), 0, $e);
        }
        ++$checks;
        return;
    }
    throw new RuntimeException('Old PACK writer silently accepted ' . $case);
}

foreach ([
    'recipient_payment_scope', 'confirmed_recipient_payment_scope',
    'selected_inscription_ids', 'recipient_key',
] as $field) {
    expectUc088Rejected(static fn() => PackBillingConfirmationPolicy::normalize(
        [$field => null], [], 940, 21, '1.00'
    ), 'raw PAY confirmed ' . $field);
}

// The writer's early guard runs before DB/staging, even with no flags.
// Instantiate without transport/service constructor: the target path must
// short-circuit before any of those live dependencies can be accessed.
$reflector = new ReflectionClass(RedsysPackPaymentIntentService::class);
$service = $reflector->newInstanceWithoutConstructor();
$db = new Uc088DeniedLegacyPdo();
$base = [
    'source_type'=>'PACK','idpag'=>940,'expected_amount'=>'1.00',
    'currency'=>'EUR','terminal'=>'1','source_id'=>'21',
    'snapshot'=>['pack'=>['ID_PACK'=>21], 'items'=>[
        ['inscription'=>['ID'=>701,'IDPAG'=>940]],
        ['inscription'=>['ID'=>702,'IDPAG'=>940]],
    ]],
];

foreach (['recipient_payment_scope','confirmed_recipient_payment_scope',
          'selected_inscription_ids','recipient_key'] as $field) {
    $candidate = $base; $candidate[$field] = null;
    expectUc088Rejected(
        static fn() => $service->create($db, $candidate),
        'top-level PAY intent ' . $field
    );
    $candidate = $base; $candidate['snapshot'][$field] = null;
    expectUc088Rejected(
        static fn() => $service->create($db, $candidate),
        'snapshot PACK intent ' . $field
    );
}
$malformedMember = $base;
$malformedMember['snapshot']['items'][0]['inscription']['recipient_key'] = null;
expectUc088Rejected(
    static fn() => $service->create($db, $malformedMember),
    'forged member fiscal receiver'
);
if ($db->queries !== 0) {
    throw new RuntimeException('Old PACK writer reached PDO during scoped consent rejection');
}
++$checks;
echo "UC088 legacy PACK writer rejects recipient-scoped fields: {$checks}/14 PASS; PDO untouched.\n";
