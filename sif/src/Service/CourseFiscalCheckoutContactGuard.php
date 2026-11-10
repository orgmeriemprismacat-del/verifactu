<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository;

/**
 * The fiscal PDF is addressed to the contact explicitly confirmed at the
 * original CURS checkout, NOT automatically to the academic student/payer.
 * The signed Redsys intent and immutable ALTA must agree on that contact.
 *
 * Does not prove mailbox possession. Different parties still require the
 * ordinary business recipient/contact authorization policy.
 */
final class CourseFiscalCheckoutContactGuard
{
    public function assertConfirmed(\PDO $db, string $dsOrder, string $invoiceUuid, string $email): void
    {
        if (preg_match('/^[A-Za-z0-9]{4,40}$/D', $dsOrder) !== 1
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $invoiceUuid) !== 1
            || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || $db->inTransaction() || $db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) {
            throw SifException::conflict('Course fiscal contact requires verified original checkout identity');
        }
        $stmt = $db->prepare(
            "SELECT IDPAG, SOURCE_ID, SNAPSHOT_JSON FROM redsys_payment_intent
             WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?
               AND SOURCE_TYPE = 'CURS' LIMIT 2"
        );
        if (!$stmt || $stmt->execute([$dsOrder, $dsOrder]) !== true) {
            throw SifException::unavailable('Course fiscal checkout snapshot unavailable');
        }
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows) !== 1
            || !in_array($stmt->errorCode(), ['00000', '02000'], true)) {
            throw SifException::conflict('Course fiscal checkout snapshot missing or ambiguous');
        }
        try {
            $snapshot = json_decode((string) ($rows[0]['SNAPSHOT_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw SifException::conflict('Course fiscal checkout snapshot corrupted');
        }
        if (!is_array($snapshot)
            || !ctype_digit((string) ($rows[0]['SOURCE_ID'] ?? ''))
            || !ctype_digit((string) ($rows[0]['IDPAG'] ?? ''))
            || (int) $rows[0]['SOURCE_ID'] <= 0
            || (int) $rows[0]['IDPAG'] <= 0
            || (string) ($snapshot['inscription']['ID'] ?? '') !== (string) $rows[0]['SOURCE_ID']
            || (string) ($snapshot['payment']['idpag'] ?? '') !== (string) $rows[0]['IDPAG']) {
            throw SifException::conflict('Course fiscal contact differs from signed intent enrollment ownership');
        }
        $confirmed = $snapshot['confirmed_billing'] ?? null;
        if (!is_array($confirmed)
            || !is_string($snapshot['billing_confirmed_at'] ?? null)
            || trim($snapshot['billing_confirmed_at']) === '') {
            throw SifException::conflict('Course fiscal contact was not confirmed at checkout');
        }
        $frozen = (new InvoiceDocumentSnapshotRepository())->loadFrozen($db, $invoiceUuid);
        $billing = $frozen['payload']['billing'] ?? null;
        if (!is_array($billing)) {
            throw SifException::conflict('Invoice has no original immutable fiscal contact');
        }
        foreach (['name', 'nif', 'email'] as $field) {
            $a = $confirmed[$field] ?? null;
            $b = $billing[$field] ?? null;
            if (!is_string($a) || trim($a) === ''
                || !is_string($b) || trim($b) === '') {
                throw SifException::conflict('Incomplete original fiscal recipient confirmation');
            }
            $a = trim($a);
            $b = trim($b);
            if ($field === 'email') {
                $a = strtolower($a);
                $b = strtolower($b);
            } elseif ($field === 'nif') {
                $a = strtoupper($a);
                $b = strtoupper($b);
            }
            if (!hash_equals($a, $b)) {
                throw SifException::conflict('Checkout fiscal recipient differs from issued ALTA');
            }
        }
        if (!hash_equals(strtolower(trim((string) $confirmed['email'])), strtolower(trim($email)))) {
            throw SifException::conflict('Invoice mail differs from the confirmed fiscal checkout address');
        }
    }
}
