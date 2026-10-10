<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Exception\SifException;

final class InvoiceDocumentSnapshotRepository
{
    public function __construct(private ?HashCalculator $hashCalculator = null)
    {
        $this->hashCalculator ??= new HashCalculator();
    }

    public function loadFrozen(\PDO $db, string $uuidFactura): array
    {
        $uuidFactura = strtolower(trim($uuidFactura));
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $uuidFactura) !== 1) {
            throw SifException::validation('Invalid invoice UUID for document snapshot');
        }

        $invoiceStmt = $db->prepare(
            'SELECT UUID_FACTURA, NUM_VISIBLE, TIPUS_FACTURA, TIPUS_SERIE, ANY_FACT,
                    DATA_EMISSIO, ESTAT_FACTURA, ESTAT_COBRAMENT, ESTAT_AEAT
             FROM factura
             WHERE UUID_FACTURA = ?
             LIMIT 1'
        );
        $invoiceStmt->execute([$uuidFactura]);
        $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($invoice)) {
            throw SifException::notFound('Invoice not found for document generation');
        }

        $recordStmt = $db->prepare(
            "SELECT ID, UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE,
                    HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON, DATE_CREATED
             FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY FISCAL_ORDER ASC
             LIMIT 1"
        );
        $recordStmt->execute([$uuidFactura]);
        $record = $recordStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($record)) {
            throw SifException::conflict('Immutable ALTA record not found for document generation');
        }

        $payload = json_decode((string) ($record['PAYLOAD_JSON'] ?? ''), true);
        if (!is_array($payload)) {
            throw SifException::conflict('Invalid immutable fiscal payload for document generation');
        }

        $expectedHash = strtolower(trim((string) ($record['HASH_FACT'] ?? '')));
        if (preg_match('/^[0-9a-f]{64}$/D', $expectedHash) !== 1) {
            throw SifException::conflict('Invalid immutable fiscal hash for document generation');
        }

        $previousHash = $record['HASH_FACT_ANT'] === null
            ? null
            : strtolower(trim((string) $record['HASH_FACT_ANT']));
        if ($previousHash !== null && preg_match('/^[0-9a-f]{64}$/D', $previousHash) !== 1) {
            throw SifException::conflict('Invalid previous fiscal hash for document generation');
        }

        $actualHash = $this->hashCalculator->calculate($payload, $previousHash);
        if (!hash_equals($expectedHash, $actualHash)) {
            throw SifException::conflict('Immutable fiscal payload hash mismatch for document generation');
        }

        if (
            strtolower(trim((string) ($payload['uuid_factura'] ?? ''))) !== $uuidFactura
            || trim((string) ($payload['num_visible'] ?? '')) !== trim((string) $invoice['NUM_VISIBLE'])
        ) {
            throw SifException::conflict('Fiscal payload identity does not match invoice metadata');
        }

        $this->assertDuplicatedDocumentFieldsMatchFrozenInvoice($payload, $invoice);

        // The canonical fiscal record preserves rectification details inside
        // fiscal_snapshot.invoice.rectification. Project that frozen data to the
        // document renderer only AFTER verifying the stored fiscal hash. Do
        // not alter the persisted record or re-calculate the fiscal chain.
        $frozenRectification = $payload['fiscal_snapshot']['invoice']['rectification'] ?? null;
        if ($frozenRectification !== null) {
            if (!is_array($frozenRectification)) {
                throw SifException::conflict('Invalid frozen rectification data for document rendering');
            }
            if (array_key_exists('rectification', $payload)
                && $payload['rectification'] !== $frozenRectification) {
                throw SifException::conflict('Rectification payload differs from its frozen fiscal snapshot');
            }
            $payload['rectification'] = $frozenRectification;
        }

        $this->assertInvoiceTypeAndRectificationLinks($db, $invoice, $payload);

        return [
            'invoice' => [
                'uuid_factura' => $uuidFactura,
                'num_visible' => (string) $invoice['NUM_VISIBLE'],
                'type' => (string) $invoice['TIPUS_FACTURA'],
                'series' => (string) $invoice['TIPUS_SERIE'],
                'year' => (int) $invoice['ANY_FACT'],
                'issued_at' => (string) $invoice['DATA_EMISSIO'],
                'invoice_status' => (string) $invoice['ESTAT_FACTURA'],
                'payment_status' => (string) $invoice['ESTAT_COBRAMENT'],
                'aeat_status' => (string) $invoice['ESTAT_AEAT'],
            ],
            'record' => [
                'id' => (int) $record['ID'],
                'fiscal_order' => (int) $record['FISCAL_ORDER'],
                'record_type' => (string) $record['TIPUS_REGISTRE'],
                'hash' => $expectedHash,
                'previous_hash' => $previousHash,
                'created_at' => (string) $record['DATE_CREATED'],
            ],
            'payload' => $payload,
        ];
    }
    /**
     * The ALTA record stores both normalized document data and the original
     * fiscal input snapshot. An intact hash alone does not guarantee that the
     * two immutable representations agree. Never choose one silently.
     */
    private function assertDuplicatedDocumentFieldsMatchFrozenInvoice(array $payload, array $invoice): void
    {
        $frozen = $payload['fiscal_snapshot']['invoice'] ?? null;
        if (!is_array($frozen)) {
            throw SifException::conflict('Missing frozen fiscal invoice for document rendering');
        }
        if (trim((string) ($frozen['number'] ?? '')) !== trim((string) ($invoice['NUM_VISIBLE'] ?? ''))) {
            throw SifException::conflict('Frozen invoice number differs from the issued invoice');
        }

        foreach (['type', 'billing', 'totals', 'lines'] as $field) {
            if (!array_key_exists($field, $frozen)
                || !array_key_exists($field, $payload)
                || $frozen[$field] !== $payload[$field]) {
                throw SifException::conflict(
                    'Fiscal snapshot and document payload disagree on ' . $field
                );
            }
        }
    }

    /**
     * Only the immutable record supplies printable values. The relational
     * ledger is consulted to ensure the immutable rectification identity
     * still agrees with the issued fiscal invoices.
     */
    private function assertInvoiceTypeAndRectificationLinks(\PDO $db, array $invoice, array $payload): void
    {
        $type = strtoupper(trim((string) ($invoice['TIPUS_FACTURA'] ?? '')));
        if ($type !== strtoupper(trim((string) ($payload['type'] ?? '')))) {
            throw SifException::conflict('Immutable document invoice type differs from fiscal invoice');
        }

        $isRectification = in_array($type, ['R1', 'R2', 'R3', 'R4', 'R5'], true);
        if (!$isRectification) {
            if (array_key_exists('rectification', $payload) && $payload['rectification'] !== null) {
                throw SifException::conflict('Ordinary fiscal invoice contains rectification metadata');
            }
            return;
        }

        $rectification = $payload['rectification'] ?? null;
        $mode = strtoupper(trim((string) ($rectification['mode'] ?? '')));
        $reason = strtoupper(trim((string) ($rectification['reason'] ?? '')));
        $originals = $rectification['invoices'] ?? null;
        if (
            !is_array($rectification)
            || !in_array($mode, ['DIFERENCIES', 'SUBSTITUCIO'], true)
            || $reason === ''
            || !is_array($originals) || $originals === []
        ) {
            throw SifException::conflict('Rectification document has no complete frozen fiscal identity');
        }

        $stmt = $db->prepare(
            'SELECT fr.UUID_FACTURA_RECTIFICADA, fr.MOTIU, fr.MODE_RECTIFICACIO,
                    orig.NUM_VISIBLE, orig.DATA_EMISSIO
             FROM factura_rectificacio fr
             INNER JOIN factura orig ON orig.UUID_FACTURA = fr.UUID_FACTURA_RECTIFICADA
             WHERE fr.UUID_FACTURA_RECTIFICATIVA = ?
             ORDER BY fr.ID ASC'
        );
        $stmt->execute([(string) $invoice['UUID_FACTURA']]);
        $links = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($links) || count($links) !== count($originals)) {
            throw SifException::conflict('Rectification document relations do not match immutable originals');
        }

        $byNumber = [];
        foreach ($originals as $original) {
            if (!is_array($original)) {
                throw SifException::conflict('Invalid immutable original invoice entry');
            }
            $number = trim((string) ($original['number'] ?? ''));
            if ($number === '' || isset($byNumber[$number])) {
                throw SifException::conflict('Missing or duplicated immutable original invoice number');
            }
            $byNumber[$number] = (string) ($original['issue_date'] ?? '');
        }

        $matchedSingleOriginalUuid = false;
        foreach ($links as $link) {
            $number = trim((string) $link['NUM_VISIBLE']);
            if (!array_key_exists($number, $byNumber)) {
                throw SifException::conflict('Rectification document points to a different original invoice');
            }
            if ($mode !== strtoupper(trim((string) $link['MODE_RECTIFICACIO']))
                || $reason !== strtoupper(trim((string) $link['MOTIU']))) {
                throw SifException::conflict('Rectification document reason/mode differs from relational ledger');
            }
            if (!$this->sameCalendarDay($byNumber[$number], (string) $link['DATA_EMISSIO'])) {
                throw SifException::conflict('Rectification original issue date differs from relational ledger');
            }
            if (strtolower(trim((string) $link['UUID_FACTURA_RECTIFICADA']))
                === strtolower(trim((string) ($rectification['original_invoice_uuid'] ?? '')))) {
                $matchedSingleOriginalUuid = true;
                if ($number !== trim((string) ($rectification['original_invoice_number'] ?? ''))) {
                    throw SifException::conflict('Rectification original UUID/number mismatch');
                }
            }
            unset($byNumber[$number]);
        }

        if ($byNumber !== [] || !$matchedSingleOriginalUuid) {
            throw SifException::conflict('Rectification document is inconsistent with its original UUIDs');
        }
    }

    private function sameCalendarDay(string $frozenDate, string $invoiceDate): bool
    {
        $normalize = static function (string $date): ?string {
            $date = trim($date);
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/D', $date, $matches) === 1) {
                return checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
                    ? "{$matches[1]}-{$matches[2]}-{$matches[3]}" : null;
            }
            if (preg_match('/^(\d{2})-(\d{2})-(\d{4})$/D', $date, $matches) === 1) {
                return checkdate((int) $matches[2], (int) $matches[1], (int) $matches[3])
                    ? "{$matches[3]}-{$matches[2]}-{$matches[1]}" : null;
            }
            return null;
        };

        $original = $normalize($frozenDate);
        return $original !== null && $original === $normalize($invoiceDate);
    }


}
