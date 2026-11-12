<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyCourseSnapshotRepository;

/** SELECT-only revalidation, used both before claim and immediately before SMTP. */
final class UsocSecretaryNoticeDeliverySource
{
    public function load(\PDO $sif, \PDO $web, string $uuid): array
    {
        $stmt = $sif->prepare('SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ?');
        $stmt->execute([$uuid]);
        $notice = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($notice) || !in_array($notice['STATUS'] ?? null, ['PENDING', 'SENDING'], true)
            || ($notice['UUID_FACTURA'] ?? null) !== null || ($notice['UUID_PAYMENT'] ?? null) !== null) {
            throw SifException::conflict('USOC notification is not sendable');
        }
        $payload = json_decode((string) ($notice['PAYLOAD_JSON'] ?? ''), true, 32);
        if (!is_array($payload) || !is_int($payload['inscription_id'] ?? null)
            || !is_int($payload['idpag'] ?? null)
            || !is_int($payload['desired_valid_desc'] ?? null)
            || !is_string($payload['request_id'] ?? null)) {
            throw SifException::conflict('USOC notice has invalid source identity');
        }
        $journalStmt = $sif->prepare('SELECT REQUEST_ID, ACTOR_ID, ID_INSC, DESIRED_VALID_DESC, STATE '
            . 'FROM usoc_validation_decision WHERE REQUEST_ID = ?');
        $journalStmt->execute([$payload['request_id']]);
        $journal = $journalStmt->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($journal) || ($journal['STATE'] ?? null) !== 'COMMITTED'
            || ($journal['REQUEST_ID'] ?? null) !== $payload['request_id']
            || trim((string) ($journal['ACTOR_ID'] ?? '')) === ''
            || (string) ($journal['ID_INSC'] ?? '') !== (string) $payload['inscription_id']
            || (string) ($journal['DESIRED_VALID_DESC'] ?? '') !== (string) $payload['desired_valid_desc']) {
            throw SifException::conflict('USOC notice requires a matching committed decision');
        }
        // All rows with this IDPAG, including withdrawn/TALLER, count for uniqueness.
        $webStmt = $web->prepare('SELECT ID, IDPAG, NOM, COGNOMS, CORREU, TIPUS_DESC, VALID_DESC, '
            . 'USOC_PAYMENT_MODEL, ENTITAT, `ANY`, MES, CURS, A_PAGAR, `INSC CURS`, TIPUS_INSC '
            . 'FROM inscripcions WHERE IDPAG = ? LIMIT 2');
        $webStmt->execute([$payload['idpag']]);
        $rows = $webStmt->fetchAll(\PDO::FETCH_ASSOC);
        if (count($rows) !== 1) {
            throw SifException::conflict('USOC notice enrollment is not unique');
        }
        $row = $rows[0];
        $offer = $payload['desired_valid_desc'] === 2
            ? (new UsocSecretaryDenialOffer())->validate($web, $row, $payload['request_id']) : null;
        if ((string) ($row['ID'] ?? '') !== (string) $payload['inscription_id']
            || (string) ($row['IDPAG'] ?? '') !== (string) $payload['idpag']
            || ($offer === null && (string) ($row['TIPUS_DESC'] ?? '') !== '4')
            || (string) ($row['VALID_DESC'] ?? '') !== (string) $payload['desired_valid_desc']
            || ($offer['original_model'] ?? ($row['USOC_PAYMENT_MODEL'] ?? null)) !== ($payload['payment_model'] ?? null)
            || ($offer === null && ($payload['payment_model'] ?? null) === 'ENTITY_FINANCING'
                && strtoupper(trim((string) ($row['ENTITAT'] ?? ''))) !== 'USOC')) {
            throw SifException::conflict('USOC notification WEB state changed');
        }
        $plans = (new UsocSecretaryNotificationPlan())->buildAll(
            $payload['inscription_id'], $payload['idpag'], (string) $payload['payment_model'],
            $payload['desired_valid_desc'], (string) ($row['CORREU'] ?? ''), $payload['request_id'], $offer
        );
        $recipient = (string) ($notice['RECIPIENT_TYPE'] ?? '');
        if (!isset($plans[$recipient])) {
            throw SifException::conflict('USOC notice recipient role is invalid');
        }
        $plan = $plans[$recipient];
        $studentHash = $plans['ALUMNE']['recipient_hash'];
        foreach (['IDEMPOTENCY_KEY' => 'idempotency_key', 'TEMPLATE_CODE' => 'template_code',
                  'TEMPLATE_VERSION' => 'template_version', 'RECIPIENT_TYPE' => 'recipient_type',
                  'RECIPIENT_HASH' => 'recipient_hash', 'CORRELATION_ID' => 'correlation_id'] as $field => $key) {
            if (!is_string($notice[$field] ?? null) || !hash_equals($plan[$key], $notice[$field])) {
                throw SifException::conflict('USOC notice no longer matches its delivery plan');
            }
        }
        if (count($payload) !== count($plan['payload'])) {
            throw SifException::conflict('USOC notification contains unexpected payload data');
        }
        foreach ($plan['payload'] as $key => $value) {
            if (!array_key_exists($key, $payload) || $payload[$key] !== $value) {
                throw SifException::conflict('USOC notification contains unexpected payload data');
            }
        }
        if (!in_array((string) ($row['INSC CURS'] ?? ''), ['0', '1', 'M'], true) || ($row['TIPUS_INSC'] ?? null) === 'T') {
            throw SifException::conflict('USOC notice enrollment is inactive');
        }
        $context = null;
        if ($payload['desired_valid_desc'] === 1) {
            $context = (new LegacyCourseSnapshotRepository())->loadCourseContextByIdpag($web, $payload['idpag']);
            if ((string) ($context['inscription']['ID'] ?? '') !== (string) $payload['inscription_id']
                || (new UsocCheckoutModelPolicy())->resolve($context) !== $payload['payment_model']
                || !hash_equals($studentHash, hash('sha256', strtolower(trim(
                    (string) ($context['inscription']['CORREU'] ?? '')
                ))))) {
                throw SifException::conflict('USOC handoff differs from the authoritative checkout');
            }
        }
        return ['notice' => $notice, 'payload' => $payload, 'row' => $row,
            'context' => $context, 'denial_offer' => $offer,
            'student_recipient_hash' => $studentHash,
            'recipient_email' => $recipient === 'SECRETARIA'
                ? UsocSecretaryNotificationPlan::SECRETARY_RECIPIENT
                : strtolower(trim((string) $row['CORREU']))];
    }
}
