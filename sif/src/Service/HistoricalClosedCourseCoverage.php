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

        // v3 migrator's historic invoice is a single explicit source line.
        $lines = self::rows($db, 'SELECT ID,SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=?' . $suffix, [$uuid], 1);
        $line = $lines[0] ?? [];
        if (($line['SOURCE_TYPE'] ?? null) !== 'HISTORIC_WEB_FACTURES'
            || (string)($line['SOURCE_ID'] ?? '') !== (string)$legacy
            || self::cents($line['TOTAL'] ?? null) !== $total) self::reject();

        $payments = self::rows($db, 'SELECT pa.IMPORT_ASSIGNAT,pa.TIPUS_ASSIGNACIO,p.* FROM payment_allocation pa JOIN payment_transaction p ON p.UUID_PAYMENT=pa.UUID_PAYMENT WHERE pa.UUID_FACTURA=?' . $suffix, [$uuid], 200);
        $paid = 0; $receipts = [];
        foreach ($payments as $p) {
            $payment = (string)($p['UUID_PAYMENT'] ?? '');
            $amount = self::cents($p['IMPORT'] ?? null);
            if ($payment === '' || isset($receipts[$payment]) || $amount <= 0
                || self::cents($p['IMPORT_ASSIGNAT'] ?? null) !== $amount
                || !in_array($p['TIPUS_ASSIGNACIO'], ['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'], true)
                || $p['TIPUS_MOVIMENT'] !== 'CHARGE' || $p['ESTAT'] !== 'CONFIRMED'
                || $p['SOURCE_CHANNEL'] !== 'MIGRATION' || (string)$p['IDPAG'] !== (string)$idpag
                || !in_array($p['METODE'], ['REDSYS','TRANSFERENCIA'], true)) self::reject();
            $alloc = self::rows($db, 'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=?' . $suffix, [$payment], 1);
            if (count($alloc) !== 1 || $alloc[0]['UUID_FACTURA'] !== $uuid) self::reject();
            $lots = self::rows($db, 'SELECT UUID_FACTURA,ID_FACTURA_LINIA,ID_INSC_ORIGEN,ID_INSC_DESTI,MOVEMENT_TYPE,IMPORT,CURRENCY FROM enrollment_fund_movement WHERE UUID_PAYMENT=?' . $suffix, [$payment], 1);
            $lot = $lots[0] ?? [];
            if (count($lots) !== 1 || ($lot['UUID_FACTURA'] ?? null) !== $uuid
                || (string)($lot['ID_FACTURA_LINIA'] ?? '') !== (string)$line['ID']
                || ($lot['ID_INSC_ORIGEN'] ?? null) !== null || (string)($lot['ID_INSC_DESTI'] ?? '') !== (string)$idInsc
                || ($lot['MOVEMENT_TYPE'] ?? null) !== 'EXTERNAL_ALLOCATION'
                || ($lot['CURRENCY'] ?? null) !== 'EUR' || self::cents($lot['IMPORT'] ?? null) !== $amount) self::reject();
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
        if ($paid !== $total) self::reject();
        $billing = ['name'=>$f['BILLING_NOM_RAO'],'nif'=>$f['BILLING_NIF_CIF'],'address'=>$f['BILLING_ADRECA'],
            'cp'=>$f['BILLING_CP'],'city'=>$f['BILLING_POBLACIO'],'province'=>$f['BILLING_PROVINCIA'],'country'=>$f['BILLING_PAIS']];
        // Historical importer has no IDOtro category: do not infer foreign identity.
        if ($billing['country'] !== 'ES') self::reject();
        $billing = FiscalRecipientIdentificationBoundary::normalizeForCheckout($billing);
        FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
        foreach (['name','address','cp','city','province'] as $field)
            if (!is_string($billing[$field] ?? null) || trim($billing[$field]) === '') self::reject();
        return ['total'=>$total,'billing'=>$billing,'receipts'=>$receipts];
    }

    public static function assertMigratedRedsys(PDO $db, array $payment, int $idInsc, int $idpag): void
    {
        if (!self::enabled() || ($payment['SOURCE_CHANNEL'] ?? null) !== 'MIGRATION'
            || ($payment['SOURCE_TYPE'] ?? null) !== null || ($payment['SOURCE_ID'] ?? null) !== null) self::reject();
        $uuid = (string)($payment['UUID_PAYMENT'] ?? '');
        $suffix = $db->inTransaction() ? ' FOR UPDATE' : '';
        $rows = self::rows($db, 'SELECT UUID_FACTURA FROM payment_allocation WHERE UUID_PAYMENT=?' . $suffix, [$uuid], 1);
        $invoice = (string)($rows[0]['UUID_FACTURA'] ?? '');
        $proof = self::read($db, $invoice, $idInsc, $idpag);
        if (($proof['receipts'][$uuid] ?? null) !== self::cents($payment['IMPORT'] ?? null)) self::reject();
    }

    private static function rows(PDO $db, string $sql, array $args, int $limit): array
    {
        $q = $db->prepare($sql);
        if (!$q || !$q->execute($args)) throw SifException::unavailable('Historical course collection evidence unavailable');
        $rows = $q->fetchAll(PDO::FETCH_ASSOC);
        $q->closeCursor();
        if (!is_array($rows) || count($rows) > $limit) self::reject();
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
