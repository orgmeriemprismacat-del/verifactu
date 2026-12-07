<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PrismaStudentDiscountPolicy;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;

/** Six concrete backend hooks; only canonical SIF/WEB records determine the price. */
final class SensitiveDiscountProjectionBackend
{
    public function __construct(private \PDO $web){}
    public function hooks():array
    {
        return [
            // Factory additionally checks signed actor, current action role
            // and revocable case grant. No staff permission is assigned here.
            'authorize_case'=>fn(string $actor,array $case,array $op,array $context=[]):bool=>
                preg_match('/^[A-Za-z0-9@._:-]{1,100}$/D',$actor)===1&&$this->caseBound($case,$op),
            'no_economic_effects'=>function(\PDO $sif,array $case,array $op):bool{
                $full=$this->operation($sif,$op);$row=$this->enrollment($sif,$case,$full);
                SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sif,$full,(int)$row['IDPAG']);return true;
            },
            'resolve_quote'=>$this->quote(...),
            'verify_fresh_quote'=>function(\PDO $sif,array $case,array $op,array $proposal):bool{
                $fresh=$this->proposal($sif,$case,$op);
                if(array_keys($fresh)!==array_keys($proposal))return false;
                foreach($fresh as $key=>$value)if($proposal[$key]!==$value)return false;
                return true;
            },
            'payment_fence'=>function(\PDO $sif,\PDO $web,array $case,array $op):bool{
                if($web!==$this->web||!$sif->inTransaction()||$web->inTransaction())return false;
                // Each projector takes FLOW before OPERATION; central bank,
                // invoice, payment and fund writers honor the same fence.
                $id=SensitiveDiscountPaymentFence::lockProjection($sif,(string)$op['UUID_OPERATION']);
                $full=$this->operation($sif,$op);$row=$this->enrollment($sif,$case,$full);
                if($id!==(int)$row['ID'])return false;
                SensitiveDiscountEconomicEffectGuard::assertNoSifEffects($sif,$full,(int)$row['IDPAG']);return true;
            },
            'resolve_fresh_proposal'=>$this->proposal(...),
            'notification'=>['template_code'=>SensitiveDiscountNoticeDeliverySource::TEMPLATE_CODE,
                'template_version'=>SensitiveDiscountNoticeDeliverySource::TEMPLATE_VERSION,
                'approve_template'=>static fn(string $code,string $version,array $case):bool=>
                    in_array($code,[SensitiveDiscountNoticeDeliverySource::TEMPLATE_CODE,'COURSE_PRICE_UPDATED_SECRETARIA'],true)
                    &&$version===SensitiveDiscountNoticeDeliverySource::TEMPLATE_VERSION
                    &&in_array($case['STATUS']??null,['APPROVED','REJECTED'],true)
                    &&in_array((string)($case['DISCOUNT_TYPE']??''),['5','6','7','8'],true)
                    &&trim((string)($case['VALIDATED_BY']??''))!==''&&!empty($case['VALIDATED_AT'])],
        ];
    }

    public function quote(\PDO $sif,array $case,array $op,array $supplied=[]):array
    {
        $full=$this->operation($sif,$op);$row=$this->enrollment($sif,$case,$full);
        foreach(['ID','IDPAG','TIPUS_DESC','VALID_DESC','A_PAGAR','PAGAMENT','CURS','MES'] as $key){
            if(array_key_exists($key,$supplied)&&(string)$supplied[$key]!==(string)$row[$key])throw SifException::conflict('UC020b quote enrollment changed.');
        }
        $at=$this->one($this->web,'SELECT CURRENT_TIMESTAMP AS quote_at',[])['quote_at']??null;
        if(!is_string($at)||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D',$at))throw SifException::unavailable('UC020b catalogue clock unavailable.');
        $course=$this->one($this->web,'SELECT ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2',[$row['ANY'],$row['MES'],$row['CURS']]);
        $rawPriceId=$course['ID_PREU']??null;
        $priceId=(is_int($rawPriceId)||is_string($rawPriceId))?filter_var($rawPriceId,FILTER_VALIDATE_INT):false;
        if(!is_int($priceId)||$priceId<1||$priceId>2147483647||trim((string)($course['HORES']??''))==='')throw SifException::conflict('UC020b catalogue course missing.');
        $base=$this->one($this->web,'SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=? AND (DATAF IS NULL OR DATAF>=?) LIMIT 2',[$priceId,$at,$at]);
        $gross=self::money($base['IMPORT']??null);
        $document=$this->tariff($priceId,(int)$case['DISCOUNT_TYPE'],$row,$course,$at);
        $original=self::money($full['NET_AMOUNT']??null);
        if($gross!==self::money($full['GROSS_AMOUNT']??null)||$document!==$original||$document<=0||$gross<=$document)throw SifException::conflict('UC020b frozen tariff differs from the authoritative catalogue.');
        $ap=null;$evidence=null;
        if($case['STATUS']==='REJECTED'){
            $history=(new LegacyPrismaStudentHistoryRepository())->findByDocument($this->web,(string)$row['DNI'],(int)$row['ID'],$at);
            $eligibility=(new PrismaStudentDiscountPolicy())->evaluate($history);
            if($eligibility['eligible']===true){$ap=$this->tariff($priceId,1,$row,$course,$at);$evidence=$eligibility['evidence'];}
        }
        $offer=$case['STATUS']==='APPROVED'?'SENSITIVE':($ap!==null?'AP':'ORDINARY');
        $net=$case['STATUS']==='APPROVED'?$document:($ap??$gross);
        if($net<=0||$net>$gross||($offer==='AP'&&$net===$gross))throw SifException::conflict('UC020b reviewed tariff invalid.');
        $pending=(string)$row['VALID_DESC']==='0'&&(string)$row['TIPUS_DESC']===(string)$case['DISCOUNT_TYPE']&&self::money($row['A_PAGAR'])===$original;
        $applied=(string)$row['VALID_DESC']===($case['STATUS']==='APPROVED'?'1':'2')
            &&(string)$row['TIPUS_DESC']===(string)($case['STATUS']==='APPROVED'?$case['DISCOUNT_TYPE']:($ap!==null?1:0))&&self::money($row['A_PAGAR'])===$net;
        if(!$pending&&!$applied)throw SifException::conflict('UC020b current WEB state differs from reviewed quote.');
        $revision='UC020B2:'.hash('sha256',json_encode([$row['ID'],$row['ANY'],$row['CURS'],$row['MES'],
            $priceId,(string)$course['HORES'],$gross,$document,$net,$offer,$evidence,$case['RULE_VERSION']],JSON_THROW_ON_ERROR));
        return ['confirmed'=>true,'discount'=>DecimalAmount::format($gross-$net),'gross'=>DecimalAmount::format($gross),
            'net'=>DecimalAmount::format($net),'offer_type'=>$offer,'outcome'=>$case['STATUS'],'revision'=>$revision,'rule_version'=>$case['RULE_VERSION']];
    }

    public function proposal(\PDO $sif,array $case,array $op):array
    {
        $quote=$this->quote($sif,$case,$op);
        $review=$this->one($sif,"SELECT * FROM discount_evidence_work WHERE UUID_VALIDATION=? AND WORK_KIND='REVIEW' LIMIT 2".($sif->inTransaction()?' FOR UPDATE':''),[$case['UUID_VALIDATION']]);
        if(!in_array($review['STATUS']??null,['PENDING_PROJECTION','DONE'],true))throw SifException::conflict('UC020b quote has no durable review.');
        return SensitiveDiscountProjectionPreflight::proposalFromQuote($case,$op,$review,$quote);
    }

    private function enrollment(\PDO $sif,array $case,array $op):array
    {
        if(!$this->caseBound($case,$op))throw SifException::conflict('UC020b commercial case binding changed.');
        $row=$this->one($this->web,'SELECT * FROM inscripcions WHERE ID=? LIMIT 2',[(int)$op['SOURCE_ID']]);
        $payer=SensitiveDiscountEconomicEffectGuard::assertUnpaidWebRow($row);
        SensitiveDiscountEconomicEffectGuard::assertNoLegacyInvoice($row['FACTURA_RELACIONADA']??null);
        if($payer<1||(string)$row['ID']!==(string)$op['SOURCE_ID']||(string)$row['CURS']!==(string)$op['PRODUCT_CODE']||(string)$row['MES']!==(string)$op['PRODUCT_EDITION']
            ||!in_array((string)($row['INSC CURS']??''),['0','1'],true)||(string)($row['GENERAT']??'')!=='0'){
            throw SifException::conflict('UC020b enrollment is not an unpaid unfiscalized course.');
        }
        try{$source=json_decode((string)($op['PRICE_SNAPSHOT_JSON']??''),true,32,JSON_THROW_ON_ERROR);}catch(\JsonException){$source=null;}
        if(!is_array($source)||!in_array($source['schema']??null,['UC020B_WEB_PENDING_V1',SensitiveDiscountLegacyPendingOrigin::SCHEMA],true)||($source['source_id']??null)!==(int)$row['ID']||($source['idpag']??null)!==$payer
            ||($source['gross']??null)!==(string)$op['GROSS_AMOUNT']||($source['net']??null)!==(string)$op['NET_AMOUNT']){
            throw SifException::conflict('UC020b original pending price or payer changed.');
        }
        if(($source['schema']??null)===SensitiveDiscountLegacyPendingOrigin::SCHEMA){
            SensitiveDiscountLegacyPendingOrigin::assertMatches($source,$row,(string)$case['DISCOUNT_TYPE'],$op['GROSS_AMOUNT'],$op['NET_AMOUNT']);
        }else{
            $receipt=$this->one($this->web,'SELECT * FROM uc020b_pending_enrollment_request WHERE ID_INSC=? LIMIT 2',[(int)$row['ID']]);
            $original=$row;$original['TIPUS_DESC']=$case['DISCOUNT_TYPE'];
            SensitiveDiscountPendingReceiptIntegrity::assertMatches((string)($source['request_sha256']??''),$original,$receipt,$op['GROSS_AMOUNT'],$op['NET_AMOUNT']);
        }
        $party=$this->one($sif,'SELECT * FROM commercial_operation_party WHERE UUID_OPERATION=? AND PARTY_KEY=? LIMIT 2'.($sif->inTransaction()?' FOR UPDATE':''),[$op['UUID_OPERATION'],$case['SUBJECT_PARTY_KEY']]);
        if(strtoupper(trim((string)($party['NIF_CIF']??'')))!==strtoupper(trim((string)$row['DNI'])))throw SifException::conflict('UC020b reviewed participant changed.');
        return $row;
    }
    private function operation(\PDO $sif,array $op):array
    {
        $full=$this->one($sif,'SELECT * FROM commercial_operation WHERE UUID_OPERATION=?'.($sif->inTransaction()?' FOR UPDATE':''),[$op['UUID_OPERATION']??'']);
        if((!is_int($full['SOURCE_ID']??null)&&!is_string($full['SOURCE_ID']??null))
            ||!preg_match('/^[1-9][0-9]{0,9}$/D',(string)$full['SOURCE_ID'])||(int)$full['SOURCE_ID']>2147483647)throw SifException::conflict('UC020b source ID is invalid.');
        foreach(['UUID_OPERATION','SOURCE_TYPE','SOURCE_ID','PRODUCT_CODE','PRODUCT_EDITION','CURRENCY','GROSS_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT'] as $key){
            if(!array_key_exists($key,$op)||($full[$key]??null)!==$op[$key])throw SifException::conflict('UC020b commercial source changed.');
        }
        if(($full['STATUS']??null)!=='PENDING_VALIDATION'||($full['CURRENCY']??null)!=='EUR'||!empty($full['UUID_FACTURA'])||!empty($full['UUID_PAYMENT'])||!empty($full['UUID_INTENT']))throw SifException::conflict('UC020b commercial source has economic effects.');
        return $full;
    }
    private function caseBound(array $case,array $op):bool
    {
        $rule=json_decode((string)($case['RULE_SNAPSHOT_JSON']??''),true);
        return ($op['SOURCE_TYPE']??null)==='INSCRIPCIO'&&($case['UUID_OPERATION']??null)===($op['UUID_OPERATION']??null)
            &&in_array($case['STATUS']??null,['APPROVED','REJECTED'],true)&&in_array((string)($case['DISCOUNT_TYPE']??''),['5','6','7','8'],true)
            &&trim((string)($case['VALIDATED_BY']??''))!==''&&!empty($case['VALIDATED_AT'])
            &&is_array($rule)&&($rule['kind']??null)==='SENSITIVE_DOCUMENTARY_PENDING'&&($rule['discount_type']??null)===(string)$case['DISCOUNT_TYPE']
            &&($rule['rule_version']??null)===($case['RULE_VERSION']??null)&&($rule['price_applied']??null)==='NO';
    }
    /** Canonical existing tariff only; preparing a case never reprices WEB. */
    public function pendingAmounts(array $row):array
    {
        $at=$this->one($this->web,'SELECT CURRENT_TIMESTAMP AS quote_at',[])['quote_at']??null;
        if(!is_string($at))throw SifException::unavailable('UC020b catalogue clock unavailable.');
        $course=$this->one($this->web,'SELECT ID_PREU,HORES FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2',[$row['ANY'],$row['MES'],$row['CURS']]);
        $price=filter_var($course['ID_PREU']??null,FILTER_VALIDATE_INT);
        if((!is_string($course['ID_PREU']??null)&&!is_int($course['ID_PREU']??null))
            ||!is_int($price)||$price<1)throw SifException::conflict('UC020b historical course price unavailable.');
        $base=$this->one($this->web,'SELECT IMPORT FROM preu WHERE ID=? AND DATAI<=? AND (DATAF IS NULL OR DATAF>=?) LIMIT 2',[$price,$at,$at]);
        $gross=self::money($base['IMPORT']??null);$net=$this->tariff($price,(int)$row['TIPUS_DESC'],$row,$course,$at);
        if($gross<=$net||$net<=0||$net!==self::money($row['A_PAGAR']??null))throw SifException::conflict('UC020b historical price requires explicit reconciliation.');
        return ['gross'=>DecimalAmount::format($gross),'net'=>DecimalAmount::format($net)];
    }

    private function tariff(int $price,int $type,array $row,array $course,string $at):int
    {
        $result=$this->one($this->web,"SELECT PREU FROM descomptes WHERE ID_PREU=? AND TIPUS=? AND DATAI<=? AND (DATAF IS NULL OR DATAF>=?) AND (CURS='TOTS' OR CURS=? OR CURS=?) AND (MES='TOTS' OR MES=?) LIMIT 2",[$price,$type,$at,$at,$row['CURS'],$course['HORES'],$row['MES']]);
        return self::money($result['PREU']??null);
    }
    private static function money(mixed $amount):int
    {
        if(!is_string($amount)&&!is_int($amount))throw SifException::conflict('UC020b catalogue money is not exact.');
        try{return DecimalAmount::cents($amount);}catch(\InvalidArgumentException){throw SifException::conflict('UC020b catalogue money is not exact.');}
    }
    private function one(\PDO $db,string $sql,array $args):array
    {
        try{
            $stmt=$db->prepare($sql);
            if($stmt===false||$stmt->execute($args)!==true)throw SifException::unavailable('UC020b canonical source lookup unavailable.');
            $rows=$stmt->fetchAll(\PDO::FETCH_ASSOC);
            if(!is_array($rows)||!in_array($stmt->errorCode(),['00000','02000'],true))throw SifException::unavailable('UC020b canonical source lookup unavailable.');
            if(count($rows)!==1)throw SifException::conflict('UC020b canonical source missing or ambiguous.');
            return $rows[0];
        }catch(\PDOException){throw SifException::unavailable('UC020b canonical source lookup unavailable.');}
    }
}
