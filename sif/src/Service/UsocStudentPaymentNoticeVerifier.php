<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;

/** Read-only proof of the student leg; an entity receipt never proves this notice. */
final class UsocStudentPaymentNoticeVerifier
{
    public function assertMatches(\PDO $db, array $row, array $payload): void
    {
        self::assertPayload($payload);
        $order = $payload['ds_order'] ?? null;
        $id = $payload['inscription_id'] ?? null;
        $idpag = $payload['idpag'] ?? null;
        if (!is_string($order) || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_int($id) || $id < 1 || !is_int($idpag) || $idpag < 1) {
            throw SifException::conflict('USOC notice lacks canonical source identity');
        }
        $stmt = $db->prepare('SELECT * FROM redsys_payment_intent WHERE DS_ORDER = ? AND BINARY DS_ORDER = BINARY ?');
        $stmt->execute([$order, $order]);
        $intent = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$intent || $intent['SOURCE_TYPE'] !== 'USOC_ALUMNE'
            || (string) $intent['SOURCE_ID'] !== (string) $id
            || (string) $intent['IDPAG'] !== (string) $idpag
            || $intent['CURRENCY'] !== 'EUR' || $intent['STATUS'] !== 'PENDING'
            || !self::ten($intent['EXPECTED_AMOUNT'])) {
            throw SifException::conflict('USOC notice does not match its bank intent');
        }
        $snapshot = json_decode((string) $intent['SNAPSHOT_JSON'], true);
        if (!is_array($snapshot)) throw SifException::conflict('USOC notice intent snapshot is invalid');
        (new UsocIntentSnapshotValidator())->validateFrozenForEmission($snapshot);
        if ((string) $snapshot['inscription']['ID'] !== (string) $id
            || (string) $snapshot['payment']['idpag'] !== (string) $idpag
            || trim((string) $snapshot['inscription']['CURS']) !== ($payload['course_code'] ?? null)
            || trim((string) $snapshot['course']['NOM_CURS']) !== ($payload['course_title'] ?? null)
            || !hash_equals(
                hash('sha256', CoursePaymentBillingRecipient::fromSnapshot($snapshot)['email']),
                strtolower((string) ($row['RECIPIENT_HASH'] ?? ''))
            )) {
            throw SifException::conflict('USOC notice differs from frozen enrollment');
        }
        $uuid = $row['UUID_FACTURA'] ?? '';
        $stmt = $db->prepare('SELECT c.STUDENT_AMOUNT, c.ENTITY_AMOUNT, c.STATUS, f.TOTAL, f.NUM_VISIBLE, f.IDEMPOTENCY_KEY
            FROM usoc_financing_case c JOIN factura f ON f.UUID_FACTURA=c.UUID_STUDENT_INVOICE
            WHERE c.ID_INSC=? AND c.IDPAG=? AND c.UUID_STUDENT_INVOICE=?');
        $stmt->execute([$id, $idpag, $uuid]);
        $cases = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($cases) !== 1 || !self::ten($cases[0]['STUDENT_AMOUNT']) || !self::ten($cases[0]['TOTAL'])
            || !in_array($cases[0]['STATUS'], ['PENDING_ENTITY_INVOICE','ENTITY_INVOICED','ENTITY_PARTIAL','FINANCING_RECONCILED'], true)
            || $cases[0]['ENTITY_AMOUNT'] !== $snapshot['usoc']['entity_amount']
            || $cases[0]['NUM_VISIBLE'] !== ($payload['num_visible'] ?? null)
            || $cases[0]['IDEMPOTENCY_KEY'] !== 'REDSYS|USOC_ALUMNE|IDPAG:' . $idpag . '|ORDER:' . $order) {
            throw SifException::conflict('USOC notice is not attributed to its student invoice');
        }
        (new \Prisma\Sif\Repository\UsocStudentInvoiceLinkRepository())->assertMatches($db, $uuid, $id, $idpag, '10.00');
        $stmt = $db->prepare('SELECT UUID_FACTURA, IMPORT_ASSIGNAT, TIPUS_ASSIGNACIO FROM payment_allocation WHERE UUID_PAYMENT=?');
        $stmt->execute([$row['UUID_PAYMENT'] ?? '']);
        $allocations = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($allocations) !== 1 || $allocations[0]['UUID_FACTURA'] !== $uuid
            || !self::ten($allocations[0]['IMPORT_ASSIGNAT'])
            || !in_array($allocations[0]['TIPUS_ASSIGNACIO'], ['PAYMENT','INVOICE_PAYMENT'], true)) {
            throw SifException::conflict('USOC notice does not own the confirmed student allocation');
        }
        // The common COURSE worker checks CHARGE/CONFIRMED/REDSYS, exact order,
        // amount, IDPAG and outbox correlation before entering this branch.
    }

    public static function assertPayload(array $payload): void
    {
        if (($payload['source_type'] ?? null) !== 'USOC_ALUMNE'
            || ($payload['recipient_resolution'] ?? null) !== CoursePaymentBillingRecipient::RESOLUTION
            || ($payload['payment_status'] ?? null) !== 'PAID'
            || ($payload['remaining_after'] ?? null) !== '0.00') {
            throw SifException::conflict('USOC notice must describe the paid student share');
        }
        foreach (['payment_amount','confirmed_amount','projected_payment','contract_total'] as $field) {
            if (($payload[$field] ?? null) !== '10.00') {
                throw SifException::conflict('USOC notice cannot describe an entity or whole-course balance');
            }
        }
    }

    private static function ten(mixed $value): bool
    {
        if (!is_string($value) && !is_int($value)) return false;
        try { return DecimalAmount::cents($value) === 1000; }
        catch (\InvalidArgumentException) { return false; }
    }
}
