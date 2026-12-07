<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\RedsysNotificationRepository;

/**
 * Read-only enrichment for the original CURS enrollment confirmation.
 *
 * The historic outbox is immutable: dates omitted by earlier mail templates
 * must be reconstructed ONLY from the originally signed Redsys intent, not
 * from a course edition currently edited in WEB. The bank time comes from the
 * signature-verified callback and must match the committed CHARGE timestamp.
 *
 * This context is never persisted, sent to logs or used as fiscal authority.
 */
final class CoursePaymentMailEvidence
{
    /** @return array<string,mixed> */
    public function forConfirmed(
        \PDO $db,
        array $outbox,
        array $payload,
        string $verifiedRecipientEmail
    ): array {
        $order = $payload['ds_order'] ?? null;
        $idpag = $payload['idpag'] ?? null;
        $inscriptionId = $payload['inscription_id'] ?? null;
        $uuidPayment = $outbox['UUID_PAYMENT'] ?? null;
        $source = $payload['source_type'] ?? null;
        $email = strtolower(trim($verifiedRecipientEmail));
        if (!is_string($order)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1
            || !is_int($idpag) || $idpag < 1
            || !is_int($inscriptionId) || $inscriptionId < 1
            || !is_string($uuidPayment)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/iD', $uuidPayment) !== 1
            || !in_array($source, ['CURS', 'USOC_ALUMNE'], true)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || ($outbox['CORRELATION_ID'] ?? '') !== 'REDSYS|' . $order
        ) {
            throw SifException::conflict('Course mail evidence has no verified payment identity');
        }

        $intent = $this->exactlyOne(
            $db,
            'SELECT IDPAG, SOURCE_TYPE, SOURCE_ID, SNAPSHOT_JSON
             FROM redsys_payment_intent WHERE DS_ORDER = ? LIMIT 2',
            [$order],
            'Course mail frozen intent unavailable'
        );
        if ((string) ($intent['IDPAG'] ?? '') !== (string) $idpag
            || ($intent['SOURCE_TYPE'] ?? null) !== $source
            || (string) ($intent['SOURCE_ID'] ?? '') !== (string) $inscriptionId
        ) {
            throw SifException::conflict('Course mail frozen intent identity changed');
        }
        try {
            $snapshot = json_decode(
                (string) ($intent['SNAPSHOT_JSON'] ?? ''), true, 64, JSON_THROW_ON_ERROR
            );
        } catch (\JsonException) {
            throw SifException::conflict('Course mail frozen intent malformed');
        }
        if (!is_array($snapshot)
            || !is_array($snapshot['course'] ?? null)
            || (string) ($snapshot['inscription']['ID'] ?? '') !== (string) $inscriptionId
            || (string) ($snapshot['payment']['idpag'] ?? '') !== (string) $idpag
        ) {
            throw SifException::conflict('Course mail academic scope differs from frozen intent');
        }
        $recipient = CoursePaymentBillingRecipient::fromSnapshot($snapshot);
        if (!hash_equals($recipient['email'], $email)) {
            throw SifException::conflict('Course mail recipient differs from frozen payer');
        }
        $title = trim((string) ($snapshot['course']['NOM_CURS']
            ?? $snapshot['course']['nom_curs'] ?? ''));
        if ($title === '' || !hash_equals($title, (string) ($payload['course_title'] ?? ''))) {
            throw SifException::conflict('Course mail title differs from frozen course');
        }
        // Recover the declared person who made the payment, NOT the legal
        // invoice recipient. Historical signed intents may predate this field;
        // keep their generic concept rather than guessing a DNI from WEB.
        $declaredPayer = $snapshot['declared_payer'] ?? null;
        $payerDocument = null;
        if ($declaredPayer !== null) {
            if (!is_array($declaredPayer)
                || ($declaredPayer['source'] ?? null) !== 'PAY_CHECKOUT_DECLARED'
                || !is_string($declaredPayer['document'] ?? null)
                || preg_match(
                    '/^[A-Z0-9.\\/\\- ]{3,30}$/D',
                    $declaredPayer['document']
                ) !== 1) {
                throw SifException::conflict('Course mail declared payer evidence invalid');
            }
            $payerDocument = $declaredPayer['document'];
        }
        // Missing academic dates in an already confirmed bank-frozen intent
        // must not suppress its paid-invoice confirmation. The renderer already
        // omits unproven dates and chooses neutral campus wording. Never
        // reconstruct them from mutable WEB or change the immutable outbox.
        // A conflicting date in an existing mail snapshot remains a hard hold.
        $dates = OriginalPaymentMailSnapshot::course($snapshot['course']);
        $existingAcademic = $payload['mail_details'] ?? null;
        if ($existingAcademic !== null
            && (!is_array($existingAcademic)
                || (isset($existingAcademic['start_date'])
                    && $existingAcademic['start_date'] !== ($dates['start_date'] ?? null))
                || (isset($existingAcademic['end_date'])
                    && $existingAcademic['end_date'] !== ($dates['end_date'] ?? null)))
        ) {
            throw SifException::conflict('Course mail recorded academic dates differ from original intent');
        }

        $charge = $this->exactlyOne(
            $db,
            'SELECT UUID_PAYMENT, DS_ORDER, IDPAG, TIPUS_MOVIMENT, METODE,
                    ESTAT, IMPORT, DATA_MOVIMENT
             FROM payment_transaction WHERE UUID_PAYMENT = ? LIMIT 2',
            [$uuidPayment],
            'Course mail confirmed payment unavailable'
        );
        if ((string) ($charge['UUID_PAYMENT'] ?? '') !== $uuidPayment
            || (string) ($charge['DS_ORDER'] ?? '') !== $order
            || (string) ($charge['IDPAG'] ?? '') !== (string) $idpag
            || ($charge['TIPUS_MOVIMENT'] ?? null) !== 'CHARGE'
            || ($charge['METODE'] ?? null) !== 'REDSYS'
            || ($charge['ESTAT'] ?? null) !== 'CONFIRMED'
            || $this->money((string) ($charge['IMPORT'] ?? ''))
                !== $this->money((string) ($payload['payment_amount'] ?? ''))
        ) {
            throw SifException::conflict('Course mail payment is not the original confirmed CHARGE');
        }

        $notification = (new RedsysNotificationRepository())->findByDsOrder($db, $order);
        if (!is_array($notification)
            || (string) ($notification['DS_ORDER'] ?? '') !== $order
            || (string) ($notification['IDPAG'] ?? '') !== (string) $idpag
        ) {
            throw SifException::conflict('Course mail signed bank notification missing');
        }
        // Parser verifies VALIDATED, signature, payload hash, DS_ORDER and date.
        $signedAt = (new ConfirmedRedsysReceiptDate())->fromNotification($notification);
        if ($signedAt === null
            || substr((string) ($charge['DATA_MOVIMENT'] ?? ''), 0, 19) !== $signedAt
        ) {
            throw SifException::conflict('Course mail cannot prove signed payment date and hour');
        }

        $enriched = $payload;
        // Enrich IN MEMORY only. The existing notification_outbox payload and
        // the existing SENT/FAILED/SENDING lifecycle are never modified.
        $enriched['mail_details'] = $dates;
        $enriched['payment_datetime'] = $signedAt;
        $enriched['mail_contact_email'] = $email;
        if ($payerDocument !== null) {
            $enriched['mail_payer_document'] = $payerDocument;
        }
        // Immutable checkout attributes from the original intent are used
        // ONLY for the mail's campus-policy decision. They do not become
        // editable fiscal/outbox fields or trigger changes to WEB.
        $enriched['mail_enrollment_state'] = trim(
            (string) ($snapshot['inscription']['INSC CURS'] ?? '')
        );
        $enriched['mail_course_hours'] = trim(
            (string) ($snapshot['course']['HORES'] ?? '')
        );
        return $enriched;
    }

    /** @return array<string,mixed> */
    private function exactlyOne(
        \PDO $db,
        string $query,
        array $params,
        string $failure
    ): array {
        $statement = $db->prepare($query);
        if (!$statement instanceof \PDOStatement
            || $statement->execute($params) !== true) {
            throw SifException::unavailable($failure);
        }
        $rows = $statement->fetchAll(\PDO::FETCH_ASSOC);
        $sqlState = $statement->errorCode();
        if (!is_array($rows) || count($rows) !== 1
            || ($sqlState !== null
                && !in_array($sqlState, ['00000', '02000'], true))
        ) {
            throw SifException::conflict($failure);
        }
        return $rows[0];
    }

    private function money(string $amount): string
    {
        if (preg_match('/^(0|[1-9][0-9]{0,9})(?:\.([0-9]{1,2}))?$/D', $amount, $m) !== 1) {
            throw SifException::conflict('Course mail amount is not canonical money');
        }
        return $m[1] . '.' . str_pad($m[2] ?? '', 2, '0', STR_PAD_RIGHT);
    }
}
