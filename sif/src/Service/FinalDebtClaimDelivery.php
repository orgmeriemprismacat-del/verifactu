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
        // A student can settle the debt after a successful SMTP acceptance
        // but before the last reconciliation. For reconcile only, find the
        // exact durable outbox/event under the signed source scope. Do not
        // read a live payment invitation, render or claim/transport anything.
        if($reconcileOnly) return self::reconcileRecorded($this->db,$this->cases,$this->notifications,$id,$uuid);
        return $this->source->withFinalDelivery($id,$uuid,$this->intra,
            function(array $row,array $event,string $destination,?array $facts)use($uuid):array{
                $response=['uuid_notification'=>$uuid,'destination'=>$destination];
                if($row['STATUS']==='SENT'){
                    if($this->transport===null) return $response+['status'=>'SENT','reconciliation_required'=>true];
                    return $response+$this->notifications->reconcileFinalDelivery($this->db,$this->cases,$event['UUID_EVENT']);
                }
                if($row['STATUS']!=='PENDING') return $response+['status'=>$row['STATUS']];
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

    public static function reconcileRecorded(PDO $db,DebtClaimCaseRepository $cases,DebtClaimNotificationService $notifications,int $id,string $uuid): array
    {
        if(getenv('SIF_ENV')!=='development'||$id<=0||$db->inTransaction()
            ||!preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$uuid)
            ||$db->query('SELECT DATABASE()')->fetchColumn()!=='sif_dev')
            throw SifException::conflict('FINAL reconciliation scope unavailable');
        $q=$db->prepare('SELECT * FROM notification_outbox WHERE UUID_NOTIFICATION=? LIMIT 2');
        if(!$q||!$q->execute([$uuid])) throw SifException::unavailable('FINAL outbox unavailable');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if(count($rows)!==1) throw SifException::notFound('FINAL outbox unavailable');
        $row=$rows[0];$p=json_decode($row['PAYLOAD_JSON'],true,16,JSON_THROW_ON_ERROR);
        if(($p['source_type']??null)!=='LEGACY_INSCRIPTION'||($p['source_id']??null)!==(string)$id
            ||($p['stage']??null)!=='FINAL'||!is_string($p['uuid_event']??null))
            throw SifException::conflict('FINAL reconciliation source differs');
        $event=$cases->findEventByUuid($db,$p['uuid_event']);
        $case=$event?$cases->findByUuid($db,$event['UUID_CASE']):null;
        if(!$case||$case['SOURCE_TYPE']!=='LEGACY_INSCRIPTION'||$case['SOURCE_ID']!==(string)$id)
            throw SifException::conflict('FINAL reconciliation identity differs');
        $destination=$notifications->assertFinalEnvelope($row,$case,$event);
        // Reconciler re-reads both event and every envelope/receipt under
        // locks, and will not mark APPLIED without all acknowledged sends.
        return ['uuid_notification'=>$uuid,'destination'=>$destination]
            +$notifications->reconcileFinalDelivery($db,$cases,$event['UUID_EVENT']);
    }

}
