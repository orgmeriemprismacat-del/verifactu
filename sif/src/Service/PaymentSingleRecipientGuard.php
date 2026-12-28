<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;

/**
 * DEC-UC088: one CHARGE may settle several invoices only for the same fiscal
 * recipient. Invoice IDs, the common IDPAG and the cardholder prove no such
 * identity. Compare the original SIF fiscal snapshots under the payment locks.
 * Only a privately proved historical external receipt may use the exact
 * in-transaction multifiscal partition. New WEB payments remain single-recipient.
 * Refunds and compensations keep their separate economic contracts.
 */
final class PaymentSingleRecipientGuard
{
    public static function assertSupportedRequest(array $payload): void
    {
        $movement = $payload['movement_type'] ?? null;
        if (!is_string($movement) || strtoupper(trim($movement)) !== 'CHARGE') return;
        self::assertSupportedScope($payload);
        foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
            if (is_array($allocation)) self::assertSupportedScope($allocation);
        }
    }

    public function assertLocked(\PDO $db, array $payload): void
    {
        $movement = $payload['movement_type'] ?? null;
        if (!is_string($movement) || strtoupper(trim($movement)) !== 'CHARGE') {
            return;
        }
        self::assertSupportedRequest($payload);
        $invoices = [];
        foreach ((array) ($payload['allocations'] ?? []) as $allocation) {
            if (!is_array($allocation) || !is_string($allocation['uuid_factura'] ?? null)
                || trim($allocation['uuid_factura']) === '') {
                throw SifException::validation('Invalid CHARGE invoice allocation');
            }
            $invoices[strtolower(trim($allocation['uuid_factura']))] = true;
        }
        $historical=ManualExternalTpvInvoiceReceipt::activeRecipientMap($db,$payload);
        // A single invoice already has one frozen recipient. Do not impose a
        // new fiscal classification on old single-invoice receipt replays.
        if ($historical===null && count($invoices) < 2) {
            return;
        }
        if (!$db->inTransaction()) {
            throw SifException::conflict('Multiple-invoice CHARGE requires locked fiscal recipients');
        }
        if($historical!==null){
            $keys=array_keys($historical);sort($keys,SORT_STRING);
            $actual=array_keys($invoices);sort($actual,SORT_STRING);
            if($keys!==$actual)throw SifException::conflict('External multifiscal recipient partition differs');
        }
        ksort($invoices, SORT_STRING);
        $invoiceStmt = $db->prepare(
            'SELECT BILLING_NIF_CIF FROM factura WHERE UUID_FACTURA = ? FOR UPDATE'
        );
        $snapshotStmt = $db->prepare(
            "SELECT PAYLOAD_JSON FROM factura_registres
             WHERE UUID_FACTURA = ? AND TIPUS_REGISTRE = 'ALTA'
             ORDER BY ID ASC LIMIT 1 FOR UPDATE"
        );
        $recipient = null;
        foreach (array_keys($invoices) as $uuid) {
            $invoiceStmt->execute([$uuid]);
            $invoice = $invoiceStmt->fetch(\PDO::FETCH_ASSOC);
            $snapshotStmt->execute([$uuid]);
            $snapshot = $snapshotStmt->fetchColumn();
            if (!is_array($invoice) || !is_string($snapshot)) {
                throw SifException::conflict('CHARGE has no original fiscal recipient evidence');
            }
            try {
                $frozen = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw SifException::conflict('CHARGE has an invalid frozen fiscal recipient');
            }
            $billing = is_array($frozen) ? ($frozen['billing'] ?? null) : null;
            if (!is_array($billing) || !is_string($billing['nif'] ?? null)
                || !is_string($invoice['BILLING_NIF_CIF'] ?? null)) {
                throw SifException::conflict('CHARGE has incomplete frozen fiscal recipient');
            }
            // Domestic NIF punctuation is presentation, never a different
            // recipient. For IDOtro the document bytes and country/type matter.
            $type = $billing['id_type'] ?? (($billing['country'] ?? 'ES') === 'ES' ? 'NIF' : null);
            $normalize = static fn (string $value): string => strtoupper(
                (string) preg_replace('/[\s.\-]/u', '', $value)
            );
            $headerId = $invoice['BILLING_NIF_CIF'];
            if ($type === 'NIF') {
                $billing['nif'] = $normalize($billing['nif']);
                $headerId = $normalize($headerId);
            }
            if ($headerId !== $billing['nif']) {
                throw SifException::conflict('CHARGE invoice recipient differs from its immutable fiscal record');
            }
            try {
                $identifier = FiscalRecipientIdentificationBoundary::toAeatIdentifier($billing);
            } catch (SifException) {
                throw SifException::conflict('CHARGE fiscal recipient identification requires reconciliation');
            }
            if($historical!==null){
                if($identifier!==['NIF'=>$historical[$uuid]])throw SifException::conflict('External receipt fiscal recipient differs from authorized partition');
                continue;
            }
            if ($recipient !== null && $recipient !== $identifier) {
                throw SifException::conflict(
                    'Different fiscal recipients require separate payments (DEC-UC088)'
                );
            }
            $recipient = $identifier;
        }
    }

    private static function assertSupportedScope(array $scope): void
    {
        // This writer settles invoice allocations, not the unfinished scoped
        // checkout protocol. Never silently drop an explicit receiver selector
        // (including NULL) and claim that its selected scope was executed.
        foreach ([
            'recipient_payment_scope', 'confirmed_recipient_payment_scope',
            'selected_inscription_ids', 'recipient_key', 'recipient_map',
            'recipient_partitions', 'billing_recipients', 'fiscal_recipients',
            'confirmed_recipients', 'confirmed_pack_recipients',
            'confirmed_group_recipients', 'confirmed_fiscal_recipients',
            'billing_by_inscription', 'recipient_by_inscription',
            'billing_recipient', 'fiscal_recipient',
        ] as $field) {
            if (array_key_exists($field, $scope)) {
                throw SifException::conflict('Recipient-scoped checkout requires its own authorized payment executor');
            }
        }
    }
}
