<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\GiftRightTransferJournal as Journal;
use Prisma\Sif\Service\CourseReceiptOwnershipJournal as Identity;
use Prisma\Sif\Service\RefundRegistrationSql as Sql;
use Prisma\Sif\Service\TransitionalCourseChangeEventBinding as Digest;

/** FAC044 owner for an already-staged academic REGAL reassignment.
 * No cash/fiscal authority, no purchase or redemption replay. */
final class GiftRightTransfer
{
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: gift right transfer not independently accredited');}

    public static function command(array $cmd):array
    {
        $a=$cmd['action']??null;$confirm=$a==='confirm_gift_right_transfer';
        $s=PendingRefundRuntimeOwner::directSelection($cmd['selected']??null);
        $t=$cmd['counterpart']??null;
        self::need(in_array($a,['draft_gift_right_transfer','preview_gift_right_transfer','confirm_gift_right_transfer','recover_gift_right_transfer'],true)
            &&count($cmd)===($confirm?5:4)&&Identity::uuid($cmd['request_id']??null)
            &&is_int($t)&&$t>0&&$t<=2147483647&&$t!==$s['id']
            &&(!$confirm||Identity::sha($cmd['review_token']??null)));
        return [$a,$cmd['request_id'],$s['id'],$t,$s['dni'],$cmd['review_token']??null];
    }

    private static function one(PDO $db,string $sql,array $args):array
    {
        $r=Sql::rows($db,$sql,$args);self::need(count($r)===1);return $r[0];
    }

    public static function enrollments(PDO $web,int $origin,int $target,string $dni,bool $lock=false):array
    {
        $ids=[$origin,$target];sort($ids,SORT_NUMERIC);$out=[];$tail=$lock?' FOR UPDATE':'';
        foreach($ids as $id){
            $r=self::one($web,'SELECT ID,IDPAG,`ANY`,MES,CURS,DNI,TIPUS_DOCUMENT,PAIS_EMISSOR_DOCUMENT,
                A_PAGAR,PAGAMENT,FACTURA_RELACIONADA,pag_observacions,OBSERVACIONS,TIPUS_INSC,DATA_INSC,DATA_BAIXA,
                `INSC CURS` AS state FROM inscripcions WHERE ID=? LIMIT 2'.$tail,[$id]);
            self::need((int)$r['ID']===$id&&(int)$r['IDPAG']>0
                &&(string)$r['DNI']===$dni&&in_array($r['TIPUS_INSC'],['I','R'],true)
                &&($id===$origin?$r['state']==='C':in_array($r['state'],['0','1','R'],true))
                &&DecimalAmount::cents($r['A_PAGAR'])===0&&DecimalAmount::cents($r['PAGAMENT'])===0);
            $members=Sql::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2'.$tail,[$r['IDPAG']]);
            self::need(count($members)===1&&(int)$members[0]['ID']===$id);
            $out[$id]=$r;
        }
        self::need($out[$origin]['IDPAG']!==$out[$target]['IDPAG']);
        return $out;
    }

    public static function baseline(array $rows):array
    {
        $out=[];foreach($rows as $id=>$row)$out[$id]=['idpag'=>(int)$row['IDPAG'],'before_cents'=>0];
        return $out;
    }

    /** Verify the actual consumed right and original noncash movement, then
     * resolve the current association from the durable journal, not ancestry. */
    public static function inspect(PDO $sif,PDO $web,array $rows,string $request,string $actor,int $origin,int $target):array
    {
        $a=$rows[$origin];$b=$rows[$target];
        extract(self::accreditedRight($sif,$web,$rows,$origin), EXTR_SKIP);
        // A native event must have its exact completed academic ACK.
        // Old WEB changes predate this ledger: only a closed source and
        // unique existing active gift destination are eligible for independent
        // signed approval. Never synthesize a course-change event.
        $changes=Sql::rows($sif,"SELECT UUID_EVENT,TARGET_ENROLLMENT_ID,STATUS,ACADEMIC_COMPLETED_AT FROM course_change_event
            WHERE SOURCE_ENROLLMENT_ID=? LIMIT 2 FOR UPDATE",[$origin]);
        $incoming=Sql::rows($sif,"SELECT UUID_EVENT FROM course_change_event WHERE TARGET_ENROLLMENT_ID=? LIMIT 2 FOR UPDATE",[$target]);
        $active=Sql::rows($web,"SELECT ID FROM inscripcions WHERE BINARY pag_observacions=BINARY ?
            AND `INSC CURS` IN ('0','1','R') LIMIT 2 FOR UPDATE",[$code]);
        self::need(count($active)===1&&(int)$active[0]['ID']===$target);
        if($changes!==[]){
            self::need(count($changes)===1&&(int)$changes[0]['TARGET_ENROLLMENT_ID']===$target
                &&$changes[0]['STATUS']==='COMPLETED'&&!empty($changes[0]['ACADEMIC_COMPLETED_AT'])
                &&$incoming===[['UUID_EVENT'=>$changes[0]['UUID_EVENT']]]);
            $change=$changes[0]['UUID_EVENT'];
            self::one($sif,"SELECT UUID_PHASE_EVENT FROM course_change_phase_event WHERE UUID_EVENT=? AND PHASE='ACADEMIC'
                AND RESULT='COMPLETED' LIMIT 2 FOR UPDATE",[$change]);
        }else{
            self::need($incoming===[]&&self::historicalStage($a,$b));
            $change='HISTORICAL_WEB_STAGED';
        }
        $journal=Journal::read($sif,$giftId,$original,$e['UUID_ENTITLEMENT'],true);
        $pendingStage=GiftRightCourseChange::pending($sif,$giftId,$journal,true);
        $stage=GiftRightCourseChange::byRequest($sif,$request,true);
        self::need($pendingStage===null||$pendingStage===$stage);
        if($stage!==null){
            self::need($stage['gift']===$giftId&&$stage['entitlement']===$e['UUID_ENTITLEMENT']
                &&$stage['origin']===$origin&&$stage['actor']===$actor
                &&GiftRightCourseChange::destination($web,$stage,(string)$a['DNI'])===$target);
            $change='NATIVE_GIFT_STAGE|'.Digest::digest($stage);
        }

        $existing=$journal['requests'][$request]??null;
        $others=Sql::rows($sif,'SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=? AND REQUEST_ID=? LIMIT 3 FOR UPDATE',[Journal::RESOURCE,$request]);
        foreach($others as $other)self::need($other['RESOURCE_ID']===(string)$giftId);
        self::need($existing===null?$others===[]:count($others)===($existing['ack']===null?1:2));
        if($existing===null)self::need($journal['pending']===null&&$journal['current']===$origin&&$used===$origin);
        else self::need($existing['prepare']['scope']['actor']===$actor&&$existing['prepare']['scope']['origin']===$origin
            &&$existing['prepare']['scope']['target']===$target
            &&($existing['ack']===null?$journal['pending']===$existing['prepare']:$journal['current']===$target&&$used===$target));
        $academic=[];
        foreach($rows as $id=>$r)$academic[$id]=['idpag'=>(int)$r['IDPAG'],'edition'=>[(string)$r['ANY'],(string)$r['MES'],(string)$r['CURS']],
            'state'=>$r['state'],'kind'=>$r['TIPUS_INSC'],'enrolled'=>(string)$r['DATA_INSC'],'closed'=>(string)$r['DATA_BAIXA']];
        $scope=['schema'=>'GIFT_RIGHT_TRANSFER_V1','request'=>$request,'actor'=>$actor,'gift'=>$giftId,'entitlement'=>$e['UUID_ENTITLEMENT'],
            'redemption'=>$d['UUID_OPERATION'],'movement'=>$movement['UUID_MOVEMENT'],'original'=>$original,'origin'=>$origin,'target'=>$target,
            'code_hash'=>$hash,'identity_hash'=>$identityHash,'previous_ack'=>$existing['prepare']['scope']['previous_ack']??$journal['last_ack']];
        // A first-transfer previous ACK is explicitly NULL, even on replay.
        if($existing!==null)$scope['previous_ack']=$existing['prepare']['scope']['previous_ack'];
        $scope['scope_hash']=Digest::digest($scope+['academic'=>$academic,'change'=>$change,'principal'=>$p['UUID_PAYMENT'],
            'amount_cents'=>DecimalAmount::cents($movement['IMPORT']),'purchase_invoice'=>$p['UUID_FACTURA']]);
        if($existing!==null){
            $scope['approval_hash']=$existing['prepare']['scope']['approval_hash'];
            self::need(Digest::digest($scope)===Digest::digest($existing['prepare']['scope']));
        }
        return ['scope'=>$scope,'existing'=>$existing,'used'=>$used,'code'=>$code,'approval_scope'=>$stage??$scope];
    }

    /** Shared authoritative proof for an existing or prospective destination. */
    public static function accreditedRight(PDO $sif,PDO $web,array $rows,int $origin):array
    {
        Identity::assertEvidenceConnections($sif,$web);
        $a=$rows[$origin];$code=(string)$a['pag_observacions'];
        self::need($code!==''&&trim($code)===$code&&strlen($code)<=200);
        $gift=self::one($web,'SELECT ID,CODI,IMPORT,FACT_REL,USAT,CCURS FROM regal WHERE CODI=? LIMIT 2 FOR UPDATE',[$code]);
        $giftId=(int)$gift['ID'];$used=(int)$gift['USAT'];$hash=hash('sha256',$code);
        self::need($giftId>0&&$gift['CODI']===$code&&in_array($used,array_keys($rows),true));
        foreach($rows as $id=>$row){
            self::need($row['pag_observacions']===$code);
            $links=Sql::rows($web,'SELECT ID FROM regal WHERE USAT=? LIMIT 2 FOR UPDATE',[$id]);
            self::need($id===$used?count($links)===1&&(int)$links[0]['ID']===$giftId:$links===[]);
        }
        $e=self::one($sif,'SELECT * FROM commercial_entitlement WHERE CODE_HASH=? LIMIT 2 FOR UPDATE',[$hash]);
        self::need($e['CODE_HASH']===$hash&&$e['ENTITLEMENT_TYPE']==='GIFT'&&$e['STATUS']==='CONSUMED'
            &&!empty($e['CONSUMED_AT'])&&Identity::uuid($e['UUID_ENTITLEMENT'])
            &&Identity::uuid($e['CONSUMED_UUID_OPERATION'])&&Identity::uuid($e['ORIGIN_UUID_OPERATION']));
        $p=self::one($sif,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$e['ORIGIN_UUID_OPERATION']]);
        $d=self::one($sif,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$e['CONSUMED_UUID_OPERATION']]);
        $original=(int)$d['SOURCE_ID'];
        self::need($p['OPERATION_TYPE']==='GIFT_PURCHASE'&&$p['SOURCE_TYPE']==='REGAL'&&(string)$p['SOURCE_ID']===(string)$giftId
            &&in_array($p['STATUS'],['PAID','INVOICED','COMPLETED'],true)
            &&Identity::uuid($p['UUID_PAYMENT'])&&Identity::uuid($p['UUID_FACTURA'])
            &&$d['OPERATION_TYPE']==='ENROLLMENT'&&$d['SOURCE_TYPE']==='INSCRIPCIO'&&$original>0
            &&$d['STATUS']==='COMPLETED'&&$d['CLASSIFICATION']==='NON_BILLABLE'&&$d['CLASSIFICATION_REASON']==='GIFT_REDEMPTION');
        GiftRedemptionDocumentIdentity::assertDestinationScope($d,$e);
        self::one($sif,"SELECT UUID_OPERATION FROM commercial_entitlement_event
            WHERE UUID_ENTITLEMENT=? AND UUID_OPERATION=? AND ACTION='CONSUME' AND RESULT='SUCCESS' AND TO_STATUS='CONSUMED'
            LIMIT 2 FOR UPDATE",[$e['UUID_ENTITLEMENT'],$d['UUID_OPERATION']]);
        $party=self::one($sif,"SELECT PARTY_KEY,NIF_CIF,SNAPSHOT_JSON FROM commercial_operation_party
            WHERE UUID_OPERATION=? AND PARTY_ROLE='PARTICIPANT' LIMIT 2 FOR UPDATE",[$d['UUID_OPERATION']]);
        $identity=GiftRedemptionDocumentIdentity::fromRow($a);
        self::need(GiftRedemptionDocumentIdentity::matchesStoredParty($identity,$party,$e['HOLDER_PARTY_KEY']));
        $identityHash=hash('sha256',GiftRedemptionDocumentIdentity::verificationKey($identity));
        $resolver=new GiftRedemptionTrustedContextResolver(new CommercialEntitlementRepository(new UuidGenerator()));
        foreach($rows as $row){
            self::need($identity===GiftRedemptionDocumentIdentity::fromRow($row));
            $resolver->assertTransferDestination($web,$row,$gift,$e);
        }
        $movement=self::one($sif,'SELECT * FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? LIMIT 2 FOR UPDATE',
            ['FUND|GIFT|ENTITLEMENT:'.$e['UUID_ENTITLEMENT'].'|INSC:'.$original]);
        self::need($movement['UUID_OPERATION']===$d['UUID_OPERATION']&&$movement['UUID_PAYMENT']===$p['UUID_PAYMENT']
            &&$movement['MOVEMENT_TYPE']==='COMPENSATION_ALLOCATION'&&(int)$movement['ID_INSC_DESTI']===$original
            &&$movement['ID_INSC_ORIGEN']===null&&$movement['UUID_CREDIT']===null&&$movement['UUID_FACTURA']===null
            &&$movement['ID_FACTURA_LINIA']===null&&$movement['CURRENCY']===$e['CURRENCY']
            &&Identity::uuid($movement['UUID_MOVEMENT'])
            &&DecimalAmount::cents($movement['IMPORT'])>0
            &&DecimalAmount::cents($movement['IMPORT'])===RedsysGiftPrincipalAccount::redeemableCents($sif,$e));
        self::assertPurchaseFiscal($sif,$p,$e,$giftId);
        foreach($rows as $id=>$r){
            CourseCancellationSpecialistLease::assertIdlePay($sif,['idpag'=>(int)$r['IDPAG'],'gift_id'=>$giftId]);
            self::need(Sql::rows($sif,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? LIMIT 1 FOR UPDATE',[$r['IDPAG']])===[]);
            self::need(Sql::rows($sif,"SELECT ID FROM factura_linia WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 1 FOR UPDATE",[(string)$id])===[]);
            $ops=Sql::rows($sif,"SELECT UUID_OPERATION FROM commercial_operation WHERE SOURCE_TYPE='INSCRIPCIO' AND SOURCE_ID=? LIMIT 2 FOR UPDATE",[(string)$id]);
            $moves=Sql::rows($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 2 FOR UPDATE',[$id,$id]);
            self::need($id===$original
                ?$ops===[['UUID_OPERATION'=>$d['UUID_OPERATION']]]&&$moves===[['UUID_MOVEMENT'=>$movement['UUID_MOVEMENT']]]
                :$ops===[]&&$moves===[]);
        }
        return compact('gift','giftId','used','hash','e','p','d','original','identityHash','movement','code','resolver');
    }

    /** Native purchase stays fiscally with its buyer; the beneficiary's
     * right can move without ever owning or reallocating its payment. */
    public static function assertPurchaseFiscal(PDO $db,array $p,array $e,int $gift):void
    {
        self::need($db->inTransaction()&&Identity::uuid($p['UUID_FACTURA']??null)&&Identity::uuid($p['UUID_PAYMENT']??null));
        $invoice=$p['UUID_FACTURA'];$face=DecimalAmount::cents($e['FACE_VALUE']);
        $doc=TransitionalCourseChangeFiscalHandoff::document($db,$invoice);
        $rel=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
        $line=self::one($db,'SELECT SOURCE_TYPE,SOURCE_ID,TOTAL FROM factura_linia WHERE UUID_FACTURA=? LIMIT 2 FOR UPDATE',[$invoice]);
        self::assertPurchaseDocuments($doc,$rel,$line,$p,$e,$gift);
        $receipts=Sql::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,
            (SELECT COUNT(*) FROM payment_allocation b WHERE b.UUID_PAYMENT=p.UUID_PAYMENT) AS ALLOCATION_COUNT
            FROM payment_allocation a JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT
            WHERE a.UUID_FACTURA=? ORDER BY a.ID LIMIT 501 FOR UPDATE",[$invoice]);
        self::assertPurchaseReceipts($doc,$p,$face,$receipts,RedsysGiftPrincipalAccount::redeemableCents($db,$e));
    }

    /** Testable native source identity, never an authorization by itself. */
    public static function assertPurchaseDocuments(array $doc,array $rel,array $line,array $p,array $e,int $gift):void
    {
        $face=DecimalAmount::cents($e['FACE_VALUE']);
        self::need($doc['TIPUS_FACTURA']==='F1'&&in_array($doc['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
            &&trim((string)$doc['BILLING_NIF_CIF'])!==''&&$face>0&&DecimalAmount::cents($doc['TOTAL'])===$face
            &&DecimalAmount::cents($p['NET_AMOUNT'])===$face&&$p['CURRENCY']==='EUR'&&$e['CURRENCY']==='EUR'
            &&$rel['SOURCE_TYPE']==='REGAL'&&(string)$rel['SOURCE_ID']===(string)$gift
            &&$rel['RELATION_TYPE']==='ORIGIN'&&$rel['IDPAG']===null
            &&$line['SOURCE_TYPE']==='REGAL'&&(string)$line['SOURCE_ID']===(string)$gift
            &&DecimalAmount::cents($line['TOTAL'])===$face);
    }

    public static function assertPurchaseReceipts(array $doc,array $p,int $face,array $receipts,int $redeemable):void
    {
        self::need(count($receipts)>0&&count($receipts)<=500);
        $gross=0;$refund=0;$origin=false;$seen=[];
        foreach($receipts as $r){
            $id=$r['UUID_PAYMENT'];$n=DecimalAmount::cents($r['IMPORT']);
            self::need(Identity::uuid($id)&&!isset($seen[$id])&&$r['ESTAT']==='CONFIRMED'
                &&(int)$r['ALLOCATION_COUNT']===1&&DecimalAmount::cents($r['IMPORT_ASSIGNAT'])===$n);
            $seen[$id]=true;
            if($r['TIPUS_MOVIMENT']==='CHARGE'){
                self::need($n>0&&in_array($r['TIPUS_ASSIGNACIO'],['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true));
                $origin=$origin||$id===$p['UUID_PAYMENT'];$gross+=$n;
            }else{
                // Only the native principal-account journal may recognize
                // a rectification/refund. No generic buyer refund is inferred.
                self::need($id!==$p['UUID_PAYMENT']&&$r['TIPUS_MOVIMENT']==='REFUND'&&$n>0
                    &&$r['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'&&$doc['ESTAT_FACTURA']==='RECTIFIED');
                $refund+=$n;
            }
        }
        self::need($origin&&$gross===$face&&$redeemable>0&&$face-$redeemable===$refund);
    }

    /** Historical staging is not inferred solely from common DNI/code.
     * The old source is actually closed and the new record is not older
     * than that closure; current unique code and signed scope are additional
     * mandatory checks performed by inspect()/readApproval(). */
    public static function historicalStage(array $origin,array $target):bool
    {
        $day=static function(mixed $v):?string{
            if(!is_string($v)||!preg_match('/^(\d{4}-\d{2}-\d{2})(?: [0-9]{2}:[0-9]{2}:[0-9]{2})?$/D',$v,$m))return null;
            $date=\DateTimeImmutable::createFromFormat('!Y-m-d',$m[1],new \DateTimeZone('UTC'));
            return $date!==false&&$date->format('Y-m-d')===$m[1]?$m[1]:null;
        };
        $source=$day($origin['DATA_INSC']??null);$closed=$day($origin['DATA_BAIXA']??null);$dest=$day($target['DATA_INSC']??null);
        return $source!==null&&$closed!==null&&$dest!==null&&$source<=$closed&&$closed<=$dest
            &&($origin['state']??null)==='C'&&in_array($target['state']??null,['0','1','R'],true);
    }

    public static function approval(array $record,array $scope,string $now):array
    {
        self::need(count($record)===8&&($record['schema']??null)==='FAC044_GIFT_RIGHT_APPROVAL_V1'
            &&($record['request']??null)===$scope['request']&&($record['actor']??null)===$scope['actor']
            &&($record['scope_hash']??null)===$scope['scope_hash']
            &&($record['action']??null)==='ACADEMIC_RIGHT_ONLY'&&is_string($record['approval_ref']??null)
            &&trim($record['approval_ref'])!==''&&strlen($record['approval_ref'])<=160
            &&Identity::date($record['valid_from']??null)&&Identity::date($record['valid_until']??null)
            &&Identity::date($now)&&$record['valid_from']<=$now&&$record['valid_until']>$now);
        return $record;
    }

    public static function readApproval(PDO $sif,array $config,array $scope):array
    {
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($config['approval_directory']);
        $path=$dir.'/gift-right-transfer-'.$scope['request'].'.json';
        self::need(!is_writable($dir)&&!is_writable($path));
        $env=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($path,65536),true,8,JSON_THROW_ON_ERROR);
        self::need(is_array($env)&&count($env)===2&&is_string($env['payload']??null)&&is_string($env['signature']??null));
        $raw=base64_decode($env['payload'],true);$sig=base64_decode($env['signature'],true);
        self::need(is_string($raw)&&is_string($sig)&&$sig!==''&&function_exists('openssl_verify')
            &&openssl_verify($raw,$sig,$config['approval_public_key'],OPENSSL_ALGO_SHA256)===1);
        $decoded=json_decode($raw,true,8,JSON_THROW_ON_ERROR);self::need(is_array($decoded));
        return self::approval($decoded,$scope,Identity::clock($sif));
    }

    /** WEB compatibility CAS after the independently committed PREPARE.
     * The owner rereads the journal and the real association after WEB commit. */
    public static function project(PDO $web,array $view):void
    {
        $s=$view['scope'];self::need($web->inTransaction()&&$view['existing']!==null&&$view['existing']['ack']===null);
        if($view['used']===$s['target'])return;
        self::need($view['used']===$s['origin']);
        $q=Sql::execute($web,'UPDATE regal SET USAT=? WHERE ID=? AND HEX(CODI)=HEX(?) AND USAT=?',
            [$s['target'],$s['gift'],$view['code'],$s['origin']]);
        self::need($q->rowCount()===1);
    }
}
