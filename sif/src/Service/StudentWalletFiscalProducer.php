<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\HashCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\FiscalCorrectionCaseRepository;
use Prisma\Sif\Repository\FiscalSequenceRepository;
use Prisma\Sif\Repository\InvoiceRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** Signed fiscal preparation separate from the monetary writer. The user
 * explicitly confirms fiscal emission, then reviews the actual documents.
 * Native UC074/005 and UC001 commit with stable native idempotency keys. */
final class StudentWalletFiscalProducer
{
    public const APPROVAL='FAC044_FREE_FISCAL_ISSUE_APPROVAL_V3';
    private const RESOURCE='FAC044_FREE_FISCAL_PRODUCER';
    private const RESERVATION='FAC044_FREE_FISCAL_PREPARED_ORIGINAL';
    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('REVIEW: FAC044 fiscal preparation or native document changed');}
    private static function sha(array $v):string{return TransitionalCourseChangeEventBinding::digest($v);}
    private static function uuid(mixed $v):bool{return CourseReceiptOwnershipJournal::uuid($v);}
    private static function holder(mixed $v):string{return strtoupper((string)preg_replace('/[\s.\-]+/','',trim((string)$v)));}
    private static function key(array $a,string $slot):string{return 'FAC044|F1|'.hash('sha256',$a['request_id'].'|'.$slot);}
    private static function correlation(array $a):string{return 'FAC044|FISCAL|'.$a['request_id'];}
    private static function rows(PDO $db,string $sql,array $args):array{return RefundRegistrationSql::rows($db,$sql,$args);}
    public static function plan(array $a):array
    {
        $p=$a['fiscal_issue_plan']??null;
        self::need(($a['schema']??null)===self::APPROVAL&&($a['fiscal_resolved']??null)===false
            &&is_array($p)&&count($p)===3&&($p['schema']??null)==='FAC044_FREE_FISCAL_ISSUE_PLAN_V1'
            &&is_array($p['corrections']??null)&&$p['corrections']!==[]&&count($p['corrections'])<=64
            &&is_array($p['replacements']??null)&&$p['replacements']!==[]&&count($p['replacements'])<=64);
        $seen=[];$expected=[];
        foreach($a['parts'] as $lot=>$n){
            $slot=$a['destinations'][$lot]??null;
            self::need(self::uuid($slot)&&isset($p['replacements'][$slot]));
            $expected[$slot]=($expected[$slot]??0)+$n;
        }
        foreach($p['corrections'] as $o=>$c){
            self::need(self::uuid($o)&&is_array($c)&&count($c)===3&&self::uuid($id=$c['case_uuid']??null)
                &&CourseReceiptOwnershipJournal::sha($c['proposal_fingerprint']??null)&&($c['confirmed']??null)===true
                &&!isset($seen[$id])&&!isset($p['corrections'][$id])&&!isset($p['replacements'][$id])
                &&!isset($p['replacements'][$o]));$seen[$id]=true;
        }
        foreach($p['replacements'] as $slot=>$v){
            self::need(self::uuid($slot)&&isset($expected[$slot])&&is_array($v)
                &&array_diff(array_keys($v),['series','type','source_channel','billing','totals','lines','relations','operation_date','operation_description'])===[]
                &&($v['series']??null)==='A'&&($v['type']??null)==='F1'&&($v['source_channel']??null)==='INTRANET'
                &&self::holder($v['billing']['nif']??null)!==''
                &&DecimalAmount::cents($v['totals']['total']??null)===$expected[$slot]
                &&is_array($v['relations']??null)&&array_is_list($v['relations'])&&count($v['relations'])===1
                &&is_array($v['lines']??null)&&array_is_list($v['lines'])&&count($v['lines'])===1);
            $r=$v['relations'][0];
            self::need(is_array($r)&&array_diff(array_keys($r),['source_type','source_id','relation_type','idpag','visible_alumne'])===[]
                &&($r['source_type']??null)==='INSCRIPCIO'&&(string)($r['source_id']??'')===(string)$a['destination']
                &&($r['relation_type']??null)==='ORIGIN');
            foreach($v['lines'] as $l)self::need(is_array($l)&&($l['source_type']??null)==='INSCRIPCIO'
                &&(string)($l['source_id']??'')===(string)$a['destination']&&!isset($l['uuid_operation_line'])
                &&DecimalAmount::cents($l['total']??null)>0);
        }
        ksort($p['corrections'],SORT_STRING);ksort($p['replacements'],SORT_STRING);return $p;
    }

    /** Source ownership/remaining cents have already been checked by the
     * canonical wallet scope. Replacement F1s are dedicated; the original
     * may have native per-member scoped differences. */
    public static function partition(array $a,array $scope):array
    {
        $p=self::plan($a);$orig=[];$slots=[];
        StudentWalletFiscalHandoff::assertFamilyScope($a,$scope);
        Fac044UsocStudentTransfer::assertPartition($a,$scope);
        StudentWalletFiscalHandoff::assertOwnerPartition($a,$scope);
        self::need($a['parts']===$scope['parts']&&$scope['reserved_lots']===[]);
        foreach($a['parts'] as $lot=>$n){
            $root=$scope['attributions'][$lot]??[];$o=$root['current_invoice_uuid']??null;
            self::need(self::uuid($o)&&isset($p['corrections'][$o]));
            StudentWalletFiscalHandoff::assertSourceLot($lot,$root,$a['origin'],$n);
            $orig[$o]=($orig[$o]??0)+$n;$slot=$a['destinations'][$lot];$slots[$slot]=($slots[$slot]??0)+$n;
        }
        self::need(array_diff_key($p['corrections'],$orig)===[]&&array_diff_key($p['replacements'],$slots)===[]);
        foreach($p['replacements'] as $v)self::need((string)($v['relations'][0]['idpag']??'')===(string)$scope['baseline'][$a['destination']]['idpag']);
        ksort($orig,SORT_STRING);ksort($slots,SORT_STRING);return ['originals'=>$orig,'slots'=>$slots];
    }
    public static function assertNoPreparation(PDO $db,string $request):void
    {self::need(self::rows($db,'SELECT UUID_EVENT FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? LIMIT 1 FOR UPDATE',
        [self::RESOURCE,'FAC044|FISCAL|'.$request])===[]);}
    public static function checkpoint(PDO $db,array $a):array
    {
        self::need($db->inTransaction());
        $rows=self::rows($db,'SELECT UUID_EVENT,ACTION,RESULT,RESOURCE_ID,ACTOR_ID,SOURCE_ENVIRONMENT,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? ORDER BY ID LIMIT 3 FOR UPDATE',[self::RESOURCE,self::correlation($a)]);
        self::need(count($rows)<=2);$out=[];$prior=null;
        foreach($rows as $i=>$r){
            $name=$i===0?'FAC044_FISCAL_PREPARED':'FAC044_FISCAL_READY';$b=json_decode($r['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
            self::need($r['ACTION']===$name&&$r['RESULT']==='SUCCEEDED'&&$r['RESOURCE_ID']===$a['request_id']
                &&$r['ACTOR_ID']===$a['actor_id']&&$r['SOURCE_ENVIRONMENT']==='DEVELOPMENT'&&$r['CAUSATION_ID']===$prior
                &&self::uuid($r['UUID_EVENT'])&&is_array($b)&&($b['approval_sha256']??null)===self::sha($a)&&$r['AFTER_HASH']===self::sha($b));
            $out[$name]=['event'=>$r['UUID_EVENT'],'body'=>$b];$prior=$r['UUID_EVENT'];
        }
        return $out;
    }
    /** The signed joint plan belongs to the whole parent. Only the exact
     * deterministic child reserves the entire original; every child seals
     * the same plan and its own dedicated replacement partition. */
    public static function reservationPartition(array $a,array $part,array $joint=[]):array
    {
        if($joint===[])return $part;
        $id=$a['origin'];$doc=$joint['original'];$members=$joint['member_cents'];ksort($members,SORT_NUMERIC);
        self::need(count($joint)===5&&count($members)>=2&&count($members)<=10
            &&self::uuid($joint['parent_request'])&&self::uuid($doc)
            &&CourseReceiptOwnershipJournal::sha($a['batch_sha256']??null)
            &&$a['request_id']===StudentWalletMultiOriginTransfer::childRequest($joint['parent_request'],$id)
            &&$joint['owner_request']===StudentWalletMultiOriginTransfer::childRequest($joint['parent_request'],array_key_last($members))
            &&isset($members[$id])&&$members[$id]===array_sum($a['parts'])
            &&$part['originals']===[$doc=>$members[$id]]
            &&self::sha(self::plan($a)['corrections'])===self::sha([$doc=>$joint['case']]));
        $total=0;foreach($members as $member=>$n){
            self::need(is_int($member)&&$member>0&&is_int($n)&&$n>0&&$n<=999999999999-$total);
            $total+=$n;
        }
        return ['originals'=>$a['request_id']===$joint['owner_request']?[$doc=>$total]:[],
            'slots'=>$part['slots'],'joint'=>$joint];
    }

    /** Reconcile the entire PREPARED reservation set against the current
     * verified partition before every native fiscal step and READY. Missing,
     * partial or substituted claims are not authority to issue or move money. */
    public static function assertPreparedPartition(PDO $db,array $a,array $part,array $journal):void
    {
        self::need($db->inTransaction());
        $prepared=$journal['FAC044_FISCAL_PREPARED']??null;
        $rows=self::rows($db,'SELECT RESOURCE_ID,RESULT,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON,ACTOR_ID,SOURCE_ENVIRONMENT
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? AND ACTION=?
            ORDER BY RESOURCE_ID LIMIT 101 FOR UPDATE',[self::RESERVATION,self::correlation($a),'FAC044_FISCAL_RESERVE']);
        if($prepared===null){self::need($rows===[]);return;}
        // MySQL JSON is free to reorder object properties. Hash nested
        // maps canonically (including all fields), never compare JSON key order.
        $expectedPrepared=['approval_sha256'=>self::sha($a),'partition'=>$part];
        self::need(self::sha(['body'=>$prepared['body']])===self::sha(['body'=>$expectedPrepared])
            &&count($rows)===count($part['originals']));
        $seen=[];
        foreach($rows as $row){
            $o=$row['RESOURCE_ID'];$n=$part['originals'][$o]??null;
            self::need(self::uuid($o)&&is_int($n)&&$n>0&&!isset($seen[$o])
                &&$row['RESULT']==='SUCCEEDED'&&$row['CAUSATION_ID']===$prepared['event']
                &&$row['ACTOR_ID']===$a['actor_id']&&$row['SOURCE_ENVIRONMENT']==='DEVELOPMENT');
            $expected=['request'=>$a['request_id'],'original'=>$o,'cents'=>$n,'approval_sha256'=>self::sha($a)];
            $actual=json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
            self::need(is_array($actual)&&self::sha(['body'=>$actual])===self::sha(['body'=>$expected])&&$row['AFTER_HASH']===self::sha($expected));
            $seen[$o]=true;
        }
    }

    private static function append(PDO $db,array $a,string $action,array $extra,?string $cause,array $audit):string
    {
        $b=['approval_sha256'=>self::sha($a)]+$extra;
        return (new SifAuditEventRepository())->append($db,['resource_type'=>self::RESOURCE,'resource_id'=>$a['request_id'],
            'correlation_id'=>self::correlation($a),'action'=>$action,'result'=>'SUCCEEDED','causation_id'=>$cause,
            'after_hash'=>self::sha($b),'changeset'=>$b]+$audit);
    }
    /** The durable pending claim prevents conflicting FAC044/UC071 fiscal
     * handoffs even when the original HTTP request loses its acknowledgement. */
    public static function assertReservation(PDO $db,string $o,?string $request,bool $scoped=false):void
    {
        $rows=self::rows($db,'SELECT CORRELATION_ID,RESULT,CAUSATION_ID,AFTER_HASH,CHANGESET_JSON FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? LIMIT 501 FOR UPDATE',
            [self::RESERVATION,$o,'FAC044_FISCAL_RESERVE']);
        if($rows===[])return;
        self::need($request!==null&&count($rows)<=500&&($scoped||count($rows)===1));
        $completed=$scoped?StudentWalletFiscalHandoff::completedClaims($db,$o):[];$seen=[];
        foreach($rows as $row){
            $b=json_decode($row['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);$owner=$b['request']??null;
            self::need(self::uuid($owner)&&!isset($seen[$owner])&&($owner===$request||isset($completed[$owner]))
                &&$row['CORRELATION_ID']==='FAC044|FISCAL|'.$owner&&$row['RESULT']==='SUCCEEDED'
                &&($b['original']??null)===$o&&is_int($b['cents']??null)&&$b['cents']>0
                &&CourseReceiptOwnershipJournal::sha($b['approval_sha256']??null)
                &&$row['AFTER_HASH']===self::sha($b)&&self::uuid($row['CAUSATION_ID']));
            $seen[$owner]=true;
        }
    }
    private static function reserve(PDO $db,array $a,array $part,string $event,array $audit,array $scoped=[]):void
    {
        foreach($part['originals'] as $o=>$n){
            $isScoped=in_array($o,$scoped,true);
            self::assertReservation($db,$o,$isScoped?$a['request_id']:null,$isScoped);
            self::need(self::rows($db,'SELECT UUID_EVENT FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION=? AND CORRELATION_ID=? LIMIT 1 FOR UPDATE',
                [self::RESERVATION,$o,'FAC044_FISCAL_RESERVE',self::correlation($a)])===[]);
            $b=['request'=>$a['request_id'],'original'=>$o,'cents'=>$n,'approval_sha256'=>self::sha($a)];
            (new SifAuditEventRepository())->append($db,['resource_type'=>self::RESERVATION,'resource_id'=>$o,
                'correlation_id'=>self::correlation($a),'action'=>'FAC044_FISCAL_RESERVE','result'=>'SUCCEEDED',
                'causation_id'=>$event,'after_hash'=>self::sha($b),'changeset'=>$b]+$audit);
        }
    }
    private static function actors(array $a,array $cfg,array $identity):array
    {
        self::need(getenv('SIF_ENV')==='development'&&($cfg['env']??null)==='development'
            &&($identity['actor_id']??null)===$a['actor_id']
            &&($cfg['fiscal_correction']['enabled']??false)===true&&($cfg['fiscal_correction']['workflow_enabled']??false)===true
            &&($cfg['rectification']['enabled']??false)===true);
        $actor=['actor_id'=>$a['actor_id'],'roles'=>$identity['roles']??[],'request_id'=>self::correlation($a)];
        return [InternalFiscalCorrectionScopeResolver::resolveForRectification($cfg,$actor),
            (new InternalInvoiceIssueScopeResolver($cfg['invoice_issue']['write_roles']??[]))->resolve($actor)];
    }
    private static function replacement(array $a,string $slot,array $v,array $actor,bool $first=false):array
    {
        $v['idempotency_key']=$first?Fac044UsocStudentTransfer::key($a['request_id'],$slot):self::key($a,$slot);$v['correlation_id']=self::correlation($a);
        return (new InvoicePayloadValidator())->validate((new InternalInvoiceIssuePayloadPolicy())->prepare($v,$actor));
    }
    /** Calculate only the native outputs that already exist with exactly
     * the signed idempotency payload; exclude those capacities from the
     * original approval digest, nothing else. */
    public static function existing(PDO $db,array $a,array $issuer,bool $first=false):array
    {
        $repo=new InvoiceRepository(new UuidGenerator(),new HashCalculator());$out=[];
        foreach(self::plan($a)['replacements'] as $slot=>$v){
            $payload=self::replacement($a,$slot,$v,$issuer,$first);
            $f=$repo->findByIdempotencyKey($db,$payload['idempotency_key'],true);
            if($f===null)continue;
            $payload['year']=(int)$f['ANY_FACT'];
            (new PayloadIdempotencyValidator())->assertMatches($payload,(string)$f['IDEMPOTENCY_PAYLOAD_HASH']);
            self::need(self::uuid($f['UUID_FACTURA']));$out[$slot]=$f['UUID_FACTURA'];
        }
        return $out;
    }
    public static function assertScope(array $a,array $scope,array $existing):void
    {
        $p=self::partition($a,$scope);
        foreach($existing as $slot=>$id){
            self::need(isset($p['slots'][$slot])&&self::uuid($id)
                &&($scope['terms']['destination_capacity'][$id]??null)===$p['slots'][$slot]);
            unset($scope['terms']['destination_capacity'][$id]);
        }
        self::need(hash_equals($a['scope_sha256'],self::sha($scope)));
    }
    /** Entire case set and replacement payloads validated before the first
     * irreversible effect, and again before each independently committed one. */
    public static function inspect(PDO $db,array $a,array $scope,array $cfg,array $identity,array $siblings=[],array $existingSiblings=[],array $joint=[]):array
    {
        self::need($db->inTransaction());[$fiscal,$issuer]=self::actors($a,$cfg,$identity);
        $p=self::plan($a);$part=self::partition($a,$scope);$j=self::checkpoint($db,$a);
        $reservation=self::reservationPartition($a,$part,$joint);
        self::assertPreparedPartition($db,$a,$reservation,$j);
        $first=$scope['terms']['first_usoc_student']??null;
        Fac044UsocStudentTransfer::assertPhysicalRoots($db,$scope);
        $existing=self::existing($db,$a,$issuer,$first!==null);
        self::need(isset($j['FAC044_FISCAL_PREPARED'])||$existing===[]);
        self::assertScope($a,self::withoutSiblings($scope,$siblings),$existing);
        // No unrelated existing destination F1 may be adopted.
        // Preexisting F1s are admissible only as separately validated V1/V2
        // siblings of this same signed batch (never inferred from capacity).
        self::need($existingSiblings===[]||(CourseReceiptOwnershipJournal::sha($a['batch_sha256']??null)
            &&!isset($scope['baseline'][$a['destination']]['shared_family'])&&array_is_list($existingSiblings)));
        foreach($existingSiblings as $doc)self::need(self::uuid($doc));
        $expected=array_merge(array_values($existing),array_keys($siblings),$existingSiblings);
        self::need(count($expected)===count(array_unique($expected)));
        StudentWalletFiscalHandoff::assertDestinationSet($db,$a['destination'],$scope['baseline'][$a['destination']],$expected,$first,$a['request_id']);
        $executor=new FiscalCorrectionCaseExecutor($db,$cfg);$repo=new FiscalCorrectionCaseRepository($db);$scoped=[];$nativeRectifications=[];
        foreach($p['corrections'] as $o=>$c){
            $doc=TransitionalCourseChangeFiscalHandoff::document($db,$o);
            InvoicePaymentReservationGuard::assertAvailable($db,$o);
            $case=$repo->load($c['case_uuid']);$proposal=$case['proposal']??[];
            $fiscalDelta=$joint===[]?$part['originals'][$o]:array_sum($joint['member_cents']);
            $claimRequest=$joint===[]?$a['request_id']:$joint['owner_request'];
            self::need($doc['TIPUS_FACTURA']==='F1'&&in_array($doc['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
                &&DecimalAmount::cents($doc['TOTAL'])>=$fiscalDelta
                &&($case['uuid_factura']??null)===$o&&($case['actor_id']??null)===$a['actor_id']&&($case['environment']??null)==='DEVELOPMENT'
                &&($case['proposal_fingerprint']??null)===$c['proposal_fingerprint']&&($proposal['decision']??null)==='RECTIFICATION'
                &&($proposal['target_uc']??null)==='UC-005'&&($proposal['plan']['correction']['mode']??null)==='DIFERENCIES'
                &&DecimalAmount::cents($proposal['plan']['invoice_payload']['totals']['total']??null)===-$fiscalDelta
                &&self::holder($proposal['plan']['invoice_payload']['billing']['nif']??null)===self::holder($doc['BILLING_NIF_CIF']));
            $proof=$proposal['plan']['invoice_payload']['grouped_uc004_correction']??$proposal['plan']['invoice_payload']['specialist_line_correction']??null;
            $isScoped=$proof!==null;
            self::need($joint===[]||$isScoped);
            TransitionalCourseChangeMultiFiscalHandoff::assertAvailable($db,$o,'',null,true,$claimRequest,$isScoped);
            if($isScoped)$scoped[]=$o;
            foreach(['payment','payments','payment_allocations','refund','refund_amount','credit','credit_amount'] as $field)
                self::need(!array_key_exists($field,$proposal['plan']['invoice_payload']));
            foreach($a['parts'] as $lot=>$n)if($scope['attributions'][$lot]['current_invoice_uuid']===$o)
                self::need(self::holder($doc['BILLING_NIF_CIF'])===self::holder($p['replacements'][$a['destinations'][$lot]]['billing']['nif']));
            $executor->assertCanExecute($fiscal,$case);
            (new InvoicePayloadValidator())->validate($proposal['plan']['invoice_payload']);
            $links=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 501 FOR UPDATE',[$o]);
            self::need(count($links)<=500&&($isScoped||count($links)<=1));
            $result=$links!==[]&&isset($j['FAC044_FISCAL_PREPARED'])?$executor->reconcile($fiscal,$case):null;
            $rect=$result['uuid_factura']??null;
            if($rect!==null){
                self::need(isset($j['FAC044_FISCAL_PREPARED'])&&in_array($rect,array_column($links,'UUID_FACTURA_RECTIFICATIVA'),true));
                $nativeRectifications[$o]=['rectification_invoice_uuid'=>$rect,
                    'classification_event_uuid'=>self::classification($db,$o,$c['case_uuid'])];
            }else{
                self::need(($isScoped||$links===[])&&($isScoped||$doc['ESTAT_FACTURA']==='ISSUED')
                    &&in_array($case['state']??null,['PROPOSED','CONFIRMED','EXECUTION_STARTED','EXECUTION_UNCERTAIN'],true)
                    &&($case['expires_at']??0)>time());
                (new FiscalCorrectionCaseSource($db,$cfg))->verify($fiscal,$case);
            }
            $members=$joint===[]?[]:array_keys($joint['member_cents']);
            $vector=StudentWalletFiscalHandoff::sourceDocument($db,$o,$a,$scope,$part['originals'][$o],$proof,$rect,
                $rect!==null?array_fill_keys($members,$rect):[], $rect===null?$members:[]);
            if($joint!==[])self::need(self::sha($vector)===self::sha($joint['member_cents']));
        }
        $preview=['cents'=>array_sum($a['parts']),'retained_cents'=>$scope['baseline'][$a['origin']]['before_cents']-array_sum($a['parts']),
            'target_after_cents'=>$scope['baseline'][$a['destination']]['before_cents']+array_sum($a['parts']),
            'invoice_count'=>count($part['slots']),'lot_count'=>count($a['parts'])];
        return ['checkpoint'=>$j,'partition'=>$reservation,'scoped_originals'=>$scoped,'native_rectifications'=>$nativeRectifications,'preview'=>$preview,'review_token'=>self::sha(['approval'=>self::sha($a),'scope'=>$a['scope_sha256'],'phase'=>'FISCAL'])];
    }
    public static function prepare(PDO $db,array $a,array $inspection,array $audit):void
    {
        $journal=self::checkpoint($db,$a);
        self::need($journal===$inspection['checkpoint']);
        self::assertPreparedPartition($db,$a,$inspection['partition'],$journal);
        if(isset($journal['FAC044_FISCAL_PREPARED']))return;
        $event=self::append($db,$a,'FAC044_FISCAL_PREPARED',['partition'=>$inspection['partition']],null,$audit);
        self::reserve($db,$a,$inspection['partition'],$event,$audit,$inspection['scoped_originals']??[]);
    }
    private static function classification(PDO $db,string $o,string $case):string
    {
        $rows=self::rows($db,"SELECT UUID_EVENT FROM sif_audit_event WHERE RESOURCE_TYPE='FACTURA'
            AND RESOURCE_ID=? AND CORRELATION_ID=? AND ACTION='FISCAL_CORRECTION_CLASSIFIED' AND RESULT='SUCCEEDED' LIMIT 2",[$o,$case]);
        self::need(count($rows)===1&&self::uuid($rows[0]['UUID_EVENT']));
        return $rows[0]['UUID_EVENT'];
    }

    /** No new fiscal effect on preview. The caller retains its WEB fence
     * across the native commits and reacquires the SIF row locks per step. */
    public static function execute(PDO $db,array $a,array $cfg,array $identity,array $audit,callable $check,bool $first=false):array
    {
        return self::executeChild($db,$a,$cfg,$identity,$check,[],$first);
    }

    private static function executeChild(PDO $db,array $a,array $cfg,array $identity,callable $check,array $shared=[],bool $first=false):array
    {
        self::need(!$db->inTransaction());[$fiscal,$issuer]=self::actors($a,$cfg,$identity);$p=self::plan($a);
        $service=FiscalCorrectionCaseRuntime::make($db,$cfg);$rects=[];$map=[];
        foreach($p['corrections'] as $o=>$c){
            $check();
            if($shared!==[]){
                self::need(count($p['corrections'])===1&&isset($shared[$o])&&count($shared)===1);
                $rects[$o]=$shared[$o];continue;
            }
            $dto=$service->confirm($fiscal,['action'=>'confirm_case']+$c);
            $r=$dto['result']['uuid_factura']??null;$classification=$dto['result']['decision_event_uuid']??null;
            self::need(($dto['state']??null)==='COMPLETED'&&($dto['result']['executor_uc']??null)==='UC-005'&&self::uuid($r));
            $actual=self::classification($db,$o,$c['case_uuid']);
            self::need($classification===null||$classification===$actual);$classification=$actual;
            self::need(self::uuid($classification));$rects[$o]=['rectification_invoice_uuid'=>$r,'classification_event_uuid'=>$classification];
        }
        $invoices=new InvoiceService(new TransactionRunner($db),new InvoicePayloadValidator(),new FiscalSequenceRepository(),
            new InvoiceRepository(new UuidGenerator(),new HashCalculator()),null,null,new PayloadIdempotencyValidator());
        foreach($p['replacements'] as $slot=>$v){
            $check();
            $payload=self::replacement($a,$slot,$v,$issuer,$first);
            $result=$first?Fac044UsocStudentTransfer::issue($invoices,$payload):$invoices->issueInvoice($payload);
            self::need(self::uuid($result['uuid_factura']??null));$map[$slot]=$result['uuid_factura'];
        }
        return ['documents'=>['corrections'=>$rects],'map'=>$map];
    }
    /** Execute the common native UC074 case ONCE per batch invocation.
     * On retry the canonical case reuses its native result; siblings issue
     * only their own stable-key F1s. Full parent inspection precedes every
     * native effect and also validates the common result before READY. */
    public static function executeBatch(PDO $db,array $parent,array $state,array $cfg,array $identity,array $audit,callable $check):array
    {
        self::assertBatch($parent,$state);
        $joint=StudentWalletMultiOriginTransfer::nativeJointPlan($parent);
        $children=$state['children'];$documents=[];$shared=[];
        if($joint!==[]){
            $owner=array_key_last($joint['member_cents']);
            $documents[$owner]=self::executeChild($db,$children[$owner],$cfg,$identity,$check);
            $shared=$documents[$owner]['documents']['corrections'];
        }
        foreach($children as $id=>$a){
            if(isset($documents[$id]))continue;
            $documents[$id]=$a['schema']===self::APPROVAL?self::executeChild($db,$a,$cfg,$identity,$check,$shared,$state['checks'][$id]['usoc_transfer']??false):[];
        }
        ksort($documents,SORT_NUMERIC);return $documents;
    }

    public static function resolved(array $a,array $scope,array $body,array $siblings=[]):array
    {
        $map=$body['map'];self::assertScope($a,self::withoutSiblings($scope,$siblings),$map);$plan=self::plan($a);
        self::need(array_diff_key($plan['replacements'],$map)===[]&&count(array_unique($map))===count($plan['replacements']));
        $a['schema']=StudentWalletFiscalHandoff::APPROVAL;$a['fiscal_resolved']=true;$a['fiscal_documents']=$body['documents'];
        unset($a['fiscal_issue_plan']);foreach($a['destinations'] as &$slot)$slot=$map[$slot];unset($slot);
        $a['scope_sha256']=self::sha($scope);StudentWalletFiscalHandoff::partition($a,$scope);return $a;
    }
    public static function ready(PDO $db,array $a,array $scope,array $body,array $audit):array
    {
        $j=self::checkpoint($db,$a);self::need(isset($j['FAC044_FISCAL_PREPARED'])&&!isset($j['FAC044_FISCAL_READY']));
        self::assertPreparedPartition($db,$a,self::partition($a,$scope),$j);
        $resolved=self::resolved($a,$scope,$body);
        StudentWalletFiscalHandoff::facts($db,$resolved,$scope);
        self::append($db,$a,'FAC044_FISCAL_READY',$body,$j['FAC044_FISCAL_PREPARED']['event'],$audit);
        return $resolved;
    }

    /** Only the newly issued, exact V3 sibling outputs may be removed
     * from an independently signed V1 or V2 capacity observation. Existing
     * balances, roots, corrections and signed destination invoices stay unchanged. */
    public static function assertExistingSiblingScope(array $a,array $scope,array $outputs):void
    {
        self::need(in_array($a['schema']??null,['FAC044_FREE_SCOPED_APPROVAL_V1',StudentWalletFiscalHandoff::APPROVAL],true)
            &&($a['fiscal_resolved']??null)===true
            &&CourseReceiptOwnershipJournal::sha($a['batch_sha256']??null)
            &&!isset($scope['baseline'][$a['destination']]['shared_family'])
            &&array_intersect(array_values($a['destinations']),array_keys($outputs))===[]);
        self::need(hash_equals($a['scope_sha256'],self::sha(self::withoutSiblings($scope,$outputs))));
    }

    private static function withoutSiblings(array $scope,array $siblings):array
    {
        foreach($siblings as $doc=>$amount){
            self::need(self::uuid($doc)&&is_int($amount)&&$amount>0
                &&($scope['terms']['destination_capacity'][$doc]??null)===$amount);
            unset($scope['terms']['destination_capacity'][$doc]);
        }
        return $scope;
    }

    /** Only invoices recovered by native idempotency key and payload hash
     * can be excluded from a sibling's original signed capacity snapshot. */
    public static function outputs(PDO $db,array $child,array $cfg,array $identity,bool $first=false):array
    {
        [, $issuer]=self::actors($child,$cfg,$identity);
        return self::existing($db,$child,$issuer,$first);
    }

    private static function assertBatch(array $parent,array $state):void
    {
        $children=$parent['children'];$digest=self::sha($parent);
        foreach($children as $id=>$a)$children[$id]['batch_sha256']=$digest;
        self::need($children===$state['children']&&array_keys($children)===array_keys($state['checks']));
        $joint=StudentWalletMultiOriginTransfer::nativeJointPlan($parent);
        foreach($children as $id=>$a){
            if($a['schema']===self::APPROVAL){
                $part=$state['checks'][$id]['partition'];
                if($joint!==[]){
                    $slots=[];foreach($a['parts'] as $lot=>$n){
                        $slot=$a['destinations'][$lot];$slots[$slot]=($slots[$slot]??0)+$n;
                    }
                    ksort($slots,SORT_STRING);
                    $expected=self::reservationPartition($a,['originals'=>[$joint['original']=>$joint['member_cents'][$id]],'slots'=>$slots],$joint);
                    self::need(self::sha($part)===self::sha($expected)
                        &&($state['checks'][$id]['scoped_originals']??[])===[$joint['original']]);
                }else self::need(!isset($part['joint']));
                continue;
            }
            $check=$state['checks'][$id];
            if($a['schema']===StudentWalletFiscalHandoff::APPROVAL){
                // Adopt no new fiscal effect. Reserve the exact originals
                // already verified by the native V2 facts against this request.
                $part=$check['partition'];$orig=$part['originals']??[];
                self::need($part===['originals'=>$orig,'slots'=>[]]
                    &&array_keys($orig)===array_keys($a['fiscal_documents']['corrections'])
                    &&array_sum($orig)===array_sum($a['parts']));
                foreach($orig as $n)self::need(is_int($n)&&$n>0);
                self::need(array_diff($check['scoped_originals']??[],array_keys($orig))===[]);
            }else self::need($a['schema']==='FAC044_FREE_SCOPED_APPROVAL_V1'
                &&$check['partition']===['originals'=>[],'slots'=>[]]);
        }
    }

    public static function prepareBatch(PDO $db,array $parent,array $state,array $audit):void
    {
        self::assertBatch($parent,$state);
        self::need(self::checkpoint($db,$parent)===$state['journal']);
        if($state['journal']!==[]){
            foreach($state['children'] as $id=>$a){
                $j=self::checkpoint($db,$a);
                self::need(array_keys($j)===array_keys($state['journal']));
                self::assertPreparedPartition($db,$a,$state['checks'][$id]['partition'],$j);
            }
            return;
        }
        self::append($db,$parent,'FAC044_FISCAL_PREPARED',[],null,$audit);
        foreach($state['children'] as $id=>$a)self::prepare($db,$a,$state['checks'][$id],$audit);
    }

    /** The common native output must be exactly the result re-read from
     * UC074/005 for every member, with disjoint F1 output identities. */
    public static function assertJointReadyDocuments(array $parent,array $state,array $documents):void
    {
        $joint=StudentWalletMultiOriginTransfer::nativeJointPlan($parent);if($joint===[])return;
        $common=null;$invoices=[];$doc=$joint['original'];
        foreach($state['children'] as $id=>$a){
            $out=$documents[$id]??[];$corrections=$out['documents']['corrections']??[];
            self::need(array_keys($corrections)===[$doc]
                &&self::sha($corrections)===self::sha($state['checks'][$id]['native_rectifications']??[])
                &&($common===null||self::sha($corrections)===self::sha($common)));
            $c=$corrections[$doc];$r=$c['rectification_invoice_uuid']??null;$k=$c['classification_event_uuid']??null;
            self::need(self::uuid($r)&&self::uuid($k)&&count(array_unique([$doc,$r,$k,$joint['case']['case_uuid']]))===4);
            $common=$corrections;
            $map=$out['map']??[];$slots=self::plan($a)['replacements'];
            self::need(array_diff_key($map,$slots)===[]&&array_diff_key($slots,$map)===[]);
            foreach($map as $invoice){
                self::need(self::uuid($invoice)&&!isset($invoices[$invoice])&&!in_array($invoice,[$doc,$r,$k,$joint['case']['case_uuid']],true));
                $invoices[$invoice]=true;
            }
        }
    }

    /** All facts have passed the same aggregate inspection as the monetary
     * commit. Publish the entire set in the caller's single SIF transaction. */
    public static function readyBatch(PDO $db,array $parent,array $state,array $documents,array $audit):void
    {
        self::assertBatch($parent,$state);
        self::need(array_keys($documents)===array_keys($state['children'])
            &&self::checkpoint($db,$parent)===$state['journal']);
        self::assertJointReadyDocuments($parent,$state,$documents);
        foreach($state['children'] as $id=>$a)
            self::need(is_array($documents[$id])&&($a['schema']===self::APPROVAL||$documents[$id]===[]));
        $journals=[];
        foreach($state['children']+['parent'=>$parent] as $id=>$a){
            $j=self::checkpoint($db,$a);
            self::need(isset($j['FAC044_FISCAL_PREPARED'])&&!isset($j['FAC044_FISCAL_READY']));
            if($id!=='parent')self::assertPreparedPartition($db,$a,$state['checks'][$id]['partition'],$j);
            $journals[$id]=$j;
        }
        // Verify every child before appending any READY event.
        foreach($state['children']+['parent'=>$parent] as $id=>$a)
            self::append($db,$a,'FAC044_FISCAL_READY',$id==='parent'?[]:$documents[$id],
                $journals[$id]['FAC044_FISCAL_PREPARED']['event'],$audit);
    }
}
