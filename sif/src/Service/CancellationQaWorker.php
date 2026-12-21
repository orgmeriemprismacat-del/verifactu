<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;

final class CancellationQaWorker
{
    public function __construct(
        private NotificationOutboxDeliveryService $delivery,
        private \Closure $compose,
        private ?NotificationMailTransportInterface $transport=null
    ) {}

    private function read(PDO $db,string $uuid): array
    {
        $q=$db->prepare('SELECT UUID_NOTIFICATION,IDEMPOTENCY_KEY,TEMPLATE_CODE,TEMPLATE_VERSION,
            RECIPIENT_TYPE,RECIPIENT_HASH,PAYLOAD_JSON,STATUS,CORRELATION_ID, NEXT_ATTEMPT_AT
            FROM notification_outbox WHERE UUID_NOTIFICATION=? AND UUID_FACTURA IS NULL AND UUID_PAYMENT IS NULL LIMIT 2');
        $q->execute([$uuid]);
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($rows)!==1 || $rows[0]['UUID_NOTIFICATION']!==$uuid
            || !str_starts_with($rows[0]['IDEMPOTENCY_KEY'],'NOTIFY|ENROLLMENT_CANCELLATION|')) {
            throw new \RuntimeException('Cancellation notification unavailable');
        }
        return $rows[0];
    }

    public function processOne(PDO $db,string $uuid): string
    {
        if (getenv('SIF_ENV')!=='development' || getenv('INTRA_CANCELLATION_2008_QA')!=='1'
            || $db->inTransaction()) throw new \LogicException('DEV QA only');
        $row=$this->read($db,$uuid);
        if ($row['STATUS']!=='PENDING') return $row['STATUS'];
        if ($row['NEXT_ATTEMPT_AT']!==null && $row['NEXT_ATTEMPT_AT']>
            (new \DateTimeImmutable('now',new \DateTimeZone('Europe/Madrid')))->format('Y-m-d H:i:s')) return 'NOT_DUE';
        $mail=($this->compose)($row);
        if (!$this->transport) return 'READY';
        $qa=getenv('SIF_DEV_SMTP_TEST_RECIPIENT');
        if (getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1' || getenv('INTRA_CANCELLATION_2008_QA_SMTP')!=='1'
            || !filter_var($qa,FILTER_VALIDATE_EMAIL)) throw new \RuntimeException('QA transport disabled');
        $claim=$this->delivery->claim($db,$uuid);
        if (($claim['should_send']??false)!==true) return $claim['reason']??'REVIEW_REQUIRED';
        $attempt=$claim['uuid_delivery_attempt'];
        try {
            $current=$this->read($db,$uuid);
            if ($current['STATUS']!=='SENDING') return 'REVIEW_REQUIRED';
            $current['STATUS']='PENDING'; // Compare all other fields against the prepared row.
            if ($current!==$row || ($this->compose)($current)!==$mail) throw new \RuntimeException('Changed');
        } catch (\Throwable) {
            $this->delivery->complete($db,$uuid,$attempt,false,null,'PRE_SEND_CONFLICT');
            return 'FAILED_PRE_SEND';
        }
        try {
            $ref=$this->transport->send(['to'=>$qa,'subject'=>'['.$mail['target'].'] '.$mail['subject'],
                'html'=>$mail['html'],'text'=>strip_tags($mail['html'])],$row['IDEMPOTENCY_KEY']);
            $this->delivery->complete($db,$uuid,$attempt,true,$ref);
            return 'SENT';
        } catch (\Throwable) {
            // Provider may already have accepted. Never automatically retry.
            return 'AMBIGUOUS_REVIEW';
        }
    }
}
