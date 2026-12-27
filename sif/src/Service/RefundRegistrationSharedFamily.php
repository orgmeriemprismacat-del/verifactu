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

    /** Exact independent receipt scope. A bank-only family or an older
     * receipt without frozen membership remains REVIEW, not an ordinary row. */
    public static function fromParts(PDO $sif,array $parts,int $id,int $idpag):array
    {
        self::need($sif->inTransaction());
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

