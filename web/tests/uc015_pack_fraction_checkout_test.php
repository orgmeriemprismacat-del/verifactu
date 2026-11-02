<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/PackPaymentGate.php';

$flags = ['SIF_REDSYS_PACK_FRACTION_CHECKOUT_ENABLED', 'SIF_SHARED_RECEIPT_ATOMIC_ENABLED',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'];
$original = ['SIF_ENV' => getenv('SIF_ENV')];
foreach ($flags as $flag) {
    $original[$flag] = getenv($flag);
    putenv($flag . '=0');
}
$checks = 0;
function packFractionCheck(bool $ok, string $reason): void {
    global $checks;
    if (!$ok) throw new RuntimeException($reason);
    ++$checks;
}
function packFractionReject(array $rows, string $amount, string $expected = ''): void {
    try {
        PackPaymentGate::authorizeRows($rows,
            ['dni' => '12345678Z', 'importPagare' => $amount], 940);
    } catch (RuntimeException $error) {
        if ($expected !== '' && $error->getMessage() !== $expected) {
            throw new RuntimeException('Unexpected PACK rejection: ' . $error->getMessage());
        }
        return;
    }
    throw new RuntimeException('Expected PACK checkout rejection');
}
function packFractionRow(int $id, int $ordinal, string $base, string $discount,
    string $percent, string $total, string $paid): array {
    return [
        'ID' => $id, 'IDPAG' => 940, 'ANY' => 2026,
        'MES' => '10', 'CURS' => 'C' . $ordinal,
        'NOM' => 'Receptor', 'COGNOMS' => 'Fiscal', 'DNI' => '12345678Z',
        'CORREU' => 'fiscal@example.org', 'ADRECA' => 'Carrer 1',
        'Codi_Postal' => '17001', 'Poblacio' => 'Girona',
        'A_PAGAR' => $total, 'PAGAMENT' => $paid, 'FRACCIONAT' => 1,
        'OBSERVACIONS' => implode(' ', [
            'PACK|21', 'PACK_ORDINAL|' . $ordinal,
            'PACK_BASE|' . $base, 'PACK_DISCOUNT|' . $discount,
            'PACK_DISCOUNT_PCT|' . $percent, 'PACK_TOTAL|' . $total,
        ]),
        'NOM_CURS' => 'Curs ' . $ordinal,
    ];
}
try {
    putenv('SIF_ENV=development');
    // The commercial writer permits at most 2,000 immutable PACK enrollments.
    // The PAY reader must not accept the first 2,000 of a 2,001-member PACK.
    $largePack = [];
    for ($idx = 1; $idx <= 2000; ++$idx) {
        $largePack[] = packFractionRow(
            10000 + $idx, $idx, '0.01', '0.00', '0.00', '0.01', '0.00'
        );
    }
    $maxPack = PackPaymentGate::authorizeRows(
        $largePack, ['dni'=>'12345678Z', 'importPagare'=>'20.00'], 940
    );
    packFractionCheck($maxPack['total_amount'] === '20.00'
        && count($maxPack['snapshot']['items']) === 2000,
        'exact 2000-member PACK remains payable without truncation');
    $oversizedPack = $largePack;
    $oversizedPack[] = packFractionRow(
        12001, 2001, '0.01', '0.00', '0.00', '0.01', '0.00'
    );
    packFractionReject($oversizedPack, '20.01', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, '2001st PACK enrollment is never silently excluded');
    packFractionReject([], '20.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'missing PACK scope fails before any fiscal intent');
    // LEFT JOIN curs retains every enrollment even if its course metadata is
    // missing. A null title is a nonpayable orphan, never a dropped member.
    $orphan = [
        packFractionRow(701, 1, '10.00', '0.00', '0.00', '10.00', '0.00'),
        packFractionRow(702, 2, '10.00', '0.00', '0.00', '10.00', '0.00'),
    ];
    $orphan[1]['NOM_CURS'] = null;
    packFractionReject($orphan, '20.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'a missing course row cannot silently authorize a partial PACK');
    $orphan[1]['NOM_CURS'] = '   ';
    packFractionReject($orphan, '20.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'blank academic course metadata blocks the complete PACK');
    // A distinct discount line exists commercially: 60 - 10 = 50.
    $rows = [
        packFractionRow(701, 1, '60.00', '10.00', '16.67', '50.00', '20.00'),
        packFractionRow(702, 2, '30.00', '0.00', '0.00', '30.00', '0.00'),
    ];
    packFractionReject($rows, '50.00', 'PACK_PARTIAL_REQUIRES_RECONCILIATION');
    packFractionCheck(true, 'legacy mode blocks historical partial purchases');
    foreach ($flags as $flag) putenv($flag . '=1');
    $checkout = PackPaymentGate::authorizeRows($rows,
        ['dni' => '12345678Z', 'importPagare' => '50.00'], 940);
    packFractionCheck($checkout['total_amount'] === '80.00', 'gross-minus-discount contract');
    packFractionCheck($checkout['already_paid_amount'] === '20.00', 'WEB paid projection');
    packFractionCheck($checkout['pending_amount'] === '60.00', 'pending balance');
    packFractionCheck($checkout['payment_amount'] === '50.00', 'current receipt not whole contract');
    packFractionCheck($checkout['fraccionat'] === true, 'installment is explicit');
    packFractionCheck($checkout['snapshot']['legacy_paid_before'] === '20.00', 'frozen WEB parity snapshot');
    packFractionCheck($checkout['snapshot']['legacy_pending_amount'] === '60.00', 'frozen pending snapshot');
    packFractionCheck($checkout['snapshot']['items'][0]['inscription']['DESC_IMPORT'] === '10.00',
        'discount not silently reapplied to current receipt');
    // A two-decimal percentage is only a descriptive snapshot. The source
    // PACK allocation 1999.98 EUR from two 1000 EUR components leaves 0.02
    // discount on the second one but displays 0.00%; never reject its cents.
    $preciseRows = [
        packFractionRow(701, 1, '1000.00', '0.00', '0.00', '1000.00', '0.00'),
        packFractionRow(702, 2, '1000.00', '0.02', '0.00', '999.98', '0.00'),
    ];
    $preciseCheckout = PackPaymentGate::authorizeRows($preciseRows,
        ['dni' => '12345678Z', 'importPagare' => '1999.98'], 940);
    packFractionCheck($preciseCheckout['total_amount'] === '1999.98'
        && $preciseCheckout['snapshot']['items'][1]['inscription']['DESC_IMPORT'] === '0.02'
        && $preciseCheckout['snapshot']['items'][1]['inscription']['DESC_PCT'] === '0.00',
        'real two-cent discount survives rounded zero percent');

    $falsePercent = $preciseRows;
    $falsePercent[1]['OBSERVACIONS'] = str_replace(
        'PACK_DISCOUNT_PCT|0.00', 'PACK_DISCOUNT_PCT|0.01',
        $falsePercent[1]['OBSERVACIONS']
    );
    packFractionReject($falsePercent, '1999.98', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'forged descriptive percentage rejected');

    $falseDiscount = $preciseRows;
    $falseDiscount[1]['OBSERVACIONS'] = str_replace(
        ['PACK_DISCOUNT|0.02', 'PACK_TOTAL|999.98'],
        ['PACK_DISCOUNT|0.52', 'PACK_TOTAL|999.48'],
        $falseDiscount[1]['OBSERVACIONS']
    );
    $falseDiscount[1]['A_PAGAR'] = '999.48';
    packFractionReject($falseDiscount, '1999.48', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'materially forged cents cannot hide behind 0.00 percent');
    packFractionReject($rows, '60.01', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'overpayment denied');
    packFractionReject($rows, '50.001', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'subcent denied');
    packFractionReject($rows, '0.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'zero receipt denied');
    $different = $rows;
    $different[1]['DNI'] = 'B12345678';
    packFractionReject($different, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'multiple recipients cannot be treated as one invoice');
    $wrongOrder = $rows;
    $wrongOrder[1]['OBSERVACIONS'] = str_replace('PACK_ORDINAL|2', 'PACK_ORDINAL|1',
        $wrongOrder[1]['OBSERVACIONS']);
    packFractionReject($wrongOrder, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'duplicate inscription ordinal denied');
    // The canonical producer writes every PACK fiscal metadata key exactly
    // once. Repeated keys, even if numerically equal, must not be accepted
    // by a last-wins OBSERVACIONS parser.
    foreach ([
        'PACK|21',
        'PACK_ORDINAL|1',
        'PACK_BASE|60.00',
        'PACK_DISCOUNT|10.00',
        'PACK_DISCOUNT_PCT|16.67',
        'PACK_TOTAL|50.00',
        'PACK_TOTAL|50.01',
    ] as $duplicateMetadata) {
        $duplicate = $rows;
        $duplicate[0]['OBSERVACIONS'] .= ' ' . $duplicateMetadata;
        packFractionReject($duplicate, '50.00', 'PACK_SNAPSHOT_NOT_READY');
        packFractionCheck(true, 'duplicate immutable PACK metadata denied: ' . $duplicateMetadata);
    }
    // The historical writer uses PACK|%s, so leading-zero pack IDs can
    // represent a valid existing commercial pack and must remain readable.
    $legacyPackIds = $rows;
    foreach ($legacyPackIds as &$legacyRow) {
        $legacyRow['OBSERVACIONS'] = str_replace(
            'PACK|21', 'PACK|00021', $legacyRow['OBSERVACIONS']
        );
    }
    unset($legacyRow);
    $legacyCheckout = PackPaymentGate::authorizeRows($legacyPackIds,
        ['dni' => '12345678Z', 'importPagare' => '50.00'], 940);
    packFractionCheck($legacyCheckout['pack_id'] === 21
        && $legacyCheckout['source_id'] === '21',
        'legacy PACK|00021 resolves exact integer pack without changing fiscal source');
    foreach ([
        ['PACK|21', 'PACK|000'],
        ['PACK|21', 'PACK|9223372036854775808'],
        ['PACK_ORDINAL|2', 'PACK_ORDINAL|02'],
        ['PACK_ORDINAL|2', 'PACK_ORDINAL|9223372036854775808'],
    ] as [$fromMeta, $toMeta]) {
        $noncanonical = $rows;
        $idx = str_starts_with($fromMeta, 'PACK_ORDINAL|') ? 1 : 0;
        $noncanonical[$idx]['OBSERVACIONS'] = str_replace(
            $fromMeta, $toMeta, $noncanonical[$idx]['OBSERVACIONS']
        );
        packFractionReject($noncanonical, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
        packFractionCheck(true, 'noncanonical or overflowing immutable PACK ID/ordinal denied');
    }
    $duplicateMember = $rows;
    $duplicateMember[1]['ID'] = $rows[0]['ID'];
    packFractionReject($duplicateMember, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'duplicate matrícula ID denied even when ordinals differ');
    $invalidMember = $rows;
    $invalidMember[1]['ID'] = '9999999999999999999999999';
    packFractionReject($invalidMember, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'overflowing enrollment identity denied before fiscal scope');
    $invalidMember[1]['ID'] = ['702'];
    packFractionReject($invalidMember, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
    packFractionCheck(true, 'array-valued enrollment identity denied without string casting');
    // Current WEB batch writer freezes RID (request UUIDv4) + RH1 (hash)
    // identically across every PACK inscription. The checkout may preserve
    // older commercial rows with neither field, but must not combine batches.
    $journalId = '0000000a-0000-4000-8000-000000000001';
    $journalDigest = str_repeat('a', 64);
    $journalRows = $rows;
    foreach ($journalRows as &$journalRow) {
        $journalRow['OBSERVACIONS'] .= ' RID|' . $journalId
            . ' RH1|' . $journalDigest;
    }
    unset($journalRow);
    $journalCheckout = PackPaymentGate::authorizeRows($journalRows,
        ['dni'=>'12345678Z', 'importPagare'=>'50.00'], 940);
    packFractionCheck($journalCheckout['pack_id'] === 21
        && count($journalCheckout['snapshot']['items']) === 2,
        'same request RID and RH1 may complete one canonical PACK');
    $uppercaseJournal = $journalRows;
    $uppercaseJournal[1]['OBSERVACIONS'] = str_replace(
        $journalId, strtoupper($journalId), $uppercaseJournal[1]['OBSERVACIONS']
    );
    packFractionCheck(PackPaymentGate::authorizeRows($uppercaseJournal,
        ['dni'=>'12345678Z', 'importPagare'=>'50.00'], 940)['pack_id'] === 21,
        'case-insensitive equivalent UUIDv4 RID preserves historical evidence');
    foreach ([
        ['RID|' . $journalId, 'RID|0000000b-0000-4000-8000-000000000002'],
        ['RH1|' . $journalDigest, 'RH1|' . str_repeat('b',64)],
        ['RID|' . $journalId, 'RID|invalid'],
        ['RH1|' . $journalDigest, 'RH1|short'],
        [' RID|' . $journalId, ''],
        [' RH1|' . $journalDigest, ''],
        [' RID|' . $journalId . ' RH1|' . $journalDigest, ''],
        ['RID|' . $journalId, 'RID|' . $journalId . ' RID|' . $journalId],
        ['RH1|' . $journalDigest, 'RH1|' . $journalDigest . ' RH1|' . $journalDigest],
    ] as [$present, $substituted]) {
        $foreignBatch = $journalRows;
        $foreignBatch[1]['OBSERVACIONS'] = str_replace(
            $present, $substituted, $foreignBatch[1]['OBSERVACIONS']
        );
        packFractionReject($foreignBatch, '50.00', 'PACK_SNAPSHOT_NOT_READY');
        packFractionCheck(true, 'partial, duplicate or foreign RID/RH1 cannot combine PACK batches');
    }
    putenv('SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED=0');
    packFractionReject($rows, '50.00', 'PACK_PARTIAL_REQUIRES_RECONCILIATION');
    packFractionCheck(true, 'confirmation flag required together with atomic gate');
    // Environment names intentionally match SIF SharedReceiptRuntimePolicy.
    // These are pure WEB gate checks, not activation of a hosted process.
    $unpaid = $rows;
    foreach ($unpaid as &$row) $row['PAGAMENT'] = '0.00';
    unset($row);
    foreach ($flags as $flag) putenv($flag . '=1');
    foreach (['development', 'DEV', 'test', 'TESTING', ' development ', ' TeSt '] as $environment) {
        putenv('SIF_ENV=' . $environment);
        $later = PackPaymentGate::authorizeRows($rows,
            ['dni' => '12345678Z', 'importPagare' => '50.00'], 940);
        packFractionCheck($later['payment_amount'] === '50.00'
            && $later['snapshot']['legacy_paid_before'] === '20.00',
            'supported environment preserves subsequent fraction: ' . $environment);
        $first = PackPaymentGate::authorizeRows($unpaid,
            ['dni' => '12345678Z', 'importPagare' => '50.00'], 940);
        packFractionCheck($first['payment_amount'] === '50.00'
            && $first['snapshot']['legacy_pending_amount'] === '80.00',
            'supported environment preserves first fraction: ' . $environment);
        $full = PackPaymentGate::authorizeRows($unpaid,
            ['dni' => '12345678Z', 'importPagare' => '80.00'], 940);
        packFractionCheck($full['payment_amount'] === '80.00',
            'full receipt is preserved: ' . $environment);
    }
    foreach ([false, '', 'production', 'PROD', 'preproduction', 'PRE', 'staging', 'unknown'] as $environment) {
        putenv($environment === false ? 'SIF_ENV' : 'SIF_ENV=' . $environment);
        packFractionReject($rows, '50.00', 'PACK_PARTIAL_REQUIRES_RECONCILIATION');
        packFractionCheck(true, 'unsupported/unset environment denies subsequent fraction');
        packFractionReject($unpaid, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
        packFractionCheck(true, 'unsupported/unset environment denies first fraction');
        $full = PackPaymentGate::authorizeRows($unpaid,
            ['dni' => '12345678Z', 'importPagare' => '80.00'], 940);
        packFractionCheck($full['payment_amount'] === '80.00'
            && !array_key_exists('legacy_paid_before', $full['snapshot'])
            && !array_key_exists('legacy_pending_amount', $full['snapshot']),
            'legacy full receipt stays unchanged without fractional opt-in');
    }
    putenv('SIF_ENV=development');
    // All seven incomplete flag combinations must fail closed independently.
    for ($mask = 0; $mask < 7; ++$mask) {
        foreach ($flags as $bit => $flag) putenv($flag . '=' . (($mask >> $bit) & 1));
        packFractionReject($rows, '50.00', 'PACK_PARTIAL_REQUIRES_RECONCILIATION');
        packFractionCheck(true, 'incomplete flags deny subsequent fraction: ' . $mask);
        packFractionReject($unpaid, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
        packFractionCheck(true, 'incomplete flags deny first fraction: ' . $mask);
        $full = PackPaymentGate::authorizeRows($unpaid,
            ['dni' => '12345678Z', 'importPagare' => '80.00'], 940);
        packFractionCheck($full['payment_amount'] === '80.00'
            && !array_key_exists('legacy_paid_before', $full['snapshot']),
            'incomplete flags preserve legacy full receipt: ' . $mask);
    }
    foreach ($flags as $disabledFlag) {
        foreach (['true', 'yes', 'on', '2', false] as $value) {
            foreach ($flags as $flag) putenv($flag . '=1');
            putenv($value === false ? $disabledFlag : $disabledFlag . '=' . $value);
            packFractionReject($rows, '50.00', 'PACK_PARTIAL_REQUIRES_RECONCILIATION');
            packFractionCheck(true, 'each opt-in requires literal 1, not a truthy or unset value');
            packFractionReject($unpaid, '50.00', 'PACK_PAYMENT_NOT_AVAILABLE');
            packFractionCheck(true, 'first fraction also requires each literal opt-in');
        }
    }
    echo "UC015 PACK fractional checkout: {$checks} checks PASS\n";
} finally {
    foreach ($original as $key => $value) {
        if ($value === false) putenv($key);
        else putenv($key . '=' . $value);
    }
}
