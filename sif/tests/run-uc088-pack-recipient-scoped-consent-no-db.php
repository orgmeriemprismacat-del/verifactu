<?php
declare(strict_types=1);

/**
 * UC-088: bind SIF fiscal identity to exactly one recipient-specific PACK
 * receipt, not a blanket IDPAG-wide authorization. No DB/Redsys/AEAT.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackBillingConfirmationPolicy;
use Prisma\Sif\Service\PackRecipientPaymentSlicePlanner as Planner;
use Prisma\Sif\Service\PackRecipientScopedPaymentConsentPolicy as Consent;

$oldGate = getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED'); // Explicit OFF, restore below.
try {
    $idpag = 940;
    $packId = 21;
    $A = 'NIF:12345678Z';
    $B = 'NIF:B12345678';
    $source = [
        'pack' => ['ID_PACK'=>$packId,'TITOL'=>'Synthetic PACK'],
        'items' => [
            ['inscription'=>['ID'=>701,'IDPAG'=>$idpag]],
            ['inscription'=>['ID'=>702,'IDPAG'=>$idpag]],
            ['inscription'=>['ID'=>703,'IDPAG'=>$idpag]],
        ],
    ];
    $rows = [
        ['idpag'=>940,'id_insc'=>701,'uuid_line'=>'aaaa0001-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'recipient_key'=>$A,'pending_amount'=>'0.30','invoice_uuid'=>null,'coverage_status'=>'LOCKED_RECONCILED'],
        ['idpag'=>940,'id_insc'=>702,'uuid_line'=>'aaaa0002-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'recipient_key'=>$A,'pending_amount'=>'0.20','invoice_uuid'=>null,'coverage_status'=>'LOCKED_RECONCILED'],
        ['idpag'=>940,'id_insc'=>703,'uuid_line'=>'aaaa0003-aaaa-4aaa-8aaa-aaaaaaaaaaaa',
            'recipient_key'=>$B,'pending_amount'=>'0.45','invoice_uuid'=>null,'coverage_status'=>'LOCKED_RECONCILED'],
    ];
    $planner = Planner::fromReconciledScope($idpag, $rows);
    $payer = ['name'=>'Payer Different From Recipient',
        'document'=>'B12345678','source'=>'PAY_CHECKOUT_DECLARED'];
    $billing = static fn (string $nif): array => [
        'name'=>'Confirmed Fiscal Recipient',
        'nif'=>$nif, 'address'=>'Carrer de Prova 1',
        'cp'=>'17001','city'=>'Girona','province'=>'Girona',
        'country'=>'ES','email'=>'fiscal@example.test',
    ];
    $confirmed = static function (string $recipient, string $amount,
        array $ids) use ($source, $packId, $idpag, $payer, $billing): array {
        $scope = PackBillingConfirmationPolicy::scope($source, $idpag, $packId, $amount);
        return [
            'billing'=>$billing(substr($recipient, 4)),
            'payer'=>$payer,'confirmed_at'=>gmdate('Y-m-d\TH:i:s\Z'),
            'pack_scope'=>$scope,
            'recipient_payment_scope'=>[
                'idpag'=>$idpag,'pack_id'=>$packId,
                'recipient_key'=>$recipient,'receipt_amount'=>$amount,
                'inscription_ids'=>$ids,'snapshot_sha256'=>$scope['snapshot_sha256'],
            ],
        ];
    };
    $checks = 0;
    $ok = static function (bool $condition, string $label) use (&$checks): void {
        if (!$condition) throw new RuntimeException('FAIL: ' . $label);
        ++$checks;
    };
    $reject = static function (callable $callback, string $label) use ($ok): void {
        try { $callback(); }
        catch (SifException $e) {
            $ok(in_array($e->getCode(), [409,422], true), 'reject ' . $label);
            return;
        }
        throw new RuntimeException('FAIL: accepted ' . $label);
    };

    $a = $confirmed($A, '0.40', [701,702]);
    $selectionA = Consent::bind($planner, $source, $a, $idpag, $packId, '0.40', $A);
    $ok($selectionA['recipient_key'] === $A, 'A issuer identity');
    $ok($selectionA['payer']['name'] !== $selectionA['billing']['name'], 'payer stays separate');
    $ok(array_column($selectionA['allocations'], 'id_insc') === [701,702],
        'A invoice allocation must cover exactly selected member IDs');
    $ok(array_column($selectionA['allocations'], 'amount') === ['0.30','0.10'], 'exact allocated cents A');
    $ok(preg_match('/^[a-f0-9]{64}$/D', $selectionA['snapshot_sha256']) === 1,
        'deterministic immutable candidate hash');
    $ok(!isset($selectionA['ds_order']) && !isset($selectionA['uuid_payment']),
        'no bank identity is created by consent');
    $same = Consent::bind($planner, $source, $a, $idpag, $packId, '0.40', $A);
    $ok($selectionA === $same, 'repeated validated SIF input yields same candidate');
    $b = $confirmed($B, '0.45', [703]);
    $selectionB = Consent::bind($planner, $source, $b, $idpag, $packId, '0.45', $B);
    $ok(array_column($selectionB['allocations'], 'id_insc') === [703], 'B only its own enrollment');
    $ok($selectionB['snapshot_sha256'] !== $selectionA['snapshot_sha256'],
        'different fiscal recipient cannot reuse immutable plan hash');

    // A valid signed PAY pack scope must include every SIF-frozen member
    // receiving this payment; the lock reader and PAY snapshot are separate
    // authorities and cannot quietly describe different enrollment families.
    $sourceMissing = $source;
    array_splice($sourceMissing['items'], 1, 1);
    $forged = $a;
    $forged['pack_scope'] = PackBillingConfirmationPolicy::scope(
        $sourceMissing, $idpag, $packId, '0.40'
    );
    $forged['recipient_payment_scope']['snapshot_sha256'] =
        $forged['pack_scope']['snapshot_sha256'];
    $reject(static fn() => Consent::bind(
        $planner,$sourceMissing,$forged,$idpag,$packId,'0.40',$A
    ), 'SIF selected enrollment outside signed PACK member family');

    // #1208 blocks scoped data in the legacy writer, not here. This
    // independent pure binder validates the global billing base and the
    // selected payment scope separately before any side effects.
    $reject(static fn() => PackBillingConfirmationPolicy::normalize(
        $a, $source, $idpag, $packId, '0.40'
    ), 'legacy whole-PACK confirmation cannot accept selected payment scope');
    $subset = $confirmed($A, '0.20', [702]);
    $only702 = Consent::bind($planner, $source, $subset, $idpag, $packId, '0.20', $A);
    $ok(array_column($only702['allocations'], 'id_insc') === [702],
        'explicit same-recipient subset allocates only selected inscription 702');
    $wrong = $confirmed($A, '0.20', [701, 702]);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.20',$A),
        'payment cannot claim an unallocated extra enrollment');
    $wrong = $confirmed($A, '0.40', [702]);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'payment cannot use other same-receiver enrollment balance');
    $wrong = $confirmed($A, '0.20', [703]);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.20',$A),
        'payment selection cannot include a different fiscal receiver');
    $wrong = $confirmed($A, '0.20', [702]);
    unset($wrong['recipient_payment_scope']['inscription_ids']);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.20',$A),
        'missing per-payment selected enrollment list is not legacy fallback');
    $wrong = $confirmed($A, '0.20', [702,702]);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.20',$A),
        'duplicate selected enrollment not accepted');
    $wrong = $a; $wrong['recipient_key'] = $A;
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'ambiguous root recipient selector');

    $missing = $a; unset($missing['recipient_payment_scope']);
    $reject(static fn() => Consent::bind($planner,$source,$missing,$idpag,$packId,'0.40',$A),
        'global PACK consent without scoped payment');
    $wrong = $a; $wrong['recipient_payment_scope']['recipient_key'] = $B;
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'substituted selected receiver');
    $wrong = $a; $wrong['recipient_payment_scope']['inscription_ids'] = [701,702,703];
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'mixed receiver enrollment in one payment');
    $wrong = $a; $wrong['recipient_payment_scope']['receipt_amount'] = '0.45';
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'changed signed amount');
    $wrong = $a; $wrong['recipient_payment_scope']['snapshot_sha256'] = str_repeat('0',64);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'foreign full PACK snapshot');
    $wrong = $a; $wrong['billing']['nif'] = 'B12345678';
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'different confirmed receiver');
    $wrong = $a; $wrong['billing']['name'] = str_repeat('A',121);
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'recipient AEAT name limit');
    $wrong = $a; $wrong['billing']['name'] = "A\u{200B}B";
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'recipient invisible XML format character');
    $wrong = $a; $wrong['payer']['source'] = 'CARDHOLDER_VERIFIED';
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'forged bank payer provenance');
    $wrong = $a; $wrong['confirmed_at'] = '2020-01-01T00:00:00Z';
    $reject(static fn() => Consent::bind($planner,$source,$wrong,$idpag,$packId,'0.40',$A),
        'expired recipient consent');
    $reject(static fn() => Consent::bind($planner,$source,$a,$idpag,$packId,'0.51',$A),
        'A overpayment / B transfer');
    $reject(static fn() => Consent::bind($planner,$source,$a,941,$packId,'0.40',$A),
        'wrong IDPAG');
    $reject(static fn() => Consent::bind($planner,$source,$a,$idpag,22,'0.40',$A),
        'wrong PACK ID');
    echo "UC088 one fiscal recipient per confirmed payment: {$checks} PASS (pure/no DB).\n";
} finally {
    putenv($oldGate === false
        ? 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED'
        : 'SIF_UC087_IDOTRO_ISSUANCE_ENABLED=' . $oldGate);
}
