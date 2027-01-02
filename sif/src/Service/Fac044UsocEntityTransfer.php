<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\DecimalAmount;
use Prisma\Sif\Domain\PaymentStatusCalculator;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\{LegacyUsocSnapshotRepository,PaymentRepository,SifAuditEventRepository,UsocFinancingCaseRepository};

/** DEV only. Reassign a retained, rectified entity receipt to a pending
 * entity F1. No credit, bank charge, enrollment movement or WEB projection. */
final class Fac044UsocEntityTransfer
{
    private const RESOURCE='FAC044_USOC_ENTITY_TRANSFER';
    private const TYPE='FAC044_USOC_ENTITY';
    private static ?array $active=null;

    private static function need(bool $ok):void
    {if(!$ok)throw new \DomainException('USOC entity transfer requires reconciled independent evidence');}

    public static function handles(mixed $a):bool
    {return in_array($a,['history_usoc_entity_transfer','preview_usoc_entity_transfer','confirm_usoc_entity_transfer','recover_usoc_entity_transfer'],true);}

    public static function parse(array $cmd):array
    {
        $s=$cmd['selected']??null;$from=$cmd['origin']??null;$to=$s['id']??null;
        $confirm=($cmd['action']??null)==='confirm_usoc_entity_transfer';
        $partial=array_key_exists('amount_cents',$cmd);
        if($partial)self::need(($cmd['action']??null)!=='recover_usoc_entity_transfer'&&is_int($cmd['amount_cents'])
            &&$cmd['amount_cents']>0&&$cmd['amount_cents']<=999999999999);
        $explicit=array_key_exists('funding',$cmd);
        if($explicit){
            self::need(($cmd['action']??null)!=='recover_usoc_entity_transfer'&&$partial
                &&is_array($cmd['funding'])&&$cmd['funding']!==[]);
            foreach($cmd['funding'] as $uuid=>$value)
                self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&is_int($value)&&$value>0&&$value<=$cmd['amount_cents']);
            self::need(array_sum($cmd['funding'])===$cmd['amount_cents']);
        }
        self::need(self::handles($cmd['action']??null)&&$cmd['action']!=='history_usoc_entity_transfer'&&count($cmd)===($confirm?5:4)+(int)$partial+(int)$explicit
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

    public static function hasEvents(PDO $db,string $invoice):bool
    {
        return self::events($db,$invoice)!==[];
    }

    private static function events(PDO $db,string $invoice):array
    {
        self::need($db->inTransaction());
        $rows=RefundRegistrationSql::rows($db,"SELECT ACTOR_ID,CORRELATION_ID,AFTER_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND RESOURCE_ID=? AND ACTION='ENTITY_REALLOCATED' AND RESULT='SUCCEEDED' ORDER BY ID DESC FOR UPDATE",
            [self::RESOURCE,$invoice]);
        $out=[];
        foreach($rows as $r){
            $b=json_decode($r['CHANGESET_JSON'],true,16,JSON_THROW_ON_ERROR);
            self::need(self::hash($b)===$r['AFTER_HASH']&&$b['actor']===$r['ACTOR_ID']
                &&CourseReceiptOwnershipJournal::uuid($b['request'])&&self::key($b['request'])===$r['CORRELATION_ID']
                &&in_array($invoice,[$b['source'],$b['target']],true)&&!isset($out[$b['request']]));
            self::originalToken($b);
            $out[$b['request']]=$b;
        }
        return $out;
    }

    /** Bind the exact original charge slices to the independently signed scope. */
    public static function slices(array $available,int $cents,?array $selected=null):array
    {
        foreach($available as $balance)self::need(is_int($balance)&&$balance>=0);
        $available=array_filter($available);
        self::need($cents>0&&$cents<=array_sum($available));
        if($selected===null){
            if($cents===array_sum($available))return $available;
            self::need(count($available)===1);
            return [array_key_first($available)=>$cents];
        }
        foreach($selected as $uuid=>$value)
            self::need(is_int($value)&&$value>0&&$value<=($available[$uuid]??0));
        self::need(array_sum($selected)===$cents);
        return $selected;
    }

    /** Conserve every original charge independently, even when paths merge.
     * Each vertex must be reachable in topological order (no cycles). */
    public static function reconcileGraph(array $edges,array $totals,array $roots,array $refunds):array
    {
        $nodes=[];$payments=[];$children=[];$degree=[];$queue=[];
        foreach($totals as $id=>$total){
            self::need(is_int($total)&&$total>0&&$total<=999999999999);
            $nodes[$id]=['received'=>0,'spent'=>0,'refunded'=>0,'funding'=>[]];
            $degree[$id]=0;
            if(isset($roots[$id])){
                foreach($roots[$id] as $charge=>$value){
                    self::need(!isset($payments[$charge])&&is_int($value)&&$value>0);
                    $payments[$charge]=true;
                    $nodes[$id]['funding'][$charge]=$value;
                }
                self::need(array_sum($roots[$id])===$total);
                $nodes[$id]['received']=$total;
                $queue[]=$id;
            }
        }
        foreach($edges as $edge){
            $s=$edge['source'];$t=$edge['target'];$amount=$edge['cents'];
            self::need(isset($nodes[$s],$nodes[$t])&&$s!==$t&&!isset($roots[$t])
                &&is_int($amount)&&$amount>0&&!isset($payments[$edge['payment']]));
            $payments[$edge['payment']]=true;
            $children[$s][]=$edge;
            $degree[$t]++;
            $nodes[$s]['spent']+=$amount;
            $nodes[$t]['received']+=$amount;
        }
        $visited=0;
        while($queue){
            $id=array_pop($queue);
            $visited++;
            $received=$nodes[$id]['received'];$spent=$nodes[$id]['spent'];
            self::need($received<=$totals[$id]&&$spent<=$received&&(!$spent||$received===$totals[$id]));
            foreach($children[$id]??[] as $edge){
                $t=$edge['target'];
                $parts=$edge['funding']??[$edge['charge']=>$edge['cents']];
                self::need(array_sum($parts)===$edge['cents']);
                foreach($parts as $charge=>$amount){
                    self::need(is_int($amount)&&$amount>0&&($nodes[$id]['funding'][$charge]??0)>=$amount);
                    $nodes[$id]['funding'][$charge]-=$amount;
                    $nodes[$t]['funding'][$charge]=($nodes[$t]['funding'][$charge]??0)+$amount;
                }
                if(--$degree[$t]===0)$queue[]=$t;
            }
            foreach($refunds[$id]??[] as $charge=>$amount){
                self::need(!$spent&&!isset($roots[$id])&&is_int($amount)&&$amount>0&&($nodes[$id]['funding'][$charge]??0)>=$amount);
                $nodes[$id]['funding'][$charge]-=$amount;
                $nodes[$id]['refunded']+=$amount;
            }
            $nodes[$id]['remaining']=array_sum($nodes[$id]['funding']);
            self::need($nodes[$id]['remaining']===$received-$spent-$nodes[$id]['refunded']);
        }
        self::need($visited===count($nodes));
        return $nodes;
    }

    private static function refundCharge(PDO $db,string $invoice,string $payment,string $key,int $amount):string
    {
        $rows=RefundRegistrationSql::rows($db,"SELECT c.case_id,e.allocation_json FROM pending_refund_case c
            JOIN pending_refund_event e ON e.case_id=c.case_id WHERE c.origin_key=? AND e.action_name='usoc_entity_return' FOR UPDATE",
            [hash('sha256','UC013|ENTITY|'.$invoice,true)]);
        $charge=null;
        foreach($rows as $row){
            $event=json_decode($row['allocation_json'],true,16,JSON_THROW_ON_ERROR);
            if($event['uuid_payment']!==$payment)continue;
            self::need($charge===null&&$event['schema']==='FAC044_USOC_ENTITY_TERMINAL_V1'&&$event['cents']===$amount
                &&$key==='FAC044|USOC|'.hash('sha256',$row['case_id'].'|'.$event['evidence_id'])
                &&CourseReceiptOwnershipJournal::uuid($event['transfer_charge']??null));
            $charge=$event['transfer_charge'];
        }
        self::need($charge!==null);
        return $charge;
    }

    /** Lock both journal copies and every allocation, including siblings, so
     * a prior payment cannot fund two independent branches in excess. */
    public static function posted(PDO $db,string $invoice):?array
    {
        $queue=[$invoice];$headers=[];$events=[];$edges=[];$totals=[];$incoming=[];$refunds=[];
        while($queue){
            $id=array_pop($queue);
            if(isset($events[$id]))continue;
            $events[$id]=self::events($db,$id);
            if(!$events[$id]&&$id===$invoice)return null;
            self::need($events[$id]!==[]);
            $case=(new UsocFinancingCaseRepository(new UuidGenerator()))->findByEntityInvoice($db,$id,true);
            $headers[$id]=InvoicePaymentLinkService::one($db,
                'SELECT TOTAL,ESTAT_FACTURA,ESTAT_COBRAMENT,TIPUS_FACTURA,TIPUS_SERIE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$id]);
            $doc=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$id);
            $totals[$id]=DecimalAmount::cents($doc['payload']['totals']['total']);
            $nif=strtoupper(trim((string)($doc['payload']['billing']['nif']??'')));
            self::need($headers[$id]&&$headers[$id]['TIPUS_FACTURA']==='F1'&&$headers[$id]['TIPUS_SERIE']==='A'
                &&in_array($headers[$id]['ESTAT_FACTURA'],['ISSUED','RECTIFIED'],true)
                &&DecimalAmount::cents($headers[$id]['TOTAL'])===$totals[$id]);
            self::need($case!==null&&$totals[$id]===DecimalAmount::cents($case['ENTITY_AMOUNT'])&&$nif!=='');
            foreach($events[$id] as $request=>$b){
                $out=$id===$b['source'];
                self::need($case['UUID_CASE']===$b[$out?'origin_case':'target_case']
                    &&(int)$case['ID_INSC']===$b[$out?'from':'to']&&$doc['record']['hash']===$b[$out?'source_hash':'target_hash']
                    &&hash('sha256',$nif)===$b['holder_sha256']);
                if($out){
                    $links=RefundRegistrationSql::rows($db,'SELECT r.UUID_FACTURA_RECTIFICATIVA,f.TOTAL,f.ESTAT_FACTURA
                        FROM factura_rectificacio r JOIN factura f ON f.UUID_FACTURA=r.UUID_FACTURA_RECTIFICATIVA
                        WHERE r.UUID_FACTURA_RECTIFICADA=? FOR UPDATE',[$id]);
                    self::need($headers[$id]['ESTAT_FACTURA']==='RECTIFIED'&&count($links)===1
                        &&$links[0]['UUID_FACTURA_RECTIFICATIVA']===$b['rectification']
                        &&$links[0]['ESTAT_FACTURA']==='ISSUED'&&DecimalAmount::cents($links[0]['TOTAL'])===-$totals[$id]);
                }else $incoming[$id][$b['payment']]=$b;
                if(isset($edges[$request]))self::need(self::hash($edges[$request])===self::hash($b));
                $edges[$request]=$b;
                $queue[]=$b[$out?'target':'source'];
            }
        }
        foreach($edges as $request=>$b){
            self::need(isset($events[$b['source']][$request],$events[$b['target']][$request])
                &&self::hash($events[$b['source']][$request])===self::hash($events[$b['target']][$request]));
        }
        $roots=[];
        foreach($totals as $id=>$total){
            $rows=RefundRegistrationSql::rows($db,"SELECT p.UUID_PAYMENT,p.TIPUS_MOVIMENT,p.ESTAT,p.IMPORT,p.IDEMPOTENCY_KEY,p.IDPAG,p.METODE,p.SOURCE_CHANNEL,
                a.IMPORT_ASSIGNAT,a.TIPUS_ASSIGNACIO,(SELECT COUNT(*) FROM payment_allocation x WHERE x.UUID_PAYMENT=p.UUID_PAYMENT) AS N
                FROM payment_transaction p JOIN payment_allocation a ON a.UUID_PAYMENT=p.UUID_PAYMENT WHERE a.UUID_FACTURA=? FOR UPDATE",[$id]);
            $expected=$incoming[$id]??[];
            if(!isset($incoming[$id])){
                self::need($rows!==[]);
                foreach($rows as $receipt){
                    $uuid=$receipt['UUID_PAYMENT'];
                    self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&!isset($expected[$uuid]));
                    $roots[$id][$uuid]=DecimalAmount::cents($receipt['IMPORT']);
                    $expected[$uuid]=['cents'=>$roots[$id][$uuid]];
                }
            }
            foreach($rows as $r){
                $pay=$r['UUID_PAYMENT'];$amount=DecimalAmount::cents($r['IMPORT']);
                self::need($r['ESTAT']==='CONFIRMED'&&$r['IDPAG']===null&&(int)$r['N']===1
                    &&$amount>0&&DecimalAmount::cents($r['IMPORT_ASSIGNAT'])===$amount
                    &&!RefundRegistrationSql::rows($db,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE UUID_PAYMENT=? LIMIT 1 FOR UPDATE',[$pay]));
                if($r['TIPUS_MOVIMENT']==='REFUND'){
                    self::need(isset($incoming[$id])&&$r['TIPUS_ASSIGNACIO']==='INVOICE_REFUND'&&$r['SOURCE_CHANNEL']==='INTRANET'
                        &&preg_match('/^FAC044[|]USOC[|][a-f0-9]{64}$/D',(string)$r['IDEMPOTENCY_KEY'])===1);
                    $origin=self::refundCharge($db,$id,$pay,$r['IDEMPOTENCY_KEY'],$amount);
                    $refunds[$id][$origin]=($refunds[$id][$origin]??0)+$amount;
                    continue;
                }
                self::need(isset($expected[$pay])&&$expected[$pay]['cents']===$amount
                    &&(isset($roots[$id])?($r['TIPUS_MOVIMENT']==='CHARGE'&&$r['TIPUS_ASSIGNACIO']==='INVOICE_PAYMENT'):
                    ($r['TIPUS_MOVIMENT']==='COMPENSATION'&&$r['METODE']==='COMPENSACIO'&&$r['SOURCE_CHANNEL']==='INTRANET'
                    &&$r['IDEMPOTENCY_KEY']===self::key($expected[$pay]['request'])&&$r['TIPUS_ASSIGNACIO']===self::TYPE)));
                unset($expected[$pay]);
            }
            self::need(!$expected);
        }
        $nodes=self::reconcileGraph($edges,$totals,$roots,$refunds);
        $calculator=new PaymentStatusCalculator();
        foreach($nodes as $id=>$node){
            // A transfer changes attribution, never the original invoice's cash receipts.
            $expectedStatus=$calculator->calculate(DecimalAmount::format($totals[$id]),
                DecimalAmount::format($node['received']),DecimalAmount::format($node['refunded']));
            self::need($headers[$id]['ESTAT_COBRAMENT']===$expectedStatus);
        }
        return $nodes[$invoice]+['events'=>$events[$invoice]];
    }

    /** Rebuild exactly the scope shown before the write, without trusting a
     * new WEB balance or requiring a still-live signature to read a receipt. */
    public static function originalToken(array $body):string
    {
        if(array_key_exists('policy',$body)){
            self::need($body['policy']===self::POLICY&&CourseReceiptOwnershipJournal::actor($body['actor']??null)
                &&CourseReceiptOwnershipJournal::uuid($body['payment']??null)
                &&CourseReceiptOwnershipJournal::uuid($body['case_id']??null)
                &&!array_key_exists('approval_ref',$body)&&!array_key_exists('approval_sha256',$body));
            unset($body['payment']);
            return self::hash($body);
        }
        // Keep pre-policy receipts readable with their original review digest.
        self::need(CourseReceiptOwnershipJournal::uuid($body['payment']??null)
            &&CourseReceiptOwnershipJournal::sha($body['approval_sha256']??null)
            &&is_string($body['approval_ref']??null)&&trim($body['approval_ref'])!=='');
        unset($body['payment'],$body['approval_ref'],$body['approval_sha256']);
        return self::hash($body);
    }

    /** Read-only continuation. No invoice, mail or payment dispatch here.
     * A direct receipt alone never grants access to the USOC billing data. */
    public static function continuation(PDO $db,string $actor,string $request,array $source,array $target,array $plan):?array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::actor($actor)
            &&CourseReceiptOwnershipJournal::uuid($request)&&CourseReceiptOwnershipJournal::sha($plan['key']??null));
        $invoice=$source['UUID_ENTITY_INVOICE']??null;
        if(!CourseReceiptOwnershipJournal::uuid($invoice))return null;
        $access=RefundRegistrationSql::rows($db,'SELECT a.case_id FROM pending_refund_access a
            JOIN pending_refund_case c ON c.case_id=a.case_id WHERE a.actor_id=? AND c.origin_key=? FOR UPDATE',
            [$actor,hash('sha256','UC013|ENTITY|'.$invoice,true)]);
        if(count($access)!==1)return null;
        $dest=$target['UUID_ENTITY_INVOICE']??null;
        $payments=RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDEMPOTENCY_KEY=? FOR UPDATE',[self::key($request)]);
        $copies=RefundRegistrationSql::rows($db,'SELECT RESOURCE_ID FROM sif_audit_event WHERE CORRELATION_ID=? AND RESOURCE_TYPE=? FOR UPDATE',
            [self::key($request),self::RESOURCE]);
        if(!$payments&&!$copies){
            if($dest===null||$dest==='')return ['phase'=>'INVOICE_PENDING'];
            self::need(CourseReceiptOwnershipJournal::uuid($dest)&&$dest!==$invoice);
            return ['phase'=>'TRANSFER_PENDING'];
        }
        self::need(count($payments)===1&&count($copies)===2&&CourseReceiptOwnershipJournal::uuid($dest));
        $event=self::posted($db,$invoice)['events'][$request]??null;
        self::need(is_array($event)&&self::canReadReceipt($db,$event,$actor)
            &&$event['source']===$invoice&&$event['target']===$dest
            &&$event['from']===(int)$source['ID_INSC']&&$event['to']===(int)$target['ID_INSC']
            &&$event['origin_case']===$source['UUID_CASE']&&$event['target_case']===$target['UUID_CASE']
            &&$event['payment']===$payments[0]['UUID_PAYMENT']&&$event['cents']===$plan['entity_cents']
            &&($event['combined_key']??null)===$plan['key']);
        return ['phase'=>'APPLIED','payment'=>$event['payment']];
    }

    /** Read only the operator's own receipts for this enrollment. Rebuild the
     * graph before filtering so an inaccessible sibling cannot hide overspend. */
    public static function history(PDO $db,PDO $web,array $cmd,string $actor):array
    {
        $selected=$cmd['selected']??null;
        $id=$selected['id']??null;$dni=$selected['dni']??null;
        self::need($db->inTransaction()&&$web->inTransaction()&&UsocEntityRefundOwner::selected()
            &&count($cmd)===2&&($cmd['action']??null)==='history_usoc_entity_transfer'
            &&is_array($selected)&&count($selected)===2&&is_int($id)&&$id>0&&$id<=2147483647
            &&is_string($dni)&&trim($dni)!==''&&strlen($dni)<=32&&CourseReceiptOwnershipJournal::actor($actor));
        CourseReceiptOwnershipJournal::assertEvidenceConnections($db,$web);
        $repo=new UsocFinancingCaseRepository(new UuidGenerator());
        $resolve=static function(int $member)use($web,$db,$dni,$repo):?array{
            $family=StudentWalletFamilyEvidence::discover($web,$member,$dni);
            self::need(($family['owner']??null)==='USOC'
                &&($family['members'][$member]['usoc_model']??null)==='ENTITY_FINANCING');
            return $repo->findByInscriptionAndIdpag($db,$member,$family['idpag'],true);
        };
        $case=$resolve($id);
        $invoice=$case['UUID_ENTITY_INVOICE']??null;
        $reply=['ok'=>true,'status'=>'HISTORY','id'=>$id,'receipts'=>[],'pending'=>[]];
        $last=$case===null?null:Fac044UsocStudentTransfer::completion($db,$case,$actor);
        if($last!==null){
            $from=$last['origin'];$request=$last['request_id'];
            $direct=StudentWalletDirectTransfer::status($db,$request,$actor,$from,$id);
            $plan=$direct['combined_usoc']??null;
            if($plan!==null){
                self::need($plan['student_cents']===$last['student_cents']);
                $origin=$resolve($from);
                $stage=$origin===null?null:self::continuation($db,$actor,$request,$origin,$case,$plan);
                if($stage!==null&&$stage['phase']!=='APPLIED'){
                    $reply['pending'][]=$last+['destination'=>$id,'entity_cents'=>$plan['entity_cents'],
                        'phase'=>$direct['status']==='PROJECTION_PENDING'?'PROJECTION_PENDING':$stage['phase']];
                }
            }
        }
        if($invoice===null||$invoice==='')return $reply;
        self::need(CourseReceiptOwnershipJournal::uuid($invoice));
        $graph=self::posted($db,$invoice);
        $others=[];
        foreach($graph['events']??[] as $event){
            if($event['actor']!==$actor)continue;
            if(!self::canReadReceipt($db,$event,$actor))continue;
            $out=$event['from']===$id;
            self::need($out||$event['to']===$id);
            $other=$event[$out?'to':'from'];
            $others[$other]??=$resolve($other);
            self::need(($others[$other]['UUID_ENTITY_INVOICE']??null)===$event[$out?'target':'source']
                &&$case['UUID_CASE']===$event[$out?'origin_case':'target_case']);
            $reply['receipts'][]=self::receipt($event);
        }
        return $reply;
    }

    private static function canReadReceipt(PDO $db,array $event,string $actor):bool
    {
        return $event['actor']===$actor&&CourseReceiptOwnershipJournal::uuid($event['case_id']??null)
            &&count(RefundRegistrationSql::rows($db,'SELECT a.case_id FROM pending_refund_access a
                JOIN pending_refund_case c ON c.case_id=a.case_id
                WHERE a.case_id=? AND a.actor_id=? AND c.origin_key=? FOR UPDATE',
                [$event['case_id'],$actor,hash('sha256','UC013|ENTITY|'.$event['source'],true)]))===1;
    }

    /** No authorization material, identity, raw audit payload or unrelated balances. */
    public static function receipt(array $event):array
    {
        return ['origin'=>$event['from'],'destination'=>$event['to'],'request_id'=>$event['request'],
            'payment'=>$event['payment'],'amount_cents'=>$event['cents']];
    }

    public const POLICY='FAC044_USOC_STUDENT_FUNDS_V1';

    public static function paid(int $student,int $entity,int $limit):array
    {
        self::need($student>=0&&$entity>=0&&$entity<=$limit&&$student<=PHP_INT_MAX-$entity);
        return ['student_cents'=>$student,'entity_cents'=>$entity,'total_cents'=>$student+$entity];
    }

    public static function enrollmentPaid(PDO $db,PDO $web,int $id,array $baseline,array $snapshot):array
    {
        $student=$baseline['before_cents'];
        self::need($db->inTransaction()&&$web->inTransaction()&&($snapshot['owner_verified']??false)===true
            &&($snapshot['ledger_cents']??null)===$student&&($snapshot['web_cents']??null)===$student);
        $repo=new UsocFinancingCaseRepository(new UuidGenerator());
        $case=$repo->findByInscriptionAndIdpag($db,$id,$baseline['idpag'],true);
        $invoice=$case['UUID_ENTITY_INVOICE']??null;
        self::need(CourseReceiptOwnershipJournal::uuid($invoice)&&$invoice!==$case['UUID_STUDENT_INVOICE']);
        $quote=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,(int)$case['IDPAG'],$id);
        self::need($quote['usoc']['entity_amount']===$case['ENTITY_AMOUNT']
            &&$quote['usoc']['student_amount']===$case['STUDENT_AMOUNT']&&$student<=DecimalAmount::cents($case['STUDENT_AMOUNT']));
        $entity=UsocEntityRefundOwner::lockedAccount($db,$id,$invoice);
        self::need($entity['financing_case']===$case['UUID_CASE']&&$entity['total_cents']===DecimalAmount::cents($case['ENTITY_AMOUNT']));
        return self::paid($student,$entity['paid_cents'],$entity['total_cents']);
    }

    /** Same source, contract and exact lots before and after the student ACK.
     * The destination F1 does not exist until the student instalment is posted. */
    public static function combinedKey(string $request,string $actor,int $from,int $to,int $idpag,
        string $contract,array $ctx,array $funding,int $cents,?array $selected=null):string
    {
        $src=$ctx['account'];
        self::need($src['enrollment_id']===$from&&$from!==$to&&$cents>0&&$src['available_cents']>=$cents);
        $parts=self::slices($funding,$cents,$selected);
        ksort($parts,SORT_STRING);
        return self::hash(['policy'=>self::POLICY,'request'=>$request,'actor'=>$actor,'origin'=>$from,'target'=>$to,
            'target_idpag'=>$idpag,'contract'=>$contract,'invoice'=>$src['invoice_uuid'],'hash'=>$src['invoice_hash'],
            'rectification'=>$ctx['fiscal']['uuid'],'case'=>$ctx['case']['case_id'],'version'=>(int)$ctx['case']['version'],
            'available'=>$src['available_cents'],'parts'=>$parts]);
    }

    private static function funding(array $src,?array $prior):array
    {
        if($prior!==null)return $prior['funding'];
        $funding=[];
        foreach($src['entries'] as $entry){
            self::need($entry['TIPUS_MOVIMENT']==='CHARGE'&&CourseReceiptOwnershipJournal::uuid($entry['UUID_PAYMENT']));
            $funding[$entry['UUID_PAYMENT']]=DecimalAmount::cents($entry['IMPORT_ASSIGNAT']);
        }
        return $funding;
    }

    /** Never choose among multiple receipts for a partial transfer. */
    public static function combinedParts(array $funding,int $limit,?array $selected):?array
    {
        $available=array_filter($funding);
        self::need($limit>0&&$limit<=array_sum($available));
        if($selected===null&&count($available)>1&&$limit<array_sum($available))return null;
        $amount=$selected===null?$limit:array_sum($selected);
        self::need(is_int($amount)&&$amount>0&&$amount<=$limit);
        $parts=self::slices($funding,$amount,$selected);
        ksort($parts,SORT_STRING);
        return $parts;
    }

    public static function combinedOffer(PDO $db,UsocEntityPendingRefund $owner,string $request,string $actor,
        int $from,int $to,array $baseline,array $fresh,string $review,?array $selected=null):array
    {
        $q=$fresh['scope']['terms']['first_usoc_student'];
        self::need($db->inTransaction()&&$fresh['preview']['target_after_cents']===$q['student_cents']
            &&$q['id']===$to&&$q['idpag']===$baseline[$to]['idpag']&&$baseline[$from]['idpag']!==$q['idpag']);
        $repo=new UsocFinancingCaseRepository(new UuidGenerator());
        $case=$repo->findByInscriptionAndIdpag($db,$from,$baseline[$from]['idpag'],true);
        $invoice=$case['UUID_ENTITY_INVOICE']??null;
        self::need(CourseReceiptOwnershipJournal::uuid($invoice));
        $ctx=$owner->transferSource($actor,$invoice);
        $src=$ctx['account'];$prior=$src['entity_transfer'];
        $funding=self::funding($src,$prior);
        self::need($src['financing_case']===$case['UUID_CASE']&&$src['available_cents']===array_sum($funding)
            &&($prior===null?$src['available_cents']===$src['total_cents']:
                $prior['received']===$src['total_cents']&&!$prior['refunded']));
        $nif=strtoupper(trim((string)($src['document']['payload']['billing']['nif']??'')));
        self::need($nif!==''&&strlen($nif)<=32);
        $limit=min($q['entity_cents'],$src['available_cents']);
        $available=array_filter($funding);
        ksort($available,SORT_STRING);
        $parts=self::combinedParts($funding,$limit,$selected);
        $choices=count($available)<=100?['available'=>$available,'limit'=>$limit]:[];
        if($parts===null)return [$choices,null];
        $cents=array_sum($parts);
        $key=self::combinedKey($request,$actor,$from,$to,$q['idpag'],$q['quote_sha256'],$ctx,$funding,$cents,$parts);
        $offer=['key'=>$key,'student_cents'=>$fresh['preview']['cents'],'entity_cents'=>$cents,
            'invoice_cents'=>$q['entity_cents'],'remaining_cents'=>$src['available_cents']-$cents,'nif'=>$nif];
        if($selected!==null)$offer['funding']=$parts;
        return [$choices,$offer+['token'=>self::hash(['direct'=>$review,'combined'=>$offer])]];
    }

    private static function pair(PDO $db,array $scopes,string $request,int $from,int $to,string $actor):array
    {
        $repo=new UsocFinancingCaseRepository(new UuidGenerator());
        $a=$repo->findByInscriptionAndIdpag($db,$from,$scopes[$from]['idpag'],true);
        $b=$repo->findByInscriptionAndIdpag($db,$to,$scopes[$to]['idpag'],true);
        $source=$a['UUID_ENTITY_INVOICE']??null;$target=$b['UUID_ENTITY_INVOICE']??null;
        self::need(CourseReceiptOwnershipJournal::uuid($source)&&CourseReceiptOwnershipJournal::uuid($target)
            &&$source!==$target&&$a['IDPAG']!==$b['IDPAG']);
        self::need($a['UUID_STUDENT_INVOICE']!==$b['UUID_STUDENT_INVOICE']
            &&count(array_unique([$source,$target,$a['UUID_STUDENT_INVOICE'],$b['UUID_STUDENT_INVOICE']]))===4);
        $scope=compact('request','actor','from','to','source','target')+['origin_case'=>$a['UUID_CASE'],'target_case'=>$b['UUID_CASE']];
        $reply=['ok'=>true,'request_id'=>$request,'origin'=>$from,'destination'=>$to];
        return [$repo,$b,$source,$target,$scope,$reply];
    }

    /** Caller holds the request lease and enrollment locks. A partial journal
     * is never evidence that a reference can be used again. */
    public static function replay(PDO $db,array $cmd,array $scopes,string $actor):?array
    {
        [$request,$from,$to]=self::parse($cmd);
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::actor($actor));
        $key=self::key($request);
        $payments=RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDEMPOTENCY_KEY=? FOR UPDATE',[$key]);
        $copies=RefundRegistrationSql::rows($db,'SELECT RESOURCE_ID FROM sif_audit_event WHERE CORRELATION_ID=? AND RESOURCE_TYPE=? FOR UPDATE',[$key,self::RESOURCE]);
        if(!$payments&&!$copies)return null;
        self::need(count($payments)===1&&count($copies)===2);
        [,,$source,,$scope,$reply]=self::pair($db,$scopes,$request,$from,$to,$actor);
        $prior=self::posted($db,$source);
        $done=$prior['events'][$request]??null;
        self::need($done!==null&&$done['payment']===$payments[0]['UUID_PAYMENT']);
        self::need(!isset($cmd['amount_cents'])||$cmd['amount_cents']===$done['cents']);
        if(isset($cmd['funding']))self::need(self::hash($cmd['funding'])===self::hash($done['funding']??[]));
        foreach($scope as $k=>$v)self::need($done[$k]===$v);
        if($cmd['action']==='confirm_usoc_entity_transfer')
            self::need(hash_equals(self::originalToken($done),$cmd['review_token']));
        self::need(self::canReadReceipt($db,$done,$actor));
        return $reply+['status'=>'APPLIED','amount_cents'=>$done['cents'],'payment'=>$done['payment'],'scope_sha256'=>self::originalToken($done)];
    }

    public static function run(PDO $db,PDO $web,UsocEntityPendingRefund $owner,array $cmd,array $baseline,string $actor,array $audit):array
    {
        [$request,$from,$to]=self::parse($cmd);
        self::need($db->inTransaction()&&$web->inTransaction()&&UsocEntityRefundOwner::selected()
            &&CourseReceiptOwnershipJournal::actor($actor)&&($audit['actor_id']??null)===$actor);
        [$repo,$b,$source,$target,$scope,$reply]=self::pair($db,$baseline,$request,$from,$to,$actor);
        $prior=self::posted($db,$source);
        self::need(!isset($prior['events'][$request])&&$cmd['action']!=='recover_usoc_entity_transfer');
        $ctx=$owner->transferSource($actor,$source);$src=$ctx['account'];$r=$ctx['fiscal']['uuid'];
        $dst=UsocEntityRefundOwner::lockedAccount($db,$to,$target);
        UsocEntityInvoiceLinkScope::transferTarget($db,$web,$target,$b);
        $quote=(new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,(int)$b['IDPAG'],$to);
        $funding=self::funding($src,$prior);
        $targetHistory=$dst['entity_transfer']??null;
        $maximum=min($src['available_cents'],$dst['total_cents']-$dst['paid_cents']);
        // Recovery can supply just the reference. Only the recorded split
        // is admissible, even if a different split now fits the same total.
        $direct=StudentWalletDirectTransfer::status($db,$request,$actor,$from,$to);
        $plan=$direct['combined_usoc']??null;
        $selected=$cmd['funding']??null;
        if($direct!==null){
            self::need($direct['status']==='ACKNOWLEDGED'&&$dst['paid_cents']===0&&is_array($plan)
                &&$dst['total_cents']===$plan['invoice_cents']&&$selected===null);
            $selected=$plan['funding']??null;
        }
        $cents=$cmd['amount_cents']??$plan['entity_cents']??$maximum;
        self::need($cents>0&&$cents<=$maximum&&($prior!==null
            ?$prior['received']===$src['total_cents']&&!$prior['refunded']
            :$src['available_cents']===$src['total_cents']&&array_sum($funding)===$src['total_cents'])
            &&($targetHistory===null?$dst['entries']===[]&&$b['STATUS']==='ENTITY_INVOICED':
                !$targetHistory['spent']&&!$targetHistory['refunded']&&$b['STATUS']==='ENTITY_PARTIAL')
            &&$quote['usoc']['entity_amount']===$b['ENTITY_AMOUNT']&&$quote['usoc']['student_amount']===$b['STUDENT_AMOUNT']
            &&$baseline[$to]['before_cents']===DecimalAmount::cents($b['STUDENT_AMOUNT']));
        $nif=static fn(array $v)=>strtoupper(trim((string)($v['document']['payload']['billing']['nif']??'')));
        self::need($nif($src)!==''&&$nif($src)===$nif($dst));
        $sourceHeader=InvoicePaymentLinkService::one($db,'SELECT ESTAT_FACTURA,ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$source]);
        self::need($sourceHeader&&$sourceHeader['ESTAT_FACTURA']==='RECTIFIED'&&$sourceHeader['ESTAT_COBRAMENT']==='PAID');
        $rect=InvoicePaymentLinkService::one($db,'SELECT TOTAL,ESTAT_FACTURA FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$r]);
        self::need($rect&&$rect['ESTAT_FACTURA']==='ISSUED'&&DecimalAmount::cents($rect['TOTAL'])===-$src['total_cents']
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_CREDIT FROM credit_balance WHERE UUID_FACTURA_ORIGEN IN (?,?,?) FOR UPDATE',[$source,$r,$target])
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_PAYMENT FROM payment_allocation WHERE UUID_FACTURA=? FOR UPDATE',[$r])
            &&!RefundRegistrationSql::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA IN (?,?) FOR UPDATE',[$r,$target]));
        $available=array_filter($funding);
        if($cmd['action']==='preview_usoc_entity_transfer'&&$direct===null&&$selected===null
            &&count($available)>1&&$cents<array_sum($available)){
            return $reply+['status'=>'SELECT_FUNDING','amount_cents'=>$cents,'available'=>$available];
        }
        $scope+=['policy'=>self::POLICY,'cents'=>$cents,'source_before_cents'=>$src['available_cents'],'target_before_cents'=>$dst['paid_cents'],
            'funding'=>self::slices($funding,$cents,$selected),
            'source_funding_sha256'=>self::hash($funding),'target_funding_sha256'=>self::hash($targetHistory['funding']??[]),
            'rectification'=>$r,'holder_sha256'=>hash('sha256',$nif($src)),
            'case_id'=>$ctx['case']['case_id'],'version'=>(int)$ctx['case']['version'],'source_hash'=>$src['invoice_hash'],'target_hash'=>$dst['invoice_hash'],
            'baseline_sha256'=>self::hash($baseline),'contract_sha256'=>self::hash($quote['usoc'])];
        $linked=[];
        // A shared reference may only complete the exact student transfer
        // recorded by this operator, after WEB acknowledged its projection.
        if($direct!==null){
            self::need($cents===$plan['entity_cents']);
            $joint=self::combinedKey($request,$actor,$from,$to,(int)$b['IDPAG'],$scope['contract_sha256'],$ctx,$funding,$cents,$selected);
            self::need(hash_equals($plan['key'],$joint));
            $scope['combined_key']=$joint;
            $linked=['combined_key'=>$joint,'target_invoice'=>$target];
        }
        $remaining=$src['available_cents']-$cents;
        $pending=$dst['total_cents']-$dst['paid_cents']-$cents;
        self::need(self::canReadReceipt($db,$scope,$actor));
        $token=self::hash($scope);
        if($cmd['action']==='preview_usoc_entity_transfer')return $reply+$linked+['status'=>'REVIEW','amount_cents'=>$cents,'review_token'=>$token,
            'policy'=>self::POLICY,
            'target_paid'=>self::paid($baseline[$to]['before_cents'],$dst['paid_cents']+$cents,$dst['total_cents']),
            'funding'=>$scope['funding'],'remaining_cents'=>$remaining,'pending_cents'=>$pending,
            'source_number'=>$src['document']['invoice']['num_visible'],'target_number'=>$dst['document']['invoice']['num_visible']];
        self::need(hash_equals($token,$cmd['review_token']));
        $amount=DecimalAmount::format($cents);$key=self::key($request);
        $writer=new PaymentService(new TransactionRunner($db),new PaymentPayloadValidator(),new PaymentRepository(new UuidGenerator(),new PaymentStatusCalculator()));
        self::need(self::$active===null);self::$active=[$db,$key,$target,$amount];
        try{
            $result=$writer->registerPaymentInTransaction($db,['idempotency_key'=>$key,'movement_type'=>'COMPENSATION','method'=>'COMPENSACIO',
                'source_channel'=>'INTRANET','amount'=>$amount,'movement_date'=>substr(CourseReceiptOwnershipJournal::clock($db),0,19),
                'allocations'=>[['uuid_factura'=>$target,'amount'=>$amount,'allocation_type'=>self::TYPE]]]);
        }finally{self::$active=null;}
        self::need(($result['ok']??false)===true&&!($result['idempotency_reused']??true));
        $body=$scope+['payment'=>$result['uuid_payment']];
        foreach([$source,$target] as $invoice)(new SifAuditEventRepository())->append($db,[
            'resource_type'=>self::RESOURCE,'resource_id'=>$invoice,'action'=>'ENTITY_REALLOCATED','result'=>'SUCCEEDED',
            'correlation_id'=>$key,'after_hash'=>self::hash($body),'changeset'=>$body]+$audit);
        self::need(hash_equals(self::originalToken($body),$token));
        $afterSource=UsocEntityRefundOwner::lockedAccount($db,$from,$source);
        $afterTarget=UsocEntityRefundOwner::lockedAccount($db,$to,$target);
        self::need($afterSource['available_cents']===$remaining&&$afterSource['paid_cents']===$remaining
            &&$afterTarget['paid_cents']===$dst['paid_cents']+$cents
            &&self::hash($afterTarget['entity_transfer']['events'][$request])===self::hash($body));
        $updated=(new UsocCaseReconciler($repo))->reconcile($db,$to,(int)$b['IDPAG']);
        self::need($updated['STATUS']===($pending?'ENTITY_PARTIAL':'FINANCING_RECONCILED')&&$updated['ENTITY_PAYMENT_STATUS']===($pending?'PARTIAL':'PAID')
            &&self::canReadReceipt($db,$body,$actor));
        return $reply+['status'=>'APPLIED','amount_cents'=>$cents,'payment'=>$body['payment'],'scope_sha256'=>$token];
    }
}
