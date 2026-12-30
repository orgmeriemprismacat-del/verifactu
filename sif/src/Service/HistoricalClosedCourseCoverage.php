<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/**
 * Transitional DEV only. Read an already migrated, fully settled single-CURS F1.
 * Never infer a receipt from WEB.PAGAMENT, fabricate an ALTA, allocate new money
 * to a historical document, or put it in the native fiscal-order chain.
 * All amounts and identities are independently checked in the SIF ledger.
 */
final class HistoricalClosedCourseCoverage
{
    public static function enabled(): bool
    {
        return getenv('SIF_ENV') === 'development' && ManualLinkedRuntime::fenceEnabled();
    }

    /** @return array{total:int,billing:array,receipts:array<string,int>} */
    public static function read(PDO $db, string $uuid, int $idInsc, int $idpag): array
    {
        if (!self::enabled() || $idInsc < 1 || $idpag < 1
            || !preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $uuid)) self::reject();
        if ($db->query('SELECT DATABASE()')->fetchColumn() !== 'sif_dev') self::reject();
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        $one = self::rows($db, "SELECT * FROM factura WHERE UUID_FACTURA=?" . $suffix, [$uuid], 1);
        $f = $one[0] ?? [];
        if (($f['ESTAT_FACTURA'] ?? null) !== 'HISTORICAL'
            || ($f['ESTAT_AEAT'] ?? null) !== 'NO_VERIFACTU'
            || ($f['SOURCE_CHANNEL'] ?? null) !== 'MIGRACIO'
            || ($f['TIPUS_SERIE'] ?? null) !== 'A' || ($f['TIPUS_FACTURA'] ?? null) !== 'F1'
            || ($f['ESTAT_COBRAMENT'] ?? null) !== 'PAID'
            || (int)($f['EMESA_ABANS_COBRAMENT'] ?? -1) !== 0
            || !preg_match('/^[a-f0-9]{64}$/D', (string)($f['IDEMPOTENCY_PAYLOAD_HASH'] ?? ''))) self::reject();
        $total = self::cents($f['TOTAL'] ?? null);
        if ($total < 1
            || self::rows($db, 'SELECT ID FROM factura_registres WHERE UUID_FACTURA=? LIMIT 1' . $suffix, [$uuid], 1) !== []
            || self::rows($db, 'SELECT ID FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1' . $suffix, [$uuid,$uuid], 1) !== []) self::reject();

        $relations = self::rows($db, 'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=?' . $suffix, [$uuid], 2);
        $legacy = null; $origin = false;
        foreach ($relations as $r) {
            if ($r['SOURCE_TYPE'] === 'INSCRIPCIO' && $r['RELATION_TYPE'] === 'ORIGIN'
                && (string)$r['SOURCE_ID'] === (string)$idInsc && (string)$r['IDPAG'] === (string)$idpag && !$origin) {
                $origin = true;
            } elseif ($r['SOURCE_TYPE'] === 'HISTORIC_WEB_FACTURES' && $r['RELATION_TYPE'] === 'HISTORIC_LINK'
                && ctype_digit((string)$r['SOURCE_ID']) && (int)$r['SOURCE_ID'] > 0 && $legacy === null
                && ($r['IDPAG'] === null || (string)$r['IDPAG'] === (string)$idpag)) {
                $legacy = (int)$r['SOURCE_ID'];
            } else self::reject();
        }
        if (!$origin || $legacy === null || count($relations) !== 2) self::reject();
        $claims = self::rows($db, "SELECT SOURCE_TYPE,SOURCE_ID,UUID_FACTURA FROM historical_invoice_legacy_coverage WHERE UUID_FACTURA=? OR (SOURCE_TYPE='HISTORIC_WEB_FACTURES' AND SOURCE_ID=?)" . $suffix, [$uuid,$legacy], 1);
        if (count($claims) !== 1 || $claims[0]['SOURCE_TYPE'] !== 'HISTORIC_WEB_FACTURES'
            || (string)$claims[0]['SOURCE_ID'] !== (string)$legacy || $claims[0]['UUID_FACTURA'] !== $uuid) self::reject();

        // V3 migration retains each explicit original line. More than one
        // positive line can still belong to ONE commercial enrollment. Require
        // exact source, amounts, and complete funding of every line; discounts,
        // rectified or shared invoices remain REVIEW.
        $lines = self::rows($db, 'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?' . $suffix, [$uuid], 50);
        $lineTotals = []; $linePaid = [];
        foreach ($lines as $line) {
            $lineId = (string)($line['ID'] ?? '');
            $amount = self::cents($line['TOTAL'] ?? null);
            if (!ctype_digit($lineId) || (int)$lineId < 1 || isset($lineTotals[$lineId]) || $amount <= 0
                || ($line['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES'
                || (string)($line['SOURCE_ID'] ?? '') !== (string)$legacy) self::reject();
            $lineTotals[$lineId] = $amount;
            $linePaid[$lineId] = 0;
        }
        if (array_sum($lineTotals) !== $total) self::reject();

        // A confirmed receipt may have several append-only allocation rows.
        // Lock each physical payment only once, then reconcile ALL of its
        // allocations below. A JOIN per allocation would repeat the cash
        // amount and incorrectly reject an otherwise fully funded invoice.
        $payments = self::rows($db, 'SELECT p.* FROM payment_transaction p WHERE EXISTS (SELECT 1 FROM payment_allocation pa WHERE pa.UUID_FACTURA=? AND pa.UUID_PAYMENT=p.UUID_PAYMENT)' . $suffix, [$uuid], 200);
        $paid = 0; $receipts = [];
        foreach ($payments as $p) {
            $payment = (string)($p['UUID_PAYMENT'] ?? '');
            $amount = self::cents($p['IMPORT'] ?? null);
            if ($payment === '' || isset($receipts[$payment]) || $amount <= 0
                || $p['TIPUS_MOVIMENT'] !== 'CHARGE' || $p['ESTAT'] !== 'CONFIRMED'
                || $p['SOURCE_CHANNEL'] !== 'MIGRATION' || (string)$p['IDPAG'] !== (string)$idpag
                || !in_array($p['METODE'], ['REDSYS','TRANSFERENCIA'], true)) self::reject();
            $alloc = self::rows($db, 'SELECT ID,UUID_FACTURA,IMPORT_ASSIGNAT,TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?' . $suffix, [$payment], 200);
            $assigned = 0; $seenAllocations = [];
            foreach ($alloc as $assignment) {
                $allocationId = (string)($assignment['ID'] ?? '');
                $portion = self::cents($assignment['IMPORT_ASSIGNAT'] ?? null);
                if (!ctype_digit($allocationId) || (int)$allocationId < 1 || isset($seenAllocations[$allocationId])
                    || ($assignment['UUID_FACTURA'] ?? null) !== $uuid || $portion <= 0
                    || !in_array($assignment['TIPUS_ASSIGNACIO'] ?? null, ['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'], true)) self::reject();
                $seenAllocations[$allocationId] = true;
                $assigned += $portion;
                if ($assigned > $amount) self::reject();
            }
            if ($assigned !== $amount) self::reject();
            $lots = self::rows($db, 'SELECT UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT,CURRENCY FROM enrollment_fund_movement WHERE UUID_PAYMENT=?' . $suffix, [$payment], 200);
            $lotTotal = 0; $seenLots = [];
            foreach ($lots as $lot) {
                $lineId = (string)($lot['ID_FACTURA_LINIA'] ?? '');
                $move = (string)($lot['UUID_MOVEMENT'] ?? '');
                $lotAmount = self::cents($lot['IMPORT'] ?? null);
                if ($move === '' || isset($seenLots[$move]) || $lotAmount <= 0
                    || ($lot['UUID_FACTURA'] ?? null) !== $uuid || !isset($lineTotals[$lineId])
                    || ($lot['ID_INSC_ORIGEN'] ?? null) !== null || (string)($lot['ID_INSC_DESTI'] ?? '') !== (string)$idInsc
                    || ($lot['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                    || ($lot['CURRENCY'] ?? null) !== 'EUR') self::reject();
                $seenLots[$move] = true;
                $linePaid[$lineId] += $lotAmount;
                if ($linePaid[$lineId] > $lineTotals[$lineId]) self::reject();
                $lotTotal += $lotAmount;
            }
            if ($lotTotal !== $amount) self::reject();
            $ref = (string)($p['METODE'] === 'REDSYS' ? $p['DS_ORDER'] : $p['REFERENCIA_BANCARIA']);
            $keys = $p['METODE'] === 'REDSYS' ? ['DS_ORDER|'.$ref,'DS_ORDER|'.$ref] : ['BANK_REFERENCE|'.$ref,'BANK_REF|'.$ref];
            $claims = self::rows($db, 'SELECT UUID_PAYMENT FROM payment_external_receipt_claim WHERE RECEIPT_KEY IN (?,?)' . $suffix, $keys, 2);
            if ($ref === '' || $claims === []) self::reject();
            foreach ($claims as $claim) if ($claim['UUID_PAYMENT'] !== $payment) self::reject();
            if ($p['METODE'] === 'REDSYS' && self::rows($db, 'SELECT UUID_INTENT FROM redsys_payment_intent WHERE DS_ORDER=? LIMIT 1' . $suffix, [$ref], 1) !== []) self::reject();
            $paid += $amount;
            $receipts[$payment] = $amount;
            if ($paid > $total) self::reject();
        }
        if ($paid !== $total || $linePaid !== $lineTotals) self::reject();
        $billing = ['name'=>$f['BILLING_NOM_RAO'],'nif'=>$f['BILLING_NIF_CIF'],'address'=>$f['BILLING_ADRECA'],
            'cp'=>$f['BILLING_CP'],'city'=>$f['BILLING_POBLACIO'],'province'=>$f['BILLING_PROVINCIA'],'country'=>$f['BILLING_PAIS']];
        // Historical importer has no IDOtro category: do not infer foreign identity.
        if ($billing['country'] !== 'ES') self::reject();
        $billing = FiscalRecipientIdentificationBoundary::normalizeForCheckout($billing);
        FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
        foreach (['name','address','cp','city'] as $field)
            if (!is_string($billing[$field] ?? null) || trim($billing[$field]) === '') self::reject();
        // V3's original WEB.factures export has CP/city but no province.
        // Only derive an expected comparison value from the unchanged, valid
        // historical CP using the SAME proposal as PAY's billing form. This
        // is not a domicile proof or a correction of the immutable invoice.
        if ($billing['province'] === null || (is_string($billing['province']) && trim($billing['province']) === '')) {
            $catalog = dirname(__DIR__, 2).'/private/checkout-release/inc/FiscalProvinceProposal.php';
            if (!is_file($catalog)) throw SifException::unavailable('Historical province comparison catalog unavailable');
            require_once $catalog;
            $billing['province'] = \FiscalProvinceProposal::missing($billing);
        }
        if (!is_string($billing['province']) || trim($billing['province']) === '') self::reject();
        return ['total'=>$total,'billing'=>$billing,'receipts'=>$receipts];
    }

    public static function assertMigratedRedsys(PDO $db, array $payment, int $idInsc, int $idpag): void
    {
        if (($payment['METODE'] ?? null) !== 'REDSYS') self::reject();
        self::assertMigratedPayment($db, $payment, $idInsc, $idpag);
    }

    private static function assertMigratedPayment(PDO $db, array $payment, int $idInsc, int $idpag): void
    {
        if (!self::enabled() || ($payment['SOURCE_CHANNEL'] ?? null) !== 'MIGRATION'
            || !in_array($payment['METODE'] ?? null, ['REDSYS','TRANSFERENCIA'], true)
            || ($payment['SOURCE_TYPE'] ?? null) !== null || ($payment['SOURCE_ID'] ?? null) !== null) self::reject();
        $uuid = (string)($payment['UUID_PAYMENT'] ?? '');
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        $rows = self::rows($db, 'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=?' . $suffix, [$uuid], 200);
        $invoice = (string)($rows[0]['UUID_FACTURA'] ?? '');
        // Multiple rows may fund this same immutable F1, but a second
        // invoice is a different fiscal reconciliation and is not inferred.
        foreach ($rows as $row) if (($row['UUID_FACTURA'] ?? null) !== $invoice) self::reject();
        $proof = self::read($db, $invoice, $idInsc, $idpag);
        if (($proof['receipts'][$uuid] ?? null) !== self::cents($payment['IMPORT'] ?? null)) self::reject();
    }

    /**
     * An initial intent may have frozen an opening before the historical
     * receipt was imported. Do not count it twice after reconciliation.
     * Only the original ALL-legacy opening, exactly matched to fully proved
     * receipts dated before the initial intent's day, is eligible. No snapshot
     * is rewritten. Any ambiguity (same day/time zones, mixed opening, missing
     * proof) retains the ordinary conflict.
     */
    public static function provesFrozenOpening(
        PDO $db, int $idInsc, int $idpag, int $opening, int $legacyPaid, int $ledgerPaid,
        array $firstSnapshot, mixed $createdAt, array $payments
    ): bool {
        if (!self::enabled() || !$db->inTransaction() || $opening <= 0 || $legacyPaid !== $ledgerPaid
            || !array_key_exists('opening_legacy_paid', $firstSnapshot)
            || !array_key_exists('sif_confirmed_before', $firstSnapshot)
            || self::cents($firstSnapshot['opening_legacy_paid']) !== $opening
            || self::cents($firstSnapshot['paid_before'] ?? null) !== $opening
            || self::cents($firstSnapshot['sif_confirmed_before']) !== 0) return false;
        $firstDay = self::dateOnly($createdAt);
        if ($firstDay === null) return false;
        $proved = 0; $seen = [];
        foreach ($payments as $payment) {
            if (($payment['SOURCE_CHANNEL'] ?? null) !== 'MIGRATION') continue;
            $day = self::dateOnly($payment['DATA_MOVIMENT'] ?? null);
            if ($day === null) return false;
            if ($day >= $firstDay) continue;
            $uuid = (string)($payment['UUID_PAYMENT'] ?? '');
            if ($uuid === '' || isset($seen[$uuid])) return false;
            self::assertMigratedPayment($db, $payment, $idInsc, $idpag);
            $seen[$uuid] = true;
            $proved += self::cents($payment['IMPORT'] ?? null);
            if ($proved > $opening) return false;
        }
        return $proved === $opening;
    }

    private static function dateOnly(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})[ T][0-9]{2}:[0-9]{2}:[0-9]{2}(?:\\.[0-9]{1,6})?$/D', $value, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        return substr($value, 0, 10);
    }

    private static function rows(PDO $db, string $sql, array $args, int $limit): array
    {
        $q = $db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('Historical course collection evidence unavailable');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $state = $q->errorCode();
        $q->closeCursor();
        if (!is_array($rows) || !in_array($state, ['00000','02000'], true))
            throw SifException::unavailable('Historical course collection evidence unavailable');
        if (count($rows) > $limit) self::reject();
        return $rows;
    }

    private static function cents(mixed $raw): int
    {
        if ((!is_string($raw) && !is_int($raw)) || !preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', (string)$raw)) self::reject();
        [$euros,$fraction] = array_pad(explode('.', (string)$raw, 2), 2, '');
        return (int)$euros*100+(int)str_pad($fraction,2,'0');
    }

    private static function reject(): never
    {
        throw SifException::conflict('Historical course receipts require verified single-enrollment fiscal reconciliation');
    }
}
