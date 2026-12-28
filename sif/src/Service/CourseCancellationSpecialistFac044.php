<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Repository\EditionCancellationManifestRepository as Roots;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository as Locks;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;
use Prisma\Sif\Repository\UsocFinancingCaseRepository;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;
use Prisma\Sif\Repository\NotificationOutboxRepository;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\DecimalAmount;

/** Actual FAC044 receiver for committed, independently approved specialist
 * cancellations. Every write and the root ACK share one SIF transaction.
 * Never issues a refund, cancels/reinstates a right, changes a price or
 * manufactures an academic receipt. Private port only; no HTTP fields. */
final class CourseCancellationSpecialistFac044
{
    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('CUR010 specialist FAC044 evidence requires review');}
    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if (!$q || !$q->execute($args)) throw new \RuntimeException('CUR010 specialist evidence unavailable');
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function originKey(array $b,string $role):string
    {
        return 'ANUL_CURS_SPECIALIST:'.hash('sha256',json_encode([$b['edition_id'],$b['enrollment_id'],$b['owner'],$role],JSON_THROW_ON_ERROR));
    }

    public static function individualOriginKey(array $b,string $role):string
    {
        self::need(is_int($b['enrollment_id']??null)&&$b['enrollment_id']>0
            &&in_array($b['owner']??null,['PACK','GRUP','USOC'],true)&&$role!=='');
        return 'BAIXA_SPECIALIST:'.hash('sha256',json_encode([$b['enrollment_id'],$b['owner'],$role],JSON_THROW_ON_ERROR));
    }

    /** Exact disjoint owner/role partitions. A provider cannot make a
     * monetary REGAL case or use a second payer's lot in the same partition. */
    public static function validatePartitions(array $b,array $parts):array
    {
        self::need($parts!==[] && count($parts)<=100);
        $seen=[];$docs=[];$owner=$b['owner']??null;$total=0;
        foreach ($parts as $role=>$part) {
            self::need(is_string($role) && is_array($part) && is_array($part['lots']??null)
                && is_array($part['invoice_ids']??null) && array_is_list($part['invoice_ids'])
                && is_array($part['display']??null) && is_array($part['grants']??null)
                && array_is_list($part['grants']) && $part['grants']!==[]);
            self::need(match($owner){
                'PACK','GRUP'=>preg_match('/^OWNER-[a-f0-9]{64}$/D',$role)===1 || ($role==='UNPAID' && $part['lots']===[]),
                'USOC'=>in_array($role,['STUDENT','ENTITY'],true),
                'REGAL'=>$role==='REGAL' && $part['lots']===[] && $part['invoice_ids']===[],
                default=>false
            });
            $acl=[];
            foreach ($part['grants'] as $g) {
                self::need(is_string($g['actor_id']??null) && trim($g['actor_id'])!=='' && !isset($acl[$g['actor_id']])
                    && is_bool($g['manage']??null) && is_bool($g['decide']??null));
                $acl[$g['actor_id']]=$g;
            }
            self::need(($acl[$b['actor']]['manage']??null)===true && ($acl[$b['actor']]['decide']??null)===true);
            foreach ($part['lots'] as $lot=>$amount) {
                self::need(CourseReceiptOwnershipJournal::uuid($lot) && !isset($seen[$lot]) && is_int($amount)
                    && $amount>0 && $amount<=999999999999-$total);
                $seen[$lot]=true;$total+=$amount;
            }
            foreach ($part['invoice_ids'] as $doc) {
                self::need(CourseReceiptOwnershipJournal::uuid($doc)&&!isset($docs[$doc]));
                $docs[$doc]=true;
            }
            ksort($part['lots'],SORT_STRING);sort($part['invoice_ids'],SORT_STRING);
            $parts[$role]=$part;
        }
        if ($owner==='USOC') self::need(isset($parts['STUDENT']));
        if ($owner==='REGAL') self::need(array_keys($parts)===['REGAL']);
        ksort($parts,SORT_STRING);
        return $parts;
    }

    /** The native shared receipt scope independently reconciles the complete
     * confirmed charge including siblings, then reads its certified owners.
     * The ordinary individual reader deliberately rejects shared receipts. */
    private static function receiptOwner(PDO $sif,PDO $web,array $scope,string $lot,array $root):array
    {
        $id=$scope['enrollment_id'];$source=['enrollment_id'=>$id,'idpag'=>$scope['idpag']];
        self::need($root['root_movement_uuid']===$lot && $root['root_enrollment_id']===$id
            && !isset($root['incoming_transfer_uuid']));
        $bank=AccountingReceiptOwnership::readPrivateCurrent($sif,$web,$lot,$root,$source);
        if ($bank!==null) {
            $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$bank);
            self::need($owner!==null && CourseReceiptOwnershipJournal::sha($bank['_private_receipt']['certificate_fingerprint']??null));
            return ['owner_key'=>$owner,'certificate_fingerprint'=>$bank['_private_receipt']['certificate_fingerprint']];
        }
        $r=(new LateDiscountVerifiedReceiptPayerReader())->receiptScope($sif,$root['uuid_payment'],$id,false);
        $g=$r['global'];$route=$r['route'];
        self::need($g['idpag']===$scope['idpag'] && $g['confirmed_charge_cents']>0
            && $g['invoice_allocated_cents']===$g['confirmed_charge_cents']
            && $g['enrollment_attributed_cents']===$g['confirmed_charge_cents']
            && array_diff_key($r['ids'],$scope['members'])===[]);
        $i=(new RedsysPaymentIntentRepository())->findByDsOrder($sif,$route['receipt_reference'],true);
        self::need(is_array($i) && ($i['DS_ORDER']??null)===$route['receipt_reference']
            && (string)($i['IDPAG']??null)===(string)$scope['idpag']);
        if (in_array($scope['owner'],['PACK','GRUP'],true)) self::need($i['SOURCE_TYPE']===$scope['owner']);
        else {
            self::need(in_array($i['SOURCE_TYPE'],['CURS','USOC','USOC_ALUMNE'],true) && (string)$i['SOURCE_ID']===(string)$id);
            if($i['SOURCE_TYPE']==='USOC_ALUMNE')
                RefundRegistrationSharedFamily::assertStudentInvoice($sif,$id,$scope['idpag'],$root['uuid_factura']);
        }
        $cert=(new SharedReceiptVerifiedOwnerResolver())->resolve($sif,$route,$r['expected'],true);
        $owner=$cert['owners'][$id]??null;
        self::need(is_array($owner) && CourseReceiptOwnershipJournal::sha($owner['certificate_fingerprint']??null));
        return ['owner_key'=>hash('sha256',$owner['type'].'|'.$owner['ref']),'certificate_fingerprint'=>$owner['certificate_fingerprint']];
    }


    /** Shared private economic owner proof for independently signed excess reservations. */
    public static function verifiedReceiptOwner(PDO $sif,PDO $web,array $scope,string $lot,array $root):array
    {
        self::need($sif->inTransaction()&&$web->inTransaction()&&in_array($scope['owner']??null,['PACK','GRUP','USOC'],true));
        if($scope['owner']==='USOC')
            RefundRegistrationSharedFamily::assertStudentInvoice($sif,$scope['enrollment_id'],$scope['idpag'],$root['uuid_factura']);
        return self::receiptOwner($sif,$web,$scope,$lot,$root);
    }

    /** Producer and receiver share the physical receipt reader, but the
     * receiver independently validates every frozen lot and document again.
     * No inference of a payer from WEB student or fiscal address. */
    public static function nativePlan(PDO $sif,PDO $web,array $b,array $scope,array $person,?array &$reservationSnapshot=null):array
    {
        self::need($sif->inTransaction() && $web->inTransaction());
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $id=$b['enrollment_id'];$member=$scope['members'][$id];$paid=$member['payment_cents'];
        $course=self::rows($web,'SELECT NOM_CURS FROM curs WHERE `ANY`=? AND MES=? AND CURS=? FOR SHARE',
            [$person['ANY'],$person['MES'],$person['CURS']]);
        self::need(count($course)===1 && trim((string)$course[0]['NOM_CURS'])!=='' 
            && trim((string)$person['DNI'])!=='' && trim($person['NOM'].' '.$person['COGNOMS'])!=='');
        $display=['student'=>trim($person['NOM'].' '.$person['COGNOMS']),'dni'=>$person['DNI'],
            'course'=>$course[0]['NOM_CURS'],'course_code'=>$person['CURS'],'enrollment_ids'=>[$id]];
        $part=static fn():array=>['lots'=>[],'invoice_ids'=>[],'display'=>$display,
            'grants'=>[['actor_id'=>$b['actor'],'manage'=>true,'decide'=>true]]];
        $parts=[];$roleNet=[];$roleInvoices=[];$proofs=[];$invoiceRoles=[];$owners=[];
        if ($b['owner']==='USOC') {
            $parts['STUDENT']=$part();
            if ($member['usoc_model']==='ENTITY_FINANCING') {
                $cases=new UsocFinancingCaseRepository(new UuidGenerator());
                $case=$cases->findByInscriptionAndIdpag($sif,$id,$scope['idpag'],true);
                $guard=(new UsocLifecycleGuardService($cases))->check($sif,$id,$scope['idpag'],'cancellation');
                self::need(is_array($case) && ($guard['case']['UUID_CASE']??null)===$case['UUID_CASE']);
                $parts['ENTITY']=$part();
                foreach (['STUDENT'=>'student','ENTITY'=>'entity'] as $role=>$key) {
                    $payer=$guard['payer_snapshot'][$key];$doc=$payer['invoice_uuid'];
                    self::need($doc===null || (CourseReceiptOwnershipJournal::uuid($doc)&&!isset($roleInvoices[$doc])));
                    if ($doc!==null) $roleInvoices[$doc]=$role;
                    $roleNet[$role]=DecimalAmount::cents($payer['net_paid']);
                    self::need($roleNet[$role]>=0);
                }
                self::need($roleNet['STUDENT']===$paid);$paid+=$roleNet['ENTITY'];
            }
        } elseif ($b['owner']==='REGAL') {
            self::need($paid===0 && (new GiftRedemptionEvidenceReader())->read($web,$sif,$id,$scope['gift_id'])
                ===GiftRedemptionEvidenceReader::VERIFIED);
            $parts['REGAL']=$part();
        }
        $reader=new TransitionalEnrollmentFundSnapshot();
        $docs=$reader->inspectInvoiceReceipts($sif,$id);
        $snapshot=$reader->read($sif,$id,static function(PDO $db,int $enrollment,array $roots,?int $destination)
            use($sif,$web,$b,$scope,$part,$paid,$roleInvoices,&$parts,&$proofs,&$invoiceRoles,&$owners):array {
            self::need($destination===null && $enrollment===$b['enrollment_id']);
            $verified=[];
            foreach ($roots as $lot=>$root) {
                self::need($b['owner']!=='REGAL');
                $proof=self::receiptOwner($sif,$web,$scope,$lot,$root);
                $doc=$root['uuid_factura'];
                $role=match($b['owner']){
                    'PACK','GRUP'=>'OWNER-'.$proof['owner_key'],
                    'USOC'=>$roleInvoices!==[]?($roleInvoices[$doc]??null):'STUDENT',
                    default=>null};
                self::need($role!==null && (!isset($invoiceRoles[$doc]) || $invoiceRoles[$doc]===$role)
                    && (!isset($owners[$role]) || $owners[$role]===$proof['owner_key']));
                $owners[$role]=$proof['owner_key'];$invoiceRoles[$doc]=$role;
                $parts[$role]??=$part();$parts[$role]['lots'][$lot]=$root['remaining_cents'];
                $proofs[$lot]=$proof;$verified[$lot]=true;
            }
            return ['web_cents'=>$paid,'protected_cents'=>0,'verified_lots'=>$verified];
        });
        self::need($snapshot['ledger_cents']===$paid && $snapshot['owner_verified']===true && $snapshot['receipts_verified']===true);
        foreach ($docs as $doc) {
            $uuid=$doc['uuid_factura'];
            self::need($b['owner']!=='REGAL');
            $role=$invoiceRoles[$uuid]??$roleInvoices[$uuid]??null;
            if ($role===null) {
                // A document without a remaining attributed lot must not
                // be called unpaid if its receipt or fiscal history is ambiguous.
                self::need($doc['status']==='BEFORE_PAYMENT_NO_CONFIRMED_CHARGE'
                    && ($b['owner']!=='USOC' || $member['usoc_model']==='AFFILIATE_DISCOUNT'));
                $role=$b['owner']==='USOC'?'STUDENT':'UNPAID';
            }
            self::need($doc['status']===(isset($invoiceRoles[$uuid])?'ATTRIBUTED_CHARGE':'BEFORE_PAYMENT_NO_CONFIRMED_CHARGE'));
            $parts[$role]??=$part();$parts[$role]['invoice_ids'][]=$uuid;
        }
        $seen=[];foreach ($parts as $role=>$p) foreach ($p['invoice_ids'] as $doc) $seen[$doc]=$role;
        foreach ($invoiceRoles+$roleInvoices as $doc=>$role) self::need(($seen[$doc]??null)===$role);
        if ($roleNet!==[]) {
            self::need(count(array_unique($owners))===count($owners));
            foreach ($roleNet as $role=>$amount) self::need(array_sum($parts[$role]['lots'])===$amount);
        }
        if ($parts===[]) $parts['UNPAID']=$part();
        ksort($proofs,SORT_STRING);
        $reservationSnapshot=$snapshot;
        return ['partitions'=>self::validatePartitions($b,$parts),'receipt_proofs'=>$proofs];
    }

    private static function academic(PDO $sif,PDO $web,array $b,array $n):array
    {
        $rows=self::rows($web,"SELECT ID,IDPAG,`INSC CURS` AS state,PERENNE,QUI_BAIXA,MOTIU_BAIXA
            FROM inscripcions WHERE ID=? FOR SHARE",[$b['enrollment_id']]);
        self::need(count($rows)===1 && $rows[0]['state']==='X' && $rows[0]['PERENNE']==='X'
            && $rows[0]['QUI_BAIXA']===$b['actor'] && $rows[0]['MOTIU_BAIXA']==='CURS ANUL·LAT');
        $q=self::rows($sif,"SELECT UUID_EVENT,OCCURRED_AT FROM academic_economic_state_event WHERE UUID_EVENT=? AND ENROLLMENT_KEY=?
            AND ACTION='CANCELLATION_APPLIED' AND RESULT='SUCCEEDED' AND ACADEMIC_STATE_AFTER='CANCELLED'
            AND ACCESS_STATE_AFTER IN ('REVOKED','NOT_APPLICABLE') AND ECONOMIC_STATE_SNAPSHOT='CANCELLATION_RESOLVED'
            AND ACTOR_TYPE='INTERNAL_USER' AND ACTOR_ID=? AND CORRELATION_ID=? FOR SHARE",
            [$n['uuid_academic_event'],(string)$b['enrollment_id'],$b['actor'],'CANCELLATION|'.$b['baixa_request']]);
        self::need(count($q)===1 && $q[0]['UUID_EVENT']===$n['uuid_academic_event']
            && ($n['individual_notice_excluded']??null)===true
            && (new NotificationOutboxRepository(new UuidGenerator()))->findByIdempotencyKey(
                $sif,'NOTIFY|ENROLLMENT_CANCELLATION|'.$b['baixa_request'])===null);
        self::need(is_string($q[0]['OCCURRED_AT']??null) && preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2} /D',$q[0]['OCCURRED_AT'])===1);
        return $q[0];
    }

    /** The approval is loaded by the private native owner under both locked
     * sessions. Receipt proofs bind the approved owner to the current
     * immutable certificate. Never accept a balance or payer from a browser. */
    public static function execute(PDO $sif,PDO $web,array $b,array $scope,array $n,\Closure $readApproval,\Closure $fence):array
    {
        self::need(getenv('SIF_ENV')==='development' && getenv('SIF_PENDING_REFUNDS_DEV')==='1'
            && getenv('SIF_PENDING_REFUNDS_WRITE_DEV')==='1' && getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')==='1'
            && !$sif->inTransaction() && !$web->inTransaction() && $fence()===true
            && ($n['phase']??null)==='FAC044_READY' && $n['binding']===$b
            && $scope['enrollment_id']===$b['enrollment_id'] && $scope['owner']===$b['owner']);
        if (!$sif->beginTransaction()) throw new \RuntimeException('CUR010 SIF transaction unavailable');
        try {
            if (!$web->beginTransaction()) throw new \RuntimeException('CUR010 WEB transaction unavailable');
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            foreach (array_keys($scope['members']) as $id) (new Locks())->lockInscription($sif,$id);
            $repo=new Roots();$id=$b['enrollment_id'];
            $root=$repo->child($sif,$b['event_uuid'],$b['edition_id'],$id,$b['actor']);
            self::need($root['manifest']['digest']===$b['manifest_digest'] && $root['child_key']===$b['child_key']
                && $root['baixa_request']===$b['baixa_request'] && $repo->childAck($sif,$root)===null);
            $academic=self::academic($sif,$web,$b,$n);
            $a=$readApproval($sif,$web,$b,$n,$fence);
            self::need(is_array($a) && ($a['binding']??null)===$b && ($a['approved']??null)===true
                && ($a['policy']??null)==='PENDING_DECISION' && ($a['decision_hash']??null)===$n['decision_hash']
                && ($a['economic_ref']??null)===$n['economic_ref'] && ($a['approval_ref']??null)===$n['approval_ref']
                && ($a['uuid_academic_event']??null)===$academic['UUID_EVENT'] && ($a['protected_cents']??null)===0
                && is_string($a['actor_name']??null) && trim($a['actor_name'])!==''
                && is_array($a['partitions']??null) && is_array($a['receipt_proofs']??null) && $fence()===true);
            $parts=self::validatePartitions($b,$a['partitions']);
            $member=$scope['members'][$id];$paid=$member['payment_cents'];$roleInvoices=[];$roleNet=[];
            if ($b['owner']==='USOC') {
                if ($member['usoc_model']==='ENTITY_FINANCING') {
                    $cases=new UsocFinancingCaseRepository(new UuidGenerator());
                    $case=$cases->findByInscriptionAndIdpag($sif,$id,$scope['idpag'],true);
                    $guard=(new UsocLifecycleGuardService($cases))->check($sif,$id,$scope['idpag'],'cancellation');
                    self::need(is_array($case) && ($guard['case']['UUID_CASE']??null)===$case['UUID_CASE']
                        && isset($parts['ENTITY']));
                    foreach (['STUDENT'=>'student','ENTITY'=>'entity'] as $role=>$k) {
                        $payer=$guard['payer_snapshot'][$k];$invoice=$payer['invoice_uuid'];
                        self::need($invoice===null || CourseReceiptOwnershipJournal::uuid($invoice));
                        if ($invoice!==null) $roleInvoices[$invoice]=$role;
                        $roleNet[$role]=DecimalAmount::cents($payer['net_paid']);
                    }
                    self::need($roleNet['STUDENT']===$paid && $roleNet['ENTITY']>=0);
                    $paid+=$roleNet['ENTITY'];
                } else self::need(!isset($parts['ENTITY']));
            }
            if ($b['owner']==='REGAL') {
                self::need($paid===0 && (new GiftRedemptionEvidenceReader())->read($web,$sif,$id,$scope['gift_id'])
                    ===GiftRedemptionEvidenceReader::VERIFIED);
            }
            $lotRoles=[];$invoiceRoles=[];
            foreach ($parts as $role=>$part) {
                foreach ($part['lots'] as $lot=>$amount) $lotRoles[$lot]=[$role,$amount];
                foreach ($part['invoice_ids'] as $inv) $invoiceRoles[$inv]=$role;
            }
            $snapshotReader=new TransitionalEnrollmentFundSnapshot();
            $docs=$snapshotReader->inspectInvoiceReceipts($sif,$id);
            $expectedDocs=array_column($docs,'uuid_factura');sort($expectedDocs,SORT_STRING);
            $approvedDocs=array_keys($invoiceRoles);sort($approvedDocs,SORT_STRING);
            self::need($expectedDocs===$approvedDocs);
            foreach ($roleInvoices as $invoice=>$role) self::need(($invoiceRoles[$invoice]??null)===$role);
            $read=function(PDO $db,int $enrollment)use($sif,$web,$scope,$a,$b,$parts,$roleInvoices,$roleNet,$paid,$lotRoles,$invoiceRoles,$snapshotReader,$fence):array {
                self::need($db===$sif && $enrollment===$b['enrollment_id'] && $fence()===true);
                $owners=[];$seen=[];
                $snapshot=$snapshotReader->read($sif,$enrollment,
                    static function(PDO $db,int $id,array $roots,?int $destination)use($sif,$web,$scope,$a,$b,$roleInvoices,$paid,$lotRoles,$invoiceRoles,&$owners,&$seen):array {
                        self::need($destination===null && count($roots)===count($lotRoles));
                        $verified=[];
                        foreach ($roots as $lot=>$root) {
                            $proof=self::receiptOwner($sif,$web,$scope,$lot,$root);
                            self::need(($a['receipt_proofs'][$lot]??null)===$proof && isset($lotRoles[$lot]));
                            [$role,$amount]=$lotRoles[$lot];
                            self::need($amount===$root['remaining_cents']
                                && ($invoiceRoles[$root['uuid_factura']]??null)===$role);
                            if (in_array($b['owner'],['PACK','GRUP'],true)) self::need($role==='OWNER-'.$proof['owner_key']);
                            if ($roleInvoices!==[]) self::need(($roleInvoices[$root['uuid_factura']]??null)===$role);
                            if (isset($owners[$role])) self::need($owners[$role]===$proof['owner_key']);
                            $owners[$role]=$proof['owner_key'];$seen[$lot]=true;$verified[$lot]=true;
                        }
                        return ['web_cents'=>$paid,'protected_cents'=>0,'verified_lots'=>$verified];
                    });
                self::need(array_diff_key($a['receipt_proofs'],$seen)===[] && $snapshot['ledger_cents']===$paid
                    && $snapshot['owner_verified']===true && $snapshot['receipts_verified']===true
                    && array_sum(array_column($lotRoles,1))===$paid && $fence()===true);
                if ($roleNet!==[]) {
                    self::need(count(array_unique($owners))===count($owners));
                    foreach ($roleNet as $role=>$amount) self::need(array_sum($parts[$role]['lots'])===$amount);
                }
                return $snapshot;
            };
            $snapshot=$read($sif,$id);
            $person=self::rows($web,'SELECT DNI,CURS FROM inscripcions WHERE ID=? FOR SHARE',[$id]);
            self::need(count($person)===1);
            // Presentation follows exact partition documents/lots, not a
            // provider-selected amount or the other payer's display.
            foreach ($parts as $role=>$part) {
                $display=$part['display'];
                self::need(($display['dni']??null)===$person[0]['DNI'] && ($display['course_code']??null)===$person[0]['CURS']);
                $display['reference']=$b['baixa_request'];
                $display['cancellation_date']=substr($academic['OCCURRED_AT'],0,10);
                $display['invoices']=[];$display['charges']=[];
                unset($display['net_coverage_cents'],$display['payer'],$display['beneficiary']);
                foreach ($part['invoice_ids'] as $invoice) {
                    $r=self::rows($sif,'SELECT UUID_FACTURA,NUM_VISIBLE,TIPUS_FACTURA,TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
                    self::need(count($r)===1 && $r[0]['UUID_FACTURA']===$invoice && is_string($r[0]['NUM_VISIBLE'])
                        && is_string($r[0]['TIPUS_FACTURA']));
                    $display['invoices'][]=['number'=>$r[0]['NUM_VISIBLE'],'type'=>$r[0]['TIPUS_FACTURA'],'related'=>null,
                        'cents'=>DecimalAmount::cents($r[0]['TOTAL'])];
                }
                $receipts=[];
                foreach ($part['lots'] as $lot=>$amount) {
                    $payment=$snapshot['receipt_attributions_by_lot'][$lot]['uuid_payment'];
                    $receipts[$payment]=($receipts[$payment]??0)+$amount;
                }
                foreach ($receipts as $payment=>$amount) {
                    $r=self::rows($sif,"SELECT UUID_PAYMENT,DS_ORDER,METODE,DATA_MOVIMENT FROM payment_transaction
                        WHERE UUID_PAYMENT=? AND TIPUS_MOVIMENT IN ('CHARGE','COMPENSATION') AND ESTAT='CONFIRMED' FOR UPDATE",[$payment]);
                    self::need(count($r)===1 && $r[0]['UUID_PAYMENT']===$payment && is_string($r[0]['METODE']));
                    $display['charges'][]=['reference'=>$r[0]['DS_ORDER']?:$payment,'owner'=>$r[0]['METODE']==='COMPENSACIO'?'Titular del crèdit acreditat':($role==='ENTITY'?'Entitat USOC':
                        ($role==='STUDENT'?'Alumne':'Titular acreditat')),'method'=>$r[0]['METODE'],'cents'=>$amount,'date'=>$r[0]['DATA_MOVIMENT']];
                }
                $parts[$role]['display']=$display;
            }
            // Snapshot has real physical roots; the FAC044 writer re-runs it
            // under the same transactions for each disjoint case.
            $cases=(new PendingRefundCases($sif))->reserveSpecialistCourseCancellation($b,$parts,$a['actor_name'],$read);
            self::need($snapshot===$read($sif,$id) && $readApproval($sif,$web,$b,$n,$fence)===$a
                && self::academic($sif,$web,$b,$n)===$academic && $fence()===true);
            $held=(new PendingRefundCases($sif))->reservations($id);ksort($held,SORT_STRING);
            $expected=[];foreach ($parts as $part) foreach ($part['lots'] as $lot=>$amount) $expected[$lot]=$amount;
            ksort($expected,SORT_STRING);self::need($held===$expected);
            $ack=$repo->recordSpecialistChildAck($sif,$root,$b,$n,$cases,$scope);
            if (!$web->rollBack() || $fence()!==true || !$sif->commit())
                throw new \RuntimeException('CUR010 specialist FAC044 commit uncertain');
            return $ack;
        } finally {
            if ($web->inTransaction()) $web->rollBack();
            if ($sif->inTransaction()) $sif->rollBack();
        }
    }
}

