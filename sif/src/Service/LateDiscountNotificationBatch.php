<?php

declare(strict_types=1);

namespace Prisma\Sif\Service;

/** Private, bounded selector: invokes the one-shot claim/ACK worker per event. */
final class LateDiscountNotificationBatch
{
    public function __construct(private \PDO $db, private LateDiscountNotificationWorker $worker) {}

    public function run(int $limit, bool $sendReal = false): array
    {
        if ($limit < 1 || $limit > 100) throw new \InvalidArgumentException('UC090 notification batch limit 1..100.');
        if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
            || getenv('SIF_UC090_NOTIFICATION_WORKER_DEV_ENABLED') !== '1') {
            throw new \LogicException('UC090 notification batch is disabled.');
        }
        if ($this->db->inTransaction()) {
            throw new \LogicException('UC090 notification batch must not own worker transactions.');
        }
        // Event status PENDING is not proof of deliverability. Each worker
        // independently authorizes and locks source, recipient and event.
        $stmt=$this->db->prepare('SELECT CASE_ID,EVENT_TYPE FROM uc090_notification_outbox '
            . "WHERE STATUS='PENDING' AND NEXT_ATTEMPT_AT<=UTC_TIMESTAMP(6) "
            . 'ORDER BY EVENT_KEY LIMIT ' . $limit);
        if (!$stmt instanceof \PDOStatement || !$stmt->execute()) {
            throw new \RuntimeException('UC090 notification batch selection failed.');
        }
        $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
        if (!is_array($rows) || count($rows)>$limit) {
            throw new \DomainException('UC090 notification batch results inconsistent.');
        }
        $results=[];
        foreach ($rows as $row) {
            $case=$row['CASE_ID']??null;
            $event=$row['EVENT_TYPE']??null;
            if (!is_string($case) || !is_string($event)) {
                throw new \DomainException('UC090 notification batch has malformed event identity.');
            }
            try {
                $results[]=$this->worker->process($case,$event,$sendReal);
            } catch (\Throwable) {
                // Do not attempt another delivery or modify its journal here.
                // A failed pre-send source stays PENDING for operator review;
                // an unknown in-flight result stays SENDING.
                $results[]=['case_id'=>$case,'event_type'=>$event,
                    'status'=>'REVIEW_REQUIRED','sent'=>null];
            }
        }
        return ['checked'=>count($rows),'send_real'=>$sendReal,'results'=>$results];
    }
}
