<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

require_once __DIR__ . '/SensitiveDiscountCommitAcknowledgement.php';

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;

/**
 * UC020b server-signed WEB→SIF staging; no payment, fiscal operation or right.
 * Policy is mandatory and supplied exclusively by the SIF backend.
 */
final class SensitiveDiscountPendingCommercialStager
{
    private array $types;
    private array $roles;
    private array $labels;

    public function __construct(
        array $policy,
        private UuidGenerator $uuids,
        private CommercialOperationRepository $operations,
        private CommercialOperationPartyRepository $parties
    ) {
        $keys=array_keys($policy);sort($keys);
        if($keys!==['beneficiary_role','classification','classification_reason',
            'operation_type','pending_status','roles','type_products']) {
            throw SifException::unavailable('UC020b commercial staging policy unavailable.');
        }
        $this->roles=self::names($policy['roles'],64);
        $this->types=[];
        if(!is_array($policy['type_products'])||$policy['type_products']===[]){
            throw SifException::unavailable('UC020b documentary courses not approved.');
        }
        foreach($policy['type_products'] as $type=>$products){
            $t=(string)$type;
            if(!in_array($t,['5','6','7','8'],true))throw SifException::validation('UC020b category invalid.');
            $this->types[$t]=array_fill_keys(self::names($products,10),true);
        }
        $this->labels=[];
        foreach(['beneficiary_role','classification','classification_reason',
            'operation_type','pending_status'] as $key){
            $label=$policy[$key]??null;
            if(!is_string($label)||strlen($label)>40||preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D',$label)!==1){
                throw SifException::unavailable('UC020b pending classification not approved.');
            }
            // Only the canonical non-payable lifecycle state has been
            // approved for this bridge. Configurable arbitrary labels can
            // otherwise include REJECTED/CANCELLED and be misreported as
            // staged to the browser even though payment remains blocked.
            if($key==='pending_status' && $label!=='PENDING_VALIDATION'){
                throw SifException::unavailable('UC020b pending operation status not approved.');
            }
            // A misconfigured deployment must never turn a pending request
            // into a billable, collected or fiscally issued operation.
            if(in_array($label,[
                'BILLABLE','READY_FOR_PAYMENT','PAID','PAYMENT_RECEIVED',
                'INVOICED','ISSUED','SETTLED','COMPLETED',
            ],true)){
                throw SifException::unavailable('UC020b pending policy is not safely non-fiscal.');
            }
            $this->labels[$key]=$label;
        }
    }

    /** @return array{uuid_operation:string,subject_party_key:string,id_insc:int,
     * idempotency_reused:bool,status:string,sif_case_created:false,payment_enabled:false,fiscal_authorized:false} */
    public function stage(\PDO $sif,\PDO $web,string $actor,array $roles,int $id,string $requestHash):array
    {
        if($sif->inTransaction()||$web->inTransaction())throw SifException::conflict('UC020b stage cannot borrow a transaction.');
        if($id<1||$id>2147483647||!self::sha($requestHash)||trim($actor)===''||strlen($actor)>100){
            throw SifException::validation('UC020b WEB receipt stage identity invalid.');
        }
        foreach($roles as $role)if(!is_string($role)||preg_match('/^[A-Z][A-Z0-9_.:-]{0,63}$/D',$role)!==1)
            throw SifException::unauthorized('UC020b roles not authenticated.');
        if(array_intersect($this->roles,$roles)===[])throw SifException::forbidden('UC020b stage actor lacks role.');
        if(($this->one($sif,'SELECT DATABASE() AS schema_name',[])['schema_name']??null)!==(getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')
            ||($this->one($web,'SELECT DATABASE() AS schema_name',[])['schema_name']??null)!==(getenv('SIF_ENV') === 'preproduction' ? 'web_pre' : 'web_dev')){
            throw SifException::unavailable('UC020b staging only for DEV database pairing.');
        }
        $tables=$this->all($web,"SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('inscripcions','uc020b_pending_enrollment_request')",[]);
        $engines=[];foreach($tables as $v)$engines[(string)($v['TABLE_NAME']??'')]=strtoupper((string)($v['ENGINE']??''));
        if(count($engines)!==2||($engines['inscripcions']??null)!=='INNODB'
            ||($engines['uc020b_pending_enrollment_request']??null)!=='INNODB'){
            throw SifException::unavailable('UC020b WEB pending receipt requires InnoDB.');
        }
        $lock='uc020b:stage:'.substr(hash('sha256',(string)$id),0,44);
        $claimed=$this->one($sif,'SELECT GET_LOCK(?,5) AS acquired',[$lock]);
        if((int)($claimed['acquired']??0)!==1)throw SifException::conflict('UC020b SIF stage is busy.');
        $webTransaction=false;$sifTransaction=false;
        try{
            if($web->beginTransaction()!==true)throw SifException::unavailable('UC020b WEB stage read could not begin.');
            $webTransaction=true;
            // The WEB pending writer and this bridge use the same lock order.
            $documentColumns=SensitiveDiscountPendingReceiptIntegrity::documentColumnSuffix($web);
            $students=$this->all($web,'SELECT ID,ANY,MES,CURS,NOM,COGNOMS,DNI,CORREU,
                POBLACIO,TELEFON,A_PAGAR,IDPAG,PAGAMENT,FRACCIONAT,TIPUS_DESC,VALID_DESC,USUARI'
                .$documentColumns.' FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE',[$id]);
            $receipts=$this->all($web,'SELECT REQUEST_HASH,ACADEMIC_KEY,ID_INSC,
                QUOTE_FINGERPRINT,DISCOUNT_TYPE,GROSS_AMOUNT,NET_AMOUNT
                FROM uc020b_pending_enrollment_request WHERE ID_INSC=? LIMIT 2 FOR SHARE',[$id]);
            if(count($students)!==1||count($receipts)!==1)throw SifException::conflict('UC020b WEB pending enrollment missing.');
            $student=$students[0];$receipt=$receipts[0];
            $fractionated=$student['FRACCIONAT']??null;
            if(!in_array($fractionated,[0,1,'0','1'],true)){
                throw SifException::conflict('UC020b installment choice is not canonical.');
            }
            $type=(string)($student['TIPUS_DESC']??'');
            $course=(string)($student['CURS']??'');
            $edition=(string)($student['MES']??'');
            if((!isset($this->types[$type][$course]) && !isset($this->types[$type]['TOTS']))
                ||(int)($student['ID']??0)!==$id
                ||(int)($receipt['ID_INSC']??0)!==$id
                ||($receipt['REQUEST_HASH']??null)!==$requestHash
                ||!self::sha($receipt['QUOTE_FINGERPRINT']??null)
                ||preg_match('/^uc107:reg:[a-f0-9]{54}$/D',(string)($receipt['ACADEMIC_KEY']??''))!==1
                ||(string)($receipt['DISCOUNT_TYPE']??'')!==$type
                ||(string)($student['VALID_DESC']??'')!=='0'
                ||(int)($student['IDPAG']??0)<1
                ||(int)($student['USUARI']??-1)!==0
                ||preg_match('/^[0-9]{4}$/D',(string)($student['ANY']??''))!==1
                ||preg_match('/^[A-Z0-9]{1,2}$/D',$edition)!==1){
                throw SifException::conflict('UC020b WEB request no longer pending or trusted.');
            }
            $name=trim((string)($student['NOM']??'').' '.(string)($student['COGNOMS']??''));
            $nif=(string)($student['DNI']??'');
            $email=strtolower(trim((string)($student['CORREU']??'')));
            if($name===''||strlen($name)>180||strlen($nif)<3||strlen($nif)>30
                ||filter_var($email,FILTER_VALIDATE_EMAIL)===false||strlen($email)>180){
                throw SifException::conflict('UC020b beneficiary cannot be identified.');
            }
            try{
                $gross=DecimalAmount::cents($receipt['GROSS_AMOUNT']??null);
                $net=DecimalAmount::cents($receipt['NET_AMOUNT']??null);
                $webNet=DecimalAmount::cents($student['A_PAGAR']??null);
                $paid=DecimalAmount::cents($student['PAGAMENT']??null);
            }catch(\InvalidArgumentException $e){throw SifException::conflict('UC020b staged amount is invalid.');}
            if($gross<1||$net<1||$net>=$gross||$net!==$webNet||$paid!==0){
                throw SifException::conflict('UC020b pending money changed.');
            }
            // Validate the WEB UC-107 academic key and complete price quote
            // against their original cryptographic commitments before SIF IO.
            $grossText=DecimalAmount::format($gross);
            $netText=DecimalAmount::format($net);
            SensitiveDiscountPendingReceiptIntegrity::assertMatches(
                $requestHash,$student,$receipt,$grossText,$netText
            );
            CommercialOperationPartyRepository::assertAcademicBeneficiaryRole($this->labels['beneficiary_role']);
            $discountText=DecimalAmount::format($gross-$net);
            $priceSnapshot=['schema'=>'UC020B_WEB_PENDING_V1','source_id'=>$id,
                'request_sha256'=>$requestHash,'quote_sha256'=>$receipt['QUOTE_FINGERPRINT'],
                'discount_type'=>$type,'gross'=>$grossText,'net'=>$netText,'idpag'=>(int)$student['IDPAG'],
                'payment_enabled'=>false,'fiscal_authorized'=>false];
            // Add only the requested installment preference; no fiscal right.
            if((string)$fractionated==='1')$priceSnapshot['fractionated']=true;
            $price=json_encode($priceSnapshot,JSON_THROW_ON_ERROR);
            // Not a fiscal tax classification. A fiscal builder must refuse it.
            $tax=json_encode(['schema'=>'UC020B_UNDETERMINED_TAX_V1',
                'fiscal_authorized'=>false,'classification_pending'=>true],JSON_THROW_ON_ERROR);
            $partySnapshot=json_encode(['schema'=>'UC020B_PENDING_BENEFICIARY_V1',
                'source_id'=>$id,'request_sha256'=>$requestHash],JSON_THROW_ON_ERROR);
            if($sif->beginTransaction()!==true)throw SifException::unavailable('UC020b SIF stage BEGIN failed.');
            $sifTransaction=true;
            $key='UC020B|WEB_PENDING|ID_INSC:'.$id;
            $existing=$this->operations->findByIdempotencyKey($sif,$key,true);
            DiscountValidationOperationCoexistence::assertCanStage(
                $sif,$id,$course,$nif,(int)$student['IDPAG'],'DOCUMENTARY',
                $existing===null?null:(string)$existing['UUID_OPERATION']
            );
            $reused=$existing!==null;
            if($reused){
                if(($existing['IDEMPOTENCY_KEY']??null)!==$key
                    ||($existing['PRODUCT_TYPE']??null)!=='CURS'
                    ||($existing['CURRENCY']??null)!=='EUR'
                    ||DecimalAmount::cents($existing['DISCOUNT_AMOUNT']??null)!==($gross-$net)
                    ||($existing['SOURCE_CHANNEL']??null)!=='WEB'||($existing['SOURCE_TYPE']??null)!=='INSCRIPCIO'
                    ||(string)($existing['SOURCE_ID']??'')!==(string)$id
                    ||($existing['STATUS']??null)!==$this->labels['pending_status']
                    ||($existing['OPERATION_TYPE']??null)!==$this->labels['operation_type']
                    ||($existing['CLASSIFICATION']??null)!==$this->labels['classification']
                    ||($existing['CLASSIFICATION_REASON']??null)!==$this->labels['classification_reason']
                    ||($existing['PRODUCT_CODE']??null)!==$course
                    ||($existing['PRODUCT_EDITION']??null)!==$edition
                    ||!empty($existing['UUID_INTENT'])||!empty($existing['UUID_PAYMENT'])||!empty($existing['UUID_FACTURA'])
                    ||DecimalAmount::cents($existing['GROSS_AMOUNT']??null)!==$gross
                    ||DecimalAmount::cents($existing['NET_AMOUNT']??null)!==$net
                    ||!self::sameJson($existing['PRICE_SNAPSHOT_JSON']??null,$price)
                    ||!self::sameJson($existing['TAX_SNAPSHOT_JSON']??null,$tax)){
                    throw SifException::conflict('UC020b staging replay differs from original snapshot.');
                }
                $uuid=(string)$existing['UUID_OPERATION'];
            }else{
                // This configured role identifies an academic beneficiary;
                // it neither becomes PAYER nor authorizes fiscal issuance.
                CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits($sif,$nif);
                $uuid=$this->uuids->generate();
                $this->operations->insert($sif,[
                    'uuid_operation'=>$uuid,'idempotency_key'=>$key,
                    'operation_type'=>$this->labels['operation_type'],
                    'source_channel'=>'WEB','source_type'=>'INSCRIPCIO','source_id'=>(string)$id,
                    'product_type'=>'CURS','product_code'=>$course,'product_edition'=>$edition,
                    'classification'=>$this->labels['classification'],
                    'classification_reason'=>$this->labels['classification_reason'],
                    'status'=>$this->labels['pending_status'],'currency'=>'EUR',
                    'gross_amount'=>$grossText,'discount_amount'=>$discountText,
                    'net_amount'=>$netText,'price_snapshot_json'=>$price,
                    'capacity_snapshot_json'=>null,'tax_snapshot_json'=>$tax,
                    'expires_at'=>null,'created_by'=>$actor,
                ]);
            }
            $partyKey='INSCRIPCIO:'.$id;
            $role=$this->labels['beneficiary_role'];
            $party=$this->parties->find($sif,$uuid,$partyKey,$role,true);
            if($party!==null){
                if(($party['NIF_CIF']??null)!==$nif||($party['NOM_RAO']??null)!==$name
                    ||strtolower((string)($party['EMAIL']??''))!==$email
                    ||($party['PRODUCT_CODE']??null)!==$course
                    ||($party['PRODUCT_EDITION']??null)!==$edition
                    ||DecimalAmount::cents($party['LINE_AMOUNT']??null)!==$net
                    ||!self::sameJson($party['SNAPSHOT_JSON']??null,$partySnapshot)){
                    throw SifException::conflict('UC020b staged beneficiary changed.');
                }
            }else{
                $this->parties->insertAcademicBeneficiary($sif,[
                    'uuid_operation'=>$uuid,'party_key'=>$partyKey,'party_role'=>$role,
                    'legacy_person_id'=>$id,'nif_cif'=>$nif,'nom_rao'=>$name,'email'=>$email,
                    'product_code'=>$course,'product_edition'=>$edition,
                    'line_amount'=>$netText,'snapshot_json'=>$partySnapshot,
                ]);
            }
            SensitiveDiscountCommitAcknowledgement::commit($sif, 'UC020b SIF staging commit uncertain.');
            $sifTransaction=false;
            SensitiveDiscountCommitAcknowledgement::commit($web, 'UC020b WEB lock release uncertain.');
            $webTransaction=false;
            return ['uuid_operation'=>$uuid,'subject_party_key'=>$partyKey,'id_insc'=>$id,
                'status'=>$this->labels['pending_status'],'idempotency_reused'=>$reused,
                'sif_case_created'=>false,'payment_enabled'=>false,'fiscal_authorized'=>false];
        }catch(\Throwable $error){
            if ($sifTransaction) SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($sif);
            if ($webTransaction) SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($web);
            throw $error;
        }finally{
            try {$released=$this->one($sif,'SELECT RELEASE_LOCK(?) AS released',[$lock]);}
            catch(\Throwable $releaseError){throw SifException::conflict('UC020b SIF staging lock release uncertain.');}
            if((int)($released['released']??0)!==1){
                throw SifException::conflict('UC020b SIF staging lock release uncertain.');
            }
        }
    }

    private static function names(mixed $input,int $maximum):array {
        if(!is_array($input)||!array_is_list($input)||$input===[])throw SifException::unavailable('UC020b staging policy list missing.');
        $unique=[];
        foreach($input as $value){
            if(!is_string($value)||strlen($value)>$maximum
                ||preg_match('/^[A-Z0-9][A-Z0-9_.:-]{0,79}$/D',$value)!==1){
                throw SifException::validation('UC020b staging policy list invalid.');
            }
            $unique[$value]=true;
        }
        return array_keys($unique);
    }
    private static function sha(mixed $s):bool{return is_string($s)&&preg_match('/^[a-f0-9]{64}$/D',$s)===1;}
    private static function sameJson(mixed $source,string $expected):bool {
        if(!is_string($source))return false;
        try{$a=json_decode($source,true,16,JSON_THROW_ON_ERROR);$b=json_decode($expected,true,16,JSON_THROW_ON_ERROR);}
        catch(\JsonException $error){return false;}
        return is_array($a)&&is_array($b)&&self::ordered($a)===self::ordered($b);
    }
    private static function ordered(array $data):array {
        foreach($data as &$v)if(is_array($v))$v=self::ordered($v);
        unset($v);if(!array_is_list($data))ksort($data);return $data;
    }
    private function one(\PDO $db,string $sql,array $args):?array {
        $q=$db->prepare($sql);
        if($q===false||$q->execute($args)!==true)throw SifException::unavailable('UC020b staging read unavailable.');
        try { $row=$q->fetch(\PDO::FETCH_ASSOC); }
        catch (\PDOException $e) { throw SifException::unavailable('UC020b staging row fetch unavailable.'); }
        if ($row !== false && !is_array($row)) throw SifException::unavailable('UC020b staging row fetch unavailable.');
        return $row === false ? null : $row;
    }
    private function all(\PDO $db,string $sql,array $args):array {
        $q=$db->prepare($sql);
        if($q===false||$q->execute($args)!==true)throw SifException::unavailable('UC020b staging read unavailable.');
        try { $rows=$q->fetchAll(\PDO::FETCH_ASSOC); }
        catch (\PDOException $e) { throw SifException::unavailable('UC020b staging set fetch unavailable.'); }
        if (!is_array($rows)) throw SifException::unavailable('UC020b staging set fetch unavailable.');
        return $rows;
    }
}
