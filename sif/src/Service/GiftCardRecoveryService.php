<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Internal operator commands. No rendering, code generation or fiscal mutation. */
final class GiftCardRecoveryService
{
    public const RESEND = 'GIFT_CARD_RESEND';
    public function __construct(
        private PaidGiftCardService $cards,
        private NotificationOutboxRepository $outbox,
        private SifAuditEventRepository $audit
    ) {}

    public static function authorize(array $actor, string $action): string
    {
        $key = $action === 'resend' ? 'SIF_GIFT_CARD_RESEND_ROLES' : 'SIF_GIFT_CARD_READ_ROLES';
        $roles = array_filter(array_map(static fn($v) => strtoupper(trim($v)), explode(',', (string) getenv($key))));
        if (!in_array($action, ['inspect','download','resend'], true)
            || !in_array(getenv('SIF_ENV'), ['development','preproduction'], true)
            || getenv('SIF_GIFT_CARD_RECOVERY_ENABLED') !== '1'
            || ($actor['source_channel'] ?? null) !== 'INTERNAL_API'
            || !is_string($actor['actor_id'] ?? null) || trim($actor['actor_id']) === ''
            || !self::uuid($actor['request_id'] ?? null) || !is_array($actor['roles'] ?? null)) {
            throw SifException::forbidden('Gift recovery is not authorized');
        }
        // Separate signed assertion emitted only after the current route ACL.
        $permission = $action === 'resend' ? 'INTRANET_GIFT_CARD_RESEND_GRANTED' : 'INTRANET_GIFT_CARD_READ_GRANTED';
        if (!in_array($permission, $actor['roles'], true)) throw SifException::forbidden('Gift recovery route permission missing');
        foreach ($actor['roles'] as $role) {
            if (is_string($role) && preg_match('/^[1-9][0-9]{0,9}$/D', $role) && in_array(strtoupper(trim($role)), $roles, true)) return strtoupper(trim($role));
        }
        throw SifException::forbidden('Gift recovery role not authorized');
    }

    public static function uuid(mixed $v): bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $v) === 1;
    }

    public function execute(\PDO $db, \PDO $legacy, array $actor, array $command): array
    {
        $action = $command['action'] ?? '';
        if (!is_string($action)) throw SifException::validation('Invalid gift action');
        $role = self::authorize($actor, $action);
        if ($db->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION || $legacy->getAttribute(\PDO::ATTR_ERRMODE) !== \PDO::ERRMODE_EXCEPTION) throw SifException::unavailable('Gift recovery requires reliable database reads');
        $giftId = $command['gift_id'] ?? null;
        if (!is_int($giftId) || $giftId < 1 || $giftId > 2147483647 || $db->inTransaction()) {
            throw SifException::validation('Invalid gift recovery identity');
        }
        $keys = array_keys($command);
        sort($keys);
        if ($keys !== ($action === 'resend' ? ['action','command_id','confirmation','gift_id'] : ['action','gift_id'])
            || ($action === 'resend' && (!self::uuid($command['command_id'] ?? null)
                || ($command['confirmation'] ?? null) !== 'RESEND_ORIGINAL_GIFT_CARD'))) {
            throw SifException::validation('Invalid gift recovery command');
        }
        $lock = 'uc017_recovery_' . $giftId;
        if ((string) ($this->one($db, 'SELECT GET_LOCK(?,10) AS acquired', [$lock])['acquired'] ?? '') !== '1') {
            throw SifException::conflict('Gift recovery busy');
        }
        try {
            $origin = $this->one($db, "SELECT n.*, e.STATUS AS entitlement_state, e.EXPIRES_AT, p.ESTAT AS payment_state
                FROM notification_outbox n
                JOIN commercial_entitlement e ON e.UUID_ENTITLEMENT = JSON_UNQUOTE(JSON_EXTRACT(n.PAYLOAD_JSON,'$.uuid_entitlement'))
                JOIN commercial_operation o ON o.UUID_OPERATION = e.ORIGIN_UUID_OPERATION
                JOIN payment_transaction p ON p.UUID_PAYMENT = o.UUID_PAYMENT AND p.UUID_PAYMENT = n.UUID_PAYMENT
                WHERE n.TEMPLATE_CODE = 'GIFT_PAYMENT_CONFIRMED' AND o.SOURCE_TYPE = 'REGAL'
                AND o.SOURCE_ID = ? AND e.ENTITLEMENT_TYPE = 'GIFT'", [(string) $giftId]);
            $payload = json_decode((string) $origin['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
            if (($payload['gift_id'] ?? null) !== $giftId) throw SifException::conflict('Gift identity mismatch');
            $uuid = (string) $origin['UUID_NOTIFICATION'];
            $state = (string) $origin['entitlement_state'];
            $summary = [
                'ok'=>true, 'gift_id'=>$giftId, 'uuid_notification'=>$uuid,
                'entitlement_status'=>$state, 'expires_at'=>$origin['EXPIRES_AT'],
                'delivery_status'=>(string) $origin['STATUS'], 'payment_status'=>(string)$origin['payment_state'], 'document_ready'=>false,
            ];
            $eligible = in_array($state, ['ISSUED','ACTIVE'], true)
                && !GiftValidityPolicy::isUnavailable($origin['EXPIRES_AT'] ?? null);
            if (!$eligible && $action !== 'inspect') throw SifException::conflict('Gift is not available for recovery');
            if ($action === 'inspect') {
                // A failed custody or identity check must not hide the status
                // of a known gift from an authorized operator. Return only a
                // closed status, never the exception, path, email or PDF.
                $summary['document_status'] = $eligible
                    ? self::inspectDocument(fn () => $this->readOriginal($db, $legacy, $origin))
                    : 'NOT_ELIGIBLE';
                $summary['document_ready'] = $summary['document_status'] === 'AVAILABLE';
                $summary['smtp_accepted'] = $this->accepted($db, $uuid);
                // A commercial receipt's SENT status is not proof of separate
                // fiscal delivery. Expose scope only; UC049 owns fiscal mail.
                try {
                    $summary['fiscal_delivery_scope'] = (new NotificationMailComposer())->giftFiscalDeliveryScope(
                        $db, (string) $origin['UUID_FACTURA'], (string) $origin['RECIPIENT_HASH']
                    );
                } catch (\Throwable) {
                    $summary['fiscal_delivery_scope'] = 'REVIEW_REQUIRED';
                }
                $history = $db->prepare("SELECT UUID_NOTIFICATION, STATUS, CREATED_AT FROM notification_outbox
                    WHERE TEMPLATE_CODE=? AND JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON,'$.original_notification_uuid'))=?
                    ORDER BY ID DESC LIMIT 20");
                if (!$history || !$history->execute([self::RESEND,$uuid])) throw SifException::unavailable('Gift history unavailable');
                $summary['resends']=[];
                foreach($history->fetchAll(\PDO::FETCH_ASSOC) as $item) {
                    $summary['resends'][]=['status'=>$item['STATUS']==='SENT' && !$this->accepted($db,$item['UUID_NOTIFICATION'])
                        ? 'REVIEW_REQUIRED' : $item['STATUS'],'created_at'=>$item['CREATED_AT']];
                }
                $this->record($db, $actor, $role, 'GIFT_CARD_INSPECT', $uuid, $actor['request_id'], $summary);
                return $summary;
            }
            // Download/resend keep the strict verification boundary; unlike
            // inspection, an exception must abort the requested operation.
            $card = $this->readOriginal($db, $legacy, $origin);
            if ($card === null) throw SifException::conflict('Original gift card is unavailable');
            if ($action === 'download') {
                $summary['document_ready'] = true;
                $summary['document_status'] = 'AVAILABLE';
                $this->record($db, $actor, $role, 'GIFT_CARD_DOWNLOAD', $uuid, $actor['request_id'],
                    ['pdf_sha256'=>$card['hash'], 'size'=>$card['size']]);
                return $summary + ['pdf_sha256'=>$card['hash'], 'pdf_base64'=>base64_encode($card['bytes'])];
            }
            if (!PrivatePaymentNotificationWorker::giftSmtpReady() || !$this->accepted($db, $uuid)) {
                throw SifException::conflict('Original delivery must be reconciled before resending');
            }
            $commandId = $command['command_id'];
            $key = 'UC017|GIFT_CARD_RESEND|' . $commandId;
            $message = [
                'idempotency_key'=>$key, 'template_code'=>self::RESEND, 'template_version'=>'v1',
                'recipient_type'=>'COMPRADOR', 'recipient_hash'=>$origin['RECIPIENT_HASH'],
                'uuid_factura'=>$origin['UUID_FACTURA'], 'uuid_payment'=>$origin['UUID_PAYMENT'],
                'correlation_id'=>$key,
                'payload'=>['original_notification_uuid'=>$uuid, 'gift_id'=>$giftId,
                    'pdf_sha256'=>$card['hash'], 'command_id'=>$commandId,
                    'actor_sha256'=>hash('sha256',$actor['actor_id'])],
            ];
            // Preserve a replay of the same command, but never start a second
            // independent resend while another is pending/failed/ambiguous.
            if (!$db->beginTransaction()) throw new \RuntimeException('Gift resend BEGIN not acknowledged');
            try {
                $existing = $this->outbox->findByIdempotencyKey($db, $key);
                if ($existing === null) {
                    $stmt = $db->prepare("SELECT UUID_NOTIFICATION FROM notification_outbox
                        WHERE TEMPLATE_CODE = ? AND JSON_UNQUOTE(JSON_EXTRACT(PAYLOAD_JSON,'$.original_notification_uuid')) = ?");
                    if (!$stmt->execute([self::RESEND,$uuid])) throw new \RuntimeException('Gift resend history unavailable');
                    foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $previous) {
                        if (!$this->accepted($db, (string)$previous)) throw SifException::conflict('Earlier resend requires reconciliation');
                    }
                }
                $result = $this->outbox->enqueue($db, $message);
                $this->record($db, $actor, $role, 'GIFT_CARD_RESEND_ENQUEUE', $uuid, $key,
                    ['uuid_notification'=>$result['uuid_notification'],'pdf_sha256'=>$card['hash']], $result['idempotency_reused'] ? 'REUSED' : 'SUCCEEDED');
                if (!$db->commit()) throw new \RuntimeException('Gift resend commit uncertain');
            } catch (\Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
            return ['ok'=>true] + $result;
        } finally {
            $stmt = $db->prepare('SELECT RELEASE_LOCK(?)');
            if (!$stmt || !$stmt->execute([$lock]) || (string) $stmt->fetchColumn() !== '1') {
                // A committed resend may already exist; the caller must retry
                // the same command_id, never create a new command on uncertainty.
                throw SifException::unavailable('Gift recovery lock release uncertain');
            }
        }
    }

    /** Dedicated composer: the original notice remains immutable. */
    public function prepareResend(\PDO $db, \PDO $legacy, array $row): array
    {
        $p = json_decode((string)($row['PAYLOAD_JSON'] ?? ''), true, 32, JSON_THROW_ON_ERROR);
        if (($row['TEMPLATE_CODE'] ?? null) !== self::RESEND || ($row['TEMPLATE_VERSION'] ?? null) !== 'v1'
            || ($row['RECIPIENT_TYPE'] ?? null) !== 'COMPRADOR' || !self::uuid($p['original_notification_uuid'] ?? null)
            || !self::uuid($p['command_id'] ?? null) || ($row['IDEMPOTENCY_KEY'] ?? null) !== 'UC017|GIFT_CARD_RESEND|' . $p['command_id']
            || ($row['CORRELATION_ID'] ?? null) !== $row['IDEMPOTENCY_KEY']
            || !is_string($p['pdf_sha256'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D',$p['pdf_sha256'])) {
            throw new \RuntimeException('Gift resend scope mismatch');
        }
        $origin = $this->one($db, "SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION = ? AND TEMPLATE_CODE = 'GIFT_PAYMENT_CONFIRMED'", [$p['original_notification_uuid']]);
        $origPayload = json_decode((string)$origin['PAYLOAD_JSON'], true, 32, JSON_THROW_ON_ERROR);
        if (($p['gift_id'] ?? null) !== ($origPayload['gift_id'] ?? null) || !$this->accepted($db,$p['original_notification_uuid'])) {
            throw new \RuntimeException('Original gift delivery unavailable');
        }
        foreach (['UUID_FACTURA','UUID_PAYMENT','RECIPIENT_HASH'] as $field) {
            if (($row[$field] ?? null) !== ($origin[$field] ?? null)) throw new \RuntimeException('Gift resend identity mismatch');
        }
        // The command must be backed by the committed enqueue audit, not
        // merely an outbox row with a new template name.
        $audit = $this->one($db, "SELECT ACTOR_ID, AFTER_HASH FROM sif_audit_event
            WHERE ACTION = 'GIFT_CARD_RESEND_ENQUEUE' AND RESULT = 'SUCCEEDED'
            AND RESOURCE_TYPE = 'GIFT_CARD' AND RESOURCE_ID = ? AND CORRELATION_ID = ?",
            [$p['original_notification_uuid'], $row['IDEMPOTENCY_KEY']]);
        $auditHash = hash('sha256', json_encode(
            ['uuid_notification'=>$row['UUID_NOTIFICATION'],'pdf_sha256'=>$p['pdf_sha256']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR
        ));
        if (!is_string($p['actor_sha256'] ?? null)
            || !hash_equals(hash('sha256',(string)$audit['ACTOR_ID']),$p['actor_sha256'])
            || !hash_equals($auditHash,(string)$audit['AFTER_HASH'])) throw new \RuntimeException('Gift resend audit mismatch');
        $card = $this->readOriginal($db,$legacy,$origin);
        if ($card === null || !is_string($card['expires_at'] ?? null) || trim($card['expires_at']) === '' || !hash_equals($p['pdf_sha256'],$card['hash'])) throw new \RuntimeException('Original gift card mismatch');
        $rendered = OriginalPaymentMailTemplate::gift(
            $card['buyer_name'], $card['course_title'], $card['amount'], $card['ds_order'],
            $card['purchase_date'], $card['expires_at'], false, true
        );
        return ['ready'=>true,'to'=>$card['recipient']] + $rendered + [
            'attachments'=>[['name'=>'targeta-regal.pdf','bytes'=>$card['bytes']]],
            'archive_payment_copy'=>false,'dev_qa_banner'=>'ORIGINAL_PAYMENT'];
    }

    /** Read-only presentation status; never authorizes a download or resend. */
    public static function inspectDocument(callable $read): string
    {
        try {
            $card = $read();
            return $card === null ? 'NOT_AVAILABLE' : (is_array($card) ? 'AVAILABLE' : 'REVIEW_REQUIRED');
        } catch (\Throwable) {
            return 'REVIEW_REQUIRED';
        }
    }

    private function readOriginal(\PDO $db,\PDO $legacy,array $origin): ?array
    {
        $p = json_decode((string)$origin['PAYLOAD_JSON'],true,32,JSON_THROW_ON_ERROR);
        $buyer = $this->one($legacy,'SELECT MAILC FROM regal WHERE ID = ?',[$p['gift_id']]);
        $email = strtolower(trim((string)$buyer['MAILC']));
        $card = $this->cards->prepare($db,(string)$origin['UUID_NOTIFICATION'],$email,
            static function (): string { throw new \LogicException('Recovery must never render'); },false);
        if ($card !== null) $card['recipient']=$email;
        return $card;
    }

    private function accepted(\PDO $db,string $uuid): bool
    {
        $row = $this->one($db, "SELECT o.STATUS,
            (SELECT COUNT(*) FROM notification_delivery_attempt a WHERE a.UUID_NOTIFICATION=o.UUID_NOTIFICATION
                AND a.STATUS='SENT' AND a.CHANNEL='SMTP' AND a.PROVIDER_REF IS NOT NULL AND TRIM(a.PROVIDER_REF)<>'') AS accepted_count,
            (SELECT COUNT(*) FROM notification_delivery_attempt a WHERE a.UUID_NOTIFICATION=o.UUID_NOTIFICATION) AS total_count,
            (SELECT COUNT(*) FROM notification_delivery_attempt a WHERE a.UUID_NOTIFICATION=o.UUID_NOTIFICATION
                AND a.STATUS='FAILED' AND a.ERROR_CODE='PRE_SEND_CONFLICT' AND a.CHANNEL='SMTP') AS safe_failed_count,
            (SELECT a.STATUS FROM notification_delivery_attempt a WHERE a.UUID_NOTIFICATION=o.UUID_NOTIFICATION ORDER BY a.ATTEMPT_NO DESC LIMIT 1) AS latest_status
            FROM notification_outbox o WHERE o.UUID_NOTIFICATION=?",[$uuid]);
        return $row['STATUS']==='SENT' && (string)$row['accepted_count']==='1' && $row['latest_status']==='SENT' && (int)$row['total_count'] === 1+(int)$row['safe_failed_count'];
    }

    private function record(\PDO $db,array $actor,string $role,string $action,string $uuid,string $key,array $snapshot,string $result='SUCCEEDED'): void
    {
        $this->audit->append($db,['request_id'=>$actor['request_id'],'correlation_id'=>$key,'action'=>$action,
            'result'=>$result,'resource_type'=>'GIFT_CARD','resource_id'=>$uuid,'source_environment'=>strtoupper((string)getenv('SIF_ENV')),
            'source_channel'=>'INTERNAL_API','actor_type'=>'INTERNAL_USER','actor_id'=>$actor['actor_id'],'actor_role'=>$role,
            'after_snapshot'=>$snapshot]);
    }

    private function one(\PDO $db,string $sql,array $args): array
    {
        $s=$db->prepare($sql);
        if (!$s || !$s->execute($args)) throw SifException::unavailable('Gift recovery lookup failed');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)!==1 || !is_array($rows[0])) throw SifException::conflict('Gift recovery identity missing or ambiguous');
        return $rows[0];
    }
}
