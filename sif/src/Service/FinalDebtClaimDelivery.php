<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\DebtClaimCaseRepository;

/**
 * FINAL adapter to the existing #2219 UC012 delivery composition.
 * No scheduler, SMTP implementation, retry queue, or public mail endpoint.
 * Only development QA, and no transport at all for dry-run.
 */
final class FinalDebtClaimDelivery
{
    public function __construct(private PDO $db,private PDO $intra,
        private FinalDebtClaimExecution $source,private DebtClaimCaseRepository $cases,
        private DebtClaimNotificationService $notifications,private NotificationOutboxDeliveryService $outbox,
        private ?NotificationMailTransportInterface $transport=null) {}

    /** Caller must have verified the signed UC012 actor and source ID. */
    public function process(int $id,string $uuid,bool $reconcileOnly=false): array
    {
        if(getenv('SIF_ENV')!=='development') throw SifException::conflict('FINAL delivery unavailable');
        return $this->source->withFinalDelivery($id,$uuid,$this->intra,
            function(array $row,array $event,string $destination,?array $facts)use($uuid,$reconcileOnly):array{
                $response=['uuid_notification'=>$uuid,'destination'=>$destination];
                if($row['STATUS']==='SENT'){
                    if($this->transport===null&&!$reconcileOnly) return $response+['status'=>'SENT','reconciliation_required'=>true];
                    return $response+$this->notifications->reconcileFinalDelivery($this->db,$this->cases,$event['UUID_EVENT']);
                }
                if($row['STATUS']!=='PENDING'||$reconcileOnly) return $response+['status'=>$row['STATUS']];
                if($facts===null) throw SifException::conflict('FINAL delivery source unavailable');
                require_once dirname(__DIR__,3).'/intranet/app/IntranetFinalDebtClaimMail.php';
                $message=($facts['target']??'X')==='M'
                    ?\IntranetFinalDebtClaimMail::renderApproved($destination,$facts)
                    :\IntranetFinalDebtClaimMail::renderCancellation($destination,$facts);
                if($this->transport===null) return $response+['status'=>'READY_DRY_RUN'];
                // Ensure no live student, tutor, archive or functional mailbox
                // can be configured as the DEV QA destination, even when the
                // current dispatch is for another member of this bundle.
                $qa=strtolower(trim((string)getenv('SIF_DEV_SMTP_TEST_RECIPIENT')));
                $forbidden=[$facts['email'],$facts['tutor']['email']??null,$facts['responsible']['email']??null,$facts['archive'],
                    'resguard.gestio@prisma.cat','gestio@prisma.cat','secretaria@prisma.cat'];
                if(getenv('SIF_NOTIFICATION_SMTP_ENABLED')!=='1'||!filter_var($qa,FILTER_VALIDATE_EMAIL)
                    ||in_array($qa,$forbidden,true)||$qa===strtolower($message['to']))
                    throw SifException::conflict('FINAL QA destination unavailable');
                $claim=$this->outbox->claim($this->db,$uuid,'SMTP',$row['RECIPIENT_HASH'],$row['TEMPLATE_CODE']);
                if(($claim['should_send']??false)!==true) return $response+['status'=>$claim['status']];
                $attempt=$claim['uuid_delivery_attempt'];
                try {
                    $ref=$this->transport->send($message,$row['IDEMPOTENCY_KEY']);
                    if(trim($ref)===''||strlen($ref)>117||preg_match('/[[:cntrl:]]/',$ref))
                        return $response+['status'=>'AMBIGUOUS_REVIEW'];
                } catch (\Throwable) {
                    // SMTP acceptance may be uncertain. Keep SENDING.
                    return $response+['status'=>'AMBIGUOUS_REVIEW'];
                }
                try {
                    $done=$this->outbox->complete($this->db,$uuid,$attempt,true,'QA:'.$ref);
                    if(($done['status']??null)!=='SENT') return $response+['status'=>'ACCEPTED_UNRECORDED_REVIEW'];
                    return $response+$this->notifications->reconcileFinalDelivery($this->db,$this->cases,$event['UUID_EVENT']);
                } catch (\Throwable) {
                    return $response+['status'=>'ACCEPTED_UNRECORDED_REVIEW'];
                }
            });
    }
}
