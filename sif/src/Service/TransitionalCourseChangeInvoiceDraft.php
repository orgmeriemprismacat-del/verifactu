<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** UC071 adapter for the existing UC004 full-obligation fiscal issuer.
 * The reviewed course and cumulative expenses are distinct commercial facts.
 * No tax classification, payment, invoice ID or economic owner is inferred.
 * Ordinary UC004 requests keep their original builder and release gate. */
final class TransitionalCourseChangeInvoiceDraft
{
    private static function check(bool $ok):void
    {
        if (!$ok) throw SifException::conflict('UC071 staged fiscal scope requires reconciliation');
    }

    private static function rows(PDO $db,string $sql,array $args=[]):array
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function scalar(PDO $db,string $sql,array $args=[]):mixed
    {
        $q=$db->prepare($sql);
        self::check($q!==false&&$q->execute($args));
        return $q->fetchColumn();
    }

    /** Non-staged ordinary purchases retain their existing route.
     * An incomplete/ambiguous stage must not be billed as an ordinary course. */
    public static function find(PDO $web,int $dest):?array
    {
        self::check($dest>0&&$dest<=2147483647&&!$web->inTransaction()
            &&getenv('SIF_ENV')==='development'&&self::scalar($web,'SELECT DATABASE()')==='web_dev');
        $enabled=getenv('SIF_TRANSITIONAL_COURSE_CHANGE_2007_DEV')==='1';
        $tables=(int)self::scalar($web,"SELECT COUNT(*) FROM information_schema.tables
            WHERE table_schema=DATABASE() AND table_name IN
            ('intra_course_change_2007','intra_course_change_request_2007')");
        if ($tables!==2&&!$enabled) return null;
        self::check($tables===2);
        $jobs=self::rows($web,"SELECT * FROM intra_course_change_2007 WHERE target_id=? AND phase<>'COMPLETE' LIMIT 2",[$dest]);
        if ($jobs===[]) return null;
        self::check($enabled&&count($jobs)===1);
        $job=$jobs[0];$origin=(int)$job['source_id'];
        $requests=self::rows($web,'SELECT * FROM intra_course_change_request_2007 WHERE source_id=? LIMIT 2',[$origin]);
        self::check(count($requests)===1);
        $identity=[];
        foreach ([$origin,$dest] as $i) {
            $r=self::rows($web,'SELECT ID,IDPAG,DNI,ANY,MES,CURS,TIPUS_INSC, `INSC CURS` AS state,
                A_PAGAR,PAGAMENT,FACTURA_RELACIONADA,DATA_BAIXA FROM inscripcions WHERE ID=? LIMIT 2',[$i]);
            self::check(count($r)===1&&self::rows($web,'SELECT ID FROM inscripcions WHERE IDPAG=? LIMIT 2',[$r[0]['IDPAG']])
                ===[['ID'=>$r[0]['ID']]]);
            $identity[$i]=$r[0];
        }
        return self::stage($job,$requests[0],$identity[$origin],$identity[$dest]);
    }

    /** Pure binding of the exact immutable WEB intent, reservation and rows.
     * The fiscal actor need not be the original academic operator. */
    public static function stage(array $job,array $request,array $o,array $d):array
    {
        $origin=(int)($o['ID']??0);$destination=(int)($d['ID']??0);
        $old=(int)($o['IDPAG']??0);$new=(int)($d['IDPAG']??0);
        self::check($origin>0&&$destination>0&&$origin!==$destination&&$old>0&&$new>0&&$old!==$new
            &&($job['phase']??null)==='PAID_DESTINATION_STAGED'&&(int)$job['source_id']===$origin
            &&(int)$job['target_id']===$destination&&(int)$job['old_idpag']===$old&&(int)$job['new_idpag']===$new
            &&($job['actor']??null)===($request['actor']??null)&&(int)($request['source_idpag']??0)===$old
            &&is_string($request['actor']??null)&&is_string($request['operation_key']??null)
            &&is_string($o['DNI']??null)&&trim($o['DNI'])!==''&&$o['DNI']===($d['DNI']??null)
            &&($o['TIPUS_INSC']??null)==='I'&&($d['TIPUS_INSC']??null)==='I'
            &&in_array($o['state']??null,['0','1'],true)&&($d['state']??null)==='0'
            &&array_key_exists('DATA_BAIXA',$o)&&$o['DATA_BAIXA']===null
            &&array_key_exists('DATA_BAIXA',$d)&&$d['DATA_BAIXA']===null
            &&array_key_exists('FACTURA_RELACIONADA',$d)&&in_array((string)$d['FACTURA_RELACIONADA'],['','0'],true));
        $intent=TransitionalCourseChangeEvidenceContext::intent($request,$origin,$request['operation_key'],$request['actor']);
        $m=$intent['amounts'];$t=$intent['input']['target'];$draft=$intent['input']['draft'];
        // The authoritative course-change request records the amount before
        // the operator's manual adjustment. Reconcile it independently of
        // carried/incremental management fees; never price these as tuition.
        $reviewed=$draft['expected'][0]??null;$adjustment=$m['adjustment']??null;
        $why=$draft['why']??null;
        self::check(is_int($reviewed)&&$reviewed>0&&$reviewed<=9999999999
            &&is_int($adjustment)&&$adjustment===$reviewed-$m['price']
            &&is_string($why)&&($adjustment===0||trim($why)!==''));
        $prepared=json_decode((string)($job['paid_preparation']??''),true,16,JSON_THROW_ON_ERROR);
        $s=$prepared['scope']??null;
        $proof=json_decode((string)($job['paid_stage']??''),true,16,JSON_THROW_ON_ERROR);
        self::check(is_array($prepared)&&count($prepared)===2&&($prepared['reserved_idpag']??null)===$new
            &&is_array($s)&&is_array($proof)&&($s['origin']??null)===$origin
            &&($s['operation_key']??null)===$request['operation_key']&&($s['actor']??null)===$request['actor']
            &&($s['source_idpag']??null)===$old&&($s['requires_invoice_scope']??null)===true
            &&($s['paid_cents']??null)===$m['paid']
            &&($s['source_price_cents']??null)===$intent['input']['draft']['expected'][2]
            &&($s['destination_price_cents']??null)===$m['price']+$m['fee']
            &&[$t['year'],$t['month'],$t['course']]===($s['target_edition']??null)
            &&[(int)$o['ANY'],(string)$o['MES'],(string)$o['CURS']]===($s['source_edition']??null)
            &&[(int)$d['ANY'],(string)$d['MES'],(string)$d['CURS']]===($s['target_edition']??null)
            &&ManualLinkedSettlementPolicy::cents($o['A_PAGAR']??null)===$s['source_price_cents']
            &&ManualLinkedSettlementPolicy::cents($o['PAGAMENT']??null)===$m['paid']
            &&ManualLinkedSettlementPolicy::cents($d['A_PAGAR']??null)===$m['price']+$m['fee']
            &&ManualLinkedSettlementPolicy::cents($d['PAGAMENT']??null)===0);
        $mode=$s['fiscal_plan']??null;
        self::check(!array_key_exists('source_unfunded_invoices',$s)||TransitionalCourseChangeFiscalResolution::isPartialMixed($s));
        if ($m['paid']===0) {
            self::check(($s['schema']??null)==='UNPAID_FISCAL_COURSE_CHANGE_PREPARATION_V1'
                &&in_array($mode,['MANUAL_UNPAID_NEW','MANUAL_UNPAID_REPLACEMENT','MANUAL_UNPAID_MULTI_REPLACEMENT'],true)
                &&($mode==='MANUAL_UNPAID_NEW'?(TransitionalCourseChangeFiscalResolution::unpaidOriginalList($s)===[]&&$m['fee']>0
                    &&array_key_exists('FACTURA_RELACIONADA',$o)&&in_array((string)$o['FACTURA_RELACIONADA'],['','0'],true)):
                    TransitionalCourseChangeFiscalResolution::unpaidOriginalList($s)!==[]));
        } else {
            self::check(($s['schema']??null)==='PAID_COURSE_CHANGE_PREPARATION_V1'&&in_array($mode,
                ['MANUAL_REPLACEMENT',TransitionalCourseChangeFiscalResolution::PARTIAL_MULTI_MODE,TransitionalCourseChangeFiscalResolution::PARTIAL_MIXED_MODE],true));
            if(TransitionalCourseChangeFiscalResolution::isPartialMulti($s)){
                self::check(TransitionalCourseChangeFiscalResolution::partialMultiAmounts($m)
                    &&(!TransitionalCourseChangeFiscalResolution::isPartialMixed($s)||$m['paid']<$s['source_price_cents']));
                TransitionalCourseChangeFiscalResolution::partialMultiOriginals($s);
            }
        }
        $prior=$m['fee_prior']??0;$increment=$m['fee_increment']??0;
        self::check(is_int($prior)&&is_int($increment)&&$prior>=0&&$increment>=0&&$prior+$increment===$m['fee']
            &&$prior<$s['source_price_cents']
            &&($m['fee']===0?(!array_key_exists('fee_prior_cents',$s)&&!array_key_exists('fee_increment_cents',$s)):
                (($s['fee_prior_cents']??null)===$prior&&($s['fee_increment_cents']??null)===$increment)));
        $stageHash=TransitionalCourseChangeEventBinding::digest($proof);
        TransitionalCourseChangeAcademicClosure::assertStageProofScope($s,$job,$destination,$new,$stageHash);
        return ['origin'=>$origin,'destination'=>$destination,'source_idpag'=>$old,'destination_idpag'=>$new,
            'scope'=>$s,'input_hash'=>$request['input_hash'],'stage_sha256'=>$stageHash,
            'course_cents'=>$m['price'],'reviewed_target_cents'=>$reviewed,'price_adjustment_cents'=>$adjustment,
            'adjustment_reason_sha256'=>$adjustment===0?null:hash('sha256',$why),
            'fee_prior_cents'=>$prior,'fee_increment_cents'=>$increment,
            'total_cents'=>$m['price']+$m['fee'],'paid_cents'=>$m['paid']];
    }

    /** Apply ONLY the previously reviewed commercial adjustment to a
     * verified standard/AP course tariff. No pricing rule is invented:
     * reductions below the original net are an explicit separate discount;
     * increases consume the original discount, never exceed the gross.
     * The unmodified original tariff remains part of the fiscal snapshot. */
    public static function adjustedPrice(array $base,array $stage):array
    {
        $gross=ManualLinkedSettlementPolicy::cents($base['gross']??null);
        $discount=ManualLinkedSettlementPolicy::cents($base['discount']??null);
        $net=$gross-$discount;$actual=$stage['course_cents']??null;
        $adjustment=$stage['price_adjustment_cents']??null;
        $reason=$stage['adjustment_reason_sha256']??null;
        self::check($gross>0&&$discount>=0&&$net>0
            &&($stage['reviewed_target_cents']??null)===$net
            &&is_int($actual)&&$actual>0&&$actual<=$gross
            &&is_int($adjustment)&&$adjustment===$net-$actual
            &&($adjustment===0?$reason===null:(is_string($reason)&&preg_match('/^[a-f0-9]{64}$/D',$reason)===1)));
        if ($adjustment===0) return $base;
        $source=$base['source']??null;
        self::check(in_array($source,['WEB_EXPLICIT_ORDINARY_NO_DISCOUNT','LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'],true)
            &&is_array($base['components']??null)
            &&($source==='LEGACY_AP_TARIFF_AT_ENROLLMENT_V1'
                ?($discount>0&&count($base['components'])===1
                    &&($base['components'][0]['origin']??null)==='ALUMNE_PRISMA'
                    &&ManualLinkedSettlementPolicy::cents($base['components'][0]['amount']??null)===$discount)
                :($discount===0&&$base['components']===[])));
        $finalDiscount=$gross-$actual;$parts=[];
        $ap=min($discount,$finalDiscount);
        if ($ap>0) $parts[]=['origin'=>'ALUMNE_PRISMA','amount'=>ManualLinkedSettlementPolicy::money($ap),
            'text'=>$ap===$discount?'Descompte Alumne PrisMa':'Descompte Alumne PrisMa ajustat'];
        if ($finalDiscount>$ap) $parts[]=['origin'=>'DESCOMPTE','amount'=>ManualLinkedSettlementPolicy::money($finalDiscount-$ap),
            'text'=>'Ajust comercial canvi de curs'];
        return ['gross'=>$base['gross'],'discount'=>ManualLinkedSettlementPolicy::money($finalDiscount),
            'components'=>$parts,'source'=>'UC071_REVIEWED_COURSE_PRICE_ADJUSTMENT_V1',
            'source_snapshot'=>['original'=>$base,'reviewed_target_cents'=>$net,
                'final_course_cents'=>$actual,'adjustment_cents'=>$adjustment,'reason_sha256'=>$reason]];
    }

    /** Under the original command, CUR010 and UC071 named locks. No SQL
     * mutation or ownership claim in this adapter. Each owner releases only
     * the locks it acquired, even on a lost ACK. */
    public static function withOwnerLocks(PDO $sif,PDO $web,array $stage,callable $run):mixed
    {
        $o=$stage['origin'];$d=$stage['destination'];
        $held=[];
        $take=static function(PDO $db,string $name)use(&$held):void {
            self::check(self::scalar($db,'SELECT IS_USED_LOCK(?)',[$name])===null);
            // Record an uncertain response for cleanup; never borrow a lock.
            $held[]=[$db,$name];
            $result=self::scalar($db,'SELECT GET_LOCK(?,0)',[$name]);
            if (in_array($result,[0,'0'],true)) array_pop($held);
            self::check((string)$result==='1');
        };
        try {
            $take($web,'intra-cc-command-2007:'.$o);
            return CourseCancellationIngressFence::withStagedCourseChange($sif,$web,$o,$d,
                static function(array $editionScope)use($sif,$web,$stage,$o,$d,$run,$take,&$held):mixed {
                    try {
                        foreach(TransitionalCourseChangeOwner::lockPlan($o,$d) as [$side,$name]) {
                            $db=$side==='sif'?$sif:$web;
                            $take($db,$name);
                        }
                        self::check(self::find($web,$d)===$stage);
                        $validate=static function()use($sif,$web,$stage,$editionScope,$o,$d,&$held):void {
                            self::check(self::find($web,$d)===$stage);
                            foreach($held as [$db,$name]) self::check((string)self::scalar($db,
                                'SELECT COALESCE(IS_USED_LOCK(?)=CONNECTION_ID(),0)',[$name])==='1');
                            CourseCancellationIngressFence::assertStagedCourseChangeApproval($sif,$editionScope,
                                $stage['scope']+['baseline'=>[$o=>['idpag'=>$stage['source_idpag']],
                                    $d=>['idpag'=>$stage['destination_idpag']]]],$o,$d);
                        };
                        $validate();
                        return $run($validate);
                    } finally {
                        // The command lock is the first entry. Unwind
                        // ALL later entries, including a GET_LOCK whose ACK
                        // was lost before the next statement could execute.
                        // Release native locks before the outer edition fence.
                        while(count($held)>1) {
                            [$db,$name]=array_pop($held);
                            self::release($db,$name);
                        }
                    }
                });
        } finally {
            foreach(array_reverse($held) as [$db,$name]) self::release($db,$name);
        }
    }

    private static function release(PDO $db,string $name):void
    {
        try {
            if ((string)self::scalar($db,'SELECT RELEASE_LOCK(?)',[$name])!=='1')
                error_log('UC071 fiscal lock release uncertain');
        } catch (\Throwable) {error_log('UC071 fiscal lock release uncertain');}
    }

    /** Compose from the existing verified course-only contract. Its gross
     * and discount components remain unchanged; fees are appended separately.
     * This UC004 owner supports the existing homogeneous E1 invoice family.
     * A fee is NEVER classified by analogy: only an explicit authorised
     * fiscal policy from server configuration is accepted. Missing or other
     * VAT regimes are REVIEW, not implicitly exempt. */
    public static function compose(array $scope,array $contract,array $billing,array $choice,string $actor,
        array $stage,array $source,?array $feeClassification):array
    {
        $fee=$stage['fee_prior_cents']+$stage['fee_increment_cents'];$course=$stage['course_cents'];
        self::check(($scope['kind']??null)==='CURS'&&($scope['member_ids']??null)===[$stage['destination']]
            &&($scope['idpag']??null)===$stage['destination_idpag']&&($scope['paid']??null)==='0.00'
            &&ManualLinkedSettlementPolicy::cents($scope['net']??null)===$stage['total_cents']
            &&$course>0&&$fee>=0&&$course+$fee===$stage['total_cents']
            &&array_key_exists('original_invoice',$source)&&array_key_exists('billing_nif',$source)
            &&is_bool($source['rectification_ready']??null));
        if ($source['original_invoice']!==null) {
            self::check(is_string($billing['nif']??null)&&is_string($source['billing_nif'])
                &&strtoupper(trim($billing['nif']))===strtoupper(trim($source['billing_nif'])));
        }
        $gross=ManualLinkedSettlementPolicy::cents($contract['price']['gross']??null);
        $discount=ManualLinkedSettlementPolicy::cents($contract['price']['discount']??null);
        self::check($gross-$discount===$course);
        $scope['net']=ManualLinkedSettlementPolicy::money($course);
        $input=ManualWorkspaceUc004Command::buildInput($scope,$contract,$billing,$choice,$actor);
        $ref=null;
        if ($fee>0) {
            $ref=self::feeApproval($feeClassification);
            $money=ManualLinkedSettlementPolicy::money($fee);
            $input['lines'][]=['concept'=>'Despeses de gestió acumulades','quantity'=>'1.00',
                'unit_price'=>$money,'base'=>$money,'import_base'=>$money,'discount_amount'=>'0.00',
                'taxable_base'=>$money,'total'=>$money,'iva_regim'=>'EXEMPT','iva_pct'=>'0.00',
                'iva_import'=>'0.00','exemption_reason'=>'E1'];
            foreach (['import_base','taxable_base','total'] as $field)
                $input['totals'][$field]=ManualLinkedSettlementPolicy::money(
                    ManualLinkedSettlementPolicy::cents($input['totals'][$field])+$fee);
        }
        // Keep UC004's existing idempotency key and unique ORIGIN claim.
        // Bind the exact original stage and fiscal proof into UC069's digest.
        $input['uc004_context']['uc071_course_change']=[
            'stage_sha256'=>TransitionalCourseChangeEventBinding::digest($stage),
            'source_fiscal_sha256'=>TransitionalCourseChangeEventBinding::digest($source),
            'fee_classification_ref'=>$ref,'course_cents'=>$course,
            'reviewed_target_cents'=>$stage['reviewed_target_cents'],
            'price_adjustment_cents'=>$stage['price_adjustment_cents'],
            'adjustment_reason_sha256'=>$stage['adjustment_reason_sha256'],
            'fee_prior_cents'=>$stage['fee_prior_cents'],'fee_increment_cents'=>$stage['fee_increment_cents']];
        return $input;
    }

    private static function feeApproval(?array $p):string
    {
        if (!is_array($p)||($p['schema']??null)!=='UC071_FEE_FISCAL_CLASSIFICATION_V1'
            ||($p['iva_regim']??null)!=='EXEMPT'||($p['exemption_reason']??null)!=='E1'
            ||($p['iva_pct']??null)!=='0.00'||!is_string($p['approval_ref']??null)
            ||trim($p['approval_ref'])!==$p['approval_ref']||$p['approval_ref']===''
            ||strlen($p['approval_ref'])>160||preg_match('/[\x00-\x1f\x7f]/',$p['approval_ref']))
            throw SifException::conflict('UC071 management fee requires approved fiscal classification');
        return $p['approval_ref'];
    }
}
