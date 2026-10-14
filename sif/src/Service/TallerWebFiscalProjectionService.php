<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * UC-014a: SIF -> WEB after-commit invoice-origin projection.
 * Caller owns and locks the WEB enrollment transaction and the CURS SIF mutex.
 * The direct inscription link is always written. WEB.fact_rels is an optional
 * verified GROUP projection and is never an invoice download entitlement.
 */
final class TallerWebFiscalProjectionService
{
    public function project(
        \PDO $sifDb,
        \PDO $webDb,
        int $idInsc,
        int $idpag,
        string $uuidFactura,
        string $uuidPayment,
        ?int $facturaRelacionada
    ): array {
        if ($idInsc <= 0 || $idpag <= 0
            || !$webDb->inTransaction() || $sifDb->inTransaction()
            || preg_match('/^[a-f0-9-]{36}$/iD', $uuidFactura) !== 1
            || preg_match('/^[a-f0-9-]{36}$/iD', $uuidPayment) !== 1) {
            throw SifException::conflict('TALLER fiscal WEB projection requires committed SIF and locked WEB');
        }
        $fiscal = $sifDb->prepare(
            "SELECT f.UUID_FACTURA
             FROM factura f
             JOIN fact_rels r ON r.UUID_FACTURA = f.UUID_FACTURA
             WHERE f.UUID_FACTURA = ? AND f.ESTAT_FACTURA = 'ISSUED'
               AND f.TIPUS_FACTURA = 'F1'
               AND r.SOURCE_TYPE = 'INSCRIPCIO' AND r.SOURCE_ID = ?
               AND r.RELATION_TYPE = 'ORIGIN'
             LIMIT 2"
        );
        $fiscal->execute([$uuidFactura, $idInsc]);
        if (count($fiscal->fetchAll(\PDO::FETCH_ASSOC)) !== 1) {
            throw SifException::conflict('TALLER invoice is not supported by one verified SIF inscription origin');
        }

        $payment = $sifDb->prepare(
            "SELECT p.UUID_PAYMENT FROM payment_transaction p
             JOIN payment_allocation a ON a.UUID_PAYMENT = p.UUID_PAYMENT
             WHERE p.UUID_PAYMENT = ? AND p.IDPAG = ? AND p.ESTAT = 'CONFIRMED'
               AND p.TIPUS_MOVIMENT = 'CHARGE' AND a.UUID_FACTURA = ?
             LIMIT 2"
        );
        $payment->execute([$uuidPayment, $idpag, $uuidFactura]);
        if (count($payment->fetchAll(\PDO::FETCH_ASSOC)) !== 1) {
            throw SifException::conflict('TALLER WEB projection has no confirmed SIF payment allocation');
        }

        // Direct link is keyed by the real WEB inscription. A group reference
        // may legitimately be absent on a new registration; never invent one.
        $sql = "INSERT INTO web_sif_resource_link
                (SOURCE_KIND, SOURCE_ID, SIF_RESOURCE_KIND, SIF_RESOURCE_UUID, RELATION_KIND)
                VALUES ('INSCRIPCIO', ?, 'FACTURA', ?, 'ORIGIN')
                ON DUPLICATE KEY UPDATE SIF_RESOURCE_UUID = SIF_RESOURCE_UUID";
        $webDb->prepare($sql)->execute([(string) $idInsc, $uuidFactura]);

        // One SIF origin from this enrollment is necessary for the direct link,
        // but it does not establish exclusive ownership of a WEB business group.
        // If other origin rows share the F1, stop at the individual link.
        $sharedFiscal = $sifDb->prepare(
            "SELECT SOURCE_TYPE, SOURCE_ID FROM fact_rels
             WHERE UUID_FACTURA = ? AND RELATION_TYPE = 'ORIGIN'
               AND NOT (SOURCE_TYPE = 'INSCRIPCIO' AND SOURCE_ID = ?)
             LIMIT 1"
        );
        $sharedFiscal->execute([$uuidFactura, $idInsc]);
        if ($sharedFiscal->fetch(\\PDO::FETCH_ASSOC) !== false) {
            return ['direct_link' => 'VERIFIED', 'fact_rels' => 'SHARED_FISCAL_ORIGIN_REVIEW'];
        }

        if ($facturaRelacionada === null) {
            return ['direct_link' => 'VERIFIED', 'fact_rels' => 'NO_BUSINESS_GROUP'];
        }
        if ($facturaRelacionada <= 0) {
            throw SifException::conflict('Invalid WEB workshop invoice group');
        }
        $group = $webDb->prepare(
            'SELECT ID FROM inscripcions
             WHERE FACTURA_RELACIONADA = ? AND ID <> ?
             LIMIT 1'
        );
        $group->execute([$facturaRelacionada, $idInsc]);
        if ($group->fetchColumn() !== false) {
            // A shared group is NOT proof that the other people own this
            // workshop invoice: retain only the direct enrollment link.
            return ['direct_link' => 'VERIFIED', 'fact_rels' => 'SHARED_GROUP_REVIEW'];
        }

        // The history may already contain this (group, UUID) pair under an
        // older idempotency key. A new key alone is NOT evidence that the
        // economic invoice should appear twice in WEB.
        $sameInvoice = $webDb->prepare(
            'SELECT FACTURA_RELACIONADA, TIPUS_DOCUMENT, SYNC_STATE
             FROM fact_rels WHERE LOWER(SIF_UUID_FACTURA) = ? FOR UPDATE'
        );
        $sameInvoice->execute([strtolower($uuidFactura)]);
        $priorRows = $sameInvoice->fetchAll(\\PDO::FETCH_ASSOC);
        if (count($priorRows) > 1) {
            throw SifException::conflict('TALLER invoice has multiple WEB business links requiring review');
        }
        if (count($priorRows) === 1) {
            $prior = $priorRows[0];
            if ((int) $prior['FACTURA_RELACIONADA'] !== $facturaRelacionada
                || (string) $prior['TIPUS_DOCUMENT'] !== 'INVOICE') {
                throw SifException::conflict('TALLER invoice is linked to another WEB group/document');
            }
            return ['direct_link' => 'VERIFIED', 'fact_rels' =>
                (string) $prior['SYNC_STATE'] === 'VERIFIED'
                    ? 'ALREADY_LINKED' : 'EXISTING_REVIEW_REQUIRED'];
        }

        $key = 'web-sif-group-v1:' . hash('sha256', $facturaRelacionada . '|' . strtolower($uuidFactura) . '|INVOICE');
        $existing = $webDb->prepare(
            'SELECT FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT, SYNC_STATE
             FROM fact_rels WHERE IDEMPOTENCY_KEY = ? FOR UPDATE'
        );
        $existing->execute([$key]);
        $row = $existing->fetch(\PDO::FETCH_ASSOC);
        if (is_array($row)) {
            if ((int) $row['FACTURA_RELACIONADA'] !== $facturaRelacionada
                || strtolower((string) $row['SIF_UUID_FACTURA']) !== strtolower($uuidFactura)
                || (string) $row['TIPUS_DOCUMENT'] !== 'INVOICE') {
                throw SifException::conflict('TALLER WEB fact_rels idempotency changed scope');
            }
            return ['direct_link' => 'VERIFIED', 'fact_rels' => (string) $row['SYNC_STATE'] === 'VERIFIED'
                ? 'ALREADY_LINKED' : 'EXISTING_REVIEW_REQUIRED'];
        }
        $webDb->prepare(
            "INSERT INTO fact_rels
             (FACTURA_RELACIONADA, SIF_UUID_FACTURA, TIPUS_DOCUMENT,
              FORMA_PAGAMENT, SYNC_STATE, IDEMPOTENCY_KEY)
             VALUES (?, ?, 'INVOICE', 'REDSYS', 'VERIFIED', ?)"
        )->execute([$facturaRelacionada, $uuidFactura, $key]);

        return ['direct_link' => 'VERIFIED', 'fact_rels' => 'VERIFIED'];
    }
}
