<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\TransactionRunner;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\SifAuditEventRepository;

/** FAC044 free balance, no synthetic refund case. Independently signed
 * allocation to existing issued invoices; no fiscal issuance or bank action.
 * The existing scope writer and projection journal are the only writers. */
final class StudentWalletDirectTransfer
{
    private const RESOURCE='FAC044_WALLET_TRANSFER';
    private const ACTION='FAC044_FREE_SCOPE_VERIFIED';

    private static function need(bool $ok):void
    {if (!$ok) throw new \DomainException('REVIEW: free transfer not independently accredited');}

    public static function command(array $cmd):array
    {
        $action=$cmd['action']??null;$confirm=$action==='confirm_wallet_transfer';$draft=$action==='draft_wallet_transfer';
        $selected=PendingRefundRuntimeOwner::directSelection($cmd['selected']??null);
        $other=$cmd['counterpart']??null;
        if(array_key_exists('usoc_funding',$cmd)){
            $parts=$cmd['usoc_funding'];
            self::need(($confirm||$action==='preview_wallet_transfer')&&($cmd['direction']??null)==='IN'
                &&!array_key_exists('amount_cents',$cmd)&&is_array($parts)&&$parts!==[]&&count($parts)<=100);
            foreach($parts as $uuid=>$cents)
                self::need(CourseReceiptOwnershipJournal::uuid($uuid)&&is_int($cents)&&$cents>0&&$cents<=999999999999);
            unset($cmd['usoc_funding']);
        }
        // Older signed clients may omit the note. New intranet confirmations require it.
        if(array_key_exists('reason',$cmd)){
            self::need($confirm&&is_string($cmd['reason'])&&trim($cmd['reason'])===$cmd['reason']
                &&preg_match('/^[^\x00-\x1f\x7f]{1,130}$/uD',$cmd['reason'])===1);
            unset($cmd['reason']);
        }
        self::need(in_array($action,['preview_wallet_transfer','confirm_wallet_transfer','recover_wallet_transfer','draft_wallet_transfer'],true)
            && count($cmd)===(($confirm||$draft)?6:5)+($confirm&&array_key_exists('amount_cents',$cmd)?1:0) && $selected!==null
            && is_int($other)&&$other>0&&$other<=2147483647&&$other!==$selected['id']
            && in_array($cmd['direction']??null,['OUT','IN'],true)
            &&CourseReceiptOwnershipJournal::uuid($cmd['request_id']??null)
            &&(!$confirm||CourseReceiptOwnershipJournal::sha($cmd['review_token']??null))
            &&(!($draft||array_key_exists('amount_cents',$cmd))||(($draft||$confirm)&&is_int($cmd['amount_cents']??null)&&$cmd['amount_cents']>0&&$cmd['amount_cents']<=999999999999)));
        $ids=$cmd['direction']==='OUT'?[$selected['id'],$other]:[$other,$selected['id']];
        return [$action,$cmd['request_id'],$ids[0],$ids[1],$selected['dni'],$draft?$cmd['amount_cents']:($cmd['review_token']??null),$cmd['amount_cents']??null];
    }

    private static function key(string $request):string {return 'FAC044|FREE|'.$request;}
    public static function operation(string $request):string
    {
        self::need(CourseReceiptOwnershipJournal::uuid($request));
        $h=hash('sha256',self::key($request));
        return substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
    }

    /** Serialize the request identity even if a signer mistakenly replaces
     * an approval with a different pair of enrollments. No reentrant lock. */
    public static function acquireRequest(PDO $db,string $request):string
    {
        self::need(!$db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($request));
        $name='SIF.FAC044.FREE.'.substr(hash('sha256',$request),0,40);
        $q=$db->prepare('SELECT IS_USED_LOCK(?)');
        self::need($q->execute([$name])&&$q->fetchColumn()===null);
        $q=$db->prepare('SELECT GET_LOCK(?,0)');
        self::need($q->execute([$name])&&in_array($q->fetchColumn(),[1,'1'],true));
        return $name;
    }

    public static function assertRequest(PDO $db,string $name):void
    {
        $q=$db->prepare('SELECT IS_USED_LOCK(?)=CONNECTION_ID()');
        self::need($q->execute([$name])&&in_array($q->fetchColumn(),[1,'1'],true));
    }

    public static function releaseRequest(PDO $db,string $name):void
    {
        self::need(!$db->inTransaction());self::assertRequest($db,$name);
        $q=$db->prepare('SELECT RELEASE_LOCK(?)');
        if (!$q->execute([$name])||!in_array($q->fetchColumn(),[1,'1'],true))
            throw new \RuntimeException('FAC044 free request lease release uncertain');
    }

    /** The external signer approves the exact sources, cents, baseline and
     * per-lot destination invoices, not a browser-declared fiscal decision. */
    public static function approval(array $record,string $request,string $actor,int $origin,int $target,string $now):array
    {
        $fiscal=($record['schema']??null)===StudentWalletFiscalHandoff::APPROVAL;
        $producer=($record['schema']??null)===StudentWalletFiscalProducer::APPROVAL;
        self::need(count($record)===(($fiscal||$producer)?14:13) &&($fiscal||$producer||($record['schema']??null)==='FAC044_FREE_SCOPED_APPROVAL_V1')
            &&CourseReceiptOwnershipJournal::uuid($request)&&CourseReceiptOwnershipJournal::actor($actor)
            &&($record['request_id']??null)===$request&&($record['actor_id']??null)===$actor
            &&($record['origin']??null)===$origin&&($record['destination']??null)===$target&&$origin!==$target
            &&($record['fiscal_resolved']??null)===(!$producer)&&CourseReceiptOwnershipJournal::sha($record['scope_sha256']??null)
            &&is_string($record['approval_ref']??null)&&trim($record['approval_ref'])!==''&&strlen($record['approval_ref'])<=160
            &&CourseReceiptOwnershipJournal::date($record['valid_from']??null)
            &&CourseReceiptOwnershipJournal::date($record['valid_until']??null)&&CourseReceiptOwnershipJournal::date($now)
            &&$record['valid_from']<=$now&&$record['valid_until']>$now&&$record['valid_from']<$record['valid_until']
            &&is_array($record['parts']??null)&&$record['parts']!==[]&&count($record['parts'])<=100);
        $amount=0;
        foreach ($record['parts'] as $lot=>$cents) {
            self::need(CourseReceiptOwnershipJournal::uuid($lot)&&is_int($cents)&&$cents>0&&$cents<=999999999999-$amount);
            $amount+=$cents;
        }
        ksort($record['parts'],SORT_STRING);
        $record['destinations']=ReservedWithdrawalApproval::destinations(['parts'=>$record['parts']],$record['destinations']??null);
        self::need(($record['requires_invoice_scope']??null)===true);
        if($fiscal){self::need(is_array($record['fiscal_documents']??null));
            $record['fiscal_documents']=StudentWalletFiscalHandoff::envelope($record['fiscal_documents']);}
        elseif($producer){self::need(!array_key_exists('fiscal_documents',$record));
            $record['fiscal_issue_plan']=StudentWalletFiscalProducer::plan($record);}
        else self::need(!array_key_exists('fiscal_documents',$record));
        return $record;
    }

    public static function readApproval(PDO $sif,PDO $web,array $config,string $request,string $actor,int $origin,int $target):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory($config['approval_directory']);
        $path=$dir.'/free-transfer-'.$request.'.json';
        if (is_writable($dir)||is_writable($path)) throw new \LogicException('Independent FAC044 approval custody required');
        $envelope=json_decode(RefundRegistrationEvidenceSource::readPrivateFile($path,65536),true,8,JSON_THROW_ON_ERROR);
        self::need(is_array($envelope)&&count($envelope)===2&&is_string($envelope['payload']??null)&&is_string($envelope['signature']??null));
        $payload=base64_decode($envelope['payload'],true);$signature=base64_decode($envelope['signature'],true);
        self::need(is_string($payload)&&is_string($signature)&&$signature!==''&&function_exists('openssl_verify')
            &&openssl_verify($payload,$signature,$config['approval_public_key'],OPENSSL_ALGO_SHA256)===1);
        $record=json_decode($payload,true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($record));
        return self::approval($record,$request,$actor,$origin,$target,CourseReceiptOwnershipJournal::clock($sif));
    }

    /** Canonical signature input; no raw identity, private receipt or consent
     * material is exposed through HTTP. A change to any reservation, root,
     * current invoice, protected amount or target baseline invalidates it. */
    public static function scope(string $request,string $actor,int $origin,int $target,array $baseline,array $source,array $held,array $parts,array $terms):array
    {
        $view=PendingRefundCases::availabilityForLots($source,$held);$total=array_sum($parts);
        self::need($view['status']==='CALCULATED'&&$total>0&&$total<=$view['available_cents']
            &&is_array($source['receipt_attributions_by_lot']??null));
        $roots=[];
        foreach ($parts as $lot=>$n) {
            self::need(is_int($n)&&$n>0&&$n<=($view['available_by_lot'][$lot]??0)
                &&isset($source['receipt_attributions_by_lot'][$lot]));
            $roots[$lot]=$source['receipt_attributions_by_lot'][$lot];
        }
        $partition=[];
        if (isset($source['fiscal_owners_by_lot'])) {
            $owners=array_intersect_key($source['fiscal_owners_by_lot'],$parts);
            self::need(count($owners)===count($parts));
            ksort($owners,SORT_STRING);$partition=['fiscal_owners_by_lot'=>$owners];
        }
        return ['schema'=>'FAC044_FREE_SCOPE_V1','request_id'=>$request,'actor_id'=>$actor,'origin'=>$origin,'destination'=>$target,
            'baseline'=>$baseline,'protected_cents'=>$source['protected_cents'],'reserved_lots'=>$held,
            'available_cents'=>$view['available_cents'],'parts'=>$parts,'attributions'=>$roots,'terms'=>$terms]+$partition;
    }

    private static function verifiedTarget(PDO $db,PDO $web,int $target,array $baseline,callable $evidence):array
    {
        $cases=new PendingRefundCases($db);
        // A prior paid target is supported only with its own fully reconciled
        // ledger and explicit fiscal scopes. No capacity is restored merely
        // because a previous lot was transferred out, returned or reversed.
        $targetRow=StudentWalletFamilyEvidence::lockedMember($web,$target,$baseline[$target]);
        self::need(in_array($targetRow['state'],['0','1','M'],true)
            &&$targetRow['payment_cents']===$baseline[$target]['before_cents']&&$cases->reservations($target)===[]);
        self::need(self::rows($db,"SELECT ID FROM enrollment_fund_movement WHERE ID_INSC_DESTI=?
            AND MOVEMENT_TYPE='INTERNAL_TRANSFER' AND (SOURCE_UUID_FACTURA IS NULL OR DESTINATION_UUID_FACTURA IS NULL)
            LIMIT 1 FOR UPDATE",[$target])===[]);
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $targetSnapshot=$snapshot->read($db,$target,$evidence);
        self::need(($targetSnapshot['receipts_verified']??null)===true&&($targetSnapshot['owner_verified']??null)===true
            &&($targetSnapshot['ledger_cents']??null)===$targetRow['payment_cents']
            &&($targetSnapshot['web_cents']??null)===$targetRow['payment_cents']
            &&is_int($targetRow['price_cents'])&&($targetSnapshot['protected_cents']??null)===$targetRow['price_cents']
            &&$targetRow['price_cents']>=$targetRow['payment_cents']);
        foreach ($targetSnapshot['receipt_attributions_by_lot'] as $root)
            self::need(CourseReceiptOwnershipJournal::uuid($root['current_invoice_uuid']??null));
        return [$targetRow,$targetSnapshot];
    }

    private static function lockedCandidate(PDO $db,PDO $web,int $origin,int $target,array $baseline,callable $evidence,string $request):array
    {
        $cases=new PendingRefundCases($db);
        $first=Fac044UsocStudentTransfer::quote($db,$web,$target,$baseline[$target],$request);
        [$targetRow,$targetSnapshot]=self::verifiedTarget($db,$web,$target,$baseline,$evidence);
        $snapshot=new TransitionalEnrollmentFundSnapshot();
        $source=$snapshot->read($db,$origin,$evidence,$target);
        return [$source,$cases->reservations($origin),
            ['origin'=>StudentWalletFamilyEvidence::lockedMember($web,$origin,$baseline[$origin]),'destination'=>$targetRow,
            'destination_attributions'=>$targetSnapshot['receipt_attributions_by_lot'],
            'destination_history'=>$targetSnapshot['movement_diagnostic'],'destination_capacity'=>self::destinationCandidates($db,$target,$baseline[$target],$first,$request)]+($first===null?[]:['first_usoc_student'=>$first])];
    }

    /** Conservative gross consumption: prior payment allocations and all
     * historical scoped inbound transfers reduce invoice capacity. An exit,
     * reversal or credit never restores it by subtraction in this reader. */
    public static function remainingCapacity(int $net,array $allocations,array $arrivals):int
    {
        self::need($net>=0&&$net<=999999999999);
        $remaining=$net;
        foreach ([$allocations,$arrivals] as $set) foreach ($set as $value) {
            self::need((is_string($value)||is_int($value))&&preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)===1);
            $n=(int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
            $remaining=max(0,$remaining-$n);
        }
        return $remaining;
    }

    /** Shared multi-line invoice, only explicit per-member fiscal lines.
     * Every confirmed CHARGE allocation must be covered by exactly attributed
     * lots; subtract gross funding and every scoped arrival of THIS member.
     * Never restore capacity after a later transfer, refund or reversal. */
    public static function memberCapacity(int $target,array $lines,array $allocations,array $roots,array $arrivals):int
    {
        self::need(isset($lines[$target])&&count($lines)<=200&&count($allocations)<=1000&&count($roots)<=1000&&count($arrivals)<=1000);
        $expected=[];$actual=[];$seen=[];$used=[];
        foreach ($lines as $id=>$line)
            self::need(is_int($id)&&$id>0&&is_int($line['line_id']??null)&&$line['line_id']>0
                &&is_int($line['net_cents']??null)&&$line['net_cents']>0&&$line['net_cents']<=999999999999);
        foreach ($allocations as $a) {
            $payment=$a['UUID_PAYMENT']??null;
            self::need(CourseReceiptOwnershipJournal::uuid($payment)&&!isset($expected[$payment])
                &&($a['TIPUS_MOVIMENT']??null)==='CHARGE'&&($a['ESTAT']??null)==='CONFIRMED');
            $expected[$payment]=self::moneyCents($a['IMPORT_ASSIGNAT']??null);
            self::need($expected[$payment]>0);
        }
        foreach ($roots as $r) {
            $lot=$r['UUID_MOVEMENT']??null;$payment=$r['UUID_PAYMENT']??null;$id=(int)($r['ID_INSC_DESTI']??0);
            self::need(CourseReceiptOwnershipJournal::uuid($lot)&&!isset($seen[$lot])&&isset($expected[$payment],$lines[$id])
                &&(string)$id===(string)$r['ID_INSC_DESTI']&&($r['MOVEMENT_TYPE']??null)==='EXTERNAL_ALLOCATION'
                &&($r['ID_INSC_ORIGEN']??null)===null&&($r['UUID_CREDIT']??null)===null&&($r['CURRENCY']??null)==='EUR'
                &&(string)$lines[$id]['line_id']===(string)($r['ID_FACTURA_LINIA']??''));
            $n=self::moneyCents($r['IMPORT']??null);$seen[$lot]=true;
            self::need($n>0&&$n<=$expected[$payment]-($actual[$payment]??0));
            $actual[$payment]=($actual[$payment]??0)+$n;
            if ($id===$target) $used[]=$r['IMPORT'];
        }
        ksort($expected,SORT_STRING);ksort($actual,SORT_STRING);self::need($expected===$actual);
        $incoming=[];
        foreach ($arrivals as $m) {
            $id=(int)($m['ID_INSC_DESTI']??0);$uuid=$m['UUID_MOVEMENT']??null;
            self::need(isset($lines[$id])&&(string)$id===(string)$m['ID_INSC_DESTI']
                &&CourseReceiptOwnershipJournal::uuid($uuid)&&!isset($seen[$uuid])
                &&CourseReceiptOwnershipJournal::uuid($m['SOURCE_UUID_FACTURA']??null)&&($m['CURRENCY']??null)==='EUR'
                &&self::moneyCents($m['IMPORT']??null)>0);
            $seen[$uuid]=true;
            if ($id===$target) $incoming[]=$m['IMPORT'];
        }
        return self::remainingCapacity($lines[$target]['net_cents'],$used,$incoming);
    }

    private static function moneyCents(mixed $v):int
    {
        self::need((is_string($v)||is_int($v))&&preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$v,$m)===1);
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }

    /** Explicit direct member lines in one invoice, not grouped UC004 or
     * another commercial family. All its members are already under FLOW. */
    private static function sharedDestinationCapacity(PDO $db,string $invoice,int $target,array $baseline):?int
    {
        $family=$baseline['shared_family']??null;
        if (!is_array($family)||!in_array($family['owner'],['PACK','GRUP'],true)) return null;
        $raw=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID FROM factura_linia WHERE UUID_FACTURA=? ORDER BY ID LIMIT 501 FOR UPDATE',[$invoice]);
        if ($raw===[]||count($raw)>500) return null;
        $ids=[];
        foreach ($raw as $l) {
            $id=(int)($l['SOURCE_ID']??0);
            if ($l['SOURCE_TYPE']!=='INSCRIPCIO'||(string)$id!==(string)$l['SOURCE_ID']||!isset($family['members'][$id])) return null;
            $ids[$id]=true;
        }
        if (!isset($ids[$target])||count($ids)<2) return null;
        $relations=self::rows($db,'SELECT SOURCE_TYPE,SOURCE_ID,IDPAG,RELATION_TYPE FROM fact_rels WHERE UUID_FACTURA=? ORDER BY SOURCE_ID,RELATION_TYPE LIMIT 201 FOR UPDATE',[$invoice]);
        $related=[];
        foreach ($relations as $r) {
            $id=(int)($r['SOURCE_ID']??0);
            if ($r['SOURCE_TYPE']!=='INSCRIPCIO'||$r['RELATION_TYPE']!=='ORIGIN'||(string)$id!==(string)$r['SOURCE_ID']
                ||(string)$r['IDPAG']!==(string)$baseline['idpag']||isset($related[$id])) return null;
            $related[$id]=true;
        }
        if (array_diff_key($ids,$related)!==[]||array_diff_key($related,$ids)!==[]) return null;
        if (self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
            WHERE UUID_FACTURA_RECTIFICADA=? OR UUID_FACTURA_RECTIFICATIVA=? LIMIT 1 FOR UPDATE',[$invoice,$invoice])!==[]) return null;
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());$lines=[];
        foreach (array_keys($ids) as $id) {
            $diag=TransitionalEnrollmentFundSnapshot::documentLineDiagnostic($repo->findNetInvoiceLineForInscription($db,$invoice,$id),$id);
            if ($diag['document_line_status']!=='DIRECT_DOCUMENT_NET') return null;
            $lines[$id]=['line_id'=>$diag['document_line_id'],'net_cents'=>$diag['document_line_net_cents']];
        }
        $header=self::rows($db,'SELECT TOTAL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
        if (count($header)!==1||self::moneyCents($header[0]['TOTAL'])!==array_sum(array_column($lines,'net_cents'))) return null;
        $alloc=self::rows($db,"SELECT a.UUID_PAYMENT,a.IMPORT_ASSIGNAT,p.TIPUS_MOVIMENT,p.ESTAT FROM payment_allocation a
            LEFT JOIN payment_transaction p ON p.UUID_PAYMENT=a.UUID_PAYMENT WHERE a.UUID_FACTURA=? ORDER BY a.ID LIMIT 1001 FOR UPDATE",[$invoice]);
        $roots=self::rows($db,'SELECT UUID_MOVEMENT,UUID_PAYMENT,UUID_CREDIT,ID_INSC_ORIGEN,ID_INSC_DESTI,ID_FACTURA_LINIA,IMPORT,CURRENCY,MOVEMENT_TYPE
            FROM enrollment_fund_movement WHERE UUID_FACTURA=? ORDER BY ID LIMIT 1001 FOR UPDATE',[$invoice]);
        $arrivals=self::rows($db,"SELECT UUID_MOVEMENT,ID_INSC_DESTI,SOURCE_UUID_FACTURA,IMPORT,CURRENCY
            FROM enrollment_fund_movement WHERE DESTINATION_UUID_FACTURA=? AND MOVEMENT_TYPE='INTERNAL_TRANSFER'
            ORDER BY ID LIMIT 1001 FOR UPDATE",[$invoice]);
        return self::memberCapacity($target,$lines,$alloc,$roots,$arrivals);
    }

    public static function destinationCandidates(PDO $db,int $target,array $baseline,?array $first=null,?string $request=null):array
    {
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());$out=[];
        $docs=self::rows($db,"SELECT f.UUID_FACTURA FROM factura f
            WHERE EXISTS (SELECT 1 FROM factura_linia l WHERE l.UUID_FACTURA=f.UUID_FACTURA AND l.SOURCE_TYPE='INSCRIPCIO' AND l.SOURCE_ID=?)
            AND f.ESTAT_FACTURA='ISSUED' AND f.SOURCE_CHANNEL<>'MIGRACIO'
            ORDER BY f.UUID_FACTURA LIMIT 101 FOR UPDATE",[$target]);
        self::need(count($docs)<=100);
        foreach ($docs as $doc) {
            $invoice=$doc['UUID_FACTURA'];
            if (($baseline['shared_family']['owner']??null)==='USOC') {
                $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator()))->findByInscriptionAndIdpag($db,$target,$baseline['idpag'],true);
                if($first!==null){
                    self::need($request!==null&&$case===null);
                    if(isset($first['prior'][$invoice]))continue;
                    Fac044UsocStudentTransfer::candidate($db,$invoice,$first,null);
                }else{
                    if (!is_array($case)||$case['UUID_STUDENT_INVOICE']!==$invoice||$case['UUID_ENTITY_INVOICE']===$invoice) continue;
                    RefundRegistrationSharedFamily::assertStudentInvoice($db,$target,$baseline['idpag'],$invoice);
                }
            }
            // This generic owner does not allocate a shared fiscal document.
            if (self::rows($db,"SELECT ID FROM factura_linia WHERE UUID_FACTURA=? AND
                ((SOURCE_TYPE='INSCRIPCIO' AND (SOURCE_ID IS NULL OR SOURCE_ID<>?)) OR SOURCE_TYPE IN ('PACK','GRUP','CURS','REGAL','USOC_ENTITAT'))
                LIMIT 1 FOR UPDATE",[$invoice,(string)$target])!==[]
                ||self::rows($db,"SELECT UUID_FACTURA FROM fact_rels WHERE UUID_FACTURA=? AND SOURCE_TYPE='INSCRIPCIO'
                    AND (RELATION_TYPE IS NULL OR RELATION_TYPE='ORIGIN') AND (SOURCE_ID IS NULL OR SOURCE_ID<>?) LIMIT 1 FOR UPDATE",
                    [$invoice,(string)$target])!==[]) {
                $capacity=self::sharedDestinationCapacity($db,$invoice,$target,$baseline);
                if ($capacity!==null) $out[$invoice]=$capacity;
                continue;
            }
            $line=$repo->findNetInvoiceLineForInscription($db,$invoice,$target);
            $diag=TransitionalEnrollmentFundSnapshot::documentLineDiagnostic($line,$target);
            $net=$diag['document_line_net_cents']??null;
            if ($diag['document_line_status']!=='DIRECT_DOCUMENT_NET'||!is_int($net)||$net<=0) continue;
            $alloc=self::rows($db,'SELECT IMPORT_ASSIGNAT FROM payment_allocation WHERE UUID_FACTURA=? ORDER BY ID LIMIT 1001 FOR UPDATE',[$invoice]);
            $incoming=self::rows($db,"SELECT IMPORT FROM enrollment_fund_movement WHERE DESTINATION_UUID_FACTURA=?
                AND MOVEMENT_TYPE='INTERNAL_TRANSFER' ORDER BY ID LIMIT 1001 FOR UPDATE",[$invoice]);
            self::need(count($alloc)<=1000&&count($incoming)<=1000);
            $out[$invoice]=self::remainingCapacity($net,array_column($alloc,'IMPORT_ASSIGNAT'),array_column($incoming,'IMPORT'));
        }
        return $out;
    }

    /** Deterministic candidate partition only; no approval or executable
     * instruction. The independent signer selects the destination invoices. */
    public static function selectParts(array $view,int $amount):array
    {
        self::need(($view['status']??null)==='CALCULATED'&&$amount>0&&$amount<=$view['available_cents']
            &&is_array($view['available_by_lot']??null));
        $parts=[];$left=$amount;$lots=$view['available_by_lot'];ksort($lots,SORT_STRING);
        foreach ($lots as $lot=>$n) {
            self::need(CourseReceiptOwnershipJournal::uuid($lot)&&is_int($n)&&$n>=0);
            if ($n===0) continue;
            $take=min($left,$n);$parts[$lot]=$take;$left-=$take;
            if ($left===0) break;
        }
        self::need($left===0&&count($parts)<=100);
        return $parts;
    }

    /** Read-only handoff for the existing external fiscal owner; no private
     * key in the application and no automatic signing or approval publication. */
    public static function draft(PDO $db,PDO $web,string $request,string $actor,int $origin,int $target,int $amount,array $baseline,callable $evidence):array
    {
        [$source,$held,$terms]=self::lockedCandidate($db,$web,$origin,$target,$baseline,$evidence,$request);
        self::need($amount<=$terms['destination']['price_cents']-$terms['destination']['payment_cents']);
        $parts=self::selectParts(PendingRefundCases::availabilityForLots($source,$held),$amount);
        if(isset($terms['first_usoc_student']))Fac044UsocStudentTransfer::slice($terms['first_usoc_student'],$amount);
        $scope=self::scope($request,$actor,$origin,$target,$baseline,$source,$held,$parts,$terms);
        Fac044UsocStudentTransfer::assertPhysicalRoots($db,$scope);
        $rectified=self::assertSourceDocuments($db,$origin,$scope['attributions'],$parts,true);
        $candidates=array_filter($terms['destination_capacity'],static fn(int $n):bool=>$n>0);
        // A missing destination F1 is not a failed search. Send the
        // read-only request to the native fiscal owner; after R/F1 issuance
        // the signer must refresh the exact scope with the same request UUID.
        $fiscal=isset($terms['first_usoc_student'])||($baseline[$origin]['shared_family']['owner']??null)==='USOC'||isset($scope['fiscal_owners_by_lot'])||$rectified||array_sum($candidates)<$amount;
        $invoices=[];
        foreach ($scope['attributions'] as $lot=>$root) {
            self::need(CourseReceiptOwnershipJournal::uuid($root['current_invoice_uuid']??null));
            $invoices[$lot]=$root['current_invoice_uuid'];
        }
        return ['schema'=>$fiscal?StudentWalletFiscalHandoff::REQUEST:'FAC044_FREE_SCOPED_REQUEST_V1','request_id'=>$request,'actor_id'=>$actor,'origin'=>$origin,'destination'=>$target,
            'scope_sha256'=>TransitionalCourseChangeEventBinding::digest($scope),'parts'=>$parts,
            'source_invoices_by_lot'=>$invoices,'destination_candidates_cents'=>$candidates,'amount_cents'=>$amount,'executable'=>false]+(isset($terms['first_usoc_student'])?['first_usoc_student'=>['student_cents'=>$terms['first_usoc_student']['student_cents'],'before_cents'=>$baseline[$target]['before_cents'],'entity_cents'=>$terms['first_usoc_student']['entity_cents'],'requires_native_fiscal_issue'=>true]]:[]);
    }

    public static function fiscalScope(PDO $db,PDO $web,array $a,array $baseline,callable $evidence):array
    {
        [$source,$held,$terms]=self::lockedCandidate($db,$web,$a['origin'],$a['destination'],$baseline,$evidence,$a['request_id']);
        $scope=self::scope($a['request_id'],$a['actor_id'],$a['origin'],$a['destination'],$baseline,$source,$held,$a['parts'],$terms);
        self::need(array_sum($a['parts'])<=$terms['destination']['price_cents']-$terms['destination']['payment_cents']);
        self::assertSourceDocuments($db,$a['origin'],$scope['attributions'],$a['parts'],true);
        return $scope;
    }

    public static function nativeTargetAfter(array $row,int $before,int $amount):int
    {
        self::need(in_array($row['state']??null,['0','1','M'],true)&&$before>=0
            &&($row['payment_cents']??null)===$before&&is_int($row['price_cents']??null)
            &&$amount>0&&$amount<=$row['price_cents']-$before);
        return $before+$amount;
    }

    /** A retained, fully rectified direct receipt can be applied to an
     * existing exclusive invoice of the same student. The originating case
     * and actual fiscal journal replace an independently signed selector.
     * Both the preview and confirmation recalculate this under FLOW. */
    public static function nativeFreePlan(PDO $db,PDO $web,string $request,string $actor,int $origin,int $target,
        string $dni,int $amount,array $baseline,array $native,?callable $targetEvidence=null):array
    {
        self::need($db->inTransaction()&&$web->inTransaction()&&$origin!==$target&&$amount>0
            &&!isset($baseline[$origin]['shared_family'])&&!isset($baseline[$target]['shared_family'])
            &&$native['source']['payment_cents']===$baseline[$origin]['before_cents']);
        // An earlier native fiscal PREPARED/READY journal cannot be
        // replaced by the free-retention route with the same request ID.
        StudentWalletFiscalProducer::assertNoPreparation($db,$request);
        $targetRow=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$target);
        Fac044NativeDisposition::assertStudent($web,$target,$dni,$native['fiscal']);
        $before=$baseline[$target]['before_cents'];
        $after=self::nativeTargetAfter($targetRow,$before,$amount);
        $paidScope=[];
        if($before>0){
            self::need($targetEvidence!==null);
            [$member,$snapshot]=self::verifiedTarget($db,$web,$target,$baseline,$targetEvidence);
            self::need($member['payment_cents']===$before&&$member['price_cents']===$targetRow['price_cents']);
            $paidScope=['destination_attributions'=>$snapshot['receipt_attributions_by_lot'],
                'destination_history'=>$snapshot['movement_diagnostic']];
        }else self::need((new PendingRefundCases($db))->reservations($target)===[]);
        $parts=self::selectParts($native['view'],$amount);
        $invoice=Fac044NativeDisposition::destination($db,$target,$baseline[$target],$native['fiscal'],$dni,$amount);
        foreach($paidScope['destination_attributions']??[] as $root)
            self::need($root['current_invoice_uuid']===$invoice);
        $destinations=array_fill_keys(array_keys($parts),$invoice);
        StudentWalletFiscalProducer::assertReservation($db,$native['fiscal']['uuid'],null);
        StudentWalletFiscalProducer::assertReservation($db,$invoice,null);
        $input=['idempotency_key'=>self::key($request),'uuid_operation'=>self::operation($request),
            'source_enrollment_id'=>$origin,'target_enrollment_id'=>$target,
            'amount'=>RefundRegistrationSourceResolver::amount($amount)];
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        $plan=TransitionalEnrollmentMultiInvoiceScopePlan::prepare($payload,$parts,$destinations,
            $native['snapshot']['receipt_attributions_by_lot']);
        PendingRefundScopedTransfer::assertDestinationCoverage($db,$plan);
        $scope=['baseline'=>$baseline,'case_id'=>$native['case_id'],'event_version'=>$native['event_version'],
            'retention'=>$native['seal'],'source_fiscal'=>$native['fiscal'],'target'=>$targetRow,'parts'=>$parts,
            'destinations'=>$destinations,'held'=>$native['held'],'available_cents'=>$native['view']['available_cents']]+$paidScope;
        $a=['schema'=>'FAC044_FREE_NATIVE_V1','request_id'=>$request,'actor_id'=>$actor,'origin'=>$origin,
            'destination'=>$target,'scope_sha256'=>TransitionalCourseChangeEventBinding::digest($scope)];
        return ['approval'=>$a,'fresh'=>['plan'=>$plan,'scope'=>$scope,
            'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
            'preview'=>['cents'=>$amount,'retained_cents'=>$baseline[$origin]['before_cents']-$amount,
                'target_after_cents'=>$after,'invoice_count'=>1,'lot_count'=>count($parts)]]];
    }

    public static function freshPlan(PDO $db,PDO $web,array $a,array $baseline,callable $evidence,?array $parent=null,array $batchOutputs=[],bool $nativeFirstReady=false):array
    {
        $origin=$a['origin'];$target=$a['destination'];
        [$source,$held,$terms]=self::lockedCandidate($db,$web,$origin,$target,$baseline,$evidence,$a['request_id']);
        $scope=self::scope($a['request_id'],$a['actor_id'],$origin,$target,$baseline,$source,$held,$a['parts'],$terms);
        if($batchOutputs!==[]){
            $bound=$parent['children'][$origin]??null;
            self::need($parent!==null&&($parent['actor_id']??null)===$a['actor_id']&&($parent['destination']??null)===$target
                &&StudentWalletMultiOriginTransfer::childRequest($parent['request_id'],$origin)===$a['request_id']
                &&is_array($bound)&&($bound===$a||$bound+['batch_sha256'=>TransitionalCourseChangeEventBinding::digest($parent)]===$a));
            StudentWalletFiscalProducer::assertExistingSiblingScope($a,$scope,$batchOutputs);
        }else self::need(hash_equals($a['scope_sha256'],TransitionalCourseChangeEventBinding::digest($scope)));
        $cents=array_sum($a['parts']);
        if(isset($terms['first_usoc_student'])){
            self::need($nativeFirstReady&&($parent===null?!isset($a['batch_sha256']):
                (isset($a['batch_sha256'])&&($parent['children'][$origin]??null)===$a)));
            Fac044UsocStudentTransfer::assertPartition($a,$scope);
        }
        self::need($cents<=$terms['destination']['price_cents']-$terms['destination']['payment_cents']);
        $input=['idempotency_key'=>self::key($a['request_id']),'uuid_operation'=>self::operation($a['request_id']),
            'source_enrollment_id'=>$origin,'target_enrollment_id'=>$target,
            'amount'=>intdiv($cents,100).'.'.str_pad((string)($cents%100),2,'0',STR_PAD_LEFT)];
        $payload=(new EnrollmentFundTransferPayloadBuilder())->build($input);
        $plan=TransitionalEnrollmentMultiInvoiceScopePlan::prepare($payload,$a['parts'],$a['destinations'],$source['receipt_attributions_by_lot']);
        PendingRefundScopedTransfer::assertDestinationCoverage($db,$plan);
        $isFiscal=($a['schema']??null)===StudentWalletFiscalHandoff::APPROVAL;
        self::need($isFiscal||(!isset($scope['fiscal_owners_by_lot'])&&($baseline[$origin]['shared_family']['owner']??null)!=='USOC'));
        self::assertSourceDocuments($db,$origin,$scope['attributions'],$a['parts'],$isFiscal);
        if(!$isFiscal)foreach($scope['attributions'] as $root) StudentWalletFiscalProducer::assertReservation($db,$root['current_invoice_uuid'],null);
        $fiscal=$isFiscal?StudentWalletFiscalHandoff::facts($db,$a,$scope,$parent):null;
        $perInvoice=[];
        foreach ($a['parts'] as $lot=>$n) {
            $invoice=$a['destinations'][$lot];
            $perInvoice[$invoice]=($perInvoice[$invoice]??0)+$n;
        }
        foreach ($perInvoice as $invoice=>$n)
            self::need($n<=($terms['destination_capacity'][$invoice]??0));
        return ['plan'=>$plan,'scope'=>$scope,'approval_sha256'=>TransitionalCourseChangeEventBinding::digest($a),
            'preview'=>['cents'=>$cents,'retained_cents'=>$baseline[$origin]['before_cents']-$cents,
                'target_after_cents'=>$baseline[$target]['before_cents']+$cents,'invoice_count'=>count(array_unique($a['destinations'])),'lot_count'=>count($a['parts'])]]+($fiscal===null?[]:['fiscal_facts'=>$fiscal]);
    }

    private static function assertSourceDocuments(PDO $db,int $origin,array $roots,array $parts,bool $allowRectified=false):bool
    {
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());$sourceTotals=[];$rectified=false;
        foreach ($parts as $lot=>$amount) {
            $invoice=$roots[$lot]['current_invoice_uuid']??null;
            self::need(CourseReceiptOwnershipJournal::uuid($invoice));
            $sourceTotals[$invoice]=($sourceTotals[$invoice]??0)+$amount;
        }
        ksort($sourceTotals,SORT_STRING);
        foreach ($sourceTotals as $invoice=>$amount) {
            $doc=self::rows($db,'SELECT ESTAT_FACTURA,SOURCE_CHANNEL FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
            self::need(count($doc)===1&&in_array($doc[0]['ESTAT_FACTURA'],$allowRectified?['ISSUED','RECTIFIED']:['ISSUED'],true)
                &&$doc[0]['SOURCE_CHANNEL']!=='MIGRACIO');
            $hasCorrection=self::rows($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio
                WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1 FOR UPDATE',[$invoice])!==[];
            self::need($allowRectified||!$hasCorrection);
            $rectified=$rectified||$doc[0]['ESTAT_FACTURA']==='RECTIFIED'||$hasCorrection;
            $line=$repo->findNetInvoiceLineForInscription($db,$invoice,$origin);
            if(($line['SHARED_UC004']??false)===true){
                self::need($allowRectified&&($line['FISCAL_DOCUMENT']??$invoice)===$invoice
                    &&\Prisma\Sif\Domain\DecimalAmount::cents($line['ORIGINAL_TOTAL']??$line['TOTAL'])>=$amount);
                foreach($parts as $lot=>$n){
                    $r=$roots[$lot];if($r['current_invoice_uuid']!==$invoice)continue;
                    self::need($r['root_movement_uuid']===$lot&&$r['root_enrollment_id']===$origin
                        &&$r['uuid_factura']===$invoice&&$r['line_id']===(int)$line['ID']&&!isset($r['incoming_transfer_uuid']));
                }
                $rectified=true;continue;
            }
            $diag=TransitionalEnrollmentFundSnapshot::documentLineDiagnostic($line,$origin);
            self::need($diag['document_line_status']==='DIRECT_DOCUMENT_NET'&&$diag['document_line_net_cents']>=$amount);
        }
        return $rectified;
    }

    private static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);self::need($q!==false&&$q->execute($args));return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    private static function record(PDO $db,string $request):?array
    {
        $rows=self::rows($db,'SELECT UUID_EVENT,RESOURCE_ID,ACTION,RESULT,ACTOR_ID,AFTER_HASH,BEFORE_HASH,CHANGESET_JSON
            FROM sif_audit_event WHERE RESOURCE_TYPE=? AND CORRELATION_ID=? LIMIT 2 FOR UPDATE',
            [self::RESOURCE,TransitionalEnrollmentInvoiceScopeJournal::correlation(self::key($request))]);
        self::need(count($rows)<=1);
        return $rows[0]??null;
    }

    private static function guard(PDO $db):TransitionalEnrollmentFundTransferGuard
    {
        $repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        return new TransitionalEnrollmentFundTransferGuard(new EnrollmentFundTransferService(new TransactionRunner($db),$repo,new EnrollmentFundTransferPayloadBuilder()),new TransitionalEnrollmentFundSnapshot());
    }

    /** Must be called under the shared baseline lease after re-reading the
     * signed file. Monetary transaction and PREPARE commit together. */
    public static function commit(PDO $db,array $a,array $fresh,array $audit):array
    {
        $moves=self::commitChild($db,$a,$fresh,$audit);
        unset($audit['combined_usoc']);
        return (new TransitionalEnrollmentPaymentProjection())->prepareTransfer($db,$moves,$fresh['scope']['baseline'],$audit);
    }

    /** The batch owner supplies a separate durable parent event and one
     * combined projection. Individual children cannot be recovered alone. */
    public static function commitChild(PDO $db,array $a,array $fresh,array $audit,?string $batch=null,?array $parent=null):array
    {
        self::need($db->inTransaction()&&($batch===null||CourseReceiptOwnershipJournal::uuid($batch))
            &&($parent===null||($batch!==null&&$parent['request_id']===$batch)));
        $request=$a['request_id'];$plan=$fresh['plan'];
        self::need(self::record($db,$request)===null
            &&self::rows($db,'SELECT ID FROM enrollment_fund_movement WHERE IDEMPOTENCY_KEY=? OR IDEMPOTENCY_KEY LIKE ? LIMIT 1 FOR UPDATE',
                [self::key($request),TransitionalEnrollmentMultiInvoiceScopePlan::prefix(self::key($request)).'%'])===[]);
        $body=['request_id'=>$request,'actor_id'=>$a['actor_id'],'uuid_operation'=>self::operation($request),
            'approval_sha256'=>$fresh['approval_sha256'],'baseline'=>$fresh['scope']['baseline'],
            'manifest_json'=>json_encode($plan,JSON_THROW_ON_ERROR)];
        if(isset($audit['combined_usoc'])){
            self::need($batch===null&&isset($fresh['scope']['terms']['first_usoc_student']));
            $body['combined_usoc']=$audit['combined_usoc'];
            unset($audit['combined_usoc']);
        }
        if(isset($audit['wallet_reason'])){
            $body['reason']=$audit['wallet_reason'];
            unset($audit['wallet_reason']);
        }
        if($batch!==null)$body['batch_request']=$batch;
        if(isset($fresh['scope']['terms']['first_usoc_student'])){
            self::need(($batch===null&&$parent===null&&!isset($a['batch_sha256']))
                ||($batch!==null&&($parent['children'][$a['origin']]??null)===$a&&isset($a['batch_sha256'])));
            $body['first_usoc_student']=$fresh['scope']['terms']['first_usoc_student'];
        }
        if(($a['schema']??null)==='FAC044_FREE_NATIVE_V1'){
            self::need($batch===null&&$a['scope_sha256']===TransitionalCourseChangeEventBinding::digest($fresh['scope'])
                &&$fresh['approval_sha256']===TransitionalCourseChangeEventBinding::digest($a));
            $body['native_retention_scope']=$fresh['scope'];
        }
        if(($a['schema']??null)===StudentWalletFiscalHandoff::APPROVAL){
            self::need(is_array($fresh['fiscal_facts']??null)
                &&StudentWalletFiscalHandoff::facts($db,$a,$fresh['scope'],$parent)===$fresh['fiscal_facts']);
            $body['fiscal_facts']=$fresh['fiscal_facts'];
            if(isset($body['fiscal_facts']['joint_corrections'])){
                self::need($batch!==null&&$parent!==null);
                StudentWalletFiscalHandoff::jointClaims($body['fiscal_facts'],$request,$batch);
            }
        }else self::need(!isset($fresh['fiscal_facts']));
        self::need(strlen($body['manifest_json'])<=524288);
        $event=(new SifAuditEventRepository())->append($db,['resource_type'=>self::RESOURCE,'resource_id'=>$request,
            'correlation_id'=>TransitionalEnrollmentInvoiceScopeJournal::correlation(self::key($request)),
            'action'=>self::ACTION,'result'=>'SUCCESS','before_hash'=>null,
            'after_hash'=>TransitionalCourseChangeEventBinding::digest($body),'changeset'=>$body]+$audit);
        if(isset($body['fiscal_facts']))
            StudentWalletFiscalHandoff::record($db,$request,$body['fiscal_facts'],$event,$audit);
        [$moves]=PendingRefundScopedTransfer::writeSealed($db,$plan,self::guard($db),$event,$body['approval_sha256'],$audit);
        Fac044UsocStudentTransfer::apply($db,$a,$fresh,$moves,$event,$audit);
        return $moves;
    }

    /** Immutable audit + canonical scope journal + actual movement children.
     * An already committed request is recoverable without a valid/available
     * signing file and cannot be re-executed by a new browser request. */
    private static function verify(PDO $db,array $row,string $request,?int $origin=null,?int $target=null):array
    {
        $body=json_decode($row['CHANGESET_JSON'],true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($body)&&($body['request_id']??null)===$request&&$row['RESOURCE_ID']===$request
            &&$row['ACTION']===self::ACTION&&$row['RESULT']==='SUCCESS'&&$row['BEFORE_HASH']===null
            &&$row['ACTOR_ID']===($body['actor_id']??null)&&$row['AFTER_HASH']===TransitionalCourseChangeEventBinding::digest($body)
            &&($body['uuid_operation']??null)===self::operation($request)
            &&CourseReceiptOwnershipJournal::sha($body['approval_sha256']??null)
            &&is_string($body['manifest_json']??null)&&strlen($body['manifest_json'])<=524288);
        if(isset($body['fiscal_facts'])){
            if(isset($body['fiscal_facts']['joint_corrections'])){
                self::need(CourseReceiptOwnershipJournal::uuid($body['batch_request']??null));
                StudentWalletFiscalHandoff::jointClaims($body['fiscal_facts'],$request,$body['batch_request']);
            }
            StudentWalletFiscalHandoff::verify($db,$request,$body['fiscal_facts'],$row['UUID_EVENT']);
        }
        $plan=json_decode($body['manifest_json'],true,32,JSON_THROW_ON_ERROR);
        self::need(is_array($plan)&&json_encode($plan,JSON_THROW_ON_ERROR)===$body['manifest_json']);
        $contracts=TransitionalEnrollmentMultiInvoiceScopePlan::contracts($plan);
        $payload=$plan['manifest']['payload'];
        self::need($payload['idempotency_key']===self::key($request)&&$payload['uuid_operation']===$body['uuid_operation']
            &&($origin===null||$payload['id_insc_origin']===$origin)&&($target===null||$payload['id_insc_destination']===$target));
        $verified=self::guard($db)->verifyDurableMultiScopeInTransaction($db,$plan);
        self::need($verified['decision_event_uuid']===$row['UUID_EVENT']&&$verified['decision_sha256']===$body['approval_sha256']);
        $children=[];$effects=[];$repo=new EnrollmentFundMovementRepository(new UuidGenerator());
        foreach ($contracts as $contract) foreach ($contract['children'] as $key=>$child) {
            $m=$repo->findByIdempotencyKey($db,$key,true);
            self::need($m!==null&&!isset($children[$m['UUID_MOVEMENT']]));
            $uuid=$m['UUID_MOVEMENT'];$children[$uuid]=$child;
            $effects[]=['movement_uuid'=>$uuid,'origin'=>$payload['id_insc_origin'],'destination'=>$payload['id_insc_destination'],'cents'=>array_sum($child['parts'])];
        }
        if(isset($body['first_usoc_student'])){
            $ids=array_keys($body['fiscal_facts']['replacement_cents']??[]);
            self::need(count($ids)===1);
            $receipt=Fac044UsocStudentTransfer::proof($db,$ids[0]);
            $q=$body['first_usoc_student'];
            self::need($receipt!==null&&$receipt['request']===$request
                &&$receipt['paid_cents']===array_sum(array_column($effects,'cents')));
            $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator()))->findByInscriptionAndIdpag($db,$q['id'],$q['idpag'],true);
            if($receipt['paid_cents']===$q['student_cents'])self::need($case!==null&&$case['UUID_STUDENT_INVOICE']===$ids[0]);
            if($case!==null)self::need(self::moneyCents($case['STUDENT_AMOUNT'])===$q['student_cents']
                &&self::moneyCents($case['ENTITY_AMOUNT'])===$q['entity_cents']);
        }
        $projection=TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$effects,$body['baseline']);
        if(isset($body['batch_request']))self::need(CourseReceiptOwnershipJournal::uuid($body['batch_request']));
        return ['actor'=>$body['actor_id'],'origin'=>$payload['id_insc_origin'],'destination'=>$payload['id_insc_destination'],
            'projection'=>$projection,'children'=>$children,'batch_request'=>$body['batch_request']??null,
            'approval_sha256'=>$body['approval_sha256']]
            +array_intersect_key($body,['combined_usoc'=>true])
            +(isset($body['fiscal_facts']['joint_corrections'])?['joint_fiscal_facts'=>$body['fiscal_facts']]:[]);
    }

    public static function batchChild(PDO $db,string $request,string $batch,string $actor,int $origin,int $target):array
    {
        $row=self::record($db,$request);
        self::need($row!==null&&$row['ACTOR_ID']===$actor);
        $v=self::verify($db,$row,$request,$origin,$target);
        self::need($v['batch_request']===$batch);
        return $v;
    }

    /** Called by the shared projector, including recovery. No case fallback. */
    public static function children(PDO $db,string $operation,array $moves):?array
    {
        $rows=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",[self::RESOURCE,$operation]);
        if ($rows===[]) return null;
        self::need(count($rows)===1);
        $request=$rows[0]['RESOURCE_ID'];$row=self::record($db,$request);
        self::need($row!==null&&self::operation($request)===$operation);
        $v=self::verify($db,$row,$request);
        if($v['batch_request']!==null){
            $batch=StudentWalletMultiOriginTransfer::verified($db,$v['batch_request'],$v['actor']);
            self::need(isset($batch['children_by_request'][$request]));
            $v=$batch;
        }
        sort($moves,SORT_STRING);self::need($v['projection']['movements']===$moves);
        return $v['children'];
    }

    /** Prove an already applied scoped transfer child, not merely its two
     * invoice UUIDs. This is a private ancestry reader: the entire original
     * decision, all group seals and all WEB projection ACKs must still exist.
     * It never changes or reopens the original operation. */
    public static function historicalChild(PDO $db,array $move,string $physicalRoot):array
    {
        self::need($db->inTransaction()&&CourseReceiptOwnershipJournal::uuid($physicalRoot)
            &&CourseReceiptOwnershipJournal::uuid($move['UUID_OPERATION']??null)
            &&CourseReceiptOwnershipJournal::uuid($move['UUID_MOVEMENT']??null));
        $rows=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",
            [self::RESOURCE,$move['UUID_OPERATION']]);
        if ($rows===[]) return self::historicalSpecialistChild($db,$move,$physicalRoot);
        self::need(count($rows)===1);
        $request=$rows[0]['RESOURCE_ID'];$row=self::record($db,$request);
        self::need($row!==null&&self::operation($request)===$move['UUID_OPERATION']);
        $v=self::verify($db,$row,$request,(int)$move['ID_INSC_ORIGEN'],(int)$move['ID_INSC_DESTI']);
        $child=$v['children'][$move['UUID_MOVEMENT']]??null;
        if($v['batch_request']!==null){
            $batch=StudentWalletMultiOriginTransfer::verified($db,$v['batch_request'],$v['actor']);
            self::need(isset($batch['children_by_request'][$request])&&($batch['children'][$move['UUID_MOVEMENT']]??null)===$child);
            $v['projection']=$batch['projection'];
        }
        $state=(new TransitionalEnrollmentPaymentProjection())->load($db,$v['projection']['operation']);
        self::need(is_array($child)&&($child['root']??null)===$physicalRoot
            &&$state!==null&&$state['acknowledged']===true&&$state['plan']===$v['projection']);
        TransitionalEnrollmentInvoiceScopePlan::assertPersistedChild($child,$move,$child['parts']);
        return $child;
    }

    /** Same native verifier used by projection recovery for UC071 and the
     * reserved FAC044 path. A prior refund-case transfer must also have
     * been finalized, not merely have a WEB ACK waiting for case closure. */
    private static function historicalSpecialistChild(PDO $db,array $move,string $physicalRoot):array
    {
        $rows=self::rows($db,'SELECT * FROM enrollment_fund_movement WHERE UUID_OPERATION=? ORDER BY UUID_MOVEMENT LIMIT 257 FOR UPDATE',
            [$move['UUID_OPERATION']]);
        self::need($rows!==[]&&count($rows)<=256);
        $moves=array_column($rows,'UUID_MOVEMENT');sort($moves,SORT_STRING);
        $operation=hash('sha256',json_encode(['TRANSFER',$moves],JSON_THROW_ON_ERROR));
        $state=(new TransitionalEnrollmentPaymentProjection())->load($db,$operation);
        self::need($state!==null&&$state['acknowledged']===true&&$state['plan']['movements']===$moves);
        $children=TransitionalCourseChangeScopedTransfer::children($db,$move['UUID_OPERATION'],$moves);
        if ($children!==null) {
            $events=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE='UC071_FISCAL_SCOPE'
                AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",[$move['UUID_OPERATION']]);
            self::need(count($events)===1);
            $course=self::rows($db,'SELECT STATUS,ACADEMIC_COMPLETED_AT,SOURCE_ENROLLMENT_ID,TARGET_ENROLLMENT_ID
                FROM course_change_event WHERE UUID_EVENT=? LIMIT 2 FOR UPDATE',[$events[0]['RESOURCE_ID']]);
            self::need(count($course)===1&&$course[0]['STATUS']==='COMPLETED'&&!empty($course[0]['ACADEMIC_COMPLETED_AT'])
                &&(int)$course[0]['SOURCE_ENROLLMENT_ID']===(int)$move['ID_INSC_ORIGEN']
                &&(int)$course[0]['TARGET_ENROLLMENT_ID']===(int)$move['ID_INSC_DESTI']);
        } else {
            $events=self::rows($db,"SELECT case_id,version,allocation_json FROM pending_refund_event
                WHERE action_name='transfer_pending'
                AND JSON_UNQUOTE(JSON_EXTRACT(allocation_json,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",[$move['UUID_OPERATION']]);
            self::need(count($events)===1);
            $event=$events[0];$proof=PendingRefundReservedTransferProof::decode(json_decode($event['allocation_json'],true,16,JSON_THROW_ON_ERROR));
            self::need($proof['case_id']===$event['case_id']&&$proof['case_version']+1===(int)$event['version']
                &&isset($proof['invoice_scope'])&&$proof['projection']===$state['plan']
                &&PendingRefundReservedTransferProof::verify($db,$proof,true)==='ACKNOWLEDGED');
            $final=self::rows($db,"SELECT version FROM pending_refund_event WHERE case_id=? AND version=?
                AND action_name='transfer_confirmed' LIMIT 2 FOR UPDATE",[$event['case_id'],(int)$event['version']+1]);
            self::need(count($final)===1);
            [$plan]=PendingRefundScopedTransfer::decode($proof,$proof['invoice_scope']);
            $children=PendingRefundScopedTransfer::verify($db,$proof,$plan,true);
        }
        // Rebuild projection from native child parts and stored before values;
        // never trust a journal ACK for a different amount or destination.
        $effects=[];$baseline=[];
        foreach ($state['plan']['rows'] as $row) {
            $baseline[$row['enrollment_id']]=['idpag'=>$row['idpag'],'before_cents'=>$row['before_cents']];
            if (isset($row['shared_family'])) $baseline[$row['enrollment_id']]['shared_family']=$row['shared_family'];
        }
        foreach ($rows as $row) {
            $child=$children[$row['UUID_MOVEMENT']]??null;self::need(is_array($child));
            TransitionalEnrollmentInvoiceScopePlan::assertPersistedChild($child,$row,$child['parts']);
            $effects[]=['movement_uuid'=>$row['UUID_MOVEMENT'],'origin'=>(int)$row['ID_INSC_ORIGEN'],
                'destination'=>(int)$row['ID_INSC_DESTI'],'cents'=>array_sum($child['parts'])];
        }
        self::need(count($children)===count($rows)&&TransitionalEnrollmentPaymentProjection::plan('TRANSFER',$effects,$baseline)===$state['plan']);
        $child=$children[$move['UUID_MOVEMENT']]??null;
        self::need(is_array($child)&&($child['root']??null)===$physicalRoot);
        TransitionalEnrollmentInvoiceScopePlan::assertPersistedChild($child,$move,$child['parts']);
        return $child;
    }

    /** Shared member projection is only valid for an exact, durable free
     * transfer manifest. A generic projection caller cannot opt into the
     * family simply by attaching shared_family to a baseline. */
    public static function assertSharedProjection(PDO $db,array $projection):void
    {
        if (!array_filter($projection['rows'],static fn(array $r):bool=>isset($r['shared_family']))) return;
        $first=self::rows($db,'SELECT UUID_OPERATION FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? FOR UPDATE',
            [$projection['movements'][0]]);
        self::need(count($first)===1&&CourseReceiptOwnershipJournal::uuid($first[0]['UUID_OPERATION']));
        $operation=$first[0]['UUID_OPERATION'];
        $rows=self::rows($db,"SELECT RESOURCE_ID FROM sif_audit_event WHERE RESOURCE_TYPE=?
            AND JSON_UNQUOTE(JSON_EXTRACT(CHANGESET_JSON,'$.uuid_operation'))=? LIMIT 2 FOR UPDATE",[self::RESOURCE,$operation]);
        self::need(count($rows)===1);
        $request=$rows[0]['RESOURCE_ID'];$row=self::record($db,$request);
        self::need($row!==null&&self::operation($request)===$operation);
        $v=self::verify($db,$row,$request);
        if($v['batch_request']!==null){
            $v=StudentWalletMultiOriginTransfer::verified($db,$v['batch_request'],$v['actor']);
            self::need(isset($v['children_by_request'][$request]));
        }
        self::need($v['projection']===$projection);
    }

    public static function status(PDO $db,string $request,string $actor,int $origin,int $target):?array
    {
        $row=self::record($db,$request);
        if ($row===null) return null;
        // Check the actor before verifying any foreign movement graph.
        self::need($row['ACTOR_ID']===$actor);
        $verified=self::verify($db,$row,$request,$origin,$target);
        self::need($verified['actor']===$actor&&$verified['origin']===$origin&&$verified['destination']===$target
            &&$verified['batch_request']===null);
        $p=$verified['projection'];$state=(new TransitionalEnrollmentPaymentProjection())->load($db,$p['operation']);
        self::need($state!==null&&$state['plan']===$p);
        return ['status'=>$state['acknowledged']?'ACKNOWLEDGED':'PROJECTION_PENDING','projection'=>$p]
            +array_intersect_key($verified,['combined_usoc'=>true]);
    }
}
