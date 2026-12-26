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
        $method=$payment['METODE']??null;
        $historical=($payment['SOURCE_CHANNEL']??null)==='MIGRACIO';
        $bank=$method==='TRANSFERENCIA';
        if (!CourseReceiptOwnershipJournal::uuid($uuid)||(!$historical&&!$bank)
            ||($payment['TIPUS_MOVIMENT']??null)!=='CHARGE'||($payment['ESTAT']??null)!=='CONFIRMED'
            ||!array_key_exists('DS_ORDER',$payment)||!in_array($payment['DS_ORDER'],[null,''],true)
            ||!is_string($method)||$method===''||!is_string($payment['SOURCE_CHANNEL']??null)
            ||$payment['SOURCE_CHANNEL']===''||$idpag<1||$enrollment<1
            ||(string)($payment['IDPAG']??'')!==(string)$idpag||!is_string($payment['IMPORT']??null)
            ||!is_string($payment['DATA_MOVIMENT']??null)||$payment['DATA_MOVIMENT']===''
            ||($bank&&(!is_string($payment['REFERENCIA_BANCARIA']??null)||trim($payment['REFERENCIA_BANCARIA'])===''))
            ||$rows===[]||count($rows)>200) throw new \DomainException('Unverified accounting receipt');
        $gross=TransitionalCourseTerms::cents($payment['IMPORT']);$lots=[];$total=0;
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
        return ['schema'=>'ACCOUNTING_RECEIPT_V1','uuid_payment'=>$uuid,'enrollment'=>$enrollment,'idpag'=>$idpag,
            'method'=>$method,'channel'=>$payment['SOURCE_CHANNEL'],'movement_date'=>$payment['DATA_MOVIMENT'],
            'reference_hash'=>hash('sha256',json_encode([$payment['BANK_NAME']??null,$payment['REFERENCIA_BANCARIA']??null,
                $payment['PROVIDER_REF']??null],JSON_THROW_ON_ERROR)),'gross'=>$gross,'lots'=>$lots];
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
        return RefundRegistrationEvidenceSource::readPrivateFile($path,8192);
    }

    public static function readPrivateCurrent(PDO $sif,PDO $web,string $lot,array $root,array $source):?array
    {
        return self::read($sif,$web,$lot,$root,$source,static function(PDO $s,PDO $w,array $scope):bool {
            try {
                $record=json_decode(self::privateRecord($scope['uuid_payment']),true,8,JSON_THROW_ON_ERROR);
                return $record===($scope['accounting_certificate']??null);
            } catch (\Prisma\Sif\Exception\SifException|\JsonException|\DomainException $e) { return false; }
        });
    }

    /** Null denotes a different payment rail. A missing or invalid record for
     * an accounting receipt must never fall back to another owner source. */
    public static function read(PDO $sif,PDO $web,string $lot,array $root,array $source,\Closure $current):?array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $payment=$root['uuid_payment'];
        $q=$sif->prepare('SELECT UUID_PAYMENT,TIPUS_MOVIMENT,ESTAT,METODE,SOURCE_CHANNEL,DS_ORDER,IDPAG,IMPORT,
            DATA_MOVIMENT,BANK_NAME,REFERENCIA_BANCARIA,PROVIDER_REF FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE');
        $q->execute([$payment]);$p=$q->fetch(PDO::FETCH_ASSOC);
        if (!$p||$p['UUID_PAYMENT']!==$payment) throw new \DomainException();
        if ($p['METODE']!=='TRANSFERENCIA'&&$p['SOURCE_CHANNEL']!=='MIGRACIO') return null;
        try {
            $raw=self::privateRecord($payment);
            $record=json_decode($raw,true,8,JSON_THROW_ON_ERROR);
        } catch (\Prisma\Sif\Exception\SifException|\JsonException|\DomainException $e) { return []; }
        if (!is_array($record)) return [];
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        $coverage=self::coverage($p,$repo->findLogicalExternalAllocationsForPayment($sif,$payment,true),
            $source['enrollment_id'],$source['idpag']);
        $proof=self::attest($coverage,$record,$lot,$root,$source,CourseReceiptOwnershipJournal::clock($sif));
        $scope=$proof+['accounting_certificate'=>$record,'confirmed_charge_cents'=>$coverage['gross'],
            'original_lot_cents'=>$coverage['lots'][$lot]['cents'],'original_idpag'=>$source['idpag']];
        try {
            if ($current($sif,$web,$scope)!==true) return [];
        } finally { CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web); }
        try {
            if (self::privateRecord($payment)!==$raw
                ||CourseReceiptOwnershipJournal::clock($sif)>=$record['valid_until']) return [];
        } catch (\Prisma\Sif\Exception\SifException|\DomainException $e) { return []; }
        return $proof;
    }
}
