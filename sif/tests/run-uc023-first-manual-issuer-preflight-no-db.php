<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\ManualFirstFractionCanonicalIssuer;
use Prisma\Sif\Service\ManualFirstFractionApprovedSettlement;

/** A PDO that can never touch a database. Only preflight failures are tested. */
final class Uc023NoDatabasePdo extends PDO
{
    public function __construct() {}
    public function inTransaction(): bool { return true; }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new RuntimeException('Unexpected database call before first-F1 validation');
    }
}

$oldEnv = getenv('SIF_ENV');
$oldEnabled = getenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED');
$db = new Uc023NoDatabasePdo();
$issuer = new ManualFirstFractionCanonicalIssuer();
$tests = [];
try {
    putenv('SIF_ENV=development');
    putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=0');
    $tests['disabled issuer cannot create F1'] = static function () use ($issuer, $db): bool {
        putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=0');
        try {
            try { $issuer->issueInTransaction($db, [], []); }
            catch (SifException $e) { return $e->getCode() === 503; }
            return false;
        } finally {
            putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=1');
        }
    };
    putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED=1');
    $prepared = [
        'status' => 'VALIDATED_FISCAL_PAYLOAD_NOT_ISSUED',
        'requires_atomic_issuer' => true,
        'evidence_id' => 'cb222222-2222-4222-8222-222222222222',
        'evidence_sha256' => str_repeat('a', 64),
    ];
    $payload = [
        'type'=>'F1', 'series'=>'A', 'source_channel'=>'INTRANET',
        'idempotency_key'=>'MANUAL|FRACCIO|TEST',
        'uuid_operation'=>'cb111111-1111-4111-8111-111111111111',
        'billing'=>['nif'=>'12345678Z'],
        'totals'=>['total'=>'40.00','iva_regim'=>'EXEMPT','exemption_reason'=>'E1'],
        'relations'=>[['source_type'=>'INSCRIPCIO','source_id'=>123]],
        'course_receipt_existing_allocations'=>[],
        'payment'=>[
            'movement_type'=>'CHARGE', 'method'=>'TRANSFERENCIA',
            'source_channel'=>'INTRANET', 'amount'=>'40.00',
            'idpag'=>128, 'movement_date'=>'2026-10-22',
            'reference'=>'EXT-1', 'bank'=>'BANC',
            'allocation_type'=>'INSTALLMENT_PAYMENT',
            'idempotency_key'=>'PAYMENT|MANUAL|FRACCIO|TEST',
        ],
    ];
    $reject = static function (array $p, array $plan) use ($issuer, $db): bool {
        try { $issuer->issueInTransaction($db, $p, $plan); }
        catch (SifException $e) { return $e->getCode() === 409; }
        return false;
    };
    $tests['prepared flag cannot be absent'] = static fn (): bool =>
        $reject($payload, array_replace($prepared,['requires_atomic_issuer'=>false,'invoice_payload'=>$payload]));
    $tests['fiscal payload may not be replaced'] = static fn (): bool =>
        $reject($payload, array_replace($prepared,['invoice_payload'=>[]]));
    $tests['forged redsys order denied'] = static function () use ($payload,$prepared,$reject): bool {
        $p=$payload; $p['payment']['ds_order']='FAKE-REDSYS';
        return $reject($p, array_replace($prepared,['invoice_payload'=>$p]));
    };
    $tests['alternate allocation type denied'] = static function () use ($payload,$prepared,$reject): bool {
        $p=$payload; $p['payment']['allocation_type']='INVOICE_PAYMENT';
        return $reject($p, array_replace($prepared,['invoice_payload'=>$p]));
    };
    $tests['receipt/evidence hash required'] = static function () use ($payload,$prepared,$reject): bool {
        return $reject($payload, array_replace($prepared,['invoice_payload'=>$payload,'evidence_sha256'=>'']));
    };
    $tests['unapproved fiscal origin denied at composition'] = static function () use ($db): bool {
        try { (new ManualFirstFractionApprovedSettlement())->execute($db, [], [], [], []); }
        catch (SifException $e) { return $e->getCode() === 403; }
        return false;
    };
    $pass=0; $fail=0;
    foreach ($tests as $name=>$fn) {
        try {
            if (!$fn()) { throw new RuntimeException('Unexpected verdict'); }
            echo "PASS $name\n"; $pass++;
        } catch (Throwable $e) {
            echo "FAIL $name: {$e->getMessage()}\n"; $fail++;
        }
    }
    echo "UC023 MANUAL first-F1 preflight: $pass PASS / $fail FAIL\n";
    exit($fail === 0 ? 0 : 1);
} finally {
    $oldEnv === false ? putenv('SIF_ENV') : putenv('SIF_ENV='.$oldEnv);
    $oldEnabled === false ? putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED')
        : putenv('SIF_UC023_FIRST_MANUAL_ATOMIC_ENABLED='.$oldEnabled);
}
