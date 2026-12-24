<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialOperationRepository;
use Prisma\Sif\Repository\CommercialOperationPartyRepository;
use Prisma\Sif\Repository\EnrollmentPaymentFlowLockRepository;

/** Explicit staff preparation: append provenance/case, never prices, fiscal effects or grants. */
final class SensitiveDiscountSecretaryPreparationService
{
    public function __construct(private array $intakePolicy,private \Closure $authorizePreparation,
        private ?DiscountSectionIntranetAcl $verifiedStaff=null){}

    public function prepare(\PDO $sif,\PDO $web,array $actor,int $id,array $rolesByAction,array $projectionPolicy):array
    {
        $actorId=$actor['actor_id']??'';$roles=$actor['roles']??[];
        if($id<1||$id>2147483647||!is_string($actorId)||$actorId===''||!is_array($roles)
            ||$sif->inTransaction()||$web->inTransaction()
            ||($this->authorizePreparation)($actor,$id)!==true)
            throw SifException::forbidden('Documentary preparation is not authorized.');
        if((getenv('SIF_ENV')!=='development' && !(TransitionalBusinessRuntime::enabled('DISCOUNT')
                && TransitionalBusinessRuntime::enabled('DISCOUNT_INTAKE')))
            ||self::rows($sif,'SELECT DATABASE() AS schema_name',[])[0]['schema_name']!==TransitionalBusinessRuntime::schema('sif')
            ||self::rows($web,'SELECT DATABASE() AS schema_name',[])[0]['schema_name']!==TransitionalBusinessRuntime::schema('web'))
            throw SifException::unavailable('Documentary preparation requires the DEV pair.');
        $cases=self::cases($sif,$id);
        if(count($cases)>1)throw SifException::conflict('Documentary preparation has ambiguous cases.');
        if($cases!==[])return self::result($sif,$actor,$id,$cases[0],$rolesByAction,$projectionPolicy,$this->verifiedStaff);
        if(!in_array('PENDING_VALIDATION',(array)($this->intakePolicy['pending_states']??[]),true))
            throw SifException::unavailable('Documentary preparation pending state is not configured.');
        foreach([[$sif,['commercial_operation','commercial_operation_party','discount_validation','enrollment_payment_flow_lock']],[$web,['inscripcions']]] as [$db,$tables]){
            $engines=self::rows($db,'SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('.implode(',',array_fill(0,count($tables),'?')).')',$tables);
            $byName=[];foreach($engines as $entry)$byName[$entry['TABLE_NAME']??'']=strtoupper((string)($entry['ENGINE']??''));
            foreach($tables as $table)if(($byName[$table]??null)!=='INNODB')throw SifException::unavailable('Documentary preparation requires transactional source tables.');
        }
        $sif->beginTransaction();
        try{
            (new EnrollmentPaymentFlowLockRepository())->lockInscription($sif,$id);
            if(!$web->beginTransaction())throw SifException::unavailable('Documentary preparation cannot lock WEB.');
            $rows=self::rows($web,'SELECT * FROM inscripcions WHERE ID=? LIMIT 2 FOR SHARE',[$id]);
            if(count($rows)!==1)throw SifException::conflict('Documentary pending enrollment missing.');
            $row=$rows[0];$type=(string)($row['TIPUS_DESC']??'');
            $payer=SensitiveDiscountEconomicEffectGuard::assertUnpaidWebRow($row);
            SensitiveDiscountEconomicEffectGuard::assertNoLegacyInvoice($row['FACTURA_RELACIONADA']??null);
            if(!in_array($type,['5','6','7','8'],true)||(string)($row['VALID_DESC']??'')!=='0'
                ||!in_array((string)($row['INSC CURS']??''),['0','1'],true)||(string)($row['GENERAT']??'')!=='0')
                throw SifException::conflict('Documentary preparation needs an unpaid pending enrollment.');
            if($payer<1||(int)($row['ID']??0)!==$id||trim((string)($row['DNI']??''))===''
                ||trim((string)($row['NOM']??'').' '.(string)($row['COGNOMS']??''))===''
                ||!filter_var($row['CORREU']??null,FILTER_VALIDATE_EMAIL))
                throw SifException::conflict('Documentary enrollment identity is incomplete.');
            $siblings=self::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2 FOR SHARE',[$payer]);
            if(count($siblings)!==1||(int)$siblings[0]['ID']!==$id)throw SifException::conflict('Documentary payer is not unique.');
            $rule=$this->intakePolicy['rules'][$type]??null;
            $beneficiaryRoles=$this->intakePolicy['beneficiary_roles']??[];
            if(!is_array($rule)||!is_array($rule['product_codes']??null)
                ||(!in_array($row['CURS'],$rule['product_codes'],true)&&!in_array('TOTS',$rule['product_codes'],true))
                ||!is_array($beneficiaryRoles)||$beneficiaryRoles===[])
                throw SifException::unavailable('Documentary preparation has no approved course rule.');
            $amounts=(new SensitiveDiscountProjectionBackend($web))->pendingAmounts($row);
            $operations=new CommercialOperationRepository();$parties=new CommercialOperationPartyRepository();
            $newKey='UC020B|LEGACY_PENDING|ID_INSC:'.$id;
            $op=$operations->findByIdempotencyKey($sif,'UC020B|WEB_PENDING|ID_INSC:'.$id,true)
                ??$operations->findByIdempotencyKey($sif,$newKey,true);
            DiscountValidationOperationCoexistence::assertCanStage($sif,$id,(string)$row['CURS'],(string)$row['DNI'],$payer,'DOCUMENTARY',$op['UUID_OPERATION']??null);
            if($op===null){
                $role=(string)$beneficiaryRoles[0];CommercialOperationPartyRepository::assertAcademicBeneficiaryRole($role);
                $uuid=(new UuidGenerator())->generate();
                $snapshot=['schema'=>SensitiveDiscountLegacyPendingOrigin::SCHEMA,'source_id'=>$id,'idpag'=>$payer,
                    'discount_type'=>$type,'gross'=>$amounts['gross'],'net'=>$amounts['net'],
                    'legacy_binding_sha256'=>SensitiveDiscountLegacyPendingOrigin::digest($row,$type,$amounts['gross'],$amounts['net']),
                    'payment_enabled'=>false,'fiscal_authorized'=>false];
                $op=['UUID_OPERATION'=>$uuid,'SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>(string)$id,
                    'PRODUCT_CODE'=>$row['CURS'],'PRODUCT_EDITION'=>$row['MES'],'STATUS'=>'PENDING_VALIDATION',
                    'GROSS_AMOUNT'=>$amounts['gross'],'NET_AMOUNT'=>$amounts['net'],'CURRENCY'=>'EUR',
                    'PRICE_SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR)];
                SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sif,$op,$payer);
                \Prisma\Sif\Database\CommercialOperationPartyDocumentCapacityGuard::assertParticipantFits($sif,(string)$row['DNI']);
                $operations->insert($sif,['uuid_operation'=>$uuid,'idempotency_key'=>$newKey,'operation_type'=>'ENROLLMENT',
                    'source_channel'=>'WEB','source_type'=>'INSCRIPCIO','source_id'=>(string)$id,'product_type'=>'CURS',
                    'product_code'=>$row['CURS'],'product_edition'=>$row['MES'],'classification'=>'PENDING_VALIDATION',
                    'classification_reason'=>'DOCUMENTARY_REVIEW_PENDING','status'=>'PENDING_VALIDATION','currency'=>'EUR',
                    'gross_amount'=>$amounts['gross'],'net_amount'=>$amounts['net'],
                    'discount_amount'=>DecimalAmount::format(DecimalAmount::cents($amounts['gross'])-DecimalAmount::cents($amounts['net'])),
                    'price_snapshot_json'=>$op['PRICE_SNAPSHOT_JSON'],'capacity_snapshot_json'=>null,
                    'tax_snapshot_json'=>json_encode(['schema'=>'UC020B_UNDETERMINED_TAX_V1','fiscal_authorized'=>false,'classification_pending'=>true],JSON_THROW_ON_ERROR),
                    'expires_at'=>null,'created_by'=>$actorId]);
                $parties->insertAcademicBeneficiary($sif,['uuid_operation'=>$uuid,'party_key'=>'INSCRIPCIO:'.$id,'party_role'=>$role,
                    'legacy_person_id'=>$id,'nif_cif'=>$row['DNI'],'nom_rao'=>trim((string)($row['NOM']??'').' '.(string)($row['COGNOMS']??'')),
                    'email'=>$row['CORREU']??null,'product_code'=>$row['CURS'],'product_edition'=>$row['MES'],
                    'line_amount'=>$amounts['net'],'snapshot_json'=>json_encode(['schema'=>'UC020B_LEGACY_BENEFICIARY_V1','source_id'=>$id],JSON_THROW_ON_ERROR)]);
            }else{
                SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sif,$op,$payer);
                $snapshot=json_decode((string)($op['PRICE_SNAPSHOT_JSON']??''),true);
                if(!is_array($snapshot)||($snapshot['source_id']??null)!==$id||($snapshot['idpag']??null)!==$payer
                    ||($op['NET_AMOUNT']??null)!==$amounts['net']||($op['GROSS_AMOUNT']??null)!==$amounts['gross']
                    ||($op['PRODUCT_CODE']??null)!==$row['CURS']||($op['PRODUCT_EDITION']??null)!==$row['MES'])
                    throw SifException::conflict('Documentary prepared operation changed.');
                if(($snapshot['schema']??null)===SensitiveDiscountLegacyPendingOrigin::SCHEMA)
                    SensitiveDiscountLegacyPendingOrigin::assertMatches($snapshot,$row,$type,$amounts['gross'],$amounts['net']);
                elseif(($snapshot['schema']??null)==='UC020B_WEB_PENDING_V1'){
                    $receipt=self::rows($web,'SELECT * FROM uc020b_pending_enrollment_request WHERE ID_INSC=? LIMIT 2 FOR SHARE',[$id]);
                    if(count($receipt)!==1)throw SifException::conflict('Documentary original enrollment receipt missing.');
                    SensitiveDiscountPendingReceiptIntegrity::assertMatches((string)($snapshot['request_sha256']??''),$row,$receipt[0],$amounts['gross'],$amounts['net']);
                }else throw SifException::conflict('Documentary operation source is unsupported.');
            }
            SensitiveDiscountCommitAcknowledgement::commit($sif,'Documentary case preparation commit uncertain.');
            $expected=$op;
            $registrar=new SensitiveDiscountCaseRegistrationService(new UuidGenerator(),[$type],['PENDING_VALIDATION'],$beneficiaryRoles,
                static fn($who,$locked,$subject,$kind)=>$who===$actorId&&($locked['UUID_OPERATION']??null)===$expected['UUID_OPERATION']
                    &&$subject==='INSCRIPCIO:'.$id&&$kind===$type,
                static fn()=>['configured'=>true,'rule_code'=>$rule['rule_code'],'rule_version'=>$rule['rule_version']]);
            $registrar->request($sif,$actorId,'UC020BSTAFF:'.$op['UUID_OPERATION'],$op['UUID_OPERATION'],'INSCRIPCIO:'.$id,$type,new \DateTimeImmutable('now',new \DateTimeZone('UTC')));
            SensitiveDiscountCommitAcknowledgement::commit($web,'Documentary WEB read release uncertain.');
        }catch(\Throwable $e){
            SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($sif);SensitiveDiscountCommitAcknowledgement::rollbackBestEffort($web);throw $e;
        }
        $cases=self::cases($sif,$id);
        if(count($cases)!==1)throw SifException::conflict('Documentary prepared case unavailable.');
        return self::result($sif,$actor,$id,$cases[0],$rolesByAction,$projectionPolicy,$this->verifiedStaff);
    }

    private static function cases(\PDO $sif,int $id):array
    {
        return self::rows($sif,"SELECT v.* FROM discount_validation v JOIN commercial_operation o ON o.UUID_OPERATION=v.UUID_OPERATION
            WHERE o.SOURCE_TYPE='INSCRIPCIO' AND o.SOURCE_CHANNEL='WEB' AND o.SOURCE_ID=?
            AND v.DISCOUNT_TYPE IN ('5','6','7','8') AND v.STATUS IN ('PENDING','APPROVED','REJECTED')
            AND JSON_UNQUOTE(JSON_EXTRACT(o.PRICE_SNAPSHOT_JSON,'$.schema')) IN ('UC020B_WEB_PENDING_V1','UC020B_LEGACY_PENDING_V1')
            AND JSON_UNQUOTE(JSON_EXTRACT(v.RULE_SNAPSHOT_JSON,'$.kind'))='SENSITIVE_DOCUMENTARY_PENDING' LIMIT 2",[(string)$id]);
    }
    private static function result(\PDO $sif,array $actor,int $id,array $case,array $roles,array $projection,
        ?DiscountSectionIntranetAcl $staffAcl):array
    {
        $access=new DiscountEvidenceCaseAccess($sif,$roles,$staffAcl);$allowed=[];
        $can=static fn($code)=>$access->allowed($actor['actor_id'],$case['UUID_VALIDATION'],$case['UUID_OPERATION'],$case['SUBJECT_PARTY_KEY'],$code,$actor['roles']);
        if($can('READ_EVIDENCE'))$allowed=['preview','download'];
        if($can('DECIDE_DISCOUNT'))$allowed=array_merge($allowed,['review-state','resolve','resolve-without-evidence']);
        $priceRoles=[];foreach($projection['grant_codes_by_action'] as $action=>$code)$priceRoles[$code]=$projection['roles_by_action'][$action]??[];
        $priceAccess=new DiscountEvidenceCaseAccess($sif,$priceRoles);
        foreach($projection['grant_codes_by_action'] as $action=>$code){
            if(($staffAcl!==null && $staffAcl->permitsPreparedProjection($actor['actor_id'],(string)$action))
                || ($staffAcl===null && $priceAccess->allowed($actor['actor_id'],$case['UUID_VALIDATION'],$case['UUID_OPERATION'],$case['SUBJECT_PARTY_KEY'],$code,$actor['roles'])))
                $allowed[]=$action;
        }
        if(in_array('reconcile-notification',$allowed,true))$allowed[]='payment-access';
        $required=array_merge($case['STATUS']==='PENDING'?['review-state']:[],['inspect','prepare','complete','reconcile','reconcile-notification']);
        if($case['STATUS']!=='REJECTED')$required[]='bind-approved-amount';
        return ['id_insc'=>$id,'uuid_validation'=>$case['UUID_VALIDATION'],'status'=>$case['STATUS'],
            'needs_case_access'=>array_diff($required,$allowed)!==[],'allowed_actions'=>$allowed];
    }
    private static function rows(\PDO $db,string $sql,array $parameters):array
    {
        $s=$db->prepare($sql);
        if($s===false||$s->execute($parameters)!==true)throw SifException::unavailable('Documentary preparation lookup unavailable.');
        $rows=$s->fetchAll(\PDO::FETCH_ASSOC);
        if(!is_array($rows)||!in_array($s->errorCode(),['00000','02000',null,''],true))throw SifException::unavailable('Documentary preparation lookup unavailable.');
        return $rows;
    }
}
