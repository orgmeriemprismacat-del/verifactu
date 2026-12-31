<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{LegacyUsocSnapshotRepository,PaymentRepository,SifAuditEventRepository,UsocFinancingCaseRepository};

/** DEV only. One fully retained, rectified entity receipt to one unpaid
 * entity F1. No credit, bank charge, enrollment movement or WEB projection. */
final class Fac044UsocEntityTransfer
{
    private const RESOURCE='FAC044_USOC_ENTITY_TRANSFER';
    private const TYPE='FAC044_USOC_ENTITY';
    private static ?array $active=null;

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('USOC entity transfer requires reconciled independent evidence');}

    public static function handles(mixed $a):bool
    {return in_array($a,['preview_usoc_entity_transfer','confirm_usoc_entity_transfer','recover_usoc_entity_transfer'],true);}

    public static function parse(array $cmd):array
    {
        $s=$cmd['selected']??null;$from=$cmd['origin']??null;$to=$s['id']??null;
        $confirm=($cmd['action']??null)==='confirm_usoc_entity_transfer';
        self::need(self::handles($cmd['action']??null)&&count($cmd)===($confirm?5:4)
            &&CourseReceiptOwnershipJournal::uuid($cmd['request_id']??null)
            &&is_array($s)&&count($s)===2&&is_string($s['dni']??null)&&trim($s['dni'])!==''&&strlen($s['dni'])<=32
            &&is_int($from)&&is_int($to)&&min($from,$to)>0&&max($from,$to)<=2147483647&&$from!==$to
            &&(!$confirm||CourseReceiptOwnershipJournal::sha($cmd['review_token']??null)));
        return [$cmd['request_id'],$from,$to,$s['dni']];
    }

    private static function hash(array $data):string{return TransitionalCourseChangeEventBinding::digest($data);}
    private static function key(string $request):string{return 'FAC044|ENTITY|'.$request;}

    /** Reserve both the key and allocation type even on a generic payment route. */
    public static function owns(PDO $db,array $p):bool
    {
        $key=$p['idempotency_key']??'';
        $reserved=str_starts_with(strtoupper(trim((string)$key)),'FAC044|ENTITY|');
        foreach($p['allocations']??[] as $a)
            if(strtoupper(trim((string)($a['allocation_type']??'')))===self::TYPE)self::need($reserved);
        if(!$reserved)return false;
        $a=$p['allocations'][0]??[];
        self::need($db->inTransaction()&&self::$active===[$db,$key,$a['uuid_factura']??null,$p['amount']??null]
            &&count($p['allocations'])===1&&$p['movement_type']==='COMPENSATION'&&$p['method']==='COMPENSACIO'
            &&$a['allocation_type']===self::TYPE&&$a['amount']===$p['amount']&&!isset($p['idpag'])&&!isset($p['target_invoice_line_id']));
        return true;
    }

    public static function event(PDO $db,string $invoice):?array
    {
        $rows=RefundRegistrationSql::rows($db,"SELECT RESOURCE_ID,ACTOR_ID,CORRELATION_ID,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='ENTITY_REALLOCATED' AND RESULT='SUCCEEDED' LIMIT 2 FOR UPDATE",
            [self::RESOURCE,$invoice]);
        if(!$rows)return null;
        self::need(count($rows)===1);
        $r=$rows[0];$b=json_decode($r['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
        self::need(self::hash($b)===$r['AFTER_HASH']&&$b['actor']===$r['ACTOR_ID']&&self::key($b['request'])===$r['CORRELATION_ID']
            &&in_array($invoice,[$b['source'],$b['target']],true));
        return $b;
    }

    /** Rebuild exactly the scope shown before the write, without trusting a
     * new WEB balance or requiring a still-live signature to read a receipt. */
    public static function originalToken(array $body):string
    {
        self::need(CourseReceiptOwnershipJournal::uuid($body['payment']??null)
            &&CourseReceiptOwnershipJournal::sha($body['approval_sha256']??null)
            &&is_string($body['approval_ref']??null)&&trim($body['approval_ref'])!=='');
        unset($body['payment'],$body['approval_ref'],$body['approval_sha256']);
        return self::hash($body);
    }

    private static function verify(PDO $db,array $b):void
    {
        self::need($db->inTransaction()&&is_int($b['cents'])&&$b['cents']>0
            &&$b['source']!==$b['target']&&$b['charge']!==$b['payment']);
        $links=RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$b['source']]);
        self::need(count($links)===1&&$links[0]['UUID_FACTURA_RECTIFICATIVA']===$b['rectification']);
        foreach(['source','target'] as $side){
            $case=(new UsocFinancingCaseRepository(new UuidGenerator()))->findByEntityInvoice($db,$b[$side],true);
            self::need($case!==null&&$case['UUID_CASE']===$b[$side==='source'?'origin_case':'target_case']
                &&(int)$case['ID_INSC']===$b[$side==='source'?'from':'to']
                &&DecimalAmount::cents($case['ENTITY_AMOUNT'])===$b['cents']);
            $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$b[$side]);
            self::need($frozen['record']['hash']===$b[$side.'_hash']
                &&DecimalAmount::cents($frozen['payload']['totals']['total'])===$b['cents']);
            $event=self::event($db,$b[$side]);
            self::need($event!==null&&self::hash($event)===self::hash($b));
            $rows=RefundRegistrationSql::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,p.IDEMPOTENCY_KEY,p.IDPAG,p.METODE,p.SOURCE_CHANNEL,
                a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,(SELECT COUNT(*) FROM payment_allocation x WHERE x.UUID_PAYMENT=p.UUID_PAYMENT) AS N
                FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE",[$b[$side]]);
            self::need(count($rows)===1);$r=$rows[0];
            self::need($r['ESTAT']==='CONFIRMED'&&$r['IDPAG']===null&&(int)$r['N']===1
                &&DecimalAmount::cents($r['IMPORT'])===$b['cents']&&DecimalAmount::cents($r['IMPORT_ASSIGNAT'])===$b['cents']
                &&($side==='source'?($r['TIPUS_MOVIMENT']==='CHARGE'&&$r['UUID_PAYMENT']===$b['charge']&&$r['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'):
                ($r['TIPUS_MOVIMENT']==='COMPENSATION'&&$r['METODE']==='COMPENSACIO'&&$r['SOURCE_CHANNEL']==='INTRANET'&&$r['UUID_PAYMENT']===$b['payment']&&$r['IDEMPOTENCY_KEY']===self::key($b['request'])&&$r['TIPUS_ASSIGNACIO']===self::TYPE)));
        }
        self::need(!RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT IN (?,?) LIMIT 1 FOR UPDATE',[$b['payment'],$b['charge']]));
    }

    public static function posted(PDO $db,string $invoice):?array
    {
        $b=self::event($db,$invoice);
        if($b!==null)self::verify($db,$b);
        return $b;
    }

    private static function approval(PDO $db,array $config,string $request,string $digest):array
    {
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($config['approval_directory']);
        $path=$dir.'/usoc-entity-transfer-'.$request.'.json';
        self::need(!is_writable($dir)&&!is_writable($path));
        $env=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($path,65536),true,8,JSON_THROW_ON_ERROR);
        $payload=base64_decode($env['payload'],true);$signature=base64_decode($env['signature'],true);
        self::need(is_string($payload)&&is_string($signature)&&openssl_verify($payload,$signature,$config['approval_public_key'],OPENSSL_ALGO_SHA256)===1);
        $a=json_decode($payload,true,8,JSON_THROW_ON_ERROR);$now=CourseReceiptOwnershipJournal::clock($db);
        self::need($a['schema']==='FAC044_USOC_ENTITY_APPROVAL_V1'&&$a['scope_sha256']===$digest&&$a['request_id']===$request
            &&$a['entity_consent']===true&&is_string($a['approval_ref'])&&trim($a['approval_ref'])!==''&&strlen($a['approval_ref'])<=160
            &&CourseReceiptOwnershipJournal::date($a['valid_from'])&&CourseReceiptOwnershipJournal::date($a['valid_until'])
            &&$a['valid_from']<=$now&&$now<$a['valid_until']);
        return ['approval_ref'=>$a['approval_ref'],'approval_sha256'=>hash('sha256',$payload)];
    }

    public static function run(PDO $db,PDO $web,UsocEntityPendingRefund $owner,array $cmd,array $baseline,string $actor,array $audit,callable $config):array
    {
        [$request,$from,$to]=self::parse($cmd);
        self::need($db->inTransaction()&&$web->inTransaction()&&UsocEntityRefundOwner::selected());
        $repo=new UsocFinancingCaseRepository(new UuidGenerator());
        $a=$repo->findByInscriptionAndIdpag($db,$from,$baseline[$from]['idpag'],true);
        $b=$repo->findByInscriptionAndIdpag($db,$to,$baseline[$to]['idpag'],true);
        $source=$a['UUID_ENTITY_INVOICE']??null;$target=$b['UUID_ENTITY_INVOICE']??null;
        self::need(CourseReceiptOwnershipJournal::uuid($source)&&CourseReceiptOwnershipJournal::uuid($target)
            &&$source!==$target&&$a['IDPAG']!==$b['IDPAG']);
        self::need($a['UUID_STUDENT_INVOICE']!==$b['UUID_STUDENT_INVOICE']
            &&count(array_unique([$source,$target,$a['UUID_STUDENT_INVOICE'],$b['UUID_STUDENT_INVOICE']]))===4);
        $scope=compact('request','actor','from','to','source','target')+['origin_case'=>$a['UUID_CASE'],'target_case'=>$b['UUID_CASE']];
        $reply=['ok'=>true,'request_id'=>$request,'origin'=>$from,'destination'=>$to];
        $done=self::posted($db,$source);
        if($done!==null){
            foreach($scope as $k=>$v)self::need($done[$k]===$v);
            if($cmd['action']==='confirm_usoc_entity_transfer')
                self::need(hash_equals(self::originalToken($done),$cmd['review_token']));
            self::need(count(RefundRegistrationSql::rows($db,'SELECT case_id FROM pending_refund_access WHERE case_id=? AND actor_id=? FOR UPDATE',[$done['case_id'],$actor]))===1);
            return $reply+['status'=>'APPLIED','amount_cents'=>$done['cents'],'payment'=>$done['payment'],'scope_sha256'=>self::originalToken($done)];
        }
        self::need($cmd['action']!=='recover_usoc_entity_transfer'&&self::event($db,$target)===null
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDEMPOTENCY_KEY=? FOR UPDATE',[self::key($request)]));
        $ctx=$owner->transferSource($actor,$source);$src=$ctx['account'];$r=$ctx['fiscal']['uuid'];
        $dst=UsocEntityRefundOwner::lockedAccount($db,$to,$target);
        UsocEntityInvoiceLinkScope::transferTarget($db,$web,$target,$b);
        $quote=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,(int)$b['IDPAG'],$to);
        $cents=$src['total_cents'];
        self::need($cents>0&&$src['available_cents']===$cents&&count($src['entries'])===1&&$src['entries'][0]['TIPUS_MOVIMENT']==='CHARGE'
            &&$dst['total_cents']===$cents&&$dst['entries']===[]&&$b['STATUS']==='ENTITY_INVOICED'
            &&$quote['usoc']['entity_amount']===$b['ENTITY_AMOUNT']&&$quote['usoc']['student_amount']===$b['STUDENT_AMOUNT']
            &&$baseline[$to]['before_cents']===DecimalAmount::cents($b['STUDENT_AMOUNT']));
        $nif=static fn(array $v)=>strtoupper(trim((string)($v['document']['payload']['billing']['nif']??'')));
        self::need($nif($src)!==''&&$nif($src)===$nif($dst));
        $sourceHeader=InvoicePaymentLinkService::one($db,'SELECT ESTAT_FACTURA,ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$source]);
        self::need($sourceHeader&&$sourceHeader['ESTAT_FACTURA']==='RECTIFIED'&&$sourceHeader['ESTAT_COBRAMENT']==='PAID');
        $rect=InvoicePaymentLinkService::one($db,'SELECT TOTAL,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$r]);
        self::need($rect&&$rect['ESTAT_FACTURA']==='ISSUED'&&DecimalAmount::cents($rect['TOTAL'])===-$cents
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN IN (?,?,?) FOR UPDATE',[$source,$r,$target])
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$r])
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA IN (?,?) FOR UPDATE',[$r,$target]));
        $scope+=['cents'=>$cents,'charge'=>$src['entries'][0]['UUID_PAYMENT'],'rectification'=>$r,'holder_sha256'=>hash('sha256',$nif($src)),
            'case_id'=>$ctx['case']['case_id'],'version'=>(int)$ctx['case']['version'],'source_hash'=>$src['invoice_hash'],'target_hash'=>$dst['invoice_hash'],
            'baseline_sha256'=>self::hash($baseline),'contract_sha256'=>self::hash($quote['usoc'])];
        $token=self::hash($scope);
        if($cmd['action']==='preview_usoc_entity_transfer')return $reply+['status'=>'REVIEW','amount_cents'=>$cents,'review_token'=>$token,
            'source_number'=>$src['document']['invoice']['num_visible'],'target_number'=>$dst['document']['invoice']['num_visible']];
        self::need(hash_equals($token,$cmd['review_token']));
        $approval=self::approval($db,$config(),$request,$token);
        $amount=DecimalAmount::format($cents);$key=self::key($request);
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        self::need(self::$active===null);self::$active=[$db,$key,$target,$amount];
        try{
            $result=$writer->registerPaymentInTransaction($db,['idempotency_key'=>$key,'movement_type'=>'COMPENSATION','method'=>'COMPENSACIO',
                'source_channel'=>'INTRANET','amount'=>$amount,'movement_date'=>substr(CourseReceiptOwnershipJournal::clock($db),0,19),
                'allocations'=>[['uuid_factura'=>$target,'amount'=>$amount,'allocation_type'=>self::TYPE]]]);
        }finally{self::$active=null;}
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $body=$scope+$approval+['payment'=>$result['uuid_payment']];
        foreach([$source,$target] as $invoice)(new SifAuditEventRepository())->append($db,[
            'resource_type'=>self::RESOURCE,'resource_id'=>$invoice,'action'=>'ENTITY_REALLOCATED','result'=>'SUCCEEDED',
            'correlation_id'=>$key,'after_hash'=>self::hash($body),'changeset'=>$body]+$audit);
        self::need(hash_equals(self::originalToken($body),$token));
        self::verify($db,$body);
        $afterSource=UsocEntityRefundOwner::lockedAccount($db,$from,$source);
        $afterTarget=UsocEntityRefundOwner::lockedAccount($db,$to,$target);
        self::need($afterSource['available_cents']===0&&$afterSource['paid_cents']===0
            &&$afterTarget['available_cents']===0&&$afterTarget['paid_cents']===$cents);
        $updated=(new UsocCaseReconciler($repo))->reconcile($db,$to,(int)$b['IDPAG']);
        self::need($updated['STATUS']==='FINANCING_RECONCILED'&&$updated['ENTITY_PAYMENT_STATUS']==='PAID'
            &&self::approval($db,$config(),$request,$token)===$approval);
        return $reply+['status'=>'APPLIED','amount_cents'=>$cents,'payment'=>$body['payment'],'scope_sha256'=>$token];
    }
}
