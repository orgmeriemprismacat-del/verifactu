<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\RedsysGroupPaymentIntentService;
use Prisma\Sif\Service\RedsysPackPaymentIntentService;

/**
 * UC-016 + UC-088 + UC-130. Exercise actual public create() boundary with a
 * constructorless service and a no-DB PDO. All rejections occur before
 * accessing any external repository or creating a Redsys order.
 * Do not use this as proof of an actual MySQL locking/ownership workflow.
 */
final class Uc016GroupBoundaryPdo extends PDO
{
    public int $queries = 0;
    public int $transactionChecks = 0;
    public function __construct(private bool $openTransaction = false) {}
    public function inTransaction(): bool { ++$this->transactionChecks; return $this->openTransaction; }
    public function prepare(string $query, array $options = []): PDOStatement|false {
        ++$this->queries;
        throw new LogicException('Gate test unexpectedly reached SQL');
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        ++$this->queries;
        throw new LogicException('Gate test unexpectedly reached SQL');
    }
}

function uc016BoundaryService(): RedsysGroupPaymentIntentService
{
    return (new ReflectionClass(RedsysGroupPaymentIntentService::class))
        ->newInstanceWithoutConstructor();
}
function uc016PackBoundaryService(): RedsysPackPaymentIntentService
{
    return (new ReflectionClass(RedsysPackPaymentIntentService::class))
        ->newInstanceWithoutConstructor();
}
function uc016GateConflict(callable $action, int $expectedCode): void
{
    try { $action(); }
    catch (SifException $error) {
        if ($error->getCode() === $expectedCode) return;
        throw new RuntimeException('Expected status ' . $expectedCode . ', received ' . $error->getCode());
    }
    throw new RuntimeException('Expected fail-closed status ' . $expectedCode);
}

$original = getenv('PRISMA_UC130_ENABLED');
$pass = 0;
$fail = 0;
$tests = [
    'UC-016 + UC-130: explicit PACK source cannot enter legacy GRUP ownership' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=1');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, [
                'source_type' => 'PACK', 'idpag' => 1500,
                'requested_amount' => '80.00',
            ]
        ), 422);
        if ($sif->queries !== 0 || $web->queries !== 0
            || $sif->transactionChecks !== 0 || $web->transactionChecks !== 0) {
            throw new RuntimeException('Foreign GRUP source reached UC130 ownership authority');
        }
    },
    'UC-015 + UC-130: explicit GRUP source cannot enter legacy PACK ownership' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=1');
        $sif = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016PackBoundaryService()->create(
            $sif, [
                'source_type' => 'GRUP', 'idpag' => 1500,
                'expected_amount' => '80.00',
            ]
        ), 422);
        if ($sif->queries !== 0 || $sif->transactionChecks !== 0) {
            throw new RuntimeException('Foreign PACK source reached UC130 ownership authority');
        }
    },
    'UC-088 + UC-130: GRUP hidden fiscal scope is rejected before any owner lookup' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=1');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, [
                'idpag' => 1500, 'requested_amount' => '80.00',
                'audit_context' => ['checkout' => ['recipient_map' => null]],
            ]
        ), 409);
        if ($sif->queries !== 0 || $web->queries !== 0
            || $sif->transactionChecks !== 0 || $web->transactionChecks !== 0) {
            throw new RuntimeException('GRUP rejected scope entered UC-130 database authority');
        }
    },
    'UC-088 + UC-130: PACK hidden fiscal scope is rejected before configured owner lookup' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=1');
        $sif = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016PackBoundaryService()->create(
            $sif, [
                'source_type' => 'PACK', 'idpag' => 1500, 'expected_amount' => '80.00',
                'audit_context' => ['checkout' => ['billing_by_inscription' => false]],
            ]
        ), 409);
        if ($sif->queries !== 0 || $sif->transactionChecks !== 0) {
            throw new RuntimeException('PACK rejected scope entered UC-130 database authority');
        }
    },
    'UC-088: selected enrollment array blocks GRUP bank intent' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, ['idpag' => 1500, 'requested_amount' => '80.00', 'selected_inscription_ids' => []]
        ), 409);
        if ($sif->queries !== 0 || $web->queries !== 0) throw new RuntimeException('SQL reached before fraction guard');
    },
    'UC-088: nested billing recipient selector blocks intent' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, [
                'idpag' => 1500,
                'requested_amount' => '80.00',
                'billing_confirmation' => ['recipient_payment_scope' => null],
            ]
        ), 409);
        if ($sif->queries !== 0 || $web->queries !== 0) throw new RuntimeException('SQL reached before nested guard');
    },
    'UC-088: false/empty selected recipient metadata never becomes permitted' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        foreach ([
            'selected_line_uuids' => [],
            'payment_scope' => false,
            'fiscal_payment_recipient' => '',
            'selected_payment_scope' => null,
        ] as $key => $value) {
            $sif = new Uc016GroupBoundaryPdo();
            $web = new Uc016GroupBoundaryPdo();
            uc016GateConflict(static fn () => uc016BoundaryService()->create(
                $sif, $web, ['idpag' => 1500, 'requested_amount' => '80.00', $key => $value]
            ), 409);
            if ($sif->queries !== 0 || $web->queries !== 0) throw new RuntimeException('SQL reached for ' . $key);
        }
    },
    'UC-088: deeply nested selected fiscal recipient cannot bypass the bank guard' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, [
                'idpag'=>1500, 'requested_amount'=>'80.00',
                'audit_context'=>['new_form'=>['payment'=>['selected_payment_scope'=>[]]]],
            ]
        ), 409);
        if ($sif->queries !== 0 || $web->queries !== 0) throw new RuntimeException('Nested selector reached SQL');
    },
    'UC-088: hidden recipient maps never reach GRUP SQL or a Redsys order' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        foreach ([
            'recipient_map' => [],
            'recipient_partitions' => null,
            'billing_by_inscription' => false,
            'recipient_scoped_protocol' => 'UC088_V1',
        ] as $field => $value) {
            $sif = new Uc016GroupBoundaryPdo();
            $web = new Uc016GroupBoundaryPdo();
            uc016GateConflict(static fn () => uc016BoundaryService()->create(
                $sif, $web, [
                    'idpag' => 1500,
                    'requested_amount' => '80.00',
                    'audit_context' => ['signed_input' => ['fiscal_selection' => [$field => $value]]],
                ]
            ), 409);
            if ($sif->queries !== 0 || $web->queries !== 0) {
                throw new RuntimeException('Hidden recipient map reached SQL for ' . $field);
            }
        }
    },
    'UC-088: excessive input nesting fails before any Redsys or repository access' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        $nested = ['ordinary_metadata'=>true];
        for ($i=0; $i<22; ++$i) $nested = ['wrapper'=>$nested];
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, ['idpag'=>1500,'requested_amount'=>'80.00','nested'=>$nested]
        ), 422);
        if ($sif->queries !== 0 || $web->queries !== 0) throw new RuntimeException('Unbounded metadata reached SQL');
    },
    'UC-016: invalid commercial IDPAG cannot pass even with UC130 flag OFF' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=0');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo();
        uc016GateConflict(static fn () => uc016BoundaryService()->create(
            $sif, $web, ['idpag' => '01500', 'requested_amount' => '80.00']
        ), 422);
        if ($sif->queries !== 0 || $web->queries !== 0) throw new RuntimeException('SQL reached for malformed IDPAG');
    },
    'UC-130: ownership guard rejects an already-open SIF transaction before any DB query' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=1');
        $sif = new Uc016GroupBoundaryPdo(true);
        $web = new Uc016GroupBoundaryPdo();
        try { uc016BoundaryService()->create($sif, $web, ['idpag' => 1500, 'requested_amount' => '80.00']); }
        catch (LogicException $e) {
            if ($e->getMessage() === 'UC130 legacy admission must precede owner transactions'
                && $sif->queries === 0 && $web->queries === 0) return;
            throw $e;
        }
        throw new RuntimeException('Missing UC130 admission before SIF transaction');
    },
    'UC-130: ownership guard rejects an already-open WEB transaction' => static function (): void {
        putenv('PRISMA_UC130_ENABLED=1');
        $sif = new Uc016GroupBoundaryPdo();
        $web = new Uc016GroupBoundaryPdo(true);
        try { uc016BoundaryService()->create($sif, $web, ['idpag' => 1500, 'requested_amount' => '80.00']); }
        catch (LogicException $e) {
            if ($e->getMessage() === 'UC130 legacy admission must precede owner transactions'
                && $sif->queries === 0 && $web->queries === 0) return;
            throw $e;
        }
        throw new RuntimeException('Missing UC130 admission before WEB transaction');
    },
];
try {
    foreach ($tests as $name => $test) {
        try { $test(); ++$pass; echo "[PASS] {$name}\n"; }
        catch (Throwable $e) { ++$fail; echo "[FAIL] {$name}: {$e->getMessage()}\n"; }
    }
} finally {
    if ($original === false) putenv('PRISMA_UC130_ENABLED');
    else putenv('PRISMA_UC130_ENABLED=' . $original);
}
echo "{$pass} PASS / {$fail} FAIL (real GRUP intent preflight, fake PDO, no bank)\n";
exit($fail === 0 ? 0 : 1);
