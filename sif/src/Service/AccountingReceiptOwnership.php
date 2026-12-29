<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;

/** Server-only, read-only accounting source. One explicitly approved record
 * per original payment. The live grant/evidence recheck remains mandatory. */
final class AccountingReceiptOwnership
{
    public static function coverage(array $payment,array $rows,int $enrollment,int $idpag):array
    {
        $uuid=$payment['UUID_PAYMENT']??null;
        if($enrollment<1||$rows===[]||count($rows)>200)throw new \DomainException('Unverified accounting receipt');
        $facts=self::paymentFacts($payment,$idpag);
        $gross=$facts['gross'];$lots=[];$total=0;
        foreach ($rows as $row) {
            $lot=$row['UUID_MOVEMENT']??null;
            if (!CourseReceiptOwnershipJournal::uuid($lot)||isset($lots[$lot])
                ||($row['UUID_PAYMENT']??null)!==$uuid||($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                ||($row['CURRENCY']??null)!=='EUR'||(string)($row['ID_INSC_DESTI']??'')!==(string)$enrollment
                ||!CourseReceiptOwnershipJournal::uuid($row['UUID_FACTURA']??null)
                ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)($row['ID_FACTURA_LINIA']??''))
                ||!is_string($row['IMPORT']??null)) throw new \DomainException('Ambiguous accounting allocation');
            $n=TransitionalCourseTerms::cents($row['IMPORT']);
            if ($n<1||$n>$gross-$total) throw new \DomainException('Accounting receipt exceeded');
            $lots[$lot]=['invoice'=>$row['UUID_FACTURA'],'line'=>(int)$row['ID_FACTURA_LINIA'],'cents'=>$n];
            $total+=$n;
        }
        if ($gross!==$total) throw new \DomainException('Incomplete accounting receipt');
        ksort($lots,SORT_STRING);
        return ['schema'=>'ACCOUNTING_RECEIPT_V1','uuid_payment'=>$uuid,'enrollment'=>$enrollment,'idpag'=>$idpag]
            +$facts+['lots'=>$lots];
    }

    /** Version 2 covers the complete receipt and its exact member lots.
     * Partial member approvals are independent: an approved member does not
     * imply that another member has an approved owner. No V1 reinterpretation. */
    public static function sharedCoverage(array $payment,array $rows,array $allocations,int $enrollment,int $idpag,array $family):array
    {
        $family=RefundRegistrationSharedFamily::normalize($family,$enrollment);
        if(!in_array($family['owner'],['PACK','GRUP'],true)||count($family['members'])<2
            ||$rows===[]||count($rows)>200||$allocations===[]||count($allocations)>200)
            throw new \DomainException('REVIEW: shared accounting family unavailable');
        $facts=self::paymentFacts($payment,$idpag);
        return self::partition($payment,$rows,$allocations,$enrollment,$facts,array_fill_keys(array_keys($family['members']),$idpag),
            ['schema'=>'ACCOUNTING_RECEIPT_V2','uuid_payment'=>$payment['UUID_PAYMENT'],'idpag'=>$idpag]+$facts+['family'=>$family]);
    }

    /** Exact multi-expedient membership, discovered from the current locked
     * WEB rows, never from a payment header or the selected student's DNI. */
    public static function crossCoverage(array $payment,array $rows,array $allocations,int $enrollment,array $memberIdpags):array
    {
        if(count($memberIdpags)<2||count($memberIdpags)>200||!isset($memberIdpags[$enrollment]))
            throw new \DomainException('REVIEW: cross-IDPAG member scope unavailable');
        foreach($memberIdpags as $member=>$idpag)
            if(!is_int($member)||$member<1||!is_int($idpag)||$idpag<1)
                throw new \DomainException('REVIEW: invalid cross-IDPAG member');
        if(count(array_unique($memberIdpags))<2)throw new \DomainException('REVIEW: expected distinct IDPAG');
        $anchor=$payment['IDPAG']??null;
        if(!array_key_exists('IDPAG',$payment)||($anchor!==null&&
            (!ctype_digit((string)$anchor)||(int)$anchor<1||!in_array((int)$anchor,$memberIdpags,true))))
            throw new \DomainException('REVIEW: unexpected receipt header IDPAG');
        $facts=self::paymentFacts($payment,$anchor===null?null:(int)$anchor);
        ksort($memberIdpags,SORT_NUMERIC);
        $coverage=self::partition($payment,$rows,$allocations,$enrollment,$facts,$memberIdpags,
            ['schema'=>'ACCOUNTING_RECEIPT_V3','uuid_payment'=>$payment['UUID_PAYMENT'],
                'header_idpag'=>$anchor===null?null:(int)$anchor]+$facts+['member_idpags'=>$memberIdpags]);
        if(array_keys($coverage['members'])!==array_keys($memberIdpags))
            throw new \DomainException('REVIEW: cross-IDPAG scope has unrelated members');
        return $coverage;
    }

    private static function partition(array $payment,array $rows,array $allocations,int $enrollment,array $facts,
        array $memberIdpags,array $header):array
    {
        if($rows===[]||count($rows)>200||$allocations===[]||count($allocations)>200)
            throw new \DomainException('REVIEW: incomplete accounting partition');
        $uuid=$payment['UUID_PAYMENT'];$lots=[];$members=[];$byInvoice=[];$total=0;$gross=$facts['gross'];
        foreach($rows as $row){
            $lot=$row['UUID_MOVEMENT']??null;$member=(int)($row['ID_INSC_DESTI']??0);
            $invoice=$row['UUID_FACTURA']??null;$line=$row['ID_FACTURA_LINIA']??null;
            if(!CourseReceiptOwnershipJournal::uuid($lot)||isset($lots[$lot])
                ||($row['UUID_PAYMENT']??null)!==$uuid||($row['MOVEMENT_TYPE']??null)!=='EXTERNAL_ALLOCATION'
                ||($row['CURRENCY']??null)!=='EUR'||!isset($memberIdpags[$member])
                ||(string)$member!==(string)($row['ID_INSC_DESTI']??'')
                ||!CourseReceiptOwnershipJournal::uuid($invoice)||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$line)
                ||!is_string($row['IMPORT']??null))throw new \DomainException('REVIEW: ambiguous shared accounting lot');
            $n=TransitionalCourseTerms::cents($row['IMPORT']);
            if($n<1||$n>$gross-$total)throw new \DomainException('REVIEW: shared accounting receipt exceeded');
            $lots[$lot]=['enrollment'=>$member,'invoice'=>$invoice,'line'=>(int)$line,'cents'=>$n];
            $members[$member]=($members[$member]??0)+$n;
            $byInvoice[$invoice]=($byInvoice[$invoice]??0)+$n;$total+=$n;
        }
        $fiscal=[];$allocated=0;
        foreach($allocations as $row){
            $invoice=$row['UUID_FACTURA']??null;
            if(($row['UUID_PAYMENT']??null)!==$uuid||!CourseReceiptOwnershipJournal::uuid($invoice)
                ||!in_array($row['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)
                ||!is_string($row['IMPORT_ASSIGNAT']??null))throw new \DomainException('REVIEW: invalid shared accounting assignment');
            $n=TransitionalCourseTerms::cents($row['IMPORT_ASSIGNAT']);
            if($n<1||$n>$gross-$allocated)throw new \DomainException('REVIEW: shared accounting assignment exceeded');
            $fiscal[$invoice]=($fiscal[$invoice]??0)+$n;$allocated+=$n;
        }
        ksort($fiscal,SORT_STRING);ksort($byInvoice,SORT_STRING);
        if($total!==$gross||$allocated!==$gross||$fiscal!==$byInvoice||count($members)<2||!isset($members[$enrollment]))
            throw new \DomainException('REVIEW: incomplete shared accounting partition');
        ksort($lots,SORT_STRING);ksort($members,SORT_NUMERIC);
        return $header+['members'=>$members,'lots'=>$lots];
    }

    /** Header evidence shared by both certificate versions. */
    private static function paymentFacts(array $payment,?int $idpag):array
    {
        $method=$payment['METODE']??null;$bank=$method==='TRANSFERENCIA';
        if(!CourseReceiptOwnershipJournal::uuid($payment['UUID_PAYMENT']??null)
            ||(!$bank&&($payment['SOURCE_CHANNEL']??null)!=='MIGRACIO')
            ||($payment['TIPUS_MOVIMENT']??null)!=='CHARGE'||($payment['ESTAT']??null)!=='CONFIRMED'
            ||!array_key_exists('DS_ORDER',$payment)||!in_array($payment['DS_ORDER'],[null,''],true)
            ||!is_string($method)||$method===''||!is_string($payment['SOURCE_CHANNEL']??null)||$payment['SOURCE_CHANNEL']===''
            ||($idpag===null?(!array_key_exists('IDPAG',$payment)||$payment['IDPAG']!==null):
                ($idpag<1||(string)($payment['IDPAG']??'')!==(string)$idpag))||!is_string($payment['IMPORT']??null)
            ||!is_string($payment['DATA_MOVIMENT']??null)||$payment['DATA_MOVIMENT']===''
            ||($bank&&(!is_string($payment['REFERENCIA_BANCARIA']??null)||trim($payment['REFERENCIA_BANCARIA'])==='')))
            throw new \DomainException('Unverified accounting receipt');
        $gross=TransitionalCourseTerms::cents($payment['IMPORT']);
        if($gross<1)throw new \DomainException('Unverified accounting amount');
        return ['method'=>$method,'channel'=>$payment['SOURCE_CHANNEL'],'movement_date'=>$payment['DATA_MOVIMENT'],
            'reference_hash'=>hash('sha256',json_encode([$payment['BANK_NAME']??null,$payment['REFERENCIA_BANCARIA']??null,
                $payment['PROVIDER_REF']??null],JSON_THROW_ON_ERROR)),'gross'=>$gross];
    }

    /** The outer certificate binds the complete receipt; each leaf binds its
     * own member and independent approval. No owner key can be borrowed
     * from the family, a sibling, or the fiscal invoice recipient. */
    public static function attestShared(array $coverage,array $record,string $lot,array $root,array $source,string $now):array
    {
        $id=$source['enrollment_id']??null;$digest=hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR));
        $item=$coverage['lots'][$lot]??null;
        $members=$record['members']??null;
        $version=$coverage['schema']??null;
        $memberIdpags=$version==='ACCOUNTING_RECEIPT_V3'?($coverage['member_idpags']??[]):array_fill_keys(array_keys($coverage['members']??[]),$coverage['idpag']??null);
        if(!in_array($version,['ACCOUNTING_RECEIPT_V2','ACCOUNTING_RECEIPT_V3'],true)||($record['schema']??null)!==$version
            ||count($record)!==4||($record['coverage_sha256']??null)!==$digest
            ||($record['uuid_payment']??null)!==$coverage['uuid_payment']||!is_int($id)
            ||!is_array($members)||$members===[]||array_diff_key($members,$coverage['members'])!==[]
            ||!is_array($item)||$item['enrollment']!==$id||($source['idpag']??null)!==($memberIdpags[$id]??null)
            ||($root['root_movement_uuid']??null)!==$lot||($root['uuid_payment']??null)!==$coverage['uuid_payment']
            ||($root['uuid_factura']??null)!==$item['invoice']||($root['line_id']??null)!==$item['line']
            ||($root['root_enrollment_id']??null)!==$id||isset($root['incoming_transfer_uuid'])
            ||!is_int($root['remaining_cents']??null)||$root['remaining_cents']<1||$root['remaining_cents']>$item['cents'])
            throw new \DomainException('REVIEW: shared accounting scope differs');
        // Validate every included leaf's identity; expiry/revocation affects
        // only that member, not the independently approved sibling.
        foreach($members as $member=>$leaf){
            if(!is_int($member)||!is_array($leaf)||count($leaf)!==8
                ||($leaf['enrollment_id']??null)!==$member||($leaf['idpag']??null)!==($memberIdpags[$member]??null)
                ||!in_array($leaf['status']??null,['APPROVED','REVOKED'],true)
                ||!CourseReceiptOwnershipJournal::actor($leaf['verified_by']??null)
                ||!CourseReceiptOwnershipJournal::sha($leaf['owner_key']??null)
                ||!CourseReceiptOwnershipJournal::sha($leaf['proof_sha256']??null)
                ||!CourseReceiptOwnershipJournal::date($leaf['verified_at']??null)
                ||!CourseReceiptOwnershipJournal::date($leaf['valid_until']??null)
                ||$leaf['verified_at']>=$leaf['valid_until'])
                throw new \DomainException('REVIEW: invalid accounting member certificate');
        }
        $approval=$members[$id]??null;
        if(!is_array($approval)||$approval['status']!=='APPROVED'||!CourseReceiptOwnershipJournal::date($now)
            ||$approval['verified_at']>$now||$approval['valid_until']<=$now)
            throw new \DomainException('REVIEW: accounting approval unavailable for member');
        // The fingerprint is distinct even if two members share one holder.
        $fingerprint=hash('sha256',json_encode([$version,$digest,$id,$approval['owner_key'],
            $approval['proof_sha256'],$approval['verified_by'],$approval['verified_at'],$approval['valid_until']],JSON_THROW_ON_ERROR));
        return ['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>($version==='ACCOUNTING_RECEIPT_V3'?'accounting-v3:':'accounting-v2:').$fingerprint,
            'owner_key'=>$approval['owner_key'],'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,
            'uuid_payment'=>$coverage['uuid_payment'],'uuid_factura'=>$item['invoice'],'line_id'=>$item['line'],
            'root_enrollment_id'=>$id,'current_enrollment_id'=>$id,'current_idpag'=>$memberIdpags[$id],
            'remaining_cents'=>$root['remaining_cents'],
            '_private_receipt'=>['certificate_fingerprint'=>$fingerprint,'coverage_fingerprint'=>$digest]];
    }

    /** Shared private draft/consumer use the same live coverage under the
     * existing full family lease; no approval is generated here. */
    public static function prepareShared(PDO $sif,PDO $web,string $payment,array $source,array $family):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        if(!CourseReceiptOwnershipJournal::uuid($payment)||!ManualLinkedRuntime::fenceEnabled())
            throw new \DomainException('REVIEW: shared accounting scope unavailable');
        $scope=RefundRegistrationSharedFamily::web($web,$source['enrollment_id'],$source['idpag'],$family);
        CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($scope['members']));
        $p=self::payment($sif,$payment);
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        // Reject foreign members before acquiring any additional lot lock.
        $raw=RefundRegistrationSql::rows($sif,'SELECT ID_INSC_DESTI,MOVEMENT_TYPE FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 201 FOR UPDATE',[$payment]);
        if(count($raw)>200||$raw===[])throw new \DomainException('REVIEW: accounting movement scope unavailable');
        foreach($raw as $row)if($row['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||!isset($scope['members'][(int)$row['ID_INSC_DESTI']]))
            throw new \DomainException('REVIEW: accounting movement outside family');
        $rows=$repo->findLogicalExternalAllocationsForPayment($sif,$payment,true);
        $alloc=RefundRegistrationSql::rows($sif,'SELECT UUID_PAYMENT,UUID_FACTURA,TIPUS_ASSIGNACIO,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 201 FOR UPDATE',[$payment]);
        $coverage=self::sharedCoverage($p,$rows,$alloc,$source['enrollment_id'],$source['idpag'],$family);
        (new TransitionalEnrollmentFundSnapshot())->assertSharedAccountingAttributions($sif,$coverage);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        return $coverage;
    }

    /** Only the typed wallet read can provide the pre-acquired all-family scope. */
    public static function prepareCross(PDO $sif,PDO $web,string $payment,array $source,StudentWalletHistoricalReadEvidence $read):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        if(!CourseReceiptOwnershipJournal::uuid($payment)||!ManualLinkedRuntime::fenceEnabled())
            throw new \DomainException('REVIEW: cross-IDPAG scope unavailable');
        $p=self::payment($sif,$payment);
        $raw=RefundRegistrationSql::rows($sif,'SELECT ID_INSC_DESTI,MOVEMENT_TYPE FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 201 FOR UPDATE',[$payment]);
        if($raw===[]||count($raw)>200)throw new \DomainException('REVIEW: cross-IDPAG movements unavailable');
        $ids=[];
        foreach($raw as $row){
            $id=(int)$row['ID_INSC_DESTI'];
            if($row['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$id<1)
                throw new \DomainException('REVIEW: unsupported cross-IDPAG movement');
            $ids[$id]=true;
        }
        $map=$read->crossMemberIdpags($payment,array_keys($ids));
        if(($map[$source['enrollment_id']]??null)!==$source['idpag'])
            throw new \DomainException('REVIEW: cross-IDPAG selected member changed');
        foreach($map as $id=>$idpag){
            $locked=StudentWalletFamilyEvidence::lockedMember($web,$id,$read->sharedBaseline($id));
            if($locked['idpag']!==$idpag)throw new \DomainException('REVIEW: cross-IDPAG WEB identity changed');
            $shared=$read->sharedBaseline($id);
            if(isset($shared['shared_family'])){
                if(!in_array($shared['shared_family']['owner'],['PACK','GRUP'],true))
                    throw new \DomainException('REVIEW: cross-IDPAG specialist scope unsupported');
                $scope=RefundRegistrationSharedFamily::web($web,$id,$idpag,$shared['shared_family']);
                CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
            }
        }
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($map));
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $rows=$repo->findLogicalExternalAllocationsForPayment($sif,$payment,true);
        $alloc=RefundRegistrationSql::rows($sif,'SELECT UUID_PAYMENT,UUID_FACTURA,TIPUS_ASSIGNACIO,IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_PAYMENT=? LIMIT 201 FOR UPDATE',[$payment]);
        $coverage=self::crossCoverage($p,$rows,$alloc,$source['enrollment_id'],$map);
        (new TransitionalEnrollmentFundSnapshot())->assertSharedAccountingAttributions($sif,$coverage);
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        return $coverage;
    }

    private static function payment(PDO $sif,string $payment):array
    {
        $q=$sif->prepare('SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,METODE,SOURCE_CHANNEL,DS_ORDER,IDPAG,IMPORT,
            DATA_MOVIMENT,BANK_NAME,REFERENCIA_BANCARIA,PROVIDER_REF FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE');
        $q->execute([$payment]);$p=$q->fetch(PDO::FETCH_ASSOC);
        if(!$p||$p['UUID_PAYMENT']!==$payment)throw new \DomainException('REVIEW: accounting payment unavailable');
        return $p;
    }

    public static function attest(array $coverage,array $record,string $lot,array $root,array $source,string $now):array
    {
        $digest=hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR));
        $item=$coverage['lots'][$lot]??null;
        if (!is_array($item)||($record['coverage_sha256']??null)!==$digest
            ||($record['uuid_payment']??null)!==$coverage['uuid_payment']
            ||($record['status']??null)!=='APPROVED'||!CourseReceiptOwnershipJournal::actor($record['verified_by']??null)
            ||!CourseReceiptOwnershipJournal::sha($record['owner_key']??null)
            ||!CourseReceiptOwnershipJournal::sha($record['proof_sha256']??null)
            ||!CourseReceiptOwnershipJournal::date($record['verified_at']??null)
            ||!CourseReceiptOwnershipJournal::date($record['valid_until']??null)
            ||!CourseReceiptOwnershipJournal::date($now)||$record['verified_at']>$now||$record['valid_until']<=$now
            ||($root['root_movement_uuid']??null)!==$lot||($root['uuid_payment']??null)!==$coverage['uuid_payment']
            ||($root['uuid_factura']??null)!==$item['invoice']||($root['line_id']??null)!==$item['line']
            ||($root['root_enrollment_id']??null)!==$coverage['enrollment']
            ||($source['enrollment_id']??null)!==$coverage['enrollment']||($source['idpag']??null)!==$coverage['idpag']
            ||!is_int($root['remaining_cents']??null)||$root['remaining_cents']<1||$root['remaining_cents']>$item['cents'])
            throw new \DomainException('Accounting certificate does not cover this lot');
        $fingerprint=hash('sha256',json_encode([$digest,$record['owner_key'],$record['proof_sha256'],
            $record['verified_by'],$record['verified_at'],$record['valid_until']],JSON_THROW_ON_ERROR));
        return ['verified'=>true,'evidence_source'=>'ACCOUNTING_APPROVED','evidence_ref'=>'accounting-v1:'.$fingerprint,
            'owner_key'=>$record['owner_key'],'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,
            'uuid_payment'=>$coverage['uuid_payment'],'uuid_factura'=>$item['invoice'],'line_id'=>$item['line'],
            'root_enrollment_id'=>$coverage['enrollment'],'current_enrollment_id'=>$coverage['enrollment'],
            'current_idpag'=>$coverage['idpag'],'remaining_cents'=>$root['remaining_cents'],
            '_private_receipt'=>['certificate_fingerprint'=>$fingerprint,'coverage_fingerprint'=>$digest]];
    }

    /** Private custody for the FAC044 composition. No operator can choose
     * the directory, owner, or certificate. The independent signed intake
     * and current Apartats i rols/case grants are still required at admission.
     */
    private static function privateRecord(string $payment):string
    {
        if (!CourseReceiptOwnershipJournal::uuid($payment)) throw new \DomainException('Invalid payment identity');
        $directory=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/accounting-owners');
        $path=$directory.'/'.$payment.'.json';
        clearstatcache(true,$path);
        return RefundRegistrationEvidenceSource::readPrivateFile($path,131072);
    }

    public static function readPrivateCurrent(PDO $sif,PDO $web,string $lot,array $root,array $source):?array
    {
        return self::read($sif,$web,$lot,$root,$source,self::privateApprovalCurrent(...));
    }

    /** Re-read the same private accounting certificate after canonical
     * per-member coverage verification, including V2 and V3 receipts. */
    public static function privateApprovalCurrent(PDO $sif,PDO $web,array $scope):bool
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        try {
            $record=json_decode(self::privateRecord($scope['uuid_payment']),true,8,JSON_THROW_ON_ERROR);
            return $record===($scope['accounting_certificate']??null);
        } catch (\Prisma\Sif\Exception\SifException|\JsonException|\DomainException $e) { return false; }
    }

    /** Null denotes a different payment rail. A missing or invalid record for
     * an accounting receipt must never fall back to another owner source. */
    public static function read(PDO $sif,PDO $web,string $lot,array $root,array $source,\Closure $current,?array $sharedFamily=null,?StudentWalletHistoricalReadEvidence $historicalRead=null):?array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $payment=$root['uuid_payment'];
        $p=self::payment($sif,$payment);
        if ($p['METODE']!=='TRANSFERENCIA'&&$p['SOURCE_CHANNEL']!=='MIGRACIO') return null;
        try {
            $raw=self::privateRecord($payment);
            $record=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        } catch (\Prisma\Sif\Exception\SifException|\JsonException|\DomainException $e) { return []; }
        if (!is_array($record)||!in_array($record['schema']??'ACCOUNTING_RECEIPT_V1',['ACCOUNTING_RECEIPT_V1','ACCOUNTING_RECEIPT_V2','ACCOUNTING_RECEIPT_V3'],true)) return [];
        $cross=($record['schema']??null)==='ACCOUNTING_RECEIPT_V3';
        $shared=$cross||($record['schema']??null)==='ACCOUNTING_RECEIPT_V2';
        if($shared){
            if($historicalRead===null||(!$cross&&$sharedFamily===null))return [];
            $coverage=$cross?self::prepareCross($sif,$web,$payment,$source,$historicalRead):self::prepareShared($sif,$web,$payment,$source,$sharedFamily);
            $proof=self::attestShared($coverage,$record,$lot,$root,$source,CourseReceiptOwnershipJournal::clock($sif));
            $expires=$record['members'][$source['enrollment_id']]['valid_until'];
        }else{
            $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
            $coverage=self::coverage($p,$repo->findLogicalExternalAllocationsForPayment($sif,$payment,true),
                $source['enrollment_id'],$source['idpag']);
            $proof=self::attest($coverage,$record,$lot,$root,$source,CourseReceiptOwnershipJournal::clock($sif));
            $expires=$record['valid_until'];
        }
        $scope=$proof+['accounting_certificate'=>$record,'confirmed_charge_cents'=>$coverage['gross'],
            'original_lot_cents'=>$coverage['lots'][$lot]['cents'],'original_idpag'=>$source['idpag']];
        if($shared)$scope+=['accounting_member_id'=>$source['enrollment_id'],'accounting_member_cents'=>$coverage['members'][$source['enrollment_id']]];
        try {
            if ($current($sif,$web,$scope)!==true) return [];
        } finally { CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web); }
        try {
            if (self::privateRecord($payment)!==$raw
                ||CourseReceiptOwnershipJournal::clock($sif)>=$expires) return [];
        } catch (\Prisma\Sif\Exception\SifException|\DomainException $e) { return []; }
        if($shared)$historicalRead->restrict();
        return $proof;
    }
}
