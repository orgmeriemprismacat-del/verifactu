<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Read-only status projection for an already authorized UC004 invoice.
 * No fiscal issuance, mail reservation, token publication or retries. */
final class Uc004IssuedResultStatus
{
    /** Exact fiscal number, after the existing UC004 EDIT/HMAC authorization.
     * No broad listing, no issuing/recovery command, no postcommit effects. */
    public function findByNumber(PDO $db, string $number, string $actorId): array
    {
        if (preg_match('~^A[0-9]{4}/[0-9]{1,12}$~D', $number) !== 1) {
            throw SifException::validation('Invalid UC004 fiscal number');
        }
        $rows = InvoicePaymentLinkService::rows($db, "SELECT * FROM factura WHERE NUM_VISIBLE=? LIMIT 2", [$number]);
        $f = $rows[0] ?? [];
        $uuid = (string) ($f['UUID_FACTURA'] ?? '');
        $hash = (string) ($f['IDEMPOTENCY_PAYLOAD_HASH'] ?? '');
        if (count($rows) !== 1 || ($f['NUM_VISIBLE'] ?? null) !== $number
            || ($f['TIPUS_FACTURA'] ?? null) !== 'F1' || ($f['TIPUS_SERIE'] ?? null) !== 'A'
            || (int) ($f['EMESA_ABANS_COBRAMENT'] ?? 0) !== 1
            || $actorId === '' || ($f['CREATED_BY'] ?? null) !== $actorId
            || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)
            || !preg_match('/^[a-f0-9]{64}$/D', $hash)
            || !preg_match('/^INTRANET\|FACTURA_ABANS_COBRAR\|SEL:[a-f0-9]{40}$/D', (string) ($f['IDEMPOTENCY_KEY'] ?? ''))) {
            throw SifException::notFound('UC004 invoice not found');
        }
        // The prepayment marker alone is not evidence that the direct UC004
        // flow created this invoice. Require its original signed acceptance.
        $audit = InvoicePaymentLinkService::rows($db, "SELECT ACTOR_ID, AFTER_HASH FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='CONFIRM_FISCAL_SNAPSHOT'
            AND RESULT='SUCCEEDED' AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT=? LIMIT 2",
            [$uuid, ManualLinkedRuntime::auditEnvironment()]);
        $alta = InvoicePaymentLinkService::rows($db, "SELECT UUID_FACTURA FROM factura_registres
            WHERE UUID_FACTURA=? AND TIPUS_REGISTRE='ALTA' LIMIT 2", [$uuid]);
        if (count($audit) !== 1 || count($alta) !== 1
            || trim((string) ($f['CREATED_BY'] ?? '')) === ''
            || ($audit[0]['ACTOR_ID'] ?? null) !== ($f['CREATED_BY'] ?? null)
            || !hash_equals($hash, (string) ($audit[0]['AFTER_HASH'] ?? ''))) {
            throw SifException::notFound('UC004 invoice not found');
        }
        return $f;
    }

    /** Persisted fiscal facts (not the operator's last preview). */
    public function summary(PDO $db, array $invoice): array
    {
        $uuid = (string) $invoice['UUID_FACTURA'];
        $rows = InvoicePaymentLinkService::rows($db, "SELECT SOURCE_ID FROM fact_rels
            WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO' AND RELATION_TYPE='ORIGIN' LIMIT 201", [$uuid]);
        $ids = [];
        foreach ($rows as $row) {
            $id = filter_var($row['SOURCE_ID'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
            if ($id === false || isset($ids[$id])) throw SifException::conflict('UC004 invoice coverage requires review');
            $ids[$id] = $id;
        }
        if (!$ids || count($ids) > 200) throw SifException::conflict('UC004 invoice coverage requires review');
        sort($ids, SORT_NUMERIC);
        return [
            'billing'=>['name'=>(string) ($invoice['BILLING_NOM_RAO'] ?? ''), 'nif'=>(string) ($invoice['BILLING_NIF_CIF'] ?? '')],
            'selection'=>['ids'=>$ids,'count'=>count($ids)],
            'e_fact'=>(int) $invoice['E_FACT'],
            'recovered_result'=>true,
        ];
    }

    public function read(PDO $db, array $invoice): array
    {
        $uuid = (string) $invoice['UUID_FACTURA'];
        $result = [
            'invoice_status' => (string) ($invoice['ESTAT_FACTURA'] ?? ''),
            'payment_status' => (string) ($invoice['ESTAT_COBRAMENT'] ?? ''),
            'total' => (string) ($invoice['TOTAL'] ?? ''),
            'aeat_status' => (string) ($invoice['ESTAT_AEAT'] ?? ''),
            'aeat_transmission_enabled' => false, // The UC004 DEV gate requires AEAT OFF.
        ];
        try {
            $result['mail_delivery'] = $this->mail($db, $uuid);
        } catch (\Throwable $failure) {
            error_log('SIF_UC004_RESULT_MAIL_REVIEW kind='.get_class($failure));
            $result['mail_delivery'] = ['status'=>'REVIEW_REQUIRED'];
        }
        try {
            $row = InvoicePaymentLinkService::one($db,
                'SELECT STATE, EXPIRES_AT FROM invoice_payment_link WHERE UUID_FACTURA=?', [$uuid]);
            // A deleted physical link with surviving custody events is
            // never a new publication; the write owner already rejects it.
            $state = $row === null
                ? (InvoicePaymentLinkService::rows($db, 'SELECT ID FROM invoice_payment_link_event WHERE UUID_FACTURA=? LIMIT 1', [$uuid]) === []
                    ? 'NOT_CREATED' : 'REVIEW_REQUIRED')
                : ($row['STATE'] ?? 'REVIEW_REQUIRED');
            if ($state === 'ACTIVE') {
                $expiry = self::databaseTime($row['EXPIRES_AT'] ?? null, 'UTC');
                $state = $expiry === null ? 'REVIEW_REQUIRED' : ($expiry->getTimestamp() <= time() ? 'EXPIRED' : 'ACTIVE');
            }
            $result['invoice_payment_link'] = ['state'=>in_array($state, ['ACTIVE','EXPIRED','PENDING','SETTLED','REVOKED','NOT_CREATED','REVIEW_REQUIRED'], true)
                ? $state : 'REVIEW_REQUIRED'];
            // NOT_CREATED can be transient after issuance; expose the existing
            // publication gate for bounded read-only polling, not a bearer.
            $result['invoice_payment_link_publication_enabled'] = InvoicePaymentLinkRuntime::enabled();
        } catch (\Throwable $failure) {
            error_log('SIF_UC004_RESULT_LINK_REVIEW kind='.get_class($failure));
            $result['invoice_payment_link'] = ['state'=>'REVIEW_REQUIRED'];
        }
        try {
            $ack = $this->initialProjectionAck($db, $invoice);
            if ($ack !== null) $result['projection_status'] = $ack;
        } catch (\Throwable $failure) {
            error_log('SIF_UC004_RESULT_WEB_REVIEW kind='.get_class($failure));
            // No current read evidence; keep the other statuses independently.
        }
        return $result;
    }

    /** A durable ACK proves initial projection, never current WEB balances. */
    private function initialProjectionAck(PDO $db, array $invoice): ?string
    {
        $hash = (string) ($invoice['IDEMPOTENCY_PAYLOAD_HASH'] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/D', $hash)) return null;
        $rows = InvoicePaymentLinkService::rows($db, 'SELECT SNAPSHOT_HASH,MEMBER_JSON FROM uc004_multiline_web_ack WHERE UUID_FACTURA=? LIMIT 2',
            [(string) $invoice['UUID_FACTURA']]);
        if (!$rows) return null;
        if (count($rows) !== 1 || !hash_equals($hash, (string) $rows[0]['SNAPSHOT_HASH'])) return 'REVIEW';
        $ids = $this->summary($db, $invoice)['selection']['ids'];
        $members = json_decode((string) $rows[0]['MEMBER_JSON'], true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($members)) return 'REVIEW';
        ksort($members, SORT_NUMERIC);
        if (array_keys($members) !== $ids) return 'REVIEW';
        foreach ($members as $member) {
            if (!is_array($member) || count($member) !== 3 || !is_int($member['idpag'] ?? null) || $member['idpag'] <= 0
                || !is_int($member['due'] ?? null) || $member['due'] < 0
                || !is_int($member['paid'] ?? null) || $member['paid'] < 0) return 'REVIEW';
        }
        return 'ACKNOWLEDGED';
    }

    private function mail(PDO $db, string $uuid): array
    {
        $rows = InvoicePaymentLinkService::rows($db, "SELECT CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE='FACTURA' AND RESOURCE_ID=? AND ACTION='UC004_DIRECT_MAIL_DECISION'
            AND RESULT='SUCCEEDED' AND SOURCE_CHANNEL='INTRANET' AND SOURCE_ENVIRONMENT=? LIMIT 2",
            [$uuid, ManualLinkedRuntime::auditEnvironment()]);
        if (count($rows) !== 1) return ['status'=>'REVIEW_REQUIRED'];
        $decision = json_decode((string) $rows[0]['CHANGESET_JSON'], true, 32, JSON_THROW_ON_ERROR);
        $destination = $decision['destination'] ?? null;
        if (($decision['mode'] ?? null) !== 'UC004_DIRECT'
            || ($decision['choice']['destination'] ?? null) !== $destination
            || !in_array($destination, ['CONTACT','GESTIO','NONE'], true)) return ['status'=>'REVIEW_REQUIRED'];
        if ($destination === 'NONE') {
            return ($decision['primary'] ?? null) === null && ($decision['copy'] ?? null) === null
                ? ['status'=>'NOT_REQUESTED','destination'=>'NONE'] : ['status'=>'REVIEW_REQUIRED'];
        }
        $states = [];
        foreach (['primary'=>ManualWorkspaceInvoiceMail::DIRECT_PRIMARY,'copy'=>ManualWorkspaceInvoiceMail::DIRECT_COPY] as $key=>$template) {
            $idempotency = 'MANUAL_LINKED_MAIL|'.$uuid.'|'.strtoupper($key);
            // One authoritative read of both the state and the schedule.
            // Do not fetch the recipient hash, frozen message or bearer.
            $rows = InvoicePaymentLinkService::rows($db, 'SELECT UUID_NOTIFICATION, IDEMPOTENCY_KEY, UUID_FACTURA, TEMPLATE_CODE, STATUS, NEXT_ATTEMPT_AT
                FROM notification_outbox WHERE IDEMPOTENCY_KEY=? LIMIT 2', [$idempotency]);
            $row = count($rows) === 1 ? $rows[0] : null;
            $state = $row['STATUS'] ?? null;
            $states[$key.'_status'] = $row !== null
                && ($row['IDEMPOTENCY_KEY'] ?? null) === $idempotency
                && is_string($decision[$key] ?? null) && $row['UUID_NOTIFICATION'] === $decision[$key]
                && $row['UUID_FACTURA'] === $uuid && $row['TEMPLATE_CODE'] === $template
                && in_array($state, ['PENDING','SENDING','SENT','FAILED','CANCELLED'], true)
                ? $state : 'REVIEW_REQUIRED';
            if ($states[$key.'_status'] === 'PENDING') {
                $raw = $row['NEXT_ATTEMPT_AT'] ?? null;
                // The worker deliberately uses Europe/Madrid DATETIME(6).
                // Missing column or malformed data is not a due schedule.
                $next = self::databaseTime($raw, 'Europe/Madrid');
                if (!array_key_exists('NEXT_ATTEMPT_AT', $row) || ($raw !== null && $next === null)) {
                    $states[$key.'_queue_state'] = 'UNKNOWN';
                } elseif ($next !== null && $next->format('Y-m-d H:i:s.u') >
                    (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s.u')) {
                    $states[$key.'_queue_state'] = 'DEFERRED';
                    $states[$key.'_next_attempt_at'] = $next->format(DATE_ATOM);
                } else {
                    $states[$key.'_queue_state'] = 'DUE';
                }
            }
        }
        return ['status'=>'QUEUED','destination'=>$destination]+$states;
    }

    /** Parse only an exact MySQL DATETIME, with optional microseconds. */
    private static function databaseTime(mixed $value, string $timezone): ?\DateTimeImmutable
    {
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{6})?$/D', $value) !== 1) return null;
        $format = str_contains($value, '.') ? 'Y-m-d H:i:s.u' : 'Y-m-d H:i:s';
        $date = \DateTimeImmutable::createFromFormat('!'.$format, $value, new \DateTimeZone($timezone));
        return $date !== false && $date->format($format) === $value ? $date : null;
    }
}
