<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\CourseChangeRepository;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Private UC071 producer. The original, independently authorized approval
 * supplies exact UC074 cases and frozen F1 payloads, never a browser preview.
 * Native issuers commit independently; PREPARED/READY are durable checkpoints.
 * Do not turn fiscal issuance into payment registration or a second ledger.
 */
final class TransitionalCourseChangeFiscalProducer
{
    public const SCHEMA='UC071_FISCAL_ISSUE_PLAN_V1';
    public const RESERVE_SCHEMA='UC071_FISCAL_ISSUE_PLAN_V2';
    public const UNFUNDED_SCHEMA='UC071_FISCAL_ISSUE_PLAN_V3';
    public const FEE_SCHEMA='UC071_FISCAL_ISSUE_PLAN_V4';
    public const FEE_UNFUNDED_SCHEMA='UC071_FISCAL_ISSUE_PLAN_V5';

    public static function isFeeSchema(mixed $schema):bool
    {return in_array($schema,[self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true);}
    private const RESOURCE='UC071_FISCAL_PRODUCER';
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: UC071 fiscal producer approval or checkpoint differs');}
    private static function sha(array $a):string
    {return TransitionalCourseChangeEventBinding::digest($a);}
    private static function uuid(mixed $v):bool
    {return CourseReceiptOwnershipJournal::uuid($v);}
    private static function cents(mixed $v):int
    {return DecimalAmount::cents($v);}
    private static function key(array $a,string $slot):string
    {return 'UC071|F1|'.hash('sha256',$a['operation_key'].'|'.$slot);}
    private static function correlation(array $a):string
    {return 'UC071|FISCAL|'.hash('sha256',$a['operation_key']);}
    private static function holder(mixed $nif):string
    {return strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)$nif)));}

    /** New independently signed scope for every reserved receipt fragment.
     * A source invoice with no transferred lot can be corrected without
     * inventing a corresponding destination lot. V1 remains unchanged. */
    public static function reserveScope(array $a,array $p):array
    {
        if (($p['schema']??null)===self::SCHEMA) {
            self::need(!array_key_exists('reserve_by_lot',$p)&&!array_key_exists('unfunded_originals',$p));
            return [];
        }
        $map=$p['reserve_by_lot']??null;$reserve=$a['reserve_parts']??null;
        self::need(in_array($p['schema']??null,[self::RESERVE_SCHEMA,self::UNFUNDED_SCHEMA,self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true)&&is_array($map)
            &&($map!==[]||in_array($p['schema'],[self::UNFUNDED_SCHEMA,self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true))
            &&is_array($reserve)&&count($map)<=256&&is_array($p['corrections']??null)
            &&count($p['corrections'])>=($p['schema']===self::FEE_SCHEMA?1:2)
            &&array_diff_key($map,$reserve)===[]&&array_diff_key($reserve,$map)===[]);
        foreach ($map as $lot=>$invoice) {
            self::need(self::uuid($lot)&&self::uuid($invoice)&&isset($p['corrections'][$invoice])
                &&is_int($reserve[$lot])&&$reserve[$lot]>0
                &&(!isset($p['by_lot'][$lot])||($p['by_lot'][$lot]['source_invoice']??null)===$invoice));
        }
        ksort($map,SORT_STRING);
        return $map;
    }

    /** A dedicated UC004 original may have no receipt at all. The new
     * independent plan lists it explicitly; it must never impersonate a lot. */
    public static function unfundedScope(array $p):array
    {
        if (!in_array($p['schema']??null,[self::UNFUNDED_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true)) {
            self::need(!array_key_exists('unfunded_originals',$p));
            return [];
        }
        $ids=$p['unfunded_originals']??null;
        self::need(is_array($ids)&&array_is_list($ids)&&count($ids)>=1&&count($ids)<64
            &&count(array_unique($ids,SORT_REGULAR))===count($ids)
            &&is_array($p['by_lot']??null)&&is_array($p['reserve_by_lot']??null)&&is_array($p['corrections']??null));
        $paid=array_column($p['by_lot'],'source_invoice');
        $reserved=array_values($p['reserve_by_lot']);
        foreach($ids as $id)
            self::need(self::uuid($id)&&isset($p['corrections'][$id])&&!in_array($id,$paid,true)&&!in_array($id,$reserved,true));
        $sorted=$ids;sort($sorted,SORT_STRING);self::need($ids===$sorted);
        return $ids;
    }

    /** The slot IDs identify approved payloads, never actual fiscal documents. */
    public static function plan(array $a):array
    {
        $p=$a['fiscal_issue_plan']??null;
        self::need(($a['approved']??null)===true&&($a['fiscal_resolved']??null)===false
            &&($a['requires_invoice_scope']??null)===true&&($a['fiscal_action']??null)==='RECTIFY_AND_REISSUE'
            &&!array_key_exists('invoice_scope_proposal',$a)&&!array_key_exists('invoice_coverage_mode',$a)
            &&!array_key_exists('manual_fiscal_resolution',$a)&&!array_key_exists('fiscal_plan',$a)
            &&!array_key_exists('fiscal_documents',$a)&&!array_key_exists('invoice_scope',$a)&&!array_key_exists('event',$a)
            &&is_array($p)&&(match($p['schema']??null){self::SCHEMA=>count($p)===4,
                self::RESERVE_SCHEMA=>count($p)===5,self::UNFUNDED_SCHEMA=>count($p)===6,self::FEE_SCHEMA=>count($p)===5,self::FEE_UNFUNDED_SCHEMA=>count($p)===6,default=>false})
            &&is_array($p['corrections']??null)&&!array_is_list($p['corrections'])&&count($p['corrections'])<=64
            &&is_array($p['replacements']??null)&&!array_is_list($p['replacements'])&&count($p['replacements'])<=64
            &&is_array($p['by_lot']??null));
        $feeBearing=self::isFeeSchema($p['schema']);
        $fee=$a['amounts']['fee']??null;
        self::need($feeBearing?TransitionalCourseChangeDriver::nativeFeeAmounts($a['amounts'])&&count($p['replacements'])===1:$fee===0);
        $reserveScope=self::reserveScope($a,$p);
        $unfunded=self::unfundedScope($p);
        $logical=$a;$logical['fiscal_resolved']=true;
        $logical['invoice_scope']=['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>$p['by_lot']];
        $partition=TransitionalCourseChangeFunds::unregisteredPartition($logical,$a['actor'],$a['origin'],$a['destination']);
        TransitionalCourseChangeDriver::assertNativeAmounts(array_replace($a['amounts'],[
            'destination_paid'=>array_sum($partition['parts']),'reserved_at_origin'=>array_sum($partition['reserve_parts'])]),
            $partition['parts'],$partition['reserve_parts']);
        // Validate the real FAC044 identity, display and grants before even
        // PREPARED can be written. Its event is assigned by the monetary owner.
        if ($partition['reserve_parts']!==[])
            PendingRefundCases::normalizedReservationDisplay(PendingRefundCourseChange::reservationAuthority($a,$a['actor']));
        $used=[];$pairs=[];$classes=[];$holder=null;$total=0;$price=$a['amounts']['price']+$fee;
        foreach($p['corrections'] as $original=>$c){
            self::need(self::uuid($original)&&is_array($c)&&count($c)===3&&self::uuid($c['case_uuid']??null)
                &&CourseReceiptOwnershipJournal::sha($c['proposal_fingerprint']??null)&&($c['confirmed']??null)===true
                &&!isset($classes[$c['case_uuid']]));
            $classes[$c['case_uuid']]=true;
        }
        foreach($p['replacements'] as $slot=>$payload){
            self::need(self::uuid($slot)&&!isset($p['corrections'][$slot])&&!isset($classes[$slot])
                &&is_array($payload)&&($payload['series']??null)==='A'&&($payload['type']??null)==='F1'
                &&($payload['source_channel']??null)==='INTRANET');
            // Nothing that would register money, claim another commercial
            // operation or override server-owned fiscal/audit fields.
            self::need(array_diff(array_keys($payload),['series','type','source_channel','billing','totals','lines','relations','operation_date','operation_description'])===[]);
            $relations=$payload['relations']??null;$lines=$payload['lines']??null;
            self::need(is_array($relations)&&array_is_list($relations)&&count($relations)===1&&is_array($lines)&&array_is_list($lines)&&count($lines)>=1);
            $r=$relations[0];
            self::need(is_array($r)&&array_diff(array_keys($r),['source_type','source_id','relation_type','idpag','visible_alumne'])===[]
                &&($r['source_type']??null)==='INSCRIPCIO'&&(string)($r['source_id']??'')===(string)$a['destination']
                &&($r['relation_type']??null)==='ORIGIN'&&(string)($r['idpag']??'')===(string)$a['baseline'][$a['destination']]['idpag']);
            // Keep historical checkpoint decoding compatible. New plans are
            // checked for exactly one product in assertCollectibleReplacements.
            // CURS also supports explicit, unlinked negative discount rows.
            $hasProduct=false;
            foreach($lines as $l){
                self::need(is_array($l)&&!isset($l['uuid_operation_line']));
                if(self::isProductLine($l,$a['destination']))$hasProduct=true;
                else self::need(self::isSeparateDiscountLine($l)||$feeBearing);
            }
            self::need($hasProduct);
            if($feeBearing) self::assertFeePayload($a,$payload);
            $n=self::cents($payload['totals']['total']??null);$nif=self::holder($payload['billing']['nif']??null);
            self::need($nif!==''&&($holder===null||$holder===$nif)&&$n>0&&$n<=$price-$total);
            $holder=$nif;$total+=$n;
        }
        self::need($total===$price);
        foreach(TransitionalCourseChangeScopedTransfer::scope($logical) as $lot=>$m){
            $o=$m['source_invoice'];$slot=$m['destination_invoice'];$n=$partition['parts'][$lot];
            self::need(isset($p['corrections'][$o],$p['replacements'][$slot]));
            $used[$slot]=($used[$slot]??0)+$n;$pairs[$o][$slot]=true;
            self::need($used[$slot]<=self::cents($p['replacements'][$slot]['totals']['total']));
        }
        $covered=$pairs;
        foreach($reserveScope as $invoice)$covered[$invoice]=true;
        foreach($unfunded as $invoice)$covered[$invoice]=true;
        self::need(array_diff_key($p['corrections'],$covered)===[]&&array_diff_key($p['replacements'],$used)===[]);
        ksort($p['corrections'],SORT_STRING);ksort($p['replacements'],SORT_STRING);ksort($p['by_lot'],SORT_STRING);
        if($reserveScope!==[]||in_array($p['schema'],[self::UNFUNDED_SCHEMA,self::FEE_SCHEMA,self::FEE_UNFUNDED_SCHEMA],true))$p['reserve_by_lot']=$reserveScope;
        return $p;
    }

    /** The payload has no database line IDs yet. Ordinals are used only
     * for the pure shape validator; the fiscal handoff rereads real IDs. */
    public static function assertFeePayload(array $a,array $payload):void
    {
        self::need(TransitionalCourseChangeDriver::nativeFeeAmounts($a['amounts'])
            &&is_array($payload['lines']??null)&&array_is_list($payload['lines'])
            &&count($payload['lines'])>=2&&count($payload['lines'])<=21);
        $lines=[];
        foreach($payload['lines'] as $i=>$l){
            self::need(is_array($l)&&!isset($l['uuid_operation_line']));
            $lines[]=['ID'=>$i+1,'CONCEPTE'=>$l['concept']??null,'TOTAL'=>$l['total']??null,
                'DESC_IMPORT'=>$l['discount_amount']??'0.00','IMPORT_BASE'=>$l['import_base']??$l['base']??null,
                'SOURCE_TYPE'=>$l['source_type']??null,'SOURCE_ID'=>$l['source_id']??null];
        }
        TransitionalCourseChangeFiscalResolution::identifyFeeLine($lines,$a['destination'],
            $a['amounts']['price'],$a['amounts']['fee'],true);
        self::need(self::cents($payload['totals']['total']??null)===$a['amounts']['price']+$a['amounts']['fee']);
    }

    /** Exact full confirmed receipt partition, including a single charge
     * allocated across multiple original F1s. Fiscal correction of these
     * documents does not create another charge or permit omission of any
     * original lot. Native attribution and owner readers are also mandatory. */
    public static function receiptPartition(string $payment,int $idpag,array $lots,array $allocations,array $integrity):void
    {
        self::need(self::uuid($payment)&&$idpag>0&&$lots!==[]&&count($lots)<=100
            &&$allocations!==[]&&count($allocations)<=100);
        $expected=[];$actual=[];$gross=0;$seen=[];
        foreach($lots as $m){
            $id=$m['UUID_MOVEMENT']??null;$invoice=$m['UUID_FACTURA']??null;
            $n=self::cents($m['IMPORT']??null);
            self::need(self::uuid($id)&&!isset($seen[$id])&&self::uuid($invoice)
                &&($m['UUID_PAYMENT']??null)===$payment&&$n>0&&$n<=999999999999-$gross);
            $seen[$id]=true;$gross+=$n;$expected[$invoice]=($expected[$invoice]??0)+$n;
        }
        foreach($allocations as $r){
            $invoice=$r['UUID_FACTURA']??null;$n=self::cents($r['IMPORT_ASSIGNAT']??null);
            self::need(isset($expected[$invoice])&&($r['UUID_PAYMENT']??null)===$payment
                &&($r['TIPUS_MOVIMENT']??null)==='CHARGE'&&($r['ESTAT']??null)==='CONFIRMED'
                &&in_array($r['TIPUS_ASSIGNACIO']??null,['INVOICE_PAYMENT','INSTALLMENT_PAYMENT'],true)&&(string)($r['IDPAG']??'')===(string)$idpag
                &&self::cents($r['IMPORT']??null)===$gross&&$n>0&&$n<=$expected[$invoice]-($actual[$invoice]??0));
            $actual[$invoice]=($actual[$invoice]??0)+$n;
        }
        ksort($expected,SORT_STRING);ksort($actual,SORT_STRING);
        self::need($expected===$actual&&($integrity['uuid_payment']??null)===$payment
            &&self::cents($integrity['amount']??null)===$gross
            &&($integrity['invoice_count']??null)===count($expected)&&($integrity['lot_count']??null)===count($lots));
    }

    private static function checkpoint(PDO $db,array $a):array
    {
        self::need($db->inTransaction());
        $rows=RefundRegistrationSql::rows($db,'SELECT UUID_EVENT,ACTION,RESULT,SOURCE_ENVIRONMENT,ACTOR_ID,RESOURCE_ID,AFTER_HASH,CHANGESET_JSON FROM sif_audit_event
            WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 3 FOR UPDATE',[self::RESOURCE,self::correlation($a)]);
        self::need(count($rows)<=2);$out=[];
        foreach($rows as $i=>$row){
            $name=$i===0?'UC071_FISCAL_PREPARED':'UC071_FISCAL_READY';
            $body=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            self::need($row['ACTION']===$name&&$row['RESULT']==='SUCCEEDED'&&$row['SOURCE_ENVIRONMENT']==='DEVELOPMENT'&&$row['ACTOR_ID']===$a['actor']&&$row['RESOURCE_ID']===$a['uuid_operation']
                &&is_array($body)&&($body['approval_sha256']??null)===self::sha($a)&&$row['AFTER_HASH']===self::sha($body));
            $out[$name]=['event'=>$row['UUID_EVENT'],'body'=>$body];
        }
        return $out;
    }

    /** Locked read for renewal of the original signed native plan, including
     * interruption after PREPARED/READY or after the one-shot debit. Never
     * reclassify fiscal documents, generate a fresh UUID or execute a case. */
    public static function renewalContext(PDO $sif,PDO $web,array $request,array $job,array $a,?array $row):array
    {
        self::need($sif!==$web&&$sif->inTransaction()&&$web->inTransaction()
            &&getenv('SIF_ENV')==='development');
        self::plan($a);
        TransitionalCourseChangeDriver::assertIntent($request,$job,$a);
        $j=self::checkpoint($sif,$a);
        $origin=$a['origin'];$destination=$a['destination'];$event=null;$status=null;
        if($row===null) {
            self::need($request['sif_attempted_at']===null&&$job['phase']==='PAID_DESTINATION_STAGED');
            TransitionalCourseChangeEventBinding::assertWebIdentity($sif,$web,$a,$origin,$destination,true);
        } else {
            self::need(is_string($request['sif_attempted_at'])&&isset($j['UC071_FISCAL_READY']));
            $event=$row['UUID_EVENT'];$status=$row['STATUS'];
            TransitionalCourseChangePaidRenewal::assertPhasePair($status,$job['phase']);
            $resolved=self::resolve($sif,$a);$ack=in_array($status,['COMMUNICATION_PENDING','COMPLETED'],true);
            TransitionalCourseChangeEventBinding::assertLocked($sif,$resolved+['event'=>$event],$event,$a['actor'],
                $origin,$destination,$status!=='ECONOMIC_PENDING',$ack,$status==='COMPLETED');
        }
        return ['schema'=>'UC071_NATIVE_FISCAL_RENEWAL_V1','status'=>'INDEPENDENT_RENEWAL_REQUIRED',
            'operation_key'=>$a['operation_key'],'actor'=>$a['actor'],'event'=>$event,'sif_status'=>$status,
            'preparation_phase'=>$job['phase'],'approval_sha256'=>self::sha($a),'approval'=>$a,
            'fiscal_checkpoint_sha256'=>self::sha($j),'request_sha256'=>self::sha($request),
            'job_sha256'=>self::sha($job),'event_sha256'=>$row===null?null:self::sha($row)];
    }

    private static function append(PDO $db,array $a,string $action,array $extra):string
    {
        $body=['approval_sha256'=>self::sha($a)]+$extra;
        return (new SifAuditEventRepository())->append($db,[
            'resource_type'=>self::RESOURCE,'resource_id'=>$a['uuid_operation'],
            'correlation_id'=>self::correlation($a),'request_id'=>self::correlation($a),
            'action'=>$action,'result'=>'SUCCEEDED','actor_id'=>$a['actor'],'actor_role'=>$a['actor_role'],
            'actor_type'=>'HUMAN','source_channel'=>'INTRANET','source_environment'=>'DEVELOPMENT',
            'after_hash'=>self::sha($body),'changeset'=>$body]);
    }

    private static function actors(array $a,array $cfg):array
    {
        self::need(getenv('SIF_ENV')==='development'&&strtolower((string)($cfg['env']??''))==='development'
            &&($cfg['fiscal_correction']['enabled']??false)===true
            &&($cfg['fiscal_correction']['workflow_enabled']??false)===true&&($cfg['rectification']['enabled']??false)===true
            &&is_string($a['actor_role']??null)&&$a['actor_role']!=='');
        $actor=['actor_id'=>$a['actor'],'roles'=>[$a['actor_role']],'request_id'=>self::correlation($a)];
        return [InternalFiscalCorrectionScopeResolver::resolveForRectification($cfg,$actor),
            (new InternalInvoiceIssueScopeResolver($cfg['invoice_issue']['write_roles']??[]))->resolve($actor)];
    }

    private static function replacement(array $a,string $slot,array $payload,array $actor):array
    {
        $payload['idempotency_key']=self::key($a,$slot);
        $payload['correlation_id']=self::correlation($a);
        return (new InvoicePayloadValidator())->validate((new InternalInvoiceIssuePayloadPolicy())->prepare($payload,$actor));
    }

    private static function isProductLine(array $line,int $destination):bool
    {
        return ($line['source_type']??null)==='INSCRIPCIO'
            &&(string)($line['source_id']??'')===(string)$destination
            &&self::cents($line['total']??null)>0;
    }

    /** Exactly the existing CURS receipt owner shape: a negative discount
     * has no independent commercial source, zero gross base and a positive
     * adjustment equal to its negative total. No fee or linked credit here. */
    private static function isSeparateDiscountLine(array $line):bool
    {
        $total=self::cents($line['total']??null);
        return $total<0&&in_array($line['source_type']??null,[null,''],true)
            &&($line['source_id']??null)===null
            &&(isset($line['import_base'])||isset($line['base']))
            &&self::cents($line['import_base']??$line['base'])===0
            &&self::cents($line['discount_amount']??'0.00')===-$total;
    }

    /** Every new replacement -- including fully funded F1s -- must have a
     * single positive enrollment anchor for the scoped monetary writer.
     * Separate discounts use the current CURS receipt convention. An
     * embedded discount is allowed only on a fully funded individual F1:
     * CURS rejects it on any F1 that still needs a direct receipt.
     * Already PREPARED recovery keeps its original signed plan. */
    public static function assertCollectibleReplacements(array $a,array $p):void
    {
        $funded=[];
        foreach($p['by_lot'] as $lot=>$pair){
            $slot=$pair['destination_invoice'];
            $funded[$slot]=($funded[$slot]??0)+$a['parts'][$lot];
        }
        foreach($p['replacements'] as $slot=>$payload){
            if(self::isFeeSchema($p['schema']??null)){
                self::assertFeePayload($a,$payload);
                self::need(($funded[$slot]??0)===self::cents($payload['totals']['total']));
                continue;
            }
            $lines=$payload['lines'];$product=null;$net=0;
            self::need(count($lines)>=1&&count($lines)<=21);
            foreach($lines as $line){
                self::need(is_array($line)&&!isset($line['uuid_operation_line']));
                if(self::isProductLine($line,$a['destination'])){
                    self::need($product===null);
                    $product=$line;
                }else self::need(self::isSeparateDiscountLine($line));
                $net+=self::cents($line['total']);
            }
            $total=self::cents($payload['totals']['total']);
            $transfer=$funded[$slot]??0;
            self::need($product!==null&&$net===$total&&$total>0&&$transfer>0&&$transfer<=$total);
            $discount=self::cents($product['discount_amount']??'0.00');
            self::need($discount>=0&&($discount===0||$transfer===$total)
                &&($discount===0||count($lines)===1));
        }
    }

    /** Verify all native cases, all payloads and the immutable source document
     * set before the first fiscal write. Prepared replay accepts only exactly
     * the same approvals and only replacements from the original native keys.
     */
    public static function prepare(PDO $db,PDO $web,array $a,array $cfg,\Closure $channelProof,array $evidenceProviders):bool
    {
        $p=self::plan($a);
        $j=self::checkpoint($db,$a);
        if(isset($j['UC071_FISCAL_READY']))return false;
        if(!isset($j['UC071_FISCAL_PREPARED']))self::assertCollectibleReplacements($a,$p);
        [$fiscal,$issuer]=self::actors($a,$cfg);
        self::need(TransitionalCourseChangeMultiFiscalHandoff::installed($db));
        $repo=new CourseChangeRepository(new UuidGenerator());
        foreach([$a['origin'],$a['destination']] as $id)self::need($repo->activeForEnrollment($db,$id)===null);
        (new TransitionalEnrollmentPaymentProjection())->assertNoPending($db,[$a['origin'],$a['destination']]);
        TransitionalCourseChangeEventBinding::assertWebIdentity($db,$web,$a,$a['origin'],$a['destination'],true);
        self::need((new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($db,$web,[$a['origin'],$a['destination']])==$a['baseline']);
        self::need(RefundRegistrationSql::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$a['destination'],$a['destination']])===[]);
        TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$a['origin'],array_keys($p['corrections']));
        if(!isset($j['UC071_FISCAL_PREPARED'])){
            TransitionalCourseChangeMultiFiscalHandoff::assertOrdinaryDocumentSet($db,$a['origin'],array_keys($p['corrections']));
            TransitionalCourseChangeMultiFiscalHandoff::assertOrdinaryDocumentSet($db,$a['destination'],[]);
        }
        $caseRepo=new FiscalCorrectionCaseRepository($db);
        $executor=new FiscalCorrectionCaseExecutor($db,$cfg);
        $first=reset($p['replacements']);$holder=self::holder($first['billing']['nif']);
        foreach($p['corrections'] as $o=>$approved){
            $doc=TransitionalCourseChangeFiscalHandoff::document($db,$o);
            TransitionalCourseChangeFiscalHandoff::source($db,$o,$a['origin']);
            if(in_array($o,self::unfundedScope($p),true))
                TransitionalCourseChangeFiscalHandoff::assertUnfundedOriginalLocked($db,$o,$a['origin'],isset($j['UC071_FISCAL_PREPARED']),$a['baseline'][$a['origin']]['idpag']);
            InvoicePaymentReservationGuard::assertAvailable($db,$o);
            // Before the first irreversible effect, reject an already
            // claimed original. The empty rectification slot is not a doc.
            if(!isset($j['UC071_FISCAL_PREPARED']))
                TransitionalCourseChangeMultiFiscalHandoff::assertAvailable($db,$o,'',null,true);
            if(self::isFeeSchema($p['schema'])){
                // First fee only: exact tuition-only source documents.
                $lines=RefundRegistrationSql::rows($db,'SELECT ID,CONCEPTE,TOTAL,DESC_IMPORT,SOURCE_TYPE,SOURCE_ID,IMPORT_BASE
                    FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 22 FOR UPDATE',[$o]);
                TransitionalCourseChangeFiscalResolution::assertOriginalCourseLine($lines,$a['origin'],self::cents($doc['TOTAL']));
            }
            $c=$caseRepo->load($approved['case_uuid']);$proposal=$c['proposal']??[];
            self::need($doc['TIPUS_FACTURA']==='F1'&&in_array($doc['ESTAT_FACTURA'],isset($j['UC071_FISCAL_PREPARED'])?['ISSUED','RECTIFIED']:['ISSUED'],true)
                &&self::holder($doc['BILLING_NIF_CIF'])===$holder&&self::cents($doc['TOTAL'])>0
                &&($c['uuid_factura']??null)===$o&&($c['actor_id']??null)===$a['actor']&&($c['environment']??null)==='DEVELOPMENT'
                &&($c['proposal_fingerprint']??null)===$approved['proposal_fingerprint']
                &&($proposal['decision']??null)==='RECTIFICATION'&&($proposal['target_uc']??null)==='UC-005'
                &&($proposal['plan']['correction']['mode']??null)==='DIFERENCIES'
                &&self::cents($proposal['plan']['invoice_payload']['totals']['total']??null)===-self::cents($doc['TOTAL']));
            self::need(isset($j['UC071_FISCAL_PREPARED'])||($c['state']??null)==='PROPOSED');
            $executor->assertCanExecute($fiscal,$c);
            (new InvoicePayloadValidator())->validate($proposal['plan']['invoice_payload']);
            if($doc['ESTAT_FACTURA']==='RECTIFIED'){
                self::need(isset($j['UC071_FISCAL_PREPARED'])&&in_array($c['state']??null,['EXECUTION_STARTED','EXECUTION_UNCERTAIN','COMPLETED'],true)
                    &&$executor->reconcile($fiscal,$c)!==null);
            }else{
                self::need(in_array($c['state']??null,['PROPOSED','CONFIRMED','EXECUTION_STARTED','EXECUTION_UNCERTAIN'],true)&&($c['expires_at']??0)>time()
                    &&RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$o])===[]);
                (new FiscalCorrectionCaseSource($db,$cfg))->verify($fiscal,$c);
            }
        }
        $reused=[];$invoiceRepo=new InvoiceRepository(new UuidGenerator(),new HashCalculator());
        foreach($p['replacements'] as $slot=>$payload){
            $v=self::replacement($a,$slot,$payload,$issuer);
            $existing=$invoiceRepo->findByIdempotencyKey($db,$v['idempotency_key'],true);
            if($existing!==null){
                self::need(isset($j['UC071_FISCAL_PREPARED']));
                $v['year']=(int)$existing['ANY_FACT'];
                (new PayloadIdempotencyValidator())->assertMatches($v,(string)$existing['IDEMPOTENCY_PAYLOAD_HASH']);
                $reused[]=$existing['UUID_FACTURA'];
            }
        }
        if($reused!==[])TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$a['destination'],$reused);
        else TransitionalCourseChangeMultiFiscalHandoff::assertSourceSet($db,$a['destination'],[]);
        // Exact lot provenance is still rechecked by the monetary owner. No
        // new fiscal documents for previously consumed or externally held roots.
        $combined=$a['parts'];
        foreach($a['reserve_parts']??[] as $lot=>$n)$combined[$lot]=($combined[$lot]??0)+$n;
        self::need((new PendingRefundCases($db))->reservations($a['origin'])===[]&&(new PendingRefundCases($db))->reservations($a['destination'])===[]);
        if (($a['reserve_parts']??[])!==[])
            self::need(RefundRegistrationSql::rows($db,'SELECT case_id FROM pending_refund_case WHERE case_id=? LIMIT 1 FOR UPDATE',[$a['case_id']])===[]);
        $moves=RefundRegistrationSql::rows($db,'SELECT * FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? ORDER BY ID LIMIT 257 FOR UPDATE',[$a['origin'],$a['origin']]);
        // Require simple untouched, directly allocated roots for the automatic
        // fiscal issuance path; broader graphs remain on the existing handoff.
        self::need(count($moves)===count($combined));
        // Fiscal effects commit independently. Prove the same source
        // commercial obligation and original payer receipt BEFORE the first
        // irreversible document, not only in the later monetary phase.
        $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$a['origin']);
        self::need(($evidenceProviders['protection']??null) instanceof \Closure
            &&($evidenceProviders['ownership_receipt_approval']??null) instanceof \Closure);
        $protection=($evidenceProviders['protection'])($db,$web,$source);
        self::need(is_array($protection)&&TransitionalEnrollmentCommercialEvidence::protectedAmount($source,$protection)!==null);
        $reader=CourseTermsFundEvidence::verifiedReceiptReader($evidenceProviders['ownership_receipt_approval'],false,
            $evidenceProviders['ownership_accounting_receipt_approval']??null);
        $ownerKeys=[];$receipts=[];
        foreach($moves as $m){
            $id=$m['UUID_MOVEMENT'];$pair=$p['by_lot'][$id]??null;
            self::need(isset($combined[$id])&&$m['MOVEMENT_TYPE']==='EXTERNAL_ALLOCATION'
                &&(int)$m['ID_INSC_DESTI']===$a['origin']&&$m['ID_INSC_ORIGEN']===null
                &&$m['REVERSES_UUID_MOVEMENT']===null&&self::uuid($m['UUID_PAYMENT'])&&$m['CURRENCY']==='EUR'
                &&self::cents($m['IMPORT'])===$combined[$id]
                &&isset($p['corrections'][$m['UUID_FACTURA']])
                &&!in_array($m['UUID_FACTURA'],self::unfundedScope($p),true)
                &&(!isset($p['reserve_by_lot'][$id])||$p['reserve_by_lot'][$id]===$m['UUID_FACTURA'])
                &&$m['UUID_CREDIT']===null&&$m['SOURCE_UUID_FACTURA']===null&&$m['DESTINATION_UUID_FACTURA']===null
                &&($pair===null||($pair['source_invoice']===$m['UUID_FACTURA']&&$a['roots'][$id]===$id)));
            $receipts[$m['UUID_PAYMENT']][]=$m;
            self::need(!LateDiscountFamilyReservedLotFence::isReserved($db,$id)
                &&RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE REVERSES_UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$id])===[]
                &&RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement_provenance WHERE UUID_SOURCE_MOVEMENT=? OR UUID_MOVEMENT=? LIMIT 1 FOR UPDATE',[$id,$id])===[]);
            $root=['root_movement_uuid'=>$id,'root_enrollment_id'=>$a['origin'],'uuid_payment'=>$m['UUID_PAYMENT'],
                'uuid_factura'=>$m['UUID_FACTURA'],'line_id'=>(int)$m['ID_FACTURA_LINIA'],'remaining_cents'=>$combined[$id],
                'current_invoice_uuid'=>$m['UUID_FACTURA']];
            $proof=$reader($db,$web,$id,$root,$source);
            $ownerKey=TransitionalEnrollmentCommercialEvidence::verifiedOwner($id,$root,$source,null,$proof);
            self::need($ownerKey!==null);$ownerKeys[$ownerKey]=true;
        }
        foreach($receipts as $payment=>$selected){
            $allocations=RefundRegistrationSql::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,p.IDPAG,
                a.UUID_FACTURA,a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO FROM payment_transaction p
                JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE p.UUID_PAYMENT=?
                ORDER BY a.ID LIMIT 101 FOR UPDATE",[$payment]);
            $all=RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement
                WHERE UUID_PAYMENT=? ORDER BY UUID_MOVEMENT LIMIT 101 FOR UPDATE',[$payment]);
            $ids=array_column($selected,'UUID_MOVEMENT');sort($ids,SORT_STRING);
            self::need($ids===array_column($all,'UUID_MOVEMENT'));
            self::receiptPartition($payment,$a['baseline'][$a['origin']]['idpag'],$selected,$allocations,
                (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$payment));
        }
        self::need(count($ownerKeys)===1);
        $event=$j['UC071_FISCAL_PREPARED']['event']??self::append($db,$a,'UC071_FISCAL_PREPARED',[]);
        // The pre-fiscal checkpoint has its own real audit UUID, not a forged
        // UC071 monetary event. Independent channel proof must cover it.
        TransitionalCourseChangePaymentGate::assertLocked($db,$web,$a+['event'=>$event],$channelProof,true);
        return true;
    }

    /** Each native effect uses its original idempotency key. A lost
     * acknowledgement resumes PREPARED with the same plan, never new IDs. */
    /** Bind the independent channel attestation to the real PREPARED audit
     * event. The raw signed plan cannot invent its eventual UUID. */
    public static function preparedEvent(PDO $db,array $a):string
    {
        $j=self::checkpoint($db,$a);
        self::need(isset($j['UC071_FISCAL_PREPARED']));
        return $j['UC071_FISCAL_PREPARED']['event'];
    }

    public static function execute(PDO $db,PDO $web,array $a,array $cfg,\Closure $channelProof,\Closure $guard):void
    {
        $assertFences=static function()use($db,$web,$a,$channelProof,$guard):void{
            $guard();
            self::need(!$db->inTransaction()&&$web->inTransaction()&&$db!==$web
                &&RefundRegistrationSql::column($db,'SELECT DATABASE()')==='sif_dev'
                &&RefundRegistrationSql::column($web,'SELECT DATABASE()')==='web_dev');
            foreach(TransitionalCourseChangeOwner::lockPlan($a['origin'],$a['destination']) as [$kind,$name])
                self::need((string)RefundRegistrationSql::column($kind==='sif'?$db:$web,'SELECT COALESCE(IS_USED_LOCK(?) = CONNECTION_ID(),0)',[$name])==='1');
            (new TransactionRunner($db))->run(static function(PDO $tx)use($web,$a,$channelProof):void{
                TransitionalCourseChangePaymentGate::assertLocked($tx,$web,$a+['event'=>self::preparedEvent($tx,$a)],$channelProof,true);
            });
        };
        $assertFences();
        (new TransactionRunner($db))->run(static function(PDO $tx)use($a):void{
            $j=self::checkpoint($tx,$a);self::need(isset($j['UC071_FISCAL_PREPARED'])&&!isset($j['UC071_FISCAL_READY']));
        });
        $p=self::plan($a);[$fiscal,$issuer]=self::actors($a,$cfg);
        $service=FiscalCorrectionCaseRuntime::make($db,$cfg);
        $rects=[];$replacements=[];$map=[];
        foreach($p['corrections'] as $o=>$c){
            $assertFences();
            $dto=$service->confirm($fiscal,['action'=>'confirm_case']+$c);
            $r=$dto['result']['uuid_factura']??null;
            self::need(($dto['state']??null)==='COMPLETED'&&($dto['result']['executor_uc']??null)==='UC-005'&&self::uuid($r));
            // Reconciled native response may omit classification event; read
            // the immutable classification attached to the original case.
            $classification=$dto['result']['decision_event_uuid']??null;
            if($classification===null){
                $rows=RefundRegistrationSql::rows($db,"SELECT UUID_EVENT FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA'
                    AND RESOURCE_ID=? AND CORRELATION_ID=? AND ACTION='FISCAL_CORRECTION_CLASSIFIED' AND RESULT='SUCCEEDED' LIMIT 2",[$o,$c['case_uuid']]);
                self::need(count($rows)===1);$classification=$rows[0]['UUID_EVENT'];
            }
            self::need(self::uuid($classification));
            $rects[$o]=['rectification_invoice_uuid'=>$r,'classification_event_uuid'=>$classification];
        }
        $invoices=new InvoiceService(new TransactionRunner($db),new InvoicePayloadValidator(),new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(),new HashCalculator()),null,null,new PayloadIdempotencyValidator());
        foreach($p['replacements'] as $slot=>$payload){
            $assertFences();
            $result=$invoices->issueInvoice(self::replacement($a,$slot,$payload,$issuer));
            self::need(self::uuid($result['uuid_factura']??null));
            $map[$slot]=$result['uuid_factura'];
            $replacements[$map[$slot]]=self::cents($payload['totals']['total']);
        }
        $scope=$p['by_lot'];
        foreach($scope as &$m)$m['destination_invoice']=$map[$m['destination_invoice']];unset($m);
        $docs=['schema'=>TransitionalCourseChangeMultiFiscalHandoff::SCHEMA,'corrections'=>$rects,'replacements'=>$replacements];
        if(isset($p['reserve_by_lot'])){
            $docs['schema']=match($p['schema']){
                self::FEE_SCHEMA=>TransitionalCourseChangeMultiFiscalHandoff::FEE_SCHEMA,
                self::FEE_UNFUNDED_SCHEMA=>TransitionalCourseChangeMultiFiscalHandoff::FEE_UNFUNDED_SCHEMA,
                self::UNFUNDED_SCHEMA=>TransitionalCourseChangeMultiFiscalHandoff::UNFUNDED_SCHEMA,
                default=>TransitionalCourseChangeMultiFiscalHandoff::RESERVE_SCHEMA};
            if(self::isFeeSchema($p['schema']))
                $docs['fee_scope']=['course_cents'=>$a['amounts']['price'],'fee_cents'=>$a['amounts']['fee']];
            $docs['reserve_by_lot']=$p['reserve_by_lot'];
            if(isset($p['unfunded_originals']))$docs['unfunded_originals']=$p['unfunded_originals'];
        }elseif(count($rects)===1&&count($replacements)===1){
            $o=array_key_first($rects);
            $docs=['original_invoice_uuid'=>$o,'replacement_invoice_uuid'=>array_key_first($replacements)]+$rects[$o];
        }
        $body=['fiscal_documents'=>$docs,'invoice_scope'=>['schema'=>'UC071_EXISTING_INVOICE_SCOPE_V1','by_lot'=>$scope]];
        $assertFences();
        (new TransactionRunner($db))->run(static function(PDO $tx)use($a,$body):void{
            $j=self::checkpoint($tx,$a);self::need(isset($j['UC071_FISCAL_PREPARED'])&&!isset($j['UC071_FISCAL_READY']));
            $resolved=self::resolved($a,$body);
            TransitionalCourseChangeFiscalHandoff::facts($tx,TransitionalCourseChangeFiscalHandoff::envelope($resolved),$a['origin'],$a['destination'],$a['amounts']['price']+$a['amounts']['fee']);
            self::append($tx,$a,'UC071_FISCAL_READY',$body);
        });
    }

    private static function resolved(array $a,array $body):array
    {
        // Keep the original plan digest in the independently bound event.
        $a['fiscal_resolved']=true;$a['fiscal_documents']=$body['fiscal_documents'];$a['invoice_scope']=$body['invoice_scope'];
        TransitionalCourseChangeFiscalHandoff::envelope($a);
        return $a;
    }

    /** Read-only on all existing monetary / academic recovery paths. */
    public static function resolve(PDO $db,array $a):array
    {
        if(!array_key_exists('fiscal_issue_plan',$a))return $a;
        self::plan($a);
        $j=self::checkpoint($db,$a);self::need(isset($j['UC071_FISCAL_READY']));
        return self::resolved($a,$j['UC071_FISCAL_READY']['body']);
    }
}
