<?php

declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';
require __DIR__ . '/Support/Uc019SecretaryWebFixture.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\UsocSecretaryEnrollmentModel;
use Prisma\Sif\Service\UsocSecretaryLegacyWriter;

$pass = 0;
$assert = static function (bool $ok, string $label) use (&$pass): void {
    if (!$ok) throw new RuntimeException('FAIL ' . $label);
    ++$pass;
};
$reject = static function (callable $run, string $label) use ($assert): void {
    try { $run(); } catch (SifException|PDOException $error) { $assert(true, $label); return; }
    throw new RuntimeException('FAIL accepted ' . $label);
};
$writer = new UsocSecretaryLegacyWriter();

foreach (['AFFILIATE_DISCOUNT', 'ENTITY_FINANCING'] as $model) {
    $web = new Uc019SecretaryWebFixture($model);
    $web->row['USOC_PAYMENT_MODEL'] = null;
    $web->row['ENTITAT'] = '';
    $web->row['A_PAGAR'] = '91.00'; // Old quote is not silently treated as a present tariff.
    $assert($writer->inspect($web, 101)['payment_model'] === $model, 'original source resolves ' . $model);
    $result = $writer->apply($web, 101, 1);
    $assert($result['valid_desc'] === 1 && $result['payment_model'] === $model, 'legacy approval becomes operable');
    $assert($web->row['USOC_PAYMENT_MODEL'] === $model, 'classification persisted with approval');
    $assert($web->row['A_PAGAR'] === ($model === 'ENTITY_FINANCING' ? '10.00' : '80.00'), 'authorized payable by distinct model');
    $assert($model !== 'AFFILIATE_DISCOUNT' || $web->quote === [], 'ordinary affiliate creates no entity liability');
    $saved = $model === 'AFFILIATE_DISCOUNT' ? $web->snapshot : $web->quote;
    $assert($saved['BASE_AMOUNT'] === '100.00' && $saved['DISCOUNT_AMOUNT'] === '20.00', 'freeze actual tariff discount');
    if ($model === 'ENTITY_FINANCING') {
        $assert($saved['CONTRACT_AMOUNT'] === '80.00' && $saved['STUDENT_AMOUNT'] === '10.00'
            && $saved['ENTITY_AMOUNT'] === '70.00', 'contract allocation remains 10 plus 70');
        $assert($saved['APPROVAL_REF'] === 'descomptes:21|TEST-AUTHORIZED', 'existing contractual approval preserved');
        $assert($web->row['ENTITAT'] === 'USOC', 'original funded route persists entity');
    } else {
        $assert($saved['DISCOUNT_REF_ID'] === 11 && $saved['NET_AMOUNT'] === '80.00', 'affiliate specific tariff reference');
    }
    $reads = $web->catalogReads;
    $writes = count(array_filter($web->sql, static fn ($sql) => str_starts_with($sql, 'INSERT ')));
    $web->affiliateTariffs = []; $web->fundedTariffs = [];
    $writer->apply($web, 101, 1);
    $assert($reads === $web->catalogReads, 'same decision retry never consults changed catalog');
    $assert($writes === count(array_filter($web->sql, static fn ($sql) => str_starts_with($sql, 'INSERT '))), 'same decision retry never refreezes');
    $assert($saved === ($model === 'AFFILIATE_DISCOUNT' ? $web->snapshot : $web->quote), 'immutable snapshot unchanged');
    // A pending enrollment with an already frozen quote also keeps that quote.
    $web->row['VALID_DESC'] = 0;
    $writer->apply($web, 101, 1);
    $assert($reads === $web->catalogReads, 'existing frozen pending offer ignores current catalog');
}

foreach (['missing source','unknown model','contradictory route','entity without route'] as $case) {
    $web = new Uc019SecretaryWebFixture();
    $web->row['USOC_PAYMENT_MODEL'] = null;
    if ($case === 'missing source') unset($web->row['CONEGUT']);
    if ($case === 'unknown model') $web->row['USOC_PAYMENT_MODEL'] = 'UNKNOWN';
    if ($case === 'contradictory route') {
        $web->row['USOC_PAYMENT_MODEL'] = 'AFFILIATE_DISCOUNT';
        $web->row['CONEGUT'] = UsocSecretaryEnrollmentModel::LEGACY_FUNDED_SOURCE;
    }
    if ($case === 'entity without route') $web->row['ENTITAT'] = 'USOC';
    $reject(fn () => $writer->apply($web, 101, 1), $case);
    $assert($web->row['VALID_DESC'] === 0 && $web->snapshot === [] && $web->quote === [], 'ambiguous source never priced');
}
foreach (['AFFILIATE_DISCOUNT','ENTITY_FINANCING'] as $model) {
    foreach (['missing tariff','overlapping tariff','paid','invoiced','generated','insert failure','CAS loss','invalid amount'] as $case) {
        $web = new Uc019SecretaryWebFixture($model);
        if ($case === 'missing tariff') { $web->affiliateTariffs = []; $web->fundedTariffs = []; }
        if ($case === 'overlapping tariff') {
            $web->affiliateTariffs[] = $web->affiliateTariffs[0]; $web->fundedTariffs[] = $web->fundedTariffs[0];
        }
        if ($case === 'paid') $web->row['PAGAMENT'] = '0.01';
        if ($case === 'invoiced') $web->row['FACTURA_RELACIONADA'] = 'PREVIOUS-INVOICE';
        if ($case === 'generated') $web->row['GENERAT'] = 1;
        if ($case === 'insert failure') $web->failInsert = true;
        if ($case === 'CAS loss') $web->loseUpdate = true;
        if ($case === 'invalid amount') {
            $web->affiliateTariffs[0]['NET_AMOUNT'] = '1e2'; $web->fundedTariffs[0]['CONTRACT_AMOUNT'] = '1e2';
        }
        $reject(fn () => $writer->apply($web, 101, 1), $model . ' ' . $case);
        $assert(!$web->transaction && $web->row['VALID_DESC'] === 0
            && $web->snapshot === [] && $web->quote === [], 'offer and decision rollback together');
    }
}
foreach (['no approval','student share not configured','noncanonical student share','contract below share'] as $case) {
    $web = new Uc019SecretaryWebFixture('ENTITY_FINANCING');
    if ($case === 'no approval') $web->fundedTariffs[0]['USOC_APPROVAL_REF'] = '';
    if ($case === 'student share not configured') $web->contribution = [];
    if ($case === 'noncanonical student share') $web->contribution = [['VALOR' => '20.00']];
    if ($case === 'contract below share') $web->fundedTariffs[0]['CONTRACT_AMOUNT'] = '5.00';
    $reject(fn () => $writer->apply($web, 101, 1), $case);
    $assert($web->quote === [] && $web->row['VALID_DESC'] === 0, 'unproven contract never frozen');
}
$web = new Uc019SecretaryWebFixture();
$writer->apply($web, 101, 1);
$web->row['VALID_DESC'] = 0; $web->row['A_PAGAR'] = '1.00';
$before = $web->snapshot;
$reject(fn () => $writer->apply($web, 101, 1), 'existing snapshot drift');
$assert($web->snapshot === $before, 'mismatched existing snapshot never overwritten');
echo "UC019 original route and atomic current-offer preparation: {$pass} PASS / 0 FAIL (PDO fixtures)\n";

