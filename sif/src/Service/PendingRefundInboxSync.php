<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\UuidGenerator;

/** Private pull for the idempotent intranet inbox. No email or payment calls. */
final class PendingRefundInboxSync
{
    public static function run(\PDO $db,array $identity,array $cmd): array
    {
        $actor=trim((string)getenv('SIF_INTERNAL_SYNC_ACTOR'));
        if (getenv('SIF_PENDING_REFUNDS_NOTICE_SYNC_DEV')!=='1' || $actor===''
            || $identity['actor_id']!==$actor || $identity['roles']!==['FAC044_SYNC']) {
            throw new \DomainException('Sync disabled');
        }
        if ($cmd['action']==='notice_ack') {
            $uuid=$cmd['uuid']??'';
            if (count($cmd)!==4 || !is_string($uuid) || !RefundRegistrationNotificationService::validUuid($uuid)
                || !is_int($cmd['local_id']??null) || $cmd['local_id']<1
                || !is_string($cmd['binding']??null) || preg_match('/^[a-f0-9]{64}$/D',$cmd['binding'])!==1) {
                throw new \DomainException();
            }
            $row=RefundRegistrationSql::one($db,'SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=?',[$uuid]);
            if (!$row) throw new \DomainException();
            [$event]=PendingRefundIncidentNotice::source($db,$row,true);
            $accounts=self::accounts($db,$event['case_id']);
            if (!hash_equals(self::binding($row,$accounts),$cmd['binding']??'')) throw new \DomainException();
            // The local upsert has committed. An ACK retry never republishes a message.
            $delivery=new NotificationOutboxDeliveryService(new UuidGenerator());
            $claim=$delivery->claim($db,$uuid,'INTRANET',$row['RECIPIENT_HASH'],$row['TEMPLATE_CODE']);
            if (($claim['should_send']??false)===true) {
                $delivery->complete($db,$uuid,$claim['uuid_delivery_attempt'],true,'INTRA-'.$cmd['local_id']);
            } elseif (($claim['status']??null)!=='SENT') {
                throw new \DomainException('Manual review required');
            }
            return ['ok'=>true];
        }

        if (($cmd['action']??null)!=='notice_list') throw new \DomainException('Unknown sync action');
        // One finite sweep, not OFFSET over a mutable pending queue. A row
        // without an audience or a malformed envelope stays pending for
        // review but cannot starve the authorized rows behind it.
        if (count($cmd)===1) {
            $after=0;
            $through=self::outboxId(RefundRegistrationSql::column($db,
                'SELECT COALESCE(MAX(ID),0) FROM notification_outbox'));
        } else {
            if (count($cmd)!==3 || !is_int($cmd['after_id']??null) || !is_int($cmd['through_id']??null)
                || $cmd['after_id']<1 || $cmd['through_id']<=$cmd['after_id']) {
                throw new \DomainException('Invalid sync cursor');
            }
            $after=$cmd['after_id'];$through=$cmd['through_id'];
        }
        $rows=RefundRegistrationSql::rows($db,"SELECT o.* FROM notification_outbox o
            JOIN pending_refund_case c ON c.case_id=o.CORRELATION_ID
            WHERE o.TEMPLATE_VERSION=? AND o.STATUS='PENDING' AND o.ID>? AND o.ID<=?
            AND (o.NEXT_ATTEMPT_AT IS NULL OR o.NEXT_ATTEMPT_AT<=CURRENT_TIMESTAMP(6))
            AND ((o.TEMPLATE_CODE=? AND c.state='REVIEW' AND c.version=JSON_EXTRACT(o.PAYLOAD_JSON,'$.version')) OR o.TEMPLATE_CODE IN (?,?,?,?))
            ORDER BY o.ID LIMIT 26",[PendingRefundIncidentNotice::VERSION,$after,$through,PendingRefundIncidentNotice::INTERNAL,
                PendingRefundIncidentNotice::MANAGEMENT_INTERNAL,PendingRefundIncidentNotice::CASE_INTERNAL,
                PendingRefundIncidentNotice::RESOLUTION_INTERNAL,PendingRefundIncidentNotice::TRANSFER_INTERNAL]);
        $more=count($rows)>25;
        if ($more) array_pop($rows);
        $events=[];$review=0;$last=$after;
        foreach ($rows as $row) {
            $id=self::outboxId($row['ID']);
            if ($id<=$last || $id>$through) throw new \RuntimeException('FAC044 invalid outbox ordering');
            $last=$id;
            try {
                $source=PendingRefundIncidentNotice::source($db,$row,true,true);
                // Ordinary PREPARE without ACK is not an invalid envelope.
                // Keep it pending for a subsequent sweep, without starving
                // later rows or marking delivery before confirmation.
                if ($source===null) continue;
                [$event]=$source;
                $accounts=self::accounts($db,$event['case_id']);
                $events[]=['uuid'=>$row['UUID_NOTIFICATION'],'case_id'=>$event['case_id'],
                    'kind'=>$event['action_name'],'occurred_at'=>$event['created_at'],'accounts'=>$accounts,'binding'=>self::binding($row,$accounts)];
            } catch (\DomainException|\JsonException) {
                // Do not ACK, cancel or disclose an invalid envelope. A
                // database/transport error, unlike a row conflict, still fails.
                ++$review;
            }
        }
        return ['ok'=>true,'events'=>$events,'review_count'=>$review,'through_id'=>$through,
            'next_after'=>$more?$last:null];
    }

    private static function outboxId(mixed $value):int
    {
        if ((!is_int($value)&&!is_string($value)) || !preg_match('/^(0|[1-9][0-9]*)$/D',(string)$value)
            || (string)(int)$value!==(string)$value) throw new \RuntimeException('Invalid notification cursor');
        return (int)$value;
    }

    private static function accounts(\PDO $db,string $id): array
    {
        $rows=RefundRegistrationSql::rows($db,'SELECT actor_id FROM pending_refund_access WHERE case_id=? ORDER BY actor_id LIMIT 101',[$id]);
        if (!$rows || count($rows)>100) throw new \DomainException('Invalid audience');
        return array_column($rows,'actor_id');
    }

    private static function binding(array $row,array $accounts): string
    {
        return hash('sha256',json_encode([$row['IDEMPOTENCY_KEY'],$accounts],JSON_THROW_ON_ERROR));
    }
}
