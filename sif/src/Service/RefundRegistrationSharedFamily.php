<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Only the existing attested UC028 receipt plan may open a shared member
 * projection. Never infer the original payer or select funds by IDPAG. */
final class RefundRegistrationSharedFamily
{
    private static function need(bool $ok):void
    {if(!$ok)throw SifException::conflict('Shared refund family requires exact original receipt and member reconciliation');}

    public static function normalize(mixed $raw,int $id):array
    {
        self::need(is_array($raw)&&count($raw)===2&&in_array($raw['owner']??null,['PACK','GRUP','USOC'],true)
            &&is_array($raw['members']??null)&&!array_is_list($raw['members'])
            &&($raw['owner']!=='USOC'||count($raw['members'])===1)
            &&count($raw['members'])>=1&&count($raw['members'])<=200&&isset($raw['members'][$id]));
        $members=[];
        foreach($raw['members'] as $member=>$edition){
            self::need(is_int($member)&&$member>0&&$member<=2147483647&&is_string($edition)
                &&preg_match('/^[0-9]{4}:(?:0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,64}$/D',$edition)===1);
            $members[$member]=$edition;
        }
        ksort($members,SORT_NUMERIC);
        return ['owner'=>$raw['owner'],'members'=>$members];
    }

    /** Exact independent receipt scope. A bank-only family is supported
     * only with original owned lots and immutable commercial linkage. */
    public static function fromParts(PDO $sif,array $parts,int $id,int $idpag):array
    {
        self::need($sif->inTransaction());
        if(getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled()){
            $family=null;$ordinary=false;$contract=null;
            foreach($parts as $part){
                if($part['source_enrollment_id']!==$id)continue;
                $doc=$part['uuid_factura']??null;
                $f=RefundRegistrationSql::rows($sif,'SELECT IDEMPOTENCY_KEY FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$doc]);
                if(count($f)!==1||!Fac044UsocStudentTransfer::isKey($f[0]['IDEMPOTENCY_KEY'])){
                    $ordinary=true;continue;
                }
                $proof=Fac044UsocStudentTransfer::proof($sif,$doc);
                self::need($proof!==null&&$proof['quote']['id']===$id&&$proof['quote']['idpag']===$idpag
                    &&$part['origin_payment_uuids']!==[]&&array_diff($part['origin_payment_uuids'],$proof['receipts'])===[]);
                $q=$proof['quote'];unset($q['prior']);
                $hash=TransitionalCourseChangeEventBinding::digest($q);
                self::need($contract===null||$contract===$hash);
                $contract=$hash;
                $family=self::normalize(['owner'=>'USOC','members'=>[$id=>$q['edition']]],$id);
            }
            if($family!==null){self::need(!$ordinary);return $family;}
        }
        if(ManualUsocStudentInstallment::familyExists($sif,$id,$idpag)){
            return self::fromStudentInstallments($sif,$parts,$id,$idpag);
        }
        $approved=null;$count=0;
        foreach($parts as $part){
            if($part['source_enrollment_id']!==$id)continue;
            foreach($part['origin_payment_uuids'] as $uuid){
                self::need(++$count<=100);
                $r=RefundRegistrationSql::rows($sif,"SELECT i.SOURCE_TYPE,i.SOURCE_ID,i.IDPAG,i.SNAPSHOT_JSON
                    FROM redsys_payment_intent i JOIN payment_transaction p ON BINARY p.DS_ORDER=BINARY i.DS_ORDER
                    WHERE p.UUID_PAYMENT=? AND p.TIPUS_MOVIMENT='CHARGE' AND p.METODE='REDSYS' LIMIT 2 FOR UPDATE",[$uuid]);
                if($r===[]){
                    $scope=self::bankFamily($sif,$part,$uuid,$id,$idpag);
                    self::need($approved===null||$approved===$scope);$approved=$scope;
                    continue;
                }
                self::need(count($r)===1&&in_array($r[0]['SOURCE_TYPE'],['PACK','GRUP','USOC_ALUMNE'],true)
                    &&(string)$r[0]['IDPAG']===(string)$idpag);
                RedsysUnallocatedReceiptOwner::specialistScope($r[0]);
                $snapshot=json_decode($r[0]['SNAPSHOT_JSON'],true,32,JSON_THROW_ON_ERROR);
                $members=[];
                $owner=$r[0]['SOURCE_TYPE'];
                if($owner==='USOC_ALUMNE'){
                    self::assertStudentInvoice($sif,$id,$idpag,$part['uuid_factura']);
                    $owner='USOC';
                    $items=[['inscription'=>$snapshot['inscription']??null]];
                }else $items=$snapshot['items'];
                foreach($items as $item){
                    $i=$item['inscription']??null;
                    self::need(is_array($i)&&preg_match('/^[1-9][0-9]{0,9}$/D',(string)($i['ID']??''))===1
                        &&(string)($i['IDPAG']??'')===(string)$idpag&&!isset($members[(int)$i['ID']])
                        &&preg_match('/^(?:0?[1-9]|1[0-2])$/D',(string)($i['MES']??''))===1);
                    $members[(int)$i['ID']]=sprintf('%s:%02d:%s',$i['ANY'],(int)$i['MES'],$i['CURS']);
                }
                $scope=self::normalize(['owner'=>$owner,'members'=>$members],$id);
                self::need($approved===null||$approved===$scope);$approved=$scope;
            }
        }
        self::need($approved!==null);
        return $approved;
    }

    /** A bank receipt may supply PACK/GRUP membership only from its
     * existing fiscal-attributed lot and independent commercial owner.
     * The UC028 lineage still verifies money and signed beneficiary rights. */
    private static function bankFamily(PDO $db,array $part,string $payment,int $id,int $idpag):array
    {
        self::need(getenv('SIF_ENV')==='development'&&ManualLinkedRuntime::fenceEnabled());
        $fundSource=\Prisma\Sif\Repository\HistoricalFundFiscalLinkRepository::fiscalSource($db);
        $lots=RefundRegistrationSql::rows($db,"SELECT m.UUID_OPERATION,m.ID_FACTURA_LINIA,o.SOURCE_TYPE,o.FUND_OWNER_TYPE,o.FUND_OWNER_REF
            FROM ".$fundSource." m JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            JOIN shared_receipt_fund_ownership o ON o.UUID_MOVEMENT=m.UUID_MOVEMENT AND o.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.UUID_PAYMENT=? AND m.UUID_FACTURA=? AND m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION'
              AND p.TIPUS_MOVIMENT='CHARGE' AND p.ESTAT='CONFIRMED' AND p.METODE='TRANSFERENCIA' FOR UPDATE",
            [$payment,$part['uuid_factura'],$id]);
        self::need($lots!==[]);
        $first=$lots[0];$op=$first['UUID_OPERATION'];$owner=$first['SOURCE_TYPE'];
        self::need(CourseReceiptOwnershipJournal::uuid($op)&&in_array($owner,['PACK','GRUP'],true));
        $native=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$part['uuid_factura']);
        if($native!==null){
            $a=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$part['uuid_factura']);
            self::need(Uc004MultilineCommercialBinding::linkedFamily($db,$a)===['operation'=>$op,'kind'=>$owner,'idpag'=>$idpag]
                &&isset($a['targets']['M:'.$id]));
        }
        foreach($lots as $lot){
            self::need($lot['UUID_OPERATION']===$op&&$lot['SOURCE_TYPE']===$owner
                &&$lot['FUND_OWNER_TYPE']===$part['owner_type']&&$lot['FUND_OWNER_REF']===$part['owner_ref']);
            $links=RefundRegistrationSql::rows($db,"SELECT c.SNAPSHOT_JSON,f.UUID_FACTURA,f.SOURCE_TYPE,f.SOURCE_ID
                FROM operation_line_invoice_link l JOIN commercial_operation_line c ON c.UUID_LINE=l.UUID_LINE
                JOIN factura_linia f ON f.ID=l.FACTURA_LINE_ID
                WHERE l.FACTURA_LINE_ID=? AND c.UUID_OPERATION=? AND l.LINK_TYPE='MATERIALISED_AS' FOR UPDATE",[$lot['ID_FACTURA_LINIA'],$op]);
            $matches=0;
            foreach($links as $link){
                $snap=json_decode($link['SNAPSHOT_JSON'],true,16,JSON_THROW_ON_ERROR);
                if(($snap['source_type']??null)!=='INSCRIPCIO'||(string)($snap['source_id']??'')!==(string)$id)continue;
                self::need($link['UUID_FACTURA']===$part['uuid_factura']
                    &&($native!==null?(int)$lot['ID_FACTURA_LINIA']===$a['course_line_id']:
                        ($link['SOURCE_TYPE']==='INSCRIPCIO'&&(string)$link['SOURCE_ID']===(string)$id)));
                ++$matches;
            }
            self::need($matches===1);
        }
        $r=RefundRegistrationSql::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,NET_AMOUNT FROM commercial_operation WHERE UUID_OPERATION=? FOR UPDATE',[$op]);
        self::need(count($r)===1&&$r[0]['SOURCE_TYPE']===($owner==='PACK'?'PACK_PAYMENT':'GRUP_INVOICE')
            &&($owner==='PACK'?preg_match('/^IDPAG:'.$idpag.'\|PACK:[1-9][0-9]*$/D',$r[0]['SOURCE_ID'])===1:$r[0]['SOURCE_ID']==='IDPAG:'.$idpag));
        $members=[];$sum=0;
        foreach(RefundRegistrationSql::rows($db,'SELECT SNAPSHOT_JSON,PRODUCT_CODE,PRODUCT_EDITION,NET_AMOUNT FROM commercial_operation_line WHERE UUID_OPERATION=? ORDER BY ORDRE FOR UPDATE',[$op]) as $line){
            $snap=json_decode($line['SNAPSHOT_JSON'],true,16,JSON_THROW_ON_ERROR);
            $member=$snap['source_id']??null;
            self::need(($snap['source_type']??null)==='INSCRIPCIO'&&(string)($snap['idpag']??'')===(string)$idpag
                &&preg_match('/^[1-9][0-9]{0,9}$/D',(string)$member)===1&&!isset($members[(int)$member])
                &&preg_match('/^([0-9]{4})\/(0[1-9]|1[0-2])$/D',(string)$line['PRODUCT_EDITION'],$m)===1);
            $members[(int)$member]=$m[1].':'.$m[2].':'.$line['PRODUCT_CODE'];
            $sum+=RefundRegistrationSourceResolver::cents($line['NET_AMOUNT']);
        }
        self::need($sum===RefundRegistrationSourceResolver::cents($r[0]['NET_AMOUNT']));
        return self::normalize(['owner'=>$owner,'members'=>$members],$id);
    }

    /** Mixed TPV/transfer or not yet fully paid student quota. Ownership
     * is still supplied by the signed UC028 evidence, not by recipient NIF.
     * Each approved part must name its own original charge and F1. */
    private static function fromStudentInstallments(PDO $sif,array $parts,int $id,int $idpag):array
    {
        $ledger=ManualUsocStudentInstallment::refundOrigins($sif,$id,$idpag);
        $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findByInscriptionAndIdpag($sif,$id,$idpag,true);
        if($case!==null){
            self::need($ledger['paid']==='10.00'&&$case['STUDENT_AMOUNT']==='10.00'
                &&$case['UUID_STUDENT_INVOICE']===$ledger['invoices'][0]
                &&$case['UUID_ENTITY_INVOICE']===$ledger['entity_invoice']
                &&$case['ENTITY_AMOUNT']===$ledger['quote']['entity_amount']);
        }else self::need($ledger['pending']!=='0.00'&&$ledger['entity_invoice']===null);
        self::assertStudentParts($parts,$id,$ledger);
        return self::normalize(['owner'=>'USOC','members'=>[$id=>$ledger['edition']]],$id);
    }

    /** Pure exact membership check shared by initial capture and replay. */
    public static function assertStudentParts(array $parts,int $id,array $ledger):void
    {
        $invoices=$ledger['invoices'];$payments=$ledger['payments'];$seen=[];
        self::need(count($invoices)===count($payments)&&count($invoices)>0
            &&count(array_unique($invoices))===count($invoices)&&count(array_unique($payments))===count($payments));
        foreach($parts as $part){
            if($part['source_enrollment_id']!==$id)continue;
            $invoice=$part['uuid_factura'];$index=array_search($invoice,$invoices,true);
            self::need($index!==false&&!isset($seen[$invoice])&&($part['uuid_credit']??null)===null
                &&$part['origin_payment_uuids']===[$payments[$index]]);
            $seen[$invoice]=true;
        }
        self::need($seen!==[]);
    }

    public static function web(PDO $web,int $id,int $idpag,array $family):array
    {
        self::need($web->inTransaction());
        $family=self::normalize($family,$id);
        $scope=CourseCancellationSpecialistLease::load($web,['enrollment_id'=>$id,'owner'=>$family['owner'],
            'edition_id'=>$family['members'][$id]]);
        $members=array_column($scope['members'],'edition','id');
        if($family['owner']==='USOC')self::need($scope['members'][$id]['usoc_model']==='ENTITY_FINANCING');
        self::need($scope['idpag']===$idpag&&$members===$family['members']&&$scope['gift_id']===null);
        return $scope;
    }

    /** The entity invoice must never be treated as the student's cash. */
    public static function assertStudentInvoice(PDO $db,int $id,int $idpag,string $invoice):array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($invoice));
        $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator()))
            ->findByInscriptionAndIdpag($db,$id,$idpag,true);
        self::need(is_array($case)&&$case['UUID_STUDENT_INVOICE']===$invoice&&$case['UUID_ENTITY_INVOICE']!==$invoice);
        $relations=RefundRegistrationSql::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,RELATION_TYPE,IDPAG FROM fact_rels WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        self::need(count($relations)===1&&$relations[0]['SOURCE_TYPE']==='INSCRIPCIO'
            &&(string)$relations[0]['SOURCE_ID']===(string)$id&&$relations[0]['RELATION_TYPE']==='ORIGIN'
            &&(string)$relations[0]['IDPAG']===(string)$idpag);
        return $case;
    }

    public static function assertStored(PDO $sif,array $parts,array $baseline):void
    {
        foreach($baseline as $id=>$row){
            if(!isset($row['shared_family']))continue;
            self::need(self::fromParts($sif,$parts,$id,$row['idpag'])===$row['shared_family']);
        }
    }

    public static function assertLocks(PDO $sif,PDO $web,array $baseline):void
    {
        foreach($baseline as $id=>$row){
            if(!isset($row['shared_family']))continue;
            $id=$row['enrollment_id']??$id;
            $ids=array_keys(self::normalize($row['shared_family'],$id)['members']);
            foreach($ids as $member){
                foreach([[$sif,TransitionalProjectionIngress::lockName($member)],
                    [$sif,'sif:uc014:course:'.$member],[$web,'intra-cancel-2008:'.$member]] as [$db,$name]){
                    $q=RefundRegistrationSql::rows($db,'SELECT IS_USED_LOCK(?)=CONNECTION_ID() AS owned',[$name]);
                    self::need(count($q)===1&&(int)$q[0]['owned']===1);
                }
            }
        }
    }

    /** Locks cover every member, not only the row whose amount changes. */
    public static function lockIds(array $rows,bool $manifest=false):array
    {
        $ids=[];
        foreach($rows as $id=>$row){
            if($manifest)$id=$row['enrollment_id'];
            $ids[$id]=true;
            if(isset($row['shared_family']))foreach(array_keys(self::normalize($row['shared_family'],$id)['members']) as $member)$ids[$member]=true;
        }
        $ids=array_keys($ids);sort($ids,SORT_NUMERIC);
        self::need(count($ids)<=200);
        return $ids;
    }
}

