<?php
declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\RedsysPaymentIntentRepository;

/** Invoice-scoped payment authority. No browser amount, recipient or IDPAG
 * is trusted. Only canonical fully covered ordinary UC004 members enter.
 * Entity-funded USOC is NOT reclassified into the ordinary student scope. */
final class InvoicePaymentLinkService
{
    public const SOURCE='INVOICE_COLLECTION';
    public const PATH='/api/invoice-payment/checkout.php';
    public const PUBLIC_PATH='/factura/';
    /** Diagnostic only: fixed stage, exception class and source location;
     * never exception messages, URLs, token, SQL text or account identity. */
    public static function logFailure(string $stage,\Throwable $e):array
    {
        $d=InvoicePaymentLinkDiagnostic::failure($stage,$e);
        error_log('SIF_UC004_LINK_FAILURE stage='.$d['stage'].' kind='.get_class($e)
            .' code='.$d['code'].' source='.$d['source'].':'.$d['line']
            .' sqlstate='.$d['sqlstate'].' mysql_errno='.$d['mysql_errno']);
        return $d;
    }
    public static function money(int $c):string {return GroupedUc004Coverage::money($c);}
    public static function expectedAmount(array $snapshot):string
    {
        $scope=$snapshot['invoice_collection']??[];
        if(array_key_exists(InvoiceCollectionInstallmentPolicy::KEY,$snapshot))return self::money(InvoiceCollectionInstallmentPolicy::cents($snapshot));
        if(($scope['kind']??null)===GiftInvoiceLinkScope::KIND)return GiftInvoiceLinkScope::chargePlan($snapshot)[0]['amount'];
        if(array_key_exists('gift_charge_cents',$snapshot)||!is_int($scope['pending_cents']??null)||$scope['pending_cents']<=0)
            throw SifException::conflict('Invalid invoice authorization amount');
        return self::money($scope['pending_cents']);
    }

    public function manage(PDO $db,PDO $web,string $invoice,string $action,int $expectedVersion,string $actor,?string $command=null):array
    {
        InvoicePaymentLinkRuntime::assertAdmission($db,$web);
        self::uuid($invoice);
        $invoice=self::collectionRoot($db,$invoice);
        if(!in_array($action,['READ','PUBLISH','ROTATE','REVOKE','RESEND','RECOVER'],true)||$expectedVersion<0||$actor===''||strlen($actor)>120)
            throw SifException::validation('Invalid invoice link command');
        if($action==='RECOVER')return InvoicePaymentLinkRecovery::retire($db,$invoice,$expectedVersion,$actor);
        if($action==='REVOKE')return $this->revoke($db,$invoice,$expectedVersion,$actor);
        if($action==='READ'){
            $row=self::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]);
            // No bearer token returned without revalidating the coverage and state.
            if($row&&($row['STATE']==='PENDING'||($row['STATE']==='SETTLED'&&self::view($row,$invoice,false)['kind']!==GiftInvoiceLinkScope::KIND&&!InvoiceCollectionSettledVersion::isInstallmentLink($db,$row)))){
                $status=$row['STATE']==='PENDING'?self::one($db,'SELECT STATUS,RESPONSE_CODE,SIGNATURE_VALID FROM redsys_notifications WHERE DS_ORDER=?',[$row['DS_ORDER']]):null;
                $intent=$row['STATE']==='PENDING'?self::one($db,'SELECT EXPIRES_AT FROM redsys_payment_intent WHERE DS_ORDER=?',[$row['DS_ORDER']]):null;
                return self::view($row,$invoice,false)+['eligible'=>false,'expired_without_response'=>$intent!==null&&$status===null&&!InvoicePaymentLinkRecovery::beforeDeadline($intent['EXPIRES_AT']),'denial_candidate'=>$status&&$status['STATUS']==='ERROR'&&(int)$status['SIGNATURE_VALID']===1&&CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry((string)$status['RESPONSE_CODE'])];
            }
        }
        $native=in_array($action,['PUBLISH','ROTATE'],true)
            ?\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice):null;
        $run=function(array $scope,callable $checkpoint)use($db,$invoice,$action,$expectedVersion,$actor,$command):array{
            $row=self::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
            if($action==='READ') {
                if($row&&$row['STATE']==='SETTLED')self::assertRotatable($db,$row,$scope);
                $usable=$row&&$row['STATE']==='ACTIVE'&&self::current($row)&&$scope['replacement_preflight_ready'];
                if($usable){
                    try{self::assertOriginalBlocks($db,$scope);self::assertScope($row,$scope);}
                    catch(SifException $e){if($e->getCode()!==409)throw $e;
                        // The old bearer cannot be used after a correction. The
                        // operator may rotate only against a fresh eligible scope.
                        return array_replace(self::view($row,$invoice,false),['eligible'=>true,'review_required'=>true,'fiscal_document'=>$scope['fiscal_document']??$invoice]);
                    }
                }
                return array_replace(self::view($row,$invoice,(bool)$usable),['eligible'=>(bool)$scope['replacement_preflight_ready'],'pending_cents'=>$usable?$scope['pending_cents']:null,'remaining_pending_cents'=>$row&&$row['STATE']==='SETTLED'&&($scope['kind']??null)!==GiftInvoiceLinkScope::KIND?$scope['pending_cents']:null,'kind'=>$scope['kind']??'ORDINARY','shared_invoice_count'=>count($scope['shared_invoices']??[]),'gift_pending_cents'=>($scope['kind']??null)===GiftInvoiceLinkScope::KIND?$scope['pending_cents']:null,'partial_coverage'=>$scope['partial_coverage']??false,'uncovered_cents'=>$scope['uncovered_cents']??0,'fiscal_document'=>$scope['fiscal_document']??$invoice]);
            }
            $version=(int)($row['VERSION_NO']??0);
            if($version!==$expectedVersion)throw SifException::conflict('Payment link changed; reload');
            if($row&&$row['STATE']==='PENDING')throw SifException::conflict('An existing bank authorization must be reconciled');
            if($row&&$row['STATE']==='SETTLED'){
                if($action!=='ROTATE')throw SifException::conflict('Settled link may only rotate for a proven remaining balance');
                self::assertRotatable($db,$row,$scope);
            }
            InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
            if($action==='RESEND'){
                if(!$row||$row['STATE']!=='ACTIVE'||!self::current($row)||!$scope['replacement_preflight_ready']||!is_string($command))throw SifException::conflict('No active invoice link to send');
                self::assertScope($row,$scope);self::assertOriginalBlocks($db,$scope);
                return self::view($row,$invoice,true)+['mail'=>(new InvoicePaymentLinkMail())->queue($db,$row,$command)];
            }
            if(!$scope['replacement_preflight_ready']||($action==='PUBLISH'&&$row!==null)||($action==='ROTATE'&&$row===null))
                throw SifException::conflict('Invoice not eligible for payment link publication');
            // A replacement is made durable and old paths are blocked in ONE
            // transaction. No attempt is cancelled or retired on mere expiry.
            $snapshot=self::canonical($scope);$next=$version+1;
            $expires=(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->modify('+30 days')->format('Y-m-d H:i:s');
            if($row===null){
                // A missing physical link cannot restart its version history.
                // A surviving event may be the only trace of a deleted bank
                // authorization; custody requires explicit reconciliation.
                if(self::rows($db,'SELECT ID FROM invoice_payment_link_event WHERE UUID_FACTURA=? LIMIT 1 FOR UPDATE',[$invoice])!==[])
                    throw SifException::conflict('Missing invoice link has existing custody history');
                self::execute($db,"INSERT INTO invoice_payment_link (UUID_FACTURA,PUBLIC_ID,VERSION_NO,STATE,SCOPE_JSON,EXPIRES_AT,ACTOR_ID) VALUES (?,?,1,'ACTIVE',?,?,?)",[$invoice,bin2hex(random_bytes(16)),self::json($snapshot),$expires,$actor],1);
            }else{
                self::execute($db,"UPDATE invoice_payment_link SET VERSION_NO=?,STATE='ACTIVE',DS_ORDER=NULL,UUID_PAYMENT=NULL,SCOPE_JSON=?,EXPIRES_AT=?,ACTOR_ID=? WHERE UUID_FACTURA=? AND VERSION_NO=?",[$next,self::json($snapshot),$expires,$actor,$invoice,$version],1);
            }
            if(SharedInvoicePaymentLinkScope::isShared($scope))SharedInvoicePaymentLinkScope::blockOriginal($db,$scope,$row!==null,$actor);
            $recoveryChecked=false;
            foreach((($scope['kind']??null)===UsocEntityInvoiceLinkScope::KIND||SharedInvoicePaymentLinkScope::isShared($scope))?[]:$scope['members'] as $member){
                if($member['pending_cents']===0)continue;
                $decision=InvoicePaymentLinkCoveragePolicy::decide($member['original_pending_cents']??$member['pending_cents'],$member['pending_cents'],true,$member['bank_review_required']);
                if(!in_array($decision['action'],['REVOKE','RESTRICT'],true))throw SifException::conflict('Original link scope not fully covered');
                $blocks=self::rows($db,"SELECT SOURCE_TYPE,REASON_CODE FROM payment_link_source_block WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? AND IDPAG=? FOR UPDATE",[(string)$member['id_insc'],$member['idpag']]);
                if($decision['action']==='RESTRICT'){if($blocks!==[])throw SifException::conflict('Residual original link is blocked by another owner');continue;}
                if($blocks!==[]){
                    if(count($blocks)!==1||$blocks[0]['SOURCE_TYPE']!=='CURS'||$blocks[0]['REASON_CODE']!=='INVOICE_COVERAGE')throw SifException::conflict('Original link has another cancellation owner');
                    if(!$row&&!$recoveryChecked){Uc004InvoiceLinkExclusionRecovery::assertReusable($db,$scope);$recoveryChecked=true;}
                }else{
                    self::execute($db,"INSERT INTO payment_link_source_block (SOURCE_TYPE,SOURCE_ID,IDPAG,REASON_CODE,ACTOR_ID) VALUES ('CURS',?,?,'INVOICE_COVERAGE',?)",[(string)$member['id_insc'],$member['idpag'],$actor],1);
                }
            }
            self::event($db,$invoice,$next,$action,$actor);
            return self::view(self::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]),$invoice,true);
        };
        try{
            if($native!==null){
                // An original, fully unpaid ordinary V7 can already have its
                // exact WEB ACK. The original issue owner wrote that ACK in
                // its postcommit projection. Do not execute another WEB
                // UPDATE/ACK just to publish a link that can be proven under
                // the existing custody locks. Specialist owners without the
                // exact original proof, rotations and changed histories keep sync.
                if($action==='PUBLISH'&&$expectedVersion===0
                    &&self::ordinaryOriginalTargets($native)
                    &&SharedInvoicePaymentLinkScope::discover($db,$invoice)===null
                    &&UsocEntityInvoiceLinkScope::discover($db,$invoice)===null){
                    return self::publishCurrentOrRecover($invoice,$native,
                        fn(callable $callback):array=>$this->underScope($db,$web,$invoice,$callback),
                        fn():array=>(new Uc004MultilineWebProjection())->sync($db,$web,$invoice),$run);
                }
                // A homogeneous original PACK/GRUP has one shared IDPAG.
                // Its initial postcommit ACK can be reused too, but only
                // after the full specialist scope and journal are re-proven.
                // A nonlocking ACK hint merely chooses the route; it grants
                // no authority. Missing initial projection keeps old sync.
                if($action==='PUBLISH'&&$expectedVersion===0
                    &&($shared=SharedInvoicePaymentLinkScope::discover($db,$invoice))!==null
                    &&self::sharedOriginalTargets($native,$shared)
                    &&self::sharedOriginalAckHint($db,$invoice,$native)){
                    return self::publishCurrentOrRecover($invoice,$native,
                        fn(callable $callback):array=>$this->underScope($db,$web,$invoice,$callback),
                        fn():array=>(new Uc004MultilineWebProjection())->sync($db,$web,$invoice),$run,
                        function(array $scope)use($db,$invoice,$native,$shared):bool{
                            if(!self::hasCurrentSharedOriginalProjection($invoice,$native,$shared,$scope))return false;
                            $account=(new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$invoice);
                            if($account['targets']!==$native||$account['events']!==[])return false;
                            Uc004MultilineWebProjection::assertSharedAcknowledged($db,$account);
                            return true;
                        });
                }
                (new Uc004MultilineWebProjection())->sync($db,$web,$invoice);
            }
            return $this->underScope($db,$web,$invoice,$run);
        }catch(SifException $e){if($action==='READ'&&$e->getCode()===409){
            self::logFailure('READ_SCOPE',$e);
            $view=self::view($row??null,$invoice,false);
            $paid=($view['state']==='SETTLED')
                ?self::one($db,'SELECT ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=?',[$invoice]):null;
            return $view+['review_required'=>($paid['ESTAT_COBRAMENT']??null)!=='PAID','eligible'=>false];
        }throw $e;}
    }

    /** One actual custody transaction on the common path. An original ACK
     * recovery precedes a second full scope validation. No retry after
     * entering the publication callback, even when its outcome is uncertain. */
    private static function publishCurrentOrRecover(string $invoice,array $targets,callable $locked,callable $sync,callable $publish,?callable $proof=null):array
    {
        $enteredPublication=false;
        try{
            $result=$locked(function(array $scope,callable $checkpoint)use($invoice,$targets,$publish,$proof,&$enteredPublication):array{
                if(!($proof!==null?$proof($scope):self::hasCurrentOriginalProjection($invoice,$targets,$scope)))return [];
                $enteredPublication=true;
                return $publish($scope,$checkpoint);
            });
            if($enteredPublication)return $result;
        }catch(SifException $e){
            // Only the canonical missing/stale ACK condition can request
            // projection recovery. Never retry a failed or uncertain
            // publication, unrelated 409 or bank fence.
            if($enteredPublication||!self::ackRecoveryRequired($e,$proof!==null))throw $e;
        }
        $sync();
        return $locked($publish);
    }

    /** Only the ordinary, member-only original is eligible for the
     * no-redundant-projection path. The real validation is underScope. */
    public static function ordinaryOriginalTargets(array $targets):bool
    {
        if($targets===[])return false;
        $seen=[];
        foreach($targets as $key=>$target){
            if(!is_array($target))return false;
            $id=$target['id_insc']??null;$idpag=$target['idpag']??null;$total=$target['total']??null;
            if(($target['kind']??null)!=='MEMBER'||!is_int($id)||$id<1||$key!=='M:'.$id
                ||!is_int($idpag)||$idpag<1||isset($seen[$idpag])||!is_int($total)||$total<=0)return false;
            $seen[$idpag]=true;
        }
        return true;
    }

    /** The callback is reached only after the actual account, journal, WEB
     * ACK, member image, native funds and receipt history have been checked.
     * Match every frozen member, not only the aggregate. No scope or
     * custody assertion in the normal publish callback is skipped. */
    public static function hasCurrentOriginalProjection(string $invoice,array $targets,array $scope):bool
    {
        if(!self::ordinaryOriginalTargets($targets)||($scope['kind']??null)!==Uc004MultilineInvoiceLinkScope::KIND
            ||($scope['uuid_factura']??null)!==$invoice||($scope['fiscal_document']??null)!==$invoice
            ||($scope['replacement_preflight_ready']??null)!==true||($scope['bank_review_required']??null)!==false
            ||!empty($scope['partial_coverage'])||!empty($scope['installment_excluded'])
            ||!is_array($scope['members']??null)||count($scope['members'])!==count($targets))return false;
        $expected=array_column($targets,'total','id_insc');
        $allocations=[];
        foreach($scope['members'] as $member){
            if(!is_array($member))return false;
            $id=$member['id_insc']??null;$t=$targets['M:'.$id]??null;
            if(!$t||!isset($expected[$id])||($member['idpag']??null)!==$t['idpag']
                ||($member['pending_cents']??null)!==$t['total']||($member['bank_review_required']??null)!==false)return false;
            $allocations['M:'.$id]=$t['total'];unset($expected[$id]);
        }
        return $expected===[]&&($scope['pending_cents']??null)===array_sum($allocations)
            &&($scope['target_allocations']??null)===$allocations;
    }

    public static function sharedOriginalTargets(array $targets,array $identity):bool
    {
        if(!SharedInvoicePaymentLinkScope::isShared($identity)||!is_int($identity['shared_idpag']??null)
            ||$identity['shared_idpag']<1||!is_array($identity['ids']??null)||count($targets)<2||count($targets)>100)return false;
        $ids=[];
        foreach($targets as $key=>$target){
            if(!is_array($target)||($target['kind']??null)!=='MEMBER'||!is_int($target['id_insc']??null)
                ||$target['id_insc']<1||$key!=='M:'.$target['id_insc']||($target['idpag']??null)!==$identity['shared_idpag']
                ||!is_int($target['total']??null)||$target['total']<=0)return false;
            $ids[]=$target['id_insc'];
        }
        sort($ids,SORT_NUMERIC);
        return $ids===$identity['ids'];
    }

    private static function sharedOriginalAckHint(PDO $db,string $invoice,array $targets):bool
    {
        $head=self::one($db,'SELECT IDEMPOTENCY_PAYLOAD_HASH,ESTAT_FACTURA,ESTAT_COBRAMENT FROM factura WHERE UUID_FACTURA=?',[$invoice]);
        $ack=self::one($db,'SELECT SNAPSHOT_HASH,MEMBER_JSON FROM uc004_multiline_web_ack WHERE UUID_FACTURA=?',[$invoice]);
        if(!$head||!$ack||$head['ESTAT_FACTURA']!=='ISSUED'||$head['ESTAT_COBRAMENT']!=='PENDING'
            ||!is_string($head['IDEMPOTENCY_PAYLOAD_HASH'])||!is_string($ack['SNAPSHOT_HASH'])
            ||!hash_equals($head['IDEMPOTENCY_PAYLOAD_HASH'],$ack['SNAPSHOT_HASH']))return false;
        $desired=[];
        foreach($targets as $t)$desired[$t['id_insc']]=['idpag'=>$t['idpag'],'due'=>$t['total'],'paid'=>0];
        ksort($desired,SORT_NUMERIC);
        try{return Uc004MultilineWebProjection::normalizeAck(json_decode($ack['MEMBER_JSON'],true,32,JSON_THROW_ON_ERROR),$desired)===$desired;}
        catch(SifException|\JsonException $e){return false;}
    }

    public static function hasCurrentSharedOriginalProjection(string $invoice,array $targets,array $identity,array $scope):bool
    {
        if(!self::sharedOriginalTargets($targets,$identity)||($scope['kind']??null)!==$identity['kind']
            ||($scope['uuid_factura']??null)!==$invoice||($scope['fiscal_document']??$invoice)!==$invoice
            ||($scope['shared_idpag']??null)!==$identity['shared_idpag']||($scope['uuid_operation']??null)!==($identity['uuid_operation']??null)
            ||($scope['shared_native']??null)!==true||($scope['replacement_preflight_ready']??null)!==true
            ||($scope['bank_review_required']??null)!==false||!empty($scope['partial_coverage'])||!empty($scope['installment_excluded'])
            ||!empty($scope['shared_prior_receipts'])||!empty($scope['historical_lots'])
            ||!is_array($scope['members']??null)||count($scope['members'])!==count($targets)
            ||!is_array($scope['shared_invoices']??null)||count($scope['shared_invoices'])!==1)return false;
        $entry=$scope['shared_invoices'][0]??null;
        $total=array_sum(array_column($targets,'total'));
        if(!is_array($entry)||($entry['uuid_factura']??null)!==$invoice||($entry['allocated_before']??null)!=='0.00'
            ||($entry['covered_amount']??null)!==self::money($total)||($scope['pending_cents']??null)!==$total)return false;
        $seen=[];
        foreach($scope['members'] as $member){
            $id=$member['id_insc']??null;$t=$targets['M:'.$id]??null;
            if(!$t||isset($seen[$id])||($member['idpag']??null)!==$t['idpag']
                ||($member['pending_cents']??null)!==$t['total']||($member['bank_review_required']??null)!==false
                ||($member['shared_paid_before_cents']??0)!==0)return false;
            $seen[$id]=true;
        }
        // Same immutable per-line conservation as checkout/settlement.
        SharedInvoicePaymentLinkScope::multiPlan($scope);
        return true;
    }

    public static function ackRecoveryRequired(SifException $e,bool $shared=false):bool
    {return $e->getCode()===409&&($e->getMessage()==='UC004 WEB projection needs recovery'
        ||($shared&&$e->getMessage()==='UC004 specialist WEB projection needs recovery'));}


    private static function assertRotatable(PDO $db,array $row,array $scope):void
    {
        if(($scope['kind']??null)===GiftInvoiceLinkScope::KIND)GiftInvoiceLinkScope::assertRotatable($db,$row,$scope);
        else InvoiceCollectionSettledVersion::assertRotatable($db,$row,$scope);
    }

    private function revoke(PDO $db,string $invoice,int $version,string $actor):array
    {
        if($db->inTransaction()||!$db->beginTransaction())throw SifException::unavailable('Invoice custody unavailable');
        try{
            InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
            $row=self::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
            if(!$row||$row['STATE']!=='ACTIVE'||(int)$row['VERSION_NO']!==$version)throw SifException::conflict('No matching active invoice link');
            self::execute($db,"UPDATE invoice_payment_link SET STATE='REVOKED',VERSION_NO=VERSION_NO+1,ACTOR_ID=? WHERE UUID_FACTURA=? AND VERSION_NO=?",[$actor,$invoice,$version],1);
            self::event($db,$invoice,$version+1,'REVOKE',$actor);
            $result=self::view(self::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]),$invoice,false);
            if(!$db->commit())throw SifException::unavailable('Invoice link commit uncertain');return $result;
        }finally{if($db->inTransaction())$db->rollBack();}
    }

    /** Postcommit automatic UC004 publication. Existing links are preserved;
     * failures never pretend the previously committed fiscal invoice failed. */
    public function publishAfterIssue(PDO $db,PDO $web,string $invoice,string $actor):array
    {
        $invoice=self::collectionRoot($db,$invoice);
        $existing=self::one($db,'SELECT VERSION_NO,STATE FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]);
        if($existing)return ['state'=>$existing['STATE'],'version'=>(int)$existing['VERSION_NO']];
        try{$result=$this->manage($db,$web,$invoice,'PUBLISH',0,$actor);}
        catch(SifException $e){
            if($e->getCode()!==409)throw $e;
            $existing=self::one($db,'SELECT VERSION_NO,STATE FROM invoice_payment_link WHERE UUID_FACTURA=?',[$invoice]);
            if(!$existing)throw $e;
            return ['state'=>$existing['STATE'],'version'=>(int)$existing['VERSION_NO']];
        }
        unset($result['url']);return $result;
    }

    public function checkout(PDO $db,PDO $web,string $token,bool $start,?string $payerDocument=null,?string $giftAmount=null,?string $invoiceAmount=null):array
    {
        InvoicePaymentLinkRuntime::assertAdmission($db,$web);
        $identity=InvoicePaymentLinkToken::verify($token,InvoicePaymentLinkRuntime::key());
        $initial=self::one($db,'SELECT UUID_FACTURA,STATE FROM invoice_payment_link WHERE PUBLIC_ID=?',[$identity['public_id']]);
        if(!$initial)throw SifException::notFound('Invoice link unavailable');
        $invoice=$initial['UUID_FACTURA'];
        if($initial['STATE']==='PENDING')return InvoicePaymentLinkRecovery::resume($db,$invoice,$identity,$start,$giftAmount,$invoiceAmount);
        return $this->underScope($db,$web,$invoice,function(array $scope,callable $checkpoint)use($db,$invoice,$identity,$start,$payerDocument,$giftAmount,$invoiceAmount):array{
            $row=self::one($db,'SELECT * FROM invoice_payment_link WHERE UUID_FACTURA=? FOR UPDATE',[$invoice]);
            if(!$row||$row['PUBLIC_ID']!==$identity['public_id']||(int)$row['VERSION_NO']!==$identity['version']||$row['STATE']!=='ACTIVE'||!self::current($row))
                throw SifException::conflict('Invoice link no longer active');
            if(!$scope['replacement_preflight_ready'])throw SifException::conflict('Invoice balance needs reconciliation');
            self::assertScope($row,$scope);self::assertOriginalBlocks($db,$scope);
            InvoicePaymentReservationGuard::assertAvailable($db,$invoice);
            $f=self::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? FOR UPDATE',[$scope['fiscal_document']??$invoice]);
            if(!$f)throw SifException::conflict('Fiscal document unavailable');
            $gift=($scope['kind']??null)===GiftInvoiceLinkScope::KIND;
            if($giftAmount!==null&&!$gift)throw SifException::validation('Partial checkout is not enabled for this invoice');
            $canonical=self::canonical($scope);
            $installments=empty($scope['installment_excluded'])&&InvoiceCollectionInstallmentPolicy::supported($canonical);
            if($invoiceAmount!==null&&($gift||!$start||!$installments))throw SifException::validation('Invoice installment unavailable');
            $charge=$gift&&$start?GiftInvoiceLinkScope::requestedCents($scope,$giftAmount):InvoiceCollectionInstallmentPolicy::requestedCents($canonical,$invoiceAmount);
            $amount=self::money($charge);
            $shared=SharedInvoicePaymentLinkScope::isShared($scope);
            $numbers=self::payableNumbers($db,$scope,$f['NUM_VISIBLE']);
            $result=['invoice_number'=>implode(', ',$numbers),'invoice_numbers'=>$numbers,'amount'=>$amount,'payer_required'=>$shared,'gift_installments'=>$gift,'invoice_installments'=>$installments];
            if(!$start){
                if(count($numbers)===1&&!$shared&&!$gift){
                    $frozen=(new \Prisma\Sif\Repository\InvoiceDocumentSnapshotRepository())->loadFrozen($db,$scope['fiscal_document']??$invoice);
                    $result['billing_name']=(string)($frozen['payload']['billing']['name']??'');
                    $result['formation_lines']=array_map(static fn(array $line):array=>[
                        'concept'=>(string)($line['concept']??''),
                        'detail'=>str_starts_with((string)($line['detail']??''),'Realitzat per: ')?explode("\n",(string)$line['detail'],2)[0]:''
                    ],$frozen['payload']['lines']??[]);
                }
                return $result;
            }
            $merchant=InvoicePaymentLinkRuntime::merchant();
            $order=(new RedsysDsOrderGenerator())->generate();
            $snap=['invoice_collection'=>self::canonical($scope),'link_version'=>(int)$row['VERSION_NO'],'public_id'=>$row['PUBLIC_ID']];
            if($gift)$snap['gift_charge_cents']=$charge;
            if($installments&&$charge<$scope['pending_cents'])$snap[InvoiceCollectionInstallmentPolicy::KEY]=$charge;
            if($shared)$snap['shared_declared_payer']=SharedDeclaredPayerIdentityPolicy::classify($payerDocument??'');
            // Only this owner is allowed to insert this source. Generic intent
            // endpoints reject the source; all member locks are already held.
            $intent=(new RedsysPaymentIntentRepository())->insert($db,[
                'uuid_intent'=>(new UuidGenerator())->generate(),'ds_order'=>$order,'idpag'=>null,'source_type'=>self::SOURCE,'source_id'=>$invoice,
                'expected_amount'=>$amount,'currency'=>'EUR','terminal'=>$merchant['terminal'],'snapshot_json'=>self::json($snap),'status'=>'PENDING',
                'created_by'=>'INVOICE_LINK','expires_at'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->modify('+30 minutes')->format('Y-m-d H:i:s'),
            ]);
            if($intent['ds_order']!==$order)throw SifException::conflict('Invoice bank reservation not created');
            self::execute($db,"UPDATE invoice_payment_link SET STATE='PENDING',DS_ORDER=? WHERE UUID_FACTURA=? AND STATE='ACTIVE' AND VERSION_NO=?",[$order,$invoice,$identity['version']],1);
            self::event($db,$invoice,$identity['version'],'START','INVOICE_LINK');
            return $result+['ds_order'=>$order,'terminal'=>$merchant['terminal']];
        });
    }

    public function underScope(PDO $db,PDO $web,string $invoice,callable $run):array
    {
        self::uuid($invoice);
        $gift=GiftInvoiceLinkScope::discover($db,$invoice);
        if($gift!==null)return GiftInvoiceLinkScope::locked($db,$gift,function()use($db,$web,$invoice,$run,$gift):array{
            if((!InvoicePaymentLinkRuntime::enabled()&&!ManualExternalTpvInvoiceReceipt::ownsScope($db))||!$db->beginTransaction())throw SifException::unavailable('Gift invoice custody unavailable');
            try{
                $scope=GiftInvoiceLinkScope::readLocked($db,$web,$invoice,$gift);
                $checkpoint=static function()use($db,$gift):void{SignedDeniedGiftIntentRetirement::assertSourceLock($db,$gift);};
                $result=$run($scope,$checkpoint);$checkpoint();
                if(!$db->commit())throw SifException::unavailable('Gift invoice custody commit uncertain');
                return $result;
            }finally{if($db->inTransaction())$db->rollBack();}
        });
        $case=UsocEntityInvoiceLinkScope::discover($db,$invoice);
        $shared=$case===null?SharedInvoicePaymentLinkScope::discover($db,$invoice):null;
        $multiline=\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$invoice);
        $members=$shared!==null?array_fill_keys($shared['ids'],[]):($multiline!==null?array_fill_keys(Uc004MultilinePaymentOwner::memberIds($multiline),[]):($case!==null?[(int)$case['ID_INSC']=>[]]:GroupedUc004Coverage::readAll($db,$invoice,false,false,true)));
        // The monetary root stays stable. readLocked verifies the effective document after locks.
        return TransitionalProjectionIngress::runOrdinaryScope($db,$web,array_keys($members),function(callable $checkpoint)use($db,$web,$invoice,$members,$run,$case,$shared):array{
            if((!InvoicePaymentLinkRuntime::enabled()&&!ManualExternalTpvInvoiceReceipt::ownsScope($db))||!$db->beginTransaction())throw SifException::unavailable('Invoice custody unavailable');
            try{
                $scope=(new InvoicePaymentLinkScope())->readLocked($db,$web,$invoice);
                SensitiveDiscountPaymentFence::lockAndAssertIds($db,array_keys($members));
                if(array_column($scope['members'],'id_insc')!==array_keys($members)||(($scope['kind']??null)===UsocEntityInvoiceLinkScope::KIND)!==($case!==null)||SharedInvoicePaymentLinkScope::isShared($scope)!==($shared!==null))throw SifException::conflict('Invoice member set changed');
                $result=$run($scope,$checkpoint);$checkpoint();
                if(!$db->commit())throw SifException::unavailable('Invoice custody commit uncertain');
                return $result;
            }finally{if($db->inTransaction())$db->rollBack();}
        });
    }
    public static function canonical(array $scope):array
    {
        $members=[];foreach($scope['members'] as $m)$members[]=['id_insc'=>$m['id_insc'],'idpag'=>$m['idpag'],'line_id'=>$m['line_id'],'pending_cents'=>$m['pending_cents']];
        foreach($scope['members'] as $i=>$m)if(isset($m['original_pending_cents'])){
            $members[$i]['original_pending_cents']=$m['original_pending_cents'];
            if(($m['paid_before_cents']??0)>0)$members[$i]['paid_before_cents']=$m['paid_before_cents'];
        }
        foreach($scope['members'] as $i=>$m)if(isset($m['corrected_net_cents'])){
            $members[$i]['corrected_net_cents']=$m['corrected_net_cents'];
            $members[$i]['original_net_cents']=$m['original_net_cents'];
        }
        $canonical=['uuid_factura'=>$scope['uuid_factura'],'pending_cents'=>$scope['pending_cents'],'members'=>$members];
        if(!empty($scope['historical_lots'])){$history=$scope['historical_lots'];ksort($history,SORT_STRING);$canonical['historical_lots']=$history;}
        if(isset($scope['fiscal_document'])){self::uuid($scope['fiscal_document']);if($scope['fiscal_document']!==$scope['uuid_factura'])$canonical['fiscal_document']=$scope['fiscal_document'];}
        if(($scope['kind']??null)===Uc004MultilineInvoiceLinkScope::KIND){
            $canonical['kind']=$scope['kind'];
            $canonical['target_allocations']=Uc004MultilineInvoiceLinkScope::plan($scope);
        }
        if(($scope['kind']??null)===GiftInvoiceLinkScope::KIND){
            GiftInvoiceLinkScope::plan($scope);
            $canonical+=array_intersect_key($scope,array_flip(['kind','gift_id','uuid_operation','gift_code_hash','gift_total','gift_receipt_ids']));
        }
        if(($scope['kind']??null)===UsocEntityInvoiceLinkScope::KIND)$canonical+=['kind'=>$scope['kind'],'case_uuid'=>$scope['case_uuid'],'student_invoice'=>$scope['student_invoice']];
        if(SharedInvoicePaymentLinkScope::isShared($scope)){
            $canonical+=array_intersect_key($scope,array_flip(['kind','uuid_operation','shared_idpag','recipient_key','issue_order','shared_prior_receipts','shared_invoices','shared_lines','shared_native']));
            foreach($scope['members'] as $i=>$m)if(isset($m['shared_paid_before_cents']))$canonical['members'][$i]['shared_paid_before_cents']=$m['shared_paid_before_cents'];
        }
        return $canonical;
    }
    public static function assertScope(array $row,array $scope):void
    {
        $old=json_decode($row['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);
        if((new PayloadIdempotencyValidator())->calculateHash($old)!==(new PayloadIdempotencyValidator())->calculateHash(self::canonical($scope)))
            throw SifException::conflict('Invoice balance changed; regenerate after reconciliation');
    }
    private static function assertOriginalBlocks(PDO $db,array $scope):void
    {
        if(($scope['kind']??null)===UsocEntityInvoiceLinkScope::KIND)return;
        if(SharedInvoicePaymentLinkScope::isShared($scope)){SharedInvoicePaymentLinkScope::assertBlocked($db,$scope);return;}
        foreach($scope['members'] as $m){if($m['pending_cents']===0)continue;
            $rows=self::rows($db,"SELECT SOURCE_TYPE,REASON_CODE FROM payment_link_source_block WHERE SOURCE_TYPE IN ('CURS','USOC_ALUMNE') AND SOURCE_ID=? AND IDPAG=? FOR UPDATE",[(string)$m['id_insc'],$m['idpag']]);
            if(isset($m['original_pending_cents'])){if($rows!==[])throw SifException::conflict('Residual original link blocked');continue;}
            if(count($rows)!==1||$rows[0]['SOURCE_TYPE']!=='CURS'||$rows[0]['REASON_CODE']!=='INVOICE_COVERAGE')throw SifException::conflict('Original link exclusion changed');
        }
    }
    private static function current(array $row):bool{return strtotime($row['EXPIRES_AT'].' UTC')>time();}
    private static function view(?array $row,string $invoice,bool $url):array
    {
        $result=['uuid_factura'=>$invoice,'state'=>$row['STATE']??'NOT_CREATED','version'=>(int)($row['VERSION_NO']??0),'expires_at'=>$row['EXPIRES_AT']??null,'ds_order'=>$row['DS_ORDER']??null,'uuid_payment'=>$row['UUID_PAYMENT']??null,'url'=>null];
        if($row){$snapshot=json_decode($row['SCOPE_JSON'],true,32,JSON_THROW_ON_ERROR);if(isset($snapshot['shared_invoices']))$result['shared_invoice_count']=count($snapshot['shared_invoices']);$result['fiscal_document']=$snapshot['fiscal_document']??$invoice;$result['kind']=$snapshot['kind']??'ORDINARY';
            $uncovered=0;foreach($snapshot['members']??[] as $m){$residual=PartialInvoiceLinkRemainder::amounts($snapshot,$m['id_insc']??0,$m['idpag']??0);$uncovered+=$residual['remainder']??0;}
            if($uncovered>0)$result+=['partial_coverage'=>true,'uncovered_cents'=>$uncovered];
        }
        if($url&&$row){$result['url']='https://pay-dev.prisma.cat'.self::PUBLIC_PATH.'#'.InvoicePaymentLinkToken::sign($row['PUBLIC_ID'],(int)$row['VERSION_NO'],InvoicePaymentLinkRuntime::key());}
        return $result;
    }
    /** A substitution is a different display document, not a second
     * independent money owner. Only the exact verified UC004 chain aliases. */
    public static function collectionRoot(PDO $db,string $document):string
    {
        self::uuid($document);
        $rels=self::rows($db,"SELECT UUID_FACTURA_RECTIFICADA,MODE_RECTIFICACIO FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICATIVA=?",[$document]);
        foreach($rels as $r){
            $root=$r['UUID_FACTURA_RECTIFICADA'];
            if(\Prisma\Sif\Repository\Uc004MultilineEconomicJournal::discover($db,$root)===null)continue;
            $own=!$db->inTransaction();if($own)$db->beginTransaction();
            try{
                if($r['MODE_RECTIFICACIO']!=='SUBSTITUCIO'||Uc004MultilineInvoiceLinkScope::document((new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$root))!==$document)throw SifException::conflict('Not effective UC004 replacement');
                if($own)$db->commit();return $root;
            }finally{if($own&&$db->inTransaction())$db->rollBack();}
        }
        if(count($rels)>1)throw SifException::conflict('Invoice correction family ambiguous');
        $rel=$rels[0]??null;
        if(!$rel){
            $shared=SharedInvoicePaymentLinkScope::discover($db,$document);
            return $shared===null?$document:SharedInvoicePaymentLinkScope::root($db,$document,$shared);
        }
        $root=$rel['UUID_FACTURA_RECTIFICADA'];
        if($rel['MODE_RECTIFICACIO']!=='SUBSTITUCIO'||!GroupedUc004Coverage::isShared($db,$root,$db->inTransaction())
            ||GroupedUc004Coverage::effectiveDocument($db,$root,$db->inTransaction())!==$document)
            throw SifException::conflict('Not an effective grouped substitution document');
        return $root;
    }
    /** Verify the frozen display document on every live use. Old snapshots
     * keep their old hash; a later correction must invalidate the token. */
    public static function documentForScope(PDO $db,array $scope):string
    {
        $root=$scope['uuid_factura'];$document=$scope['fiscal_document']??$root;
        if(($scope['kind']??null)===Uc004MultilineInvoiceLinkScope::KIND){
            if(Uc004MultilineInvoiceLinkScope::document((new \Prisma\Sif\Repository\Uc004MultilineEconomicJournal())->account($db,$root))!==$document)throw SifException::conflict('UC004 effective document changed');
            return $document;
        }
        if(GroupedUc004Coverage::effectiveDocument($db,$root,$db->inTransaction())!==$document)
            throw SifException::conflict('Invoice document changed; regenerate link');
        return $document;
    }

    /** Display only the payable documents from the frozen family; their
     * numbers are fetched from SIF, never the browser. */
    public static function payableNumbers(PDO $db,array $scope,string $fallback):array
    {
        if(!isset($scope['shared_invoices']))return [$fallback];
        RedsysInvoiceCollectionHandler::plan($scope);
        $numbers=[];
        foreach($scope['shared_invoices'] as $entry){
            $row=self::one($db,'SELECT NUM_VISIBLE FROM factura WHERE UUID_FACTURA=? AND ESTAT_FACTURA=\'ISSUED\' AND TIPUS_FACTURA=\'F1\'' . ($db->inTransaction()?' FOR UPDATE':''),[$entry['uuid_factura']]);
            if(!is_string($row['NUM_VISIBLE']??null)||GroupedUc004Coverage::effectiveDocument($db,$entry['uuid_factura'],$db->inTransaction())!==$entry['uuid_factura']
                ||self::one($db,'SELECT UUID_FACTURA_RECTIFICATIVA FROM factura_rectificacio WHERE UUID_FACTURA_RECTIFICADA=? LIMIT 1',[$entry['uuid_factura']]))
                throw SifException::conflict('Shared payment document changed');
            if($entry['covered_amount']!==$entry['allocated_before'])$numbers[]=$row['NUM_VISIBLE'];
        }
        if(!$numbers)throw SifException::conflict('Missing payable shared document');
        return $numbers;
    }

    public static function event(PDO $db,string $invoice,int $version,string $action,string $actor):void{self::execute($db,'INSERT INTO invoice_payment_link_event (UUID_FACTURA,VERSION_NO,ACTION_CODE,ACTOR_ID) VALUES (?,?,?,?)',[$invoice,$version,$action,$actor],1);}
    public static function execute(PDO $db,string $sql,array $args,int $affected):void{$q=$db->prepare($sql);if(!$q||!$q->execute($args)||$q->rowCount()!==$affected)throw SifException::conflict('Invoice custody write unavailable');}
    public static function rows(PDO $db,string $sql,array $args):array
    {
        $q=$db->prepare($sql);
        if(!$q instanceof \PDOStatement||!$q->execute($args))throw SifException::unavailable('Invoice custody read unavailable');
        try{
            $rows=$q->fetchAll(PDO::FETCH_ASSOC);
            $state=$q->errorCode();
            // ERRMODE_SILENT can look like an empty result after a failed
            // fetch. In particular, it must never attest absence of link
            // history, a competing bank order or an original allocation.
            if(!is_array($rows)||($state!==null&&$state!==''&&!in_array($state,['00000','02000'],true)))
                throw SifException::unavailable('Invoice custody result unavailable');
            return $rows;
        }finally{$q->closeCursor();}
    }
    public static function one(PDO $db,string $sql,array $args):?array{$r=self::rows($db,$sql,$args);if(count($r)>1)throw SifException::conflict('Invoice custody ambiguous');return $r[0]??null;}
    public static function json(array $v):string{return json_encode($v,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);}
    private static function uuid(string $id):void{if(!preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$id))throw SifException::validation('Invalid invoice UUID');}
}
