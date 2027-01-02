<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Database\ConnectionFactory;

/** HTTP composition for FAC044; UC028 and the shared projector remain the
 * only monetary effect / WEB projection writers. No fallback fence. */
final class PendingRefundRuntimeOwner
{
    private function __construct(private PendingRefundRuntimeFence $fence,private array $base) {}

    /** Fixed deployment-owned private PHP contract; never a request path or
     * a file staged by the evidence intake. Disabled and missing are distinct. */
    public static function load(array $base): ?self
    {
        if (getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1') return null;
        if (getenv('SIF_ENV')!=='development') throw new \LogicException('DEV owner only');
        if (!SensitiveDiscountPaymentFence::transitionalProjectionFenceEnabled())
            throw new \LogicException('Shared projection fence disabled');
        $directory=dirname(__DIR__,2).'/private/config';
        if (!is_dir($directory)) throw new \RuntimeException('FAC044 shared owner file missing');
        try {$directory=RefundRegistrationEvidenceSource::assertPrivateDirectory($directory);}
        catch (\Prisma\Sif\Exception\SifException $error) {
            error_log('SIF_FAC044_PROJECTION_OWNER reason=DIRECTORY_UNSAFE');
            throw new \RuntimeException('FAC044 shared owner permissions unsafe',0,$error);
        }
        $path=$directory.'/fac044-projection-owner.php';
        clearstatcache(true,$path);
        clearstatcache(true,$directory);
        if (!is_file($path)) throw new \RuntimeException('FAC044 shared owner file missing');
        $mode=fileperms($path);
        $unsafe=is_link($path)?'FILE_SYMLINK':($mode===false||($mode&0022)!==0?'FILE_MODE':
            (is_writable($directory)?'DIRECTORY_WRITABLE':(is_writable($path)?'FILE_WRITABLE':null)));
        if ($unsafe!==null) {
            error_log('SIF_FAC044_PROJECTION_OWNER reason='.$unsafe);
            throw new \RuntimeException('FAC044 shared owner permissions unsafe');
        }
        // This is trusted deployment PHP, not evidence data. The directory
        // and file must be kept read-only to the application runtime account.
        $fence=(static fn(string $path)=>require $path)($path);
        // The shared owner can provision the native implementation directly
        // through its fixed private configuration; no per-module owner is
        // required. Existing owners with additional evidence capabilities
        // may still return their implementation of the same interface.
        if (is_array($fence)) $fence=SharedTransitionalProjectionFence::fromPrivateConfiguration($base,$fence);
        if (!$fence instanceof PendingRefundRuntimeFence) {
            throw new \RuntimeException('FAC044 shared fence contract missing');
        }
        return new self($fence,$base);
    }

    /** List-time capability only, not a financial approval. Do not remove
     * the safe read/preview UI if the optional owner is absent. */
    public static function retentionAvailable(array $base,bool $native=false):bool
    {
        if (getenv('SIF_PENDING_REFUNDS_RETENTION_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1') return false;
        try {
            $owner=self::load($base);
            return $owner!==null && ($native||$owner->fence instanceof PendingRefundRetentionEvidenceProvider);
        } catch (\RuntimeException|\LogicException) {
            return false;
        }
    }

    /** Candidate for the existing protected-retention guard. Page-time
     * checks never replace fresh server locks, proof, ACL or version. */
    public static function canOfferRetention(array $case):bool
    {
        return ($case['decide']??null)===true && ($case['state']??null)==='DECISION_REQUIRED'
            && in_array($case['origin']??null,['Baixa','Anul·lació de curs'],true)
            && ($case['resolution']??null)!=='CHANGE_PENDING'
            && is_array($case['enrollment_ids']??null) && array_is_list($case['enrollment_ids'])
            && count($case['enrollment_ids'])===1 && is_int($case['enrollment_ids'][0]) && $case['enrollment_ids'][0]>0
            && is_int($case['reserved_cents']??null) && $case['reserved_cents']>0
            && is_int($case['confirmed_cents']??null) && $case['confirmed_cents']>=0
            && ($case['authorized_cents']??null)===$case['confirmed_cents']
            && is_int($case['requested_cents']??null)
            && (!array_key_exists('transferred_cents',$case) || (is_int($case['transferred_cents']) && $case['transferred_cents']>0
                && ($case['transfer_projection_status']??null)==='ACKNOWLEDGED'))
            && $case['requested_cents']-$case['confirmed_cents']-($case['transferred_cents']??0)===$case['reserved_cents']
            && ($case['confirmed_cents']===0 || ($case['projection_status']??null)==='ACKNOWLEDGED');
    }

    /** All mutations/recovery require current signed INTRA route assertions. */
    public static function assertRouteGrant(array $identity): void
    {
        $roles=$identity['roles']??[];
        if (!is_array($roles) || !in_array('FAC044_READ',$roles,true)
            || !in_array('FAC044_WRITE',$roles,true)) {
            throw new \DomainException('FAC044 route grant missing');
        }
    }

    /** Route assertions are not economic roles. Never propagate them as
     * an effective UC028 or settlement audit role. */
    public static function economicIdentity(array $identity): array
    {
        self::assertRouteGrant($identity);
        $identity['roles']=array_values(array_diff($identity['roles'],['FAC044_READ','FAC044_WRITE']));
        unset($identity['effective_role']);
        return $identity;
    }

    /** Strict opaque history event selector; no amount, digest, manifest,
     * registration, payment or operator accepted from the browser. */
    public static function recoveryCommand(array $cmd): array
    {
        if (count($cmd)!==3 || !in_array($cmd['action']??null,['recover_projection','recover_unlinked_registration','recover_transfer_projection'],true)
            || !is_string($cmd['case_id']??null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D',$cmd['case_id'])!==1
            || !is_int($cmd['version']??null) || $cmd['version']<1 || $cmd['version']>4294967295) {
            throw new \DomainException('Original settlement event required');
        }
        return [$cmd['case_id'],$cmd['version']];
    }

    private static function strict(PDO $db): void
    {
        if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE)!==PDO::ERRMODE_EXCEPTION
            || !in_array($db->getAttribute(PDO::ATTR_PERSISTENT),[false,0,'0'],true)) {
            throw new \LogicException('Fresh strict FAC044 connection required');
        }
    }

    /** Rollback is only for a remaining transaction, never undo a durable
     * UC028/PREPARE. Attempt both cleanups even on failure. */
    private function finish(PDO $sif,PDO $web,bool &$leaseAttempted): bool
    {
        $error=null;
        foreach ([$sif,$web] as $db) {
            try {
                if ($db->inTransaction() && ($db->rollBack()!==true || $db->inTransaction())) {
                    throw new \RuntimeException('FAC044 transaction cleanup uncertain');
                }
            } catch (\Throwable $e) { $error??=$e; }
        }
        if ($leaseAttempted && $error===null) {
            $leaseAttempted=false; // Never repeat an uncertain release.
            try {
                if ($this->fence->release($sif,$web)!==true) {
                    throw new \RuntimeException('FAC044 lease release uncertain');
                }
            } catch (\Throwable $e) { $error??=$e; }
        }
        if ($error!==null) throw new \RuntimeException('FAC044 cleanup uncertain; review original return',0,$error);
        return true;
    }

    private function acquire(PDO $sif,PDO $web,array $scope,bool &$attempted): bool
    {
        if ($attempted) throw new \LogicException('FAC044 lease must not be reacquired');
        $attempted=true;
        return $this->fence->acquire($sif,$web,$scope)===true
            && $this->fence->held($sif,$web,$scope)===true;
    }

    private function openPair(PDO $original,?string $previousWebSession=null): array
    {
        self::strict($original);
        $sif=ConnectionFactory::make($this->base);
        $web=$this->fence->openWeb(true);
        self::strict($sif);
        self::strict($web);
        $now=PendingRefundRegistration::devSessionIdentity($sif,$web);
        // Original SIF connection is still open; IDs are local to its server.
        if ($sif===$original || $web===$original
            || (string)RefundRegistrationSql::column($original,'SELECT CONNECTION_ID()')===$now[0]
            || ($previousWebSession!==null && $previousWebSession===$now[1])) {
            throw new \LogicException('FAC044 recovery connection reused');
        }
        return [$sif,$web];
    }

    /** Strict internal commands; only explicit per-lot cent selection, never an owner or approval supplied by a client. */
    public static function withdrawalTransferCommand(array $cmd): array
    {
        $preview=($cmd['action']??null)==='preview_reserved_withdrawal_transfer';
        if ((!$preview && ($cmd['action']??null)!=='confirm_reserved_withdrawal_transfer')
            || count($cmd)!==($preview?6:7)+(array_key_exists('selection',$cmd)?1:0)
            || !CourseReceiptOwnershipJournal::uuid($cmd['case_id']??null)
            || !is_int($cmd['version']??null) || $cmd['version']<1 || $cmd['version']>=4294967294
            || !is_int($cmd['origin']??null) || !is_int($cmd['destination']??null)
            || min($cmd['origin'],$cmd['destination'])<1 || max($cmd['origin'],$cmd['destination'])>2147483647
            || $cmd['origin']===$cmd['destination'] || !is_string($cmd['name']??null)
            || trim($cmd['name'])==='' || mb_strlen($cmd['name'])>200
            || (!$preview && !CourseReceiptOwnershipJournal::sha($cmd['scope_sha256']??null)))
            throw new \DomainException('Invalid FAC044 withdrawal transfer command');
        $selection=$cmd['selection']??null;
        if (array_key_exists('selection',$cmd)) {
            if (!is_array($selection)||!array_is_list($selection)||$selection===[]||count($selection)>100)
                throw new \DomainException('Invalid withdrawal selection');
            foreach ($selection as $n) if (!is_int($n)||$n<0||$n>999999999999) throw new \DomainException('Invalid withdrawal selection');
            if (array_sum($selection)<=0 || array_sum($selection)>999999999999) throw new \DomainException('Invalid withdrawal amount');
        }
        return [$preview,$cmd['case_id'],$cmd['version'],$cmd['origin'],$cmd['destination'],$cmd['name'],$cmd['scope_sha256']??null,$selection];
    }

    private static function withdrawalOwnerConfiguration(bool $walletRead=false):array
    {
        $dir=RefundRegistrationEvidenceSource::assertPrivateDirectory(dirname(__DIR__,2).'/private/config');
        $path=$dir.'/fac044-withdrawal-transfer-owner.php';
        // A missing optional command owner must not prevent use of the
        // existing independent read-only custody. An unsafe or invalid
        // present file is NEVER treated as absent.
        if ($walletRead&&!file_exists($path)&&!is_link($path)&&!is_writable($dir)) {
            return ['providers'=>NativeStudentWalletEvidence::providers()];
        }
        if (!is_file($path)||is_link($path)||is_writable($dir)||is_writable($path)||(fileperms($path)&0022)!==0)
            throw new \LogicException('FAC044 withdrawal owner not provisioned');
        $config=(static fn(string $file)=>require $file)($path);
        if (!is_array($config)||!is_array($config['providers']??null)
            || !($config['providers']['ownership_receipt_approval']??null) instanceof \Closure
            || isset($config['providers']['ownership_course_change']) || isset($config['providers']['ownership_receipt_only']))
            throw new \LogicException('FAC044 independent transfer evidence unavailable');
        if ($walletRead) {
            // Wallet inspection only needs protection and independently
            // accredited sources. Destination consent and fiscal approval
            // custody belong to the subsequent confirmed transfer.
            if (!($config['providers']['protection']??null) instanceof \Closure)
                throw new \LogicException('FAC044 wallet protection unavailable');
            return ['providers'=>$config['providers']];
        }
        if (count($config)!==3 || !is_string($config['approval_directory']??null)
            || !is_string($config['approval_public_key']??null)
            || !($config['providers']['destination_consent_service']??null) instanceof CourseDestinationConsent)
            throw new \LogicException('FAC044 independent transfer evidence unavailable');
        return $config;
    }

    /** Private custody CLI only: build a stable unsigned draft for an
     * independent accounting authority. This is not a wallet or writer API. */
    public function accountingSharedDraft(PDO $sif,int $id,string $payment):array
    {
        if(PHP_SAPI!=='cli'||$id<1||$id>2147483647||!CourseReceiptOwnershipJournal::uuid($payment))
            throw new \DomainException('Private accounting scope required');
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $q=$web->prepare('SELECT DNI FROM inscripcions WHERE ID=?');
        if(!$q->execute([$id])||count($rows=$q->fetchAll(PDO::FETCH_COLUMN))!==1
            ||!is_string($rows[0])||trim($rows[0])==='')throw new \DomainException('REVIEW: accounting member unavailable');
        $dni=$rows[0];$scope=StudentWalletFamilyEvidence::discover($web,$id,$dni);
        if(!in_array($scope['owner']??null,['PACK','GRUP'],true))
            throw new \DomainException('REVIEW: shared accounting family unavailable');
        $families=StudentWalletFamilyEvidence::baselineFamily($scope);
        $ids=array_keys($scope['members']);sort($ids,SORT_NUMERIC);$attempted=false;
        try{
            if(!$sif->beginTransaction()||!$web->beginTransaction())throw new \RuntimeException('Accounting draft locks unavailable');
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
            foreach($ids as $member){
                $lock=$web->prepare('SELECT ID FROM inscripcions WHERE ID=? FOR UPDATE');
                if(!$lock->execute([$member])||(string)$lock->fetchColumn()!==(string)$member||$lock->fetchColumn()!==false)
                    throw new \DomainException('REVIEW: accounting family changed');
            }
            if($scope!==StudentWalletFamilyEvidence::discover($web,$id,$dni))
                throw new \DomainException('REVIEW: accounting family changed');
            $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,[$id],$families);
            if(!$this->acquire($sif,$web,$baseline,$attempted))throw new \DomainException('REVIEW: accounting family fence unavailable');
            $coverage=AccountingReceiptOwnership::prepareShared($sif,$web,$payment,
                ['enrollment_id'=>$id,'idpag'=>$scope['idpag']],$families[$id]);
            if(!$this->fence->held($sif,$web,$baseline)||$scope!==StudentWalletFamilyEvidence::discover($web,$id,$dni))
                throw new \DomainException('REVIEW: accounting draft scope changed');
            return ['status'=>'UNSIGNED_SCOPE','coverage_sha256'=>hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR)),
                'coverage'=>$coverage];
        }finally{$this->finish($sif,$web,$attempted);}
    }

    /** Draft only, for the independent accounting custodian. Same complete
     * receipt membership and all-channel fence as the runtime wallet. */
    public function accountingCrossDraft(PDO $sif,int $id,string $payment):array
    {
        if(PHP_SAPI!=='cli'||$id<1||$id>2147483647||!CourseReceiptOwnershipJournal::uuid($payment))
            throw new \DomainException('Private accounting scope required');
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $q=$web->prepare('SELECT DNI FROM inscripcions WHERE ID=?');
        if(!$q->execute([$id])||count($rows=$q->fetchAll(PDO::FETCH_COLUMN))!==1
            ||!is_string($rows[0])||trim($rows[0])==='')throw new \DomainException('REVIEW: accounting member unavailable');
        $dni=$rows[0];$scope=StudentWalletFamilyEvidence::discover($web,$id,$dni);
        $receipts=StudentWalletFamilyEvidence::accountingReceiptMembers($sif,[$id],false,$payment);
        if(!isset($receipts[$payment]))throw new \DomainException('REVIEW: mixed receipt unavailable');
        $ids=StudentWalletFamilyEvidence::accountingPlanIds([$id],$receipts);
        $plan=StudentWalletFamilyEvidence::historicalReadPlan($web,$id,$dni,$ids,$scope);
        $attempted=false;
        try{
            if(!$sif->beginTransaction()||!$web->beginTransaction())throw new \RuntimeException('Accounting draft locks unavailable');
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$plan['locks']);
            foreach($plan['locks'] as $member){
                $lock=$web->prepare('SELECT ID FROM inscripcions WHERE ID=? FOR UPDATE');
                if(!$lock->execute([$member])||(string)$lock->fetchColumn()!==(string)$member||$lock->fetchColumn()!==false)
                    throw new \DomainException('REVIEW: accounting member changed');
            }
            if($receipts!==StudentWalletFamilyEvidence::accountingReceiptMembers($sif,[$id],true,$payment)
                ||$scope!==StudentWalletFamilyEvidence::discover($web,$id,$dni)
                ||$plan!==StudentWalletFamilyEvidence::historicalReadPlan($web,$id,$dni,$ids,$scope))
                throw new \DomainException('REVIEW: accounting receipt scope changed');
            $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,$plan['representatives'],$plan['families']);
            if(!$this->acquire($sif,$web,$baseline,$attempted))throw new \DomainException('REVIEW: accounting fence unavailable');
            $read=new StudentWalletHistoricalReadEvidence(static function():array{
                throw new \LogicException('Draft does not approve any receipt');
            },$plan['shared'],$receipts,$plan['idpags']);
            $coverage=AccountingReceiptOwnership::prepareCross($sif,$web,$payment,['enrollment_id'=>$id,'idpag'=>$plan['idpags'][$id]],$read);
            if(!$this->fence->held($sif,$web,$baseline)||$scope!==StudentWalletFamilyEvidence::discover($web,$id,$dni)
                ||$receipts!==StudentWalletFamilyEvidence::accountingReceiptMembers($sif,[$id],true,$payment)
                ||$plan!==StudentWalletFamilyEvidence::historicalReadPlan($web,$id,$dni,$ids,$scope))
                throw new \DomainException('REVIEW: accounting draft scope changed');
            return ['status'=>'UNSIGNED_SCOPE','coverage_sha256'=>hash('sha256',json_encode($coverage,JSON_THROW_ON_ERROR)),
                'coverage'=>$coverage];
        }finally{$this->finish($sif,$web,$attempted);}
    }

    /** Read the same locked evidence used by withdrawal transfers. No
     * destination consent/approval is inferred and no effect is committed. */
    public function walletSummary(PDO $sif,array $identity,int $id,string $dni):array
    {
        if (!in_array('FAC044_READ',$identity['roles']??[],true)
            || !CourseReceiptOwnershipJournal::actor($identity['actor_id']??null))
            throw new \DomainException('FAC044 read scope missing');
        self::strict($sif);
        $web=$this->fence->openWeb(false);
        self::strict($web);
        $discovered=StudentWalletFamilyEvidence::discover($web,$id,$dni);
        $ids=$discovered===null?[$id]:array_keys($discovered['members']);
        $gift=($discovered['owner']??null)==='REGAL';
        $history=$gift?$ids:StudentWalletFamilyEvidence::historyIds($sif,$ids);
        $activeHistory=$gift?[$id]:StudentWalletFamilyEvidence::historyIds($sif,[$id],false,true);
        $receiptMembers=$gift?[]:StudentWalletFamilyEvidence::accountingReceiptMembers($sif,$activeHistory);
        $planIds=StudentWalletFamilyEvidence::accountingPlanIds($activeHistory,$receiptMembers);
        $historicalPlan=$gift?null:StudentWalletFamilyEvidence::historicalReadPlan($web,$id,$dni,$planIds,$discovered);
        $attempted=false;
        try {
            if (!$sif->beginTransaction()||!$web->beginTransaction())
                throw new \RuntimeException('FAC044 read transaction unavailable');
            if ($gift) SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
            else StudentWalletFamilyEvidence::lockHistory($sif,$web,$ids,$history,$historicalPlan['locks']);
            if ($discovered!==StudentWalletFamilyEvidence::discover($web,$id,$dni))
                throw new \DomainException('Wallet family changed');
            // No cash amounts are asserted for a gift redemption. Its
            // independently verified entitlement is a separate read model.
            if (($discovered['owner']??null)==='REGAL') {
                $result=StudentWalletFamilyEvidence::gift($sif,$web,$discovered);
                if ($discovered!==StudentWalletFamilyEvidence::discover($web,$id,$dni))
                    throw new \DomainException('Gift association changed');
                return $result;
            }
            if ($activeHistory!==StudentWalletFamilyEvidence::historyIds($sif,[$id],true,true)
                ||$receiptMembers!==StudentWalletFamilyEvidence::accountingReceiptMembers($sif,$activeHistory,true)
                ||$historicalPlan!==StudentWalletFamilyEvidence::historicalReadPlan($web,$id,$dni,$planIds,$discovered))
                throw new \DomainException('Historical wallet family changed');
            $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,
                $historicalPlan['representatives'],$historicalPlan['families']);
            $q=$web->prepare('SELECT ID FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? FOR UPDATE');
            if (!$q->execute([$id,$dni])||count($q->fetchAll(PDO::FETCH_COLUMN))!==1)
                throw new \DomainException('Selected enrollment changed');
            if (!$this->acquire($sif,$web,$baseline,$attempted))
                throw new \DomainException('FAC044 all-channel fence unavailable');
            $cases=new PendingRefundCases($sif);
            $held=$cases->reservations($id);
            if($discovered===null){
                $native=Fac044NativeDisposition::freeBalance($sif,$web,$id,$dni,$identity['actor_id']);
                if($native!==null){
                    $decisions=$cases->walletCaseAmounts($id,$identity['actor_id'],$dni,array_sum($held));
                    if(!$this->fence->held($sif,$web,$baseline))
                        throw new \DomainException('FAC044 read fence changed');
                    return StudentWalletSummary::project($id,$native['snapshot'],$native['view'],$decisions);
                }
            }
            try {
                $config=self::withdrawalOwnerConfiguration(true);
            } catch (\LogicException $error) {
                // Missing optional independent custody is not an available
                // balance. Keep a safe consultation response, but never
                // swallow unexpected SQL, ACL or cleanup errors.
                if (get_class($error)!==\LogicException::class || !in_array($error->getMessage(),[
                    'FAC044 withdrawal owner not provisioned',
                    'FAC044 independent transfer evidence unavailable',
                    'FAC044 wallet protection unavailable',
                ],true)) throw $error;
                error_log('SIF_STUDENT_WALLET_READ_REVIEW reason=INDEPENDENT_TRANSFER_EVIDENCE');
                if (!$this->fence->held($sif,$web,$baseline))
                    throw new \DomainException('FAC044 read fence changed');
                return StudentWalletSummary::review($id,'EVIDENCE_UNRECONCILED');
            }
            // Use one live ownership path for direct and incoming lots.
            // In particular a direct family receipt can have a current
            // accounting certificate, not only a native Redsys certificate.
            $evidence=new StudentWalletHistoricalReadEvidence(
                static function(PDO $db,int $member,array $roots,?int $destination,StudentWalletHistoricalReadEvidence $read)
                    use($web,$config,$baseline):array {
                    $provider=StudentWalletFamilyEvidence::transferEvidence($web,$config['providers'],$baseline,false,$read);
                    return $provider($db,$member,$roots,$destination);
                },$historicalPlan['shared'],$receiptMembers,$historicalPlan['idpags'],$this->base);
            $snapshot=(new TransitionalEnrollmentFundSnapshot())->read($sif,$id,$evidence);
            $availability=PendingRefundCases::availabilityForLots($snapshot,$held);
            if ($availability['status']!=='CALCULATED') {
                $reason=($snapshot['owner_verified']??null)!==true?'RECEIPT_OWNERSHIP_UNVERIFIED':
                    (($snapshot['protected_cents']??null)===null?'COMMERCIAL_PROTECTION_UNVERIFIED':'LEDGER_OR_RESERVATION_UNRECONCILED');
                error_log('SIF_STUDENT_WALLET_READ_REVIEW reason='.$reason);
                return StudentWalletSummary::review($id);
            }
            $decisions=$cases->walletCaseAmounts($id,$identity['actor_id'],$dni,array_sum($held));
            if (!$this->fence->held($sif,$web,$baseline)
                ||$discovered!==StudentWalletFamilyEvidence::discover($web,$id,$dni)
                ||$activeHistory!==StudentWalletFamilyEvidence::historyIds($sif,[$id],true,true)
                ||$receiptMembers!==StudentWalletFamilyEvidence::accountingReceiptMembers($sif,$activeHistory,true)
                ||$historicalPlan!==StudentWalletFamilyEvidence::historicalReadPlan($web,$id,$dni,$planIds,$discovered))
                throw new \DomainException('FAC044 read fence changed');
            $result=StudentWalletSummary::project($id,$snapshot,$availability,$decisions);
            if ($result['status']==='CALCULATED') {
                // An unsupported commercial member must not erase the independently
                // verified wallet; the balance is optional evidence only.
                try {
                    $member=StudentWalletFamilyEvidence::lockedMember($web,$id,$baseline[$id]);
                    $due=StudentEnrollmentBalanceRead::fromWallet($id,$member,$snapshot,$availability);
                    if ($due!==null) $result['payment_balance']=$due;
                } catch (\DomainException $error) { /* commercial proof not available */ }
                if(($discovered['members'][$id]['usoc_model']??null)==='ENTITY_FINANCING'&&UsocEntityRefundOwner::selected()){
                    try{
                        $result['usoc_paid']=Fac044UsocEntityTransfer::enrollmentPaid($sif,$web,$id,$baseline[$id],$snapshot);
                    }catch(\DomainException|\Prisma\Sif\Exception\SifException $error){
                        if($error instanceof \Prisma\Sif\Exception\SifException
                            &&!in_array($error->getCode(),[409,422],true))throw $error;
                        // No combined total until the second invoice can be reconciled.
                        $result['usoc_paid']=null;
                    }
                }
                if (!$this->fence->held($sif,$web,$baseline))
                    throw new \DomainException('FAC044 read fence changed');
            }
            return $result;
        } finally { $this->finish($sif,$web,$attempted); }
    }

    /** New free-balance owner uses the existing signed fiscal custody,
     * consent provider, ledger, shared all-channel fence and PREPARE/ACK.
     * A failed response is recovered, not a second transfer. */
    /** Reassign the consumed academic REGAL right after a completed
     * academic change or independently verified historical staging. Use existing FAC044 grants, shared exclusion and the
     * configured WEB connection; never enter a cash or fiscal writer. */
    public function giftRightTransfer(PDO $sif,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'||!ManualLinkedRuntime::fenceEnabled())
            throw new \DomainException('FAC044 gift right transfer unavailable');
        [$action,$request,$origin,$target,$dni,$token]=GiftRightTransfer::command($cmd);
        $actor=$identity['actor_id']??null;
        if(!CourseReceiptOwnershipJournal::actor($actor))throw new \DomainException('FAC044 actor unavailable');
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $discovered=GiftRightTransfer::enrollments($web,$origin,$target,$dni);
        $editions=[];foreach($discovered as $r)$editions[]=implode(':',[$r['ANY'],$r['MES'],$r['CURS']]);
        $baseline=GiftRightTransfer::baseline($discovered);$ids=array_keys($baseline);
        $requestLease=StudentWalletDirectTransfer::acquireRequest($sif,$request);
        try {
            return CourseCancellationIngressFence::withEditions($sif,array_values(array_unique($editions)),
                function()use($sif,$web,$action,$request,$origin,$target,$dni,$token,$actor,$discovered,$baseline,$ids,$requestLease){
                    $attempted=false;
                    $begin=static function(PDO $db):void {
                        if(!$db->beginTransaction()||!$db->inTransaction())throw new \RuntimeException('Gift transaction start uncertain');
                    };
                    $commit=static function(PDO $db):void {
                        if(!$db->commit()||$db->inTransaction())throw new \RuntimeException('Gift commit uncertain; recover original request');
                    };
                    $read=function()use($sif,$web,$origin,$target,$dni,$request,$actor,$discovered,$ids,$requestLease):array {
                        StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
                        $rows=GiftRightTransfer::enrollments($web,$origin,$target,$dni,true);
                        if($rows!==$discovered)throw new \DomainException('Gift academic scope changed');
                        $r=$rows[$target];
                        $edition=RefundRegistrationSql::one($web,'SELECT ESTAT FROM curs WHERE `ANY`=? AND MES=? AND CURS=? LIMIT 2 FOR UPDATE',
                            [$r['ANY'],$r['MES'],$r['CURS']]);
                        if($edition===null||!isset($edition['ESTAT'])||(string)$edition['ESTAT']==='0')
                            throw new \DomainException('Gift target edition unavailable');
                        return GiftRightTransfer::inspect($sif,$web,$rows,$request,$actor,$origin,$target);
                    };
                    $held=function()use($sif,$web,$baseline,$requestLease):void {
                        StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                        if(!$this->fence->held($sif,$web,$baseline))throw new \RuntimeException('Gift shared exclusion lost');
                    };
                    try{
                        $begin($sif);$begin($web);
                        // FLOW and exact academy rows first, then the continuous
                        // existing all-channel lease. Re-read all proof under it.
                        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
                        if(GiftRightTransfer::enrollments($web,$origin,$target,$dni,true)!==$discovered
                            ||!$this->acquire($sif,$web,$baseline,$attempted))throw new \DomainException('Gift shared exclusion unavailable');
                        $view=$read();$held();$scope=$view['scope'];
                        $result=static fn(string $status)=>['ok'=>true,'status'=>$status,'request_id'=>$request,
                            'scope_hash'=>$scope['scope_hash'],'monetary_effect'=>false,'fiscal_effect'=>false];
                        if($view['existing']!==null&&$view['existing']['ack']!==null)return $result('ACKNOWLEDGED');
                        if($action==='draft_gift_right_transfer'){
                            if($view['existing']!==null)throw new \DomainException('Recover original gift request');
                            return $result('DRAFT');
                        }
                        if($action==='recover_gift_right_transfer'&&$view['existing']===null)
                            throw new \DomainException('No original gift request');
                        if($view['existing']!==null&&$action!=='recover_gift_right_transfer')
                            throw new \DomainException('Recover original gift request');
                        // Only an acknowledged WEB effect may be recovered without
                        // a currently valid approval, because there is no WEB write.
                        $config=null;$approval=null;
                        if($view['used']===$origin){
                            $config=self::withdrawalOwnerConfiguration();
                            $approval=GiftRightTransfer::readApproval($sif,$config,$view['approval_scope']);
                            $approvalHash=TransitionalCourseChangeEventBinding::digest($approval);
                            if(isset($scope['approval_hash'])&&$scope['approval_hash']!==$approvalHash)
                                throw new \DomainException('Gift original approval changed');
                            if(isset($view['approval_scope']['approval_hash'])&&$view['approval_scope']['approval_hash']!==$approvalHash)
                                throw new \DomainException('Gift stage approval changed');
                            $scope['approval_hash']=$approvalHash;
                        }
                        $review=TransitionalCourseChangeEventBinding::digest($scope);
                        if($action==='preview_gift_right_transfer')return $result('READY')+['review_token'=>$review];
                        if($action==='confirm_gift_right_transfer'&&(!is_string($token)||!hash_equals($review,$token)))
                            throw new \DomainException('Gift preview changed');
                        if($view['existing']===null){
                            if($action!=='confirm_gift_right_transfer'||$approval===null
                                ||GiftRightTransfer::readApproval($sif,$config,$view['approval_scope'])!==$approval)
                                throw new \DomainException('Gift approval missing or changed');
                            \Prisma\Sif\Repository\GiftRightTransferJournal::append($sif,$scope,'PREPARED',$scope['previous_ack']);
                            $held();$commit($sif);$held();$begin($sif);
                            $view=$read();
                            if(TransitionalCourseChangeEventBinding::digest($view['scope'])!==$review)
                                throw new \DomainException('Gift PREPARE scope changed');
                        }
                        if($view['used']===$origin){
                            if($approval===null||GiftRightTransfer::readApproval($sif,$config,$view['approval_scope'])!==$approval)
                                throw new \DomainException('Gift approval revoked');
                            $held();GiftRightTransfer::project($web,$view);
                        }
                        $held();$commit($web);$held();$begin($web);
                        $actual=$read();$held();
                        if($actual['used']!==$target||$actual['existing']===null||$actual['existing']['ack']!==null
                            ||TransitionalCourseChangeEventBinding::digest($actual['scope'])!==$review)
                            throw new \DomainException('Gift projection acknowledgement unavailable');
                        \Prisma\Sif\Repository\GiftRightTransferJournal::append($sif,$actual['scope'],'ACKNOWLEDGED',$actual['existing']['prepare']['id']);
                        $held();$commit($sif);$held();$commit($web);$held();
                        return $result('ACKNOWLEDGED');
                    } finally {$this->finish($sif,$web,$attempted);}
                });
        } finally {StudentWalletDirectTransfer::releaseRequest($sif,$requestLease);}
    }

    /** Create the exact zero-cost REGAL destination, then use the existing
     * independent right owner. The two durable boundaries can be recovered
     * with the same UUID; the approval covers the selected edition, not a
     * caller-provided destination ID. */
    public function giftCourseChange(PDO $sif,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'||!ManualLinkedRuntime::fenceEnabled())
            throw new \DomainException('FAC044 gift course change unavailable');
        $parsed=GiftRightCourseChange::command($cmd);
        [$action,$request,$origin,$dni,$edition,$token]=$parsed;$plan=$parsed[6]??null;
        $actor=$identity['actor_id']??null;
        if(!CourseReceiptOwnershipJournal::actor($actor))throw new \DomainException('FAC044 actor unavailable');
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $source=GiftRightCourseChange::source($web,$origin,$dni);
        $editions=array_values(array_unique([implode(':',[$source['ANY'],$source['MES'],$source['CURS']]),implode(':',$edition)]));
        $baseline=GiftRightTransfer::baseline([$origin=>$source]);
        $lease=StudentWalletDirectTransfer::acquireRequest($sif,$request);
        try{
            $result=CourseCancellationIngressFence::withEditions($sif,$editions,function()use($sif,$web,$identity,$action,$request,$origin,$dni,$edition,$token,$actor,$source,$baseline,$lease,$plan){
                $attempted=false;
                $begin=static function(PDO $db):void{if(!$db->beginTransaction()||!$db->inTransaction())throw new \RuntimeException('Gift stage transaction unavailable');};
                $commit=static function(PDO $db):void{if(!$db->commit()||$db->inTransaction())throw new \RuntimeException('Gift stage commit uncertain');};
                $held=function()use($sif,$web,$baseline,$lease):void{
                    StudentWalletDirectTransfer::assertRequest($sif,$lease);
                    if(!$this->fence->held($sif,$web,$baseline))throw new \RuntimeException('Gift stage exclusion lost');
                };
                try{
                    $begin($sif);$begin($web);
                    SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin]);
                    if(GiftRightCourseChange::source($web,$origin,$dni,true)!==$source||!$this->acquire($sif,$web,$baseline,$attempted))
                        throw new \DomainException('Gift source changed or busy');
                    $stage=GiftRightCourseChange::byRequest($sif,$request,true);
                    if($stage!==null&&($stage['origin']!==$origin||$stage['actor']!==$actor||$stage['edition']!==$edition))
                        throw new \DomainException('Gift stage scope changed');
                    $v2=$stage!==null?$stage['schema']==='GIFT_ACADEMIC_CHANGE_V2':$plan!==null;
                    if($source['state']==='C'){
                        if($stage===null||$action!=='recover_gift_course_change')throw new \DomainException('Recover original gift stage');
                        if(!$v2){
                            $dest=GiftRightCourseChange::destination($web,$stage,$dni);
                            $held();return ['stage'=>$stage,'destination'=>$dest];
                        }
                        $job=GiftRightAcademicRecovery::job($web,$stage);
                        if($job!==null&&$job['phase']!=='PAY_PENDING'){
                            $dest=GiftRightAcademicRecovery::completed($web,$stage,$dni,true);
                            $held();return ['stage'=>$stage,'destination'=>$dest,'moodle_pending'=>$job['phase']==='MOODLE_PENDING'];
                        }
                    }
                    $view=GiftRightCourseChange::inspect($sif,$web,$source,$edition,$request,$actor,$plan);
                    $scope=$view['scope'];$held();
                    $out=['ok'=>true,'request_id'=>$request,'scope_hash'=>$scope['scope_hash'],'monetary_effect'=>false,'fiscal_effect'=>false];
                    if($stage!==$view['stage'])throw new \DomainException('Gift stage inconsistent');
                    if($action==='draft_gift_course_change'&&$stage===null)return $out+['status'=>'DRAFT'];
                    if(($stage===null&&$action==='recover_gift_course_change')||($stage!==null&&$action!=='recover_gift_course_change'))
                        throw new \DomainException('Recover original gift stage');
                    $config=self::withdrawalOwnerConfiguration();
                    $approval=GiftRightTransfer::readApproval($sif,$config,$scope);
                    $approvalHash=TransitionalCourseChangeEventBinding::digest($approval);
                    $review=TransitionalCourseChangeEventBinding::digest($scope+['approval_hash'=>$approvalHash]);
                    if($action==='preview_gift_course_change')return $out+['status'=>'READY','review_token'=>$review];
                    if($stage===null){
                        if($action!=='confirm_gift_course_change'||!hash_equals($review,(string)$token))
                            throw new \DomainException('Gift stage review changed');
                        $allocator=$this->fence->openWeb(false);self::strict($allocator);
                        $new=GiftRightCourseChange::reserve($allocator);
                        $held();$stage=GiftRightCourseChange::prepare($sif,$scope,$new,$approvalHash);
                        $commit($sif);$held();$begin($sif);
                        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$origin]);
                        $view=GiftRightCourseChange::inspect($sif,$web,$source,$edition,$request,$actor,$plan);
                        if($view['stage']===null||TransitionalCourseChangeEventBinding::digest($view['stage'])!==TransitionalCourseChangeEventBinding::digest($stage)||$view['scope']!==$scope)throw new \DomainException('Gift stage changed after PREPARE');
                    }
                    if($stage['approval_hash']!==$approvalHash||GiftRightTransfer::readApproval($sif,$config,$scope)!==$approval)
                        throw new \DomainException('Gift stage approval revoked');
                    if($v2){
                        // Commit the native reservation even if the table is InnoDB:
                        // a subsequent MyISAM enrollment statement cannot roll it back.
                        $held();GiftRightAcademicRecovery::ensureJob($web,$stage);
                        $commit($web);$held();$begin($web);
                        if(GiftRightCourseChange::source($web,$origin,$dni,true)!==$source)
                            throw new \DomainException('Gift original source changed');
                        $recheck=GiftRightCourseChange::inspect($sif,$web,$source,$edition,$request,$actor,$plan);
                        if(TransitionalCourseChangeEventBinding::digest($recheck['scope'])!==TransitionalCourseChangeEventBinding::digest($scope))
                            throw new \DomainException('Gift reserved scope changed');
                        $held();$dest=GiftRightAcademicRecovery::publish($web,$stage,$source);
                        if(GiftRightAcademicRecovery::completed($web,$stage,$dni,true)!==$dest)
                            throw new \DomainException('Gift staged destination differs');
                        $held();$commit($web);$held();$begin($web);
                        if(GiftRightAcademicRecovery::completed($web,$stage,$dni,true)!==$dest)
                            throw new \DomainException('Gift staged destination commit uncertain');
                        $job=GiftRightAcademicRecovery::job($web,$stage);
                        return ['stage'=>$stage,'destination'=>$dest,'moodle_pending'=>$job['phase']==='MOODLE_PENDING'];
                    }
                    $held();$dest=GiftRightCourseChange::publish($web,$stage);
                    if(GiftRightCourseChange::destination($web,$stage,$dni)!==$dest)throw new \DomainException('Gift destination not verified');
                    $held();$commit($web);$held();$begin($web);
                    if(GiftRightCourseChange::destination($web,$stage,$dni)!==$dest)throw new \DomainException('Gift destination commit uncertain');
                    return ['stage'=>$stage,'destination'=>$dest];
                }finally{$this->finish($sif,$web,$attempted);}
            });
        }finally{StudentWalletDirectTransfer::releaseRequest($sif,$lease);}
        if(!isset($result['stage']))return $result;
        $stage=$result['stage'];$dest=$result['destination'];
        if(($result['moodle_pending']??false)===true)return ['ok'=>true,'status'=>'MOODLE_PENDING','request_id'=>$request,
            'scope_hash'=>$stage['scope_hash'],'stage_hash'=>TransitionalCourseChangeEventBinding::digest($stage),
            'source_user_hash'=>$stage['academic']['user_hash'],'academic_plan_hash'=>TransitionalCourseChangeEventBinding::digest($stage['academic']['plan']),
            'source_snapshot_hash'=>$stage['source_hash'],'destination'=>$dest,'monetary_effect'=>false,'fiscal_effect'=>false];
        $pair=['selected'=>['id'=>$origin,'dni'=>$dni],'counterpart'=>$dest,'request_id'=>$request];
        $events=RefundRegistrationSql::rows($sif,'SELECT RESULT FROM sif_audit_event WHERE RESOURCE_TYPE=? AND REQUEST_ID=? LIMIT 3',
            [\Prisma\Sif\Repository\GiftRightTransferJournal::RESOURCE,$request]);
        if($events===[]){
            $ready=$this->giftRightTransfer($sif,$identity,$pair+['action'=>'preview_gift_right_transfer']);
            if(($ready['status']??null)!=='READY')throw new \DomainException('Gift stage right not ready');
            $ack=$this->giftRightTransfer($sif,$identity,$pair+['action'=>'confirm_gift_right_transfer','review_token'=>$ready['review_token']]);
        }else{
            $ack=$this->giftRightTransfer($sif,$identity,$pair+['action'=>'recover_gift_right_transfer']);
        }
        if(($ack['status']??null)!=='ACKNOWLEDGED')throw new \DomainException('Gift stage right pending');
        return ['ok'=>true,'status'=>'ACKNOWLEDGED','request_id'=>$request,'scope_hash'=>$stage['scope_hash'],
            'destination'=>$dest,'monetary_effect'=>false,'fiscal_effect'=>false];
    }

    public function usocEntityInvoice(PDO $sif,array $identity,array $cmd):array
    {
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $attempted=false;
        if(Fac044UsocEntityTransfer::handles($cmd['action']??null)){
            $actor=self::economicIdentity($identity);
            $owner=new UsocEntityPendingRefund($sif,$this->base);
            if(!UsocEntityPendingRefund::available($this->base)||!$owner->canOperate($actor,true)
                ||getenv('SIF_ENV')!=='development'||getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
                ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
                ||!CourseReceiptOwnershipJournal::actor($identity['actor_id']??null))
                throw new \DomainException('USOC transfer unavailable');
            if($cmd['action']==='history_usoc_entity_transfer'){
                try{
                    if(!$sif->beginTransaction()||!$web->beginTransaction())throw new \RuntimeException('USOC read unavailable');
                    return Fac044UsocEntityTransfer::history($sif,$web,$cmd,$identity['actor_id']);
                }finally{$this->finish($sif,$web,$attempted);}
            }
            [$request,$from,$to,$dni]=Fac044UsocEntityTransfer::parse($cmd);
            $identity['effective_role']='FAC044_WRITE';
            $audit=(new PaymentAuditContextFactory())->build($this->base,$identity,[],'REALLOCATE','INTRANET','FAC044_USOC_ENTITY');
            $lease=StudentWalletDirectTransfer::acquireRequest($sif,$request);
            try{
                $ids=[$from,$to];sort($ids,SORT_NUMERIC);
                $discover=static function()use($ids,$web,$dni){
                    $scopes=[];
                    foreach($ids as $id){
                        $f=StudentWalletFamilyEvidence::discover($web,$id,$dni);
                        if(($f['owner']??null)!=='USOC'||$f['members'][$id]['usoc_model']!=='ENTITY_FINANCING')
                            throw new \DomainException('USOC financing required');
                        $scopes[$id]=$f;
                    }
                    return $scopes;
                };
                $scopes=$discover();$history=StudentWalletFamilyEvidence::historyIds($sif,$ids);
                if(!$sif->beginTransaction()||!$web->beginTransaction())throw new \RuntimeException('USOC transaction unavailable');
                StudentWalletFamilyEvidence::lockHistory($sif,$web,$ids,$history);
                if($discover()!==$scopes)throw new \DomainException('USOC scope changed');
                CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
                $receipt=Fac044UsocEntityTransfer::replay($sif,$cmd,$scopes,$identity['actor_id']);
                if($receipt!==null||$cmd['action']==='recover_usoc_entity_transfer'){
                    StudentWalletDirectTransfer::assertRequest($sif,$lease);
                    return $receipt??['ok'=>true,'status'=>'NOT_FOUND','request_id'=>$request,'origin'=>$from,'destination'=>$to];
                }
                $families=StudentWalletFamilyEvidence::transferFamilies($scopes);
                $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,$ids,$families,true);
                if(!$this->acquire($sif,$web,$baseline,$attempted))throw new \DomainException('USOC fence unavailable');
                $result=Fac044UsocEntityTransfer::run($sif,$web,$owner,$cmd,$baseline,$identity['actor_id'],$audit);
                StudentWalletDirectTransfer::assertRequest($sif,$lease);
                if(!$this->fence->held($sif,$web,$baseline))throw new \DomainException('USOC fence changed');
                if($cmd['action']==='confirm_usoc_entity_transfer'&&(!$sif->commit()||$sif->inTransaction()))
                    throw new \RuntimeException('USOC transfer uncertain');
                return $result;
            }finally{
                try{$this->finish($sif,$web,$attempted);}
                finally{StudentWalletDirectTransfer::releaseRequest($sif,$lease);}
            }
        }
        try{return Fac044UsocEntityInvoice::run($sif,$web,$this->base,$identity,$cmd);}
        finally{$this->finish($sif,$web,$attempted);}
    }

    /** One signed multi-origin command, one baseline lease, one monetary
     * commit and one WEB acknowledgement. Each person is individually
     * resolved and every child retains its existing signed receipt consent. */
    public function walletMultiOriginTransfer(PDO $sif,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1')throw new \DomainException('FAC044 multi-origin unavailable');
        [$action,$request,$selected,$origins,$amounts,$token]=StudentWalletMultiOriginTransfer::command($cmd);
        $actor=$identity['actor_id']??null;$target=$selected['id'];
        if(!CourseReceiptOwnershipJournal::actor($actor))throw new \DomainException('FAC044 actor unavailable');
        $identity['effective_role']='FAC044_WRITE';
        $audit=(new PaymentAuditContextFactory())->build($this->base,$identity,[],'REALLOCATE','INTRANET','FAC044_MULTI_ORIGIN');
        $people=$origins+[$target=>$selected['dni']];ksort($people,SORT_NUMERIC);$ids=array_keys($people);
        $discover=static function(PDO $web)use($people):array{
            $result=[];foreach($people as $id=>$dni)$result[$id]=StudentWalletFamilyEvidence::discover($web,$id,$dni);
            return $result;
        };
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $discovered=$discover($web);$families=StudentWalletFamilyEvidence::transferFamilies($discovered,$target);
        $lockIds=StudentWalletFamilyEvidence::transferLockIds($discovered,$target);$history=StudentWalletFamilyEvidence::historyIds($sif,$lockIds);
        $requests=[$request];foreach($origins as $id=>$_)$requests[]=StudentWalletMultiOriginTransfer::childRequest($request,$id);
        sort($requests,SORT_STRING);$leases=[];$attempted=false;$status=null;
        try{
            foreach($requests as $r)$leases[]=StudentWalletDirectTransfer::acquireRequest($sif,$r);
            if(!$sif->beginTransaction()||!$web->beginTransaction())throw new \RuntimeException('FAC044 multi-origin transaction unavailable');
            StudentWalletFamilyEvidence::lockHistory($sif,$web,$lockIds,$history);
            if($discover($web)!==$discovered)throw new \DomainException('Wallet family changed');
            $status=StudentWalletMultiOriginTransfer::status($sif,$request,$actor,array_keys($origins),$target);
            if($status!==null){
                $expected=[];foreach($status['projection']['rows'] as $row)if(isset($row['shared_family']))$expected[$row['enrollment_id']]=$row['shared_family'];
                ksort($expected,SORT_NUMERIC);ksort($families,SORT_NUMERIC);
                if($families!==$expected)throw new \DomainException('Original multi-origin family changed');
                if($action!=='recover_wallet_multi_origin')return ['ok'=>true,'status'=>$status['status'],'request_id'=>$request];
            }else{
                $cfg=self::withdrawalOwnerConfiguration();
                $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,$ids,$families,true);
                if(!$this->acquire($sif,$web,$baseline,$attempted))throw new \DomainException('FAC044 all-channel fence unavailable');
                if($action==='draft_wallet_multi_origin'){
                    $draft=StudentWalletMultiOriginTransfer::draft($sif,$web,$request,$actor,$amounts,$target,$baseline,$cfg);
                    if(!$this->fence->held($sif,$web,$baseline))throw new \DomainException('FAC044 fence changed');
                    return ['ok'=>true,'status'=>'UNSIGNED_REQUEST','request_id'=>$request,'draft'=>$draft];
                }
                $signed=StudentWalletMultiOriginTransfer::readApproval($sif,$web,$cfg,$request,$actor,$origins,$target);
                $guard=function()use($sif,$web,$cfg,$request,$actor,$origins,$target,$leases,$baseline,$signed):void{
                    foreach($leases as $lease)StudentWalletDirectTransfer::assertRequest($sif,$lease);
                    if(!$sif->inTransaction()||!$web->inTransaction()||!$this->fence->held($sif,$web,$baseline)
                        ||StudentWalletMultiOriginTransfer::readApproval($sif,$web,$cfg,$request,$actor,$origins,$target)!==$signed)
                        throw new \DomainException('FAC044 multi-origin authority changed');
                };
                $approval=$signed;
                if(StudentWalletMultiOriginTransfer::native($signed)){
                    $fiscalIdentity=self::economicIdentity($identity);
                    $inspect=function(?array $documents=null)use($sif,$web,$signed,$baseline,$cfg,$fiscalIdentity,$guard):array{
                        $guard();
                        return StudentWalletMultiOriginTransfer::fiscalBatch($sif,$web,$signed,$baseline,$cfg,$this->base,$fiscalIdentity,$documents);
                    };
                    $state=$inspect();
                    if($action==='recover_wallet_multi_origin'){
                        if(!$state['journal'])throw new \DomainException('Original fiscal preparation required');
                        return ['ok'=>true,'status'=>isset($state['money'])?'FISCAL_READY':'FISCAL_PENDING','request_id'=>$request];
                    }
                    if(!isset($state['money'])){
                        if($action==='preview_wallet_multi_origin')return ['ok'=>true,'status'=>'FISCAL_REVIEW','request_id'=>$request,
                            'preview'=>$state['preview'],'review_token'=>$state['review_token']];
                        if(!hash_equals($state['review_token'],$token))throw new \DomainException('Fiscal review changed');
                        StudentWalletFiscalProducer::prepareBatch($sif,$signed,$state,$audit);
                        $guard();
                        if(!$sif->commit()||$sif->inTransaction())throw new \RuntimeException('FAC044 batch PREPARE uncertain');
                        // Retain WEB and all request leases across the native owners' commits.
                        $relock=function()use($sif,$web,$lockIds,$history):void{
                            if($sif->inTransaction()||!$web->inTransaction()||!$sif->beginTransaction())
                                throw new \RuntimeException('FAC044 batch transaction unavailable');
                            StudentWalletFamilyEvidence::lockHistory($sif,$web,$lockIds,$history);
                        };
                        $check=static function()use($sif,$relock,$inspect):void{
                            $relock();
                            try{
                                $current=$inspect();
                                if(!$current['journal']||isset($current['money']))throw new \DomainException('Fiscal batch changed');
                            }finally{if($sif->inTransaction())$sif->rollBack();}
                        };
                        $documents=StudentWalletFiscalProducer::executeBatch($sif,$signed,$state,$this->base,$fiscalIdentity,$audit,$check);
                        $relock();
                        $verified=$inspect($documents);
                        StudentWalletFiscalProducer::readyBatch($sif,$signed,$verified,$documents,$audit);
                        $guard();
                        if(!$sif->commit()||$sif->inTransaction())throw new \RuntimeException('FAC044 batch READY uncertain');
                        return ['ok'=>true,'status'=>'FISCAL_READY','request_id'=>$request];
                    }
                    $approval=$state['resolved'];$fresh=$state['money'];
                    $repeat=static fn():array=>$inspect()['money'];
                }else{
                    if($action==='recover_wallet_multi_origin')throw new \DomainException('Original multi-origin transfer required');
                    $repeat=static fn():array=>StudentWalletMultiOriginTransfer::inspect($sif,$web,$signed,$baseline,$cfg);
                    $fresh=$repeat();
                }
                if(!$this->fence->held($sif,$web,$baseline))throw new \DomainException('FAC044 fence changed');
                if($action==='preview_wallet_multi_origin')return ['ok'=>true,'status'=>'READY_FOR_REVIEW','request_id'=>$request,
                    'preview'=>$fresh['preview'],'review_token'=>$fresh['review_token']];
                if(!hash_equals($fresh['review_token'],$token)
                    ||StudentWalletMultiOriginTransfer::readApproval($sif,$web,$cfg,$request,$actor,$origins,$target)!==$signed
                    ||$repeat()!==$fresh
                    ||!$this->fence->held($sif,$web,$baseline))throw new \DomainException('FAC044 multi-origin preview changed');
                foreach($leases as $lease)StudentWalletDirectTransfer::assertRequest($sif,$lease);
                StudentWalletMultiOriginTransfer::commit($sif,$approval,$fresh,$baseline,$audit);
                foreach($leases as $lease)StudentWalletDirectTransfer::assertRequest($sif,$lease);
                if(StudentWalletMultiOriginTransfer::readApproval($sif,$web,$cfg,$request,$actor,$origins,$target)!==$signed
                    ||!$this->fence->held($sif,$web,$baseline)||!$sif->inTransaction()||!$sif->commit()||$sif->inTransaction())
                    throw new \RuntimeException('FAC044 multi-origin commit uncertain; recover original request');
                return ['ok'=>true,'status'=>'PROJECTION_PENDING','request_id'=>$request];
            }
        }finally{
            try{$this->finish($sif,$web,$attempted);}
            finally{foreach(array_reverse($leases) as $lease)StudentWalletDirectTransfer::releaseRequest($sif,$lease);}
        }
        if($status['status']==='ACKNOWLEDGED')return ['ok'=>true,'status'=>'ACKNOWLEDGED','request_id'=>$request];
        [$rs,$rw]=$this->openPair($sif);$attempted=false;$scope=null;
        try{
            $result=(new TransitionalEnrollmentPaymentProjection())->recover($rs,$rw,$status['projection']['operation'],$audit,
                function(PDO $s,PDO $w,array $manifest)use(&$attempted,&$scope,$discover,$status,$request,$actor,$origins,$target):bool{
                    if($manifest!==$status['projection'])return false;
                    $families=StudentWalletFamilyEvidence::transferFamilies($discover($w),$target);$expected=[];
                    foreach($manifest['rows'] as $r)if(isset($r['shared_family']))$expected[$r['enrollment_id']]=$r['shared_family'];
                    ksort($families,SORT_NUMERIC);ksort($expected,SORT_NUMERIC);
                    if($families!==$expected||StudentWalletMultiOriginTransfer::status($s,$request,$actor,array_keys($origins),$target)!==$status)return false;
                    $scope=$manifest;return $this->acquire($s,$w,$manifest,$attempted);
                },null,fn(PDO $s,PDO $w,array $manifest):bool=>$this->fence->held($s,$w,$manifest));
            if($attempted&&($scope===null||!$this->fence->held($rs,$rw,$scope)))throw new \RuntimeException('FAC044 multi-origin recovery lease uncertain');
            return ['ok'=>true,'status'=>$result['status'],'request_id'=>$request];
        }finally{$this->finish($rs,$rw,$attempted);}
    }

    public function walletTransfer(PDO $sif,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if (getenv('SIF_ENV')!=='development'||getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'||getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            ||getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1')
            throw new \DomainException('FAC044 free transfer unavailable');
        [$action,$request,$origin,$target,$dni,$token,$amount]=StudentWalletDirectTransfer::command($cmd);
        $actor=$identity['actor_id']??null;
        if (!CourseReceiptOwnershipJournal::actor($actor)) throw new \DomainException('FAC044 actor unavailable');
        $identity['effective_role']='FAC044_WRITE';
        $audit=(new PaymentAuditContextFactory())->build($this->base,$identity,[],'REALLOCATE','INTRANET','FAC044_FREE_TRANSFER');
        if(isset($cmd['reason']))$audit['wallet_reason']=$cmd['reason'];
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $attempted=false;$status=null;$ids=[$origin,$target];sort($ids,SORT_NUMERIC);
        $discovered=[];
        foreach ($ids as $id) $discovered[$id]=StudentWalletFamilyEvidence::discover($web,$id,$dni);
        $families=StudentWalletFamilyEvidence::transferFamilies($discovered);
        $lockIds=StudentWalletFamilyEvidence::transferLockIds($discovered);
        $history=StudentWalletFamilyEvidence::historyIds($sif,$lockIds);
        $requestLease=StudentWalletDirectTransfer::acquireRequest($sif,$request);
        try {
            if (!$sif->beginTransaction()||!$web->beginTransaction()) throw new \RuntimeException('FAC044 transaction unavailable');
            StudentWalletFamilyEvidence::lockHistory($sif,$web,$lockIds,$history);
            foreach ($ids as $id)
                if (StudentWalletFamilyEvidence::discover($web,$id,$dni)!==$discovered[$id])
                    throw new \DomainException('Wallet family changed');
            $status=StudentWalletDirectTransfer::status($sif,$request,$actor,$origin,$target);
            if ($status!==null) {
                $expected=[];
                foreach ($status['projection']['rows'] as $row)
                    if (isset($row['shared_family'])) $expected[$row['enrollment_id']]=$row['shared_family'];
                if ($families!==$expected) throw new \DomainException('Original wallet family changed');
            }
            $continuation=[];
            if(isset($status['combined_usoc'])&&$cmd['direction']==='IN'){
                try{
                    $owner=new UsocEntityPendingRefund($sif,$this->base);
                    if(UsocEntityRefundOwner::selected()&&UsocEntityPendingRefund::available($this->base)
                        &&$owner->canOperate(self::economicIdentity($identity),true)){
                        $repo=new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new \Prisma\Sif\Domain\UuidGenerator());
                        $sourceCase=$repo->findByInscriptionAndIdpag($sif,$origin,$discovered[$origin]['idpag'],true);
                        $targetCase=$repo->findByInscriptionAndIdpag($sif,$target,$discovered[$target]['idpag'],true);
                        if($sourceCase&&$targetCase){
                            $stage=Fac044UsocEntityTransfer::continuation($sif,$actor,$request,$sourceCase,$targetCase,$status['combined_usoc']);
                            if($stage!==null)$continuation=['combined_usoc'=>$stage+$status['combined_usoc']];
                        }
                    }
                }catch(\DomainException|\Prisma\Sif\Exception\SifException $error){
                    // Suppress the linked operation, never block recovery of an already posted student payment.
                    if($error instanceof \Prisma\Sif\Exception\SifException&&!in_array($error->getCode(),[403,409,422],true))throw $error;
                    error_log('FAC044_USOC_CONTINUATION_REVIEW');
                }
                if(!$continuation)$continuation=['combined_review'=>true];
            }
            if ($status!==null && $action!=='recover_wallet_transfer')
                return ['ok'=>true,'status'=>$status['status'],'request_id'=>$request]+$continuation;
            if ($status===null) {
                $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,$ids,$families);
                if (!$this->acquire($sif,$web,$baseline,$attempted)) throw new \DomainException('FAC044 all-channel fence unavailable');
                $split=$cmd['usoc_funding']??null;
                if($split!==null&&(($discovered[$origin]['members'][$origin]['usoc_model']??null)!=='ENTITY_FINANCING'
                    ||($discovered[$target]['members'][$target]['usoc_model']??null)!=='ENTITY_FINANCING'))
                    throw new \DomainException('FAC044 invalid USOC pair');
                $native=$families===[]?Fac044NativeDisposition::freeBalance($sif,$web,$origin,$dni,$actor):null;
                if($native!==null){
                    if(!in_array($action,['draft_wallet_transfer','confirm_wallet_transfer'],true)||!is_int($amount)||$amount<=0)
                        throw new \DomainException('FAC044: prepara el traspàs amb l’import desitjat');
                    $targetEvidence=null;
                    if($baseline[$target]['before_cents']>0){
                        // This reads the destination's prior receipts only. Authority to
                        // debit the source still comes from the sealed retention above.
                        $providers=self::withdrawalOwnerConfiguration(true)['providers'];
                        $targetEvidence=array_key_exists('destination_consent_service',$providers)
                            ?StudentWalletFamilyEvidence::transferEvidence($web,$providers,$baseline)
                            :CourseTermsFundEvidence::commercialEvidence($web,$providers+['ownership_receipt_only'=>true]);
                    }
                    $plan=StudentWalletDirectTransfer::nativeFreePlan($sif,$web,$request,$actor,$origin,$target,$dni,$amount,$baseline,$native,$targetEvidence);
                    $fresh=$plan['fresh'];$approval=$plan['approval'];
                    $review=TransitionalCourseChangeEventBinding::digest($fresh);
                    if(!$this->fence->held($sif,$web,$baseline))throw new \DomainException('FAC044 free transfer fence changed');
                    if($action==='draft_wallet_transfer')
                        return ['ok'=>true,'status'=>'READY_FOR_REVIEW','request_id'=>$request,'preview'=>$fresh['preview'],'review_token'=>$review];
                    if(!hash_equals($review,$token))throw new \DomainException('FAC044 free transfer preview changed');
                    StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                    StudentWalletDirectTransfer::commit($sif,$approval,$fresh,$audit);
                    StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                    if(!$this->fence->held($sif,$web,$baseline)||!$sif->commit()||$sif->inTransaction())
                        throw new \RuntimeException('FAC044 free transfer commit uncertain; recover original request');
                    return ['ok'=>true,'status'=>'PROJECTION_PENDING','request_id'=>$request];
                }
                if($action==='confirm_wallet_transfer'&&$amount!==null)throw new \DomainException('FAC044 native retention changed');
                $config=self::withdrawalOwnerConfiguration();
                $evidence=StudentWalletFamilyEvidence::transferEvidence($web,$config['providers'],$baseline,true,null,$target,$request);
                if ($action==='draft_wallet_transfer') {
                    $draft=StudentWalletDirectTransfer::draft($sif,$web,$request,$actor,$origin,$target,$token,$baseline,
                        $evidence);
                    if (!$this->fence->held($sif,$web,$baseline))
                        throw new \DomainException('FAC044 free transfer fence changed');
                    return ['ok'=>true,'status'=>'UNSIGNED_REQUEST','request_id'=>$request,'draft'=>$draft];
                }
                $approval=StudentWalletDirectTransfer::readApproval($sif,$web,$config,$request,$actor,$origin,$target);
                $signedApproval=$approval;
                $nativeFirstReady=false;
                if (!in_array($approval['schema'],[StudentWalletFiscalHandoff::APPROVAL,StudentWalletFiscalProducer::APPROVAL],true))
                    $evidence=StudentWalletFamilyEvidence::transferEvidence($web,$config['providers'],$baseline);
                if ($approval['schema']!==StudentWalletFiscalProducer::APPROVAL) StudentWalletFiscalProducer::assertNoPreparation($sif,$request);
                if($split!==null&&$approval['schema']!==StudentWalletFiscalProducer::APPROVAL)
                    throw new \DomainException('FAC044 missing USOC fiscal preparation');
                if ($approval['schema']===StudentWalletFiscalProducer::APPROVAL) {
                    $scope=StudentWalletDirectTransfer::fiscalScope($sif,$web,$approval,$baseline,$evidence);
                    $fiscalIdentity=self::economicIdentity($identity);
                    $inspection=StudentWalletFiscalProducer::inspect($sif,$approval,$scope,$this->base,$fiscalIdentity);
                    $journal=$inspection['checkpoint'];
                    if (isset($journal['FAC044_FISCAL_READY'])) {
                        if ($action==='recover_wallet_transfer')
                            return ['ok'=>true,'status'=>'FISCAL_READY','request_id'=>$request];
                        $approval=StudentWalletFiscalProducer::resolved($approval,$scope,$journal['FAC044_FISCAL_READY']['body']);
                        $nativeFirstReady=isset($scope['terms']['first_usoc_student']);
                    } else {
                        if($split!==null)throw new \DomainException('FAC044 USOC split requires fiscal readiness');
                        if ($action==='recover_wallet_transfer') {
                            if (!isset($journal['FAC044_FISCAL_PREPARED'])) throw new \DomainException('Original fiscal preparation required');
                            return ['ok'=>true,'status'=>'FISCAL_PENDING','request_id'=>$request];
                        }
                        if (!$this->fence->held($sif,$web,$baseline)) throw new \DomainException('FAC044 fiscal fence changed');
                        if ($action==='preview_wallet_transfer')
                            return ['ok'=>true,'status'=>'FISCAL_REVIEW','request_id'=>$request,'preview'=>$inspection['preview'],'review_token'=>$inspection['review_token']];
                        if (!hash_equals($inspection['review_token'],$token)
                            ||StudentWalletDirectTransfer::readApproval($sif,$web,$config,$request,$actor,$origin,$target)!==$signedApproval)
                            throw new \DomainException('FAC044 fiscal preview changed');
                        StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                        StudentWalletFiscalProducer::prepare($sif,$signedApproval,$inspection,$audit);
                        if (!$this->fence->held($sif,$web,$baseline)||!$sif->commit()||$sif->inTransaction())
                            throw new \RuntimeException('FAC044 fiscal PREPARE uncertain');
                        // Every native owner requires its own transaction;
                        // WEB stays locked and the named lease remains held.
                        $check=function()use($sif,$web,$signedApproval,$baseline,$evidence,$identity,$config,$request,$actor,$origin,$target,$requestLease,$lockIds,$history):void{
                            if ($sif->inTransaction()||!$web->inTransaction()||!$sif->beginTransaction())
                                throw new \RuntimeException('FAC044 native fiscal check unavailable');
                            try{
                                StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                                StudentWalletFamilyEvidence::lockHistory($sif,$web,$lockIds,$history);
                                if (!$this->fence->held($sif,$web,$baseline)
                                    ||StudentWalletDirectTransfer::readApproval($sif,$web,$config,$request,$actor,$origin,$target)!==$signedApproval)
                                    throw new \DomainException('FAC044 native fiscal authority changed');
                                $scope=StudentWalletDirectTransfer::fiscalScope($sif,$web,$signedApproval,$baseline,$evidence);
                                $current=StudentWalletFiscalProducer::inspect($sif,$signedApproval,$scope,$this->base,self::economicIdentity($identity));
                                if (!isset($current['checkpoint']['FAC044_FISCAL_PREPARED'])||isset($current['checkpoint']['FAC044_FISCAL_READY']))
                                    throw new \DomainException('FAC044 fiscal checkpoint changed');
                            } finally {if ($sif->inTransaction()) $sif->rollBack();}
                        };
                        $documents=StudentWalletFiscalProducer::execute($sif,$signedApproval,$this->base,$fiscalIdentity,$audit,$check,isset($scope['terms']['first_usoc_student']));
                        $check();
                        if (!$sif->beginTransaction()) throw new \RuntimeException('FAC044 fiscal READY unavailable');
                        $scope=StudentWalletDirectTransfer::fiscalScope($sif,$web,$signedApproval,$baseline,$evidence);
                        StudentWalletFiscalProducer::ready($sif,$signedApproval,$scope,$documents,$audit);
                        if (!$this->fence->held($sif,$web,$baseline)
                            ||StudentWalletDirectTransfer::readApproval($sif,$web,$config,$request,$actor,$origin,$target)!==$signedApproval
                            ||!$sif->commit()||$sif->inTransaction())
                            throw new \RuntimeException('FAC044 fiscal READY uncertain');
                        return ['ok'=>true,'status'=>'FISCAL_READY','request_id'=>$request];
                    }
                }
                if ($action==='recover_wallet_transfer') throw new \DomainException('Original free transfer required');
                $fresh=StudentWalletDirectTransfer::freshPlan($sif,$web,$approval,$baseline,
                    $evidence,null,[],$nativeFirstReady);
                $review=TransitionalCourseChangeEventBinding::digest($fresh);
                $extra=[];
                if($cmd['direction']==='IN'&&isset($fresh['scope']['terms']['first_usoc_student'])
                    &&($discovered[$origin]['members'][$origin]['usoc_model']??null)==='ENTITY_FINANCING'
                    &&UsocEntityPendingRefund::available($this->base)&&UsocEntityRefundOwner::selected()
                    &&($action==='preview_wallet_transfer'||!hash_equals($review,$token))){
                    $owner=new UsocEntityPendingRefund($sif,$this->base);
                    if($owner->canOperate(self::economicIdentity($identity),true)){
                        try{
                            [$choices,$offer]=Fac044UsocEntityTransfer::combinedOffer($sif,$owner,$request,$actor,$origin,$target,$baseline,$fresh,$review,$split);
                            if($action==='preview_wallet_transfer'){
                                if($choices)$extra['usoc_choices']=$choices;
                                if($offer!==null)$extra['combined_usoc']=$offer;
                            }elseif($offer!==null&&hash_equals($offer['token'],$token)){
                                $review=$offer['token'];
                                unset($offer['token']);
                                $audit['combined_usoc']=$offer;
                            }
                        }catch(\DomainException|\Prisma\Sif\Exception\SifException $error){
                            // Optional combined review. An expired combined token never falls back to direct.
                            if($action!=='preview_wallet_transfer'||($error instanceof \Prisma\Sif\Exception\SifException
                                &&!in_array($error->getCode(),[409,422],true)))throw $error;
                        }
                    }
                }
                if($split!==null&&!isset($extra['combined_usoc'])&&!isset($audit['combined_usoc']))
                    throw new \DomainException('FAC044 USOC split changed');
                if (!$this->fence->held($sif,$web,$baseline)) throw new \DomainException('FAC044 free transfer fence changed');
                if ($action==='preview_wallet_transfer')
                    return $extra+['ok'=>true,'status'=>'READY_FOR_REVIEW','request_id'=>$request,'preview'=>$fresh['preview'],'review_token'=>$review];
                if (!hash_equals($review,$token)||StudentWalletDirectTransfer::readApproval($sif,$web,$config,$request,$actor,$origin,$target)!==$signedApproval)
                    throw new \DomainException('FAC044 free transfer preview changed');
                if (StudentWalletDirectTransfer::freshPlan($sif,$web,$approval,$baseline,
                    $evidence,null,[],$nativeFirstReady)!==$fresh
                    ||!$this->fence->held($sif,$web,$baseline))
                    throw new \DomainException('FAC044 free transfer evidence changed');
                StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                StudentWalletDirectTransfer::commit($sif,$approval,$fresh,$audit);
                StudentWalletDirectTransfer::assertRequest($sif,$requestLease);
                if (StudentWalletDirectTransfer::readApproval($sif,$web,$config,$request,$actor,$origin,$target)!==$signedApproval)
                    throw new \DomainException('FAC044 free transfer approval revoked');
                if (!$this->fence->held($sif,$web,$baseline)||!$sif->inTransaction()||!$sif->commit()||$sif->inTransaction())
                    throw new \RuntimeException('FAC044 free transfer commit uncertain; recover original request');
                return ['ok'=>true,'status'=>'PROJECTION_PENDING','request_id'=>$request];
            }
        } finally {
            $this->finish($sif,$web,$attempted);
            StudentWalletDirectTransfer::releaseRequest($sif,$requestLease);
        }
        if ($status['status']==='ACKNOWLEDGED') return ['ok'=>true,'status'=>'ACKNOWLEDGED','request_id'=>$request]+$continuation;
        [$recoverySif,$recoveryWeb]=$this->openPair($sif);
        $attempted=false;$scope=null;
        try {
            $result=(new TransitionalEnrollmentPaymentProjection())->recover($recoverySif,$recoveryWeb,$status['projection']['operation'],$audit,
                function(PDO $s,PDO $w,array $manifest)use(&$attempted,&$scope,$ids,$dni,$status,$request,$actor,$origin,$target):bool {
                    if ($manifest!==$status['projection']) return false;
                    $current=[];
                    foreach ($ids as $id) $current[$id]=StudentWalletFamilyEvidence::discover($w,$id,$dni);
                    $expected=[];
                    foreach ($manifest['rows'] as $row)
                        if (isset($row['shared_family'])) $expected[$row['enrollment_id']]=$row['shared_family'];
                    if (StudentWalletFamilyEvidence::transferFamilies($current)!==$expected) return false;
                    $original=StudentWalletDirectTransfer::status($s,$request,$actor,$origin,$target);
                    if ($original!==$status) return false;
                    $scope=$manifest;
                    return $this->acquire($s,$w,$manifest,$attempted);
                },null,fn(PDO $s,PDO $w,array $manifest):bool=>$this->fence->held($s,$w,$manifest));
            if ($attempted&&($scope===null||!$this->fence->held($recoverySif,$recoveryWeb,$scope)))
                throw new \RuntimeException('FAC044 free transfer recovery lease uncertain');
            return ['ok'=>true,'status'=>$result['status'],'request_id'=>$request]+$continuation;
        } finally { $this->finish($recoverySif,$recoveryWeb,$attempted); }
    }

    /** Existing shared fence and ledger/projector, no second economic writer.
     * The private owner config must provision current receipt and consent
     * readers plus an independent fiscal signing key and read-only custody. */
    public function withdrawalTransfer(PDO $sif,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1')
            throw new \DomainException('FAC044 withdrawal transfer unavailable');
        [$preview,$case,$version,$origin,$destination,$name,$digest,$selection]=self::withdrawalTransferCommand($cmd);
        $actor=$identity['actor_id']??null;
        if (!CourseReceiptOwnershipJournal::actor($actor)) throw new \DomainException('FAC044 actor unavailable');
        // Legacy specialist approval is resolved only if the locked case
        // is not an ordinary direct receipt. No custody file for native cases.
        $config=null;
        $legacy=static function()use(&$config):array{return $config??=self::withdrawalOwnerConfiguration();};
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $attempted=false;
        try {
            if (!$sif->beginTransaction()||!$web->beginTransaction()) throw new \RuntimeException('FAC044 transaction unavailable');
            $ids=[$origin,$destination];sort($ids,SORT_NUMERIC);
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$ids);
            $baseline=(new TransitionalEnrollmentPaymentProjection())->capturePreEffectBaseline($sif,$web,$ids);
            if (!$this->acquire($sif,$web,$baseline,$attempted)) throw new \DomainException('FAC044 all-channel fence unavailable');
            // Deterministic UUID binds the same case version even across requests.
            $h=hash('sha256','FAC044|DIRECT|'.$case.'|'.$version);
            $operation=substr($h,0,8).'-'.substr($h,8,4).'-5'.substr($h,13,3).'-a'.substr($h,17,3).'-'.substr($h,20,12);
            $context=['uuid_operation'=>$operation,'source_idpag'=>$baseline[$origin]['idpag'],
                'destination_idpag'=>$baseline[$destination]['idpag']];
            $identity['effective_role']='FAC044_WRITE';
            $audit=(new PaymentAuditContextFactory())->build($this->base,$identity,[],'REALLOCATE','INTRANET','FAC044_RESERVED_TRANSFER');
            $writer=new EnrollmentFundTransferService(new \Prisma\Sif\Database\TransactionRunner($sif),
                new \Prisma\Sif\Repository\EnrollmentFundMovementRepository(new \Prisma\Sif\Domain\UuidGenerator()),
                new EnrollmentFundTransferPayloadBuilder());
            $result=(new PendingRefundCases($sif))->transferReservedWithdrawal($web,$case,$origin,$version,$actor,$name,
                $destination,$context,static function(PDO $s,int $id,array $roots,?int $dest=null)use($web,$legacy):array {
                    $config=$legacy();return CourseTermsFundEvidence::commercialEvidence($web,$config['providers'])($s,$id,$roots,$dest);
                },$this->fence,
                static function(PDO $s,PDO $w,array $scope)use($legacy,$digest):array {
                    $config=$legacy();$approval=ReservedWithdrawalApproval::read($s,$w,$scope,$config['approval_directory'],$config['approval_public_key']);
                    if ($digest!==null && $digest!==ReservedWithdrawalApproval::token($scope,$approval))
                        throw new \DomainException('FAC044 preview changed');
                    return $approval;
                },$writer,$audit,$preview,$selection,$digest);
            if ($preview) return ['ok'=>true]+$result; // finally rolls back the read-only preview.
            if (!$sif->inTransaction()||!$sif->commit()||$sif->inTransaction())
                throw new \RuntimeException('FAC044 transfer commit uncertain; recover original case');
            return ['ok'=>true,'status'=>'PROJECTION_PENDING','case_id'=>$case,'version'=>$result['version']];
        } finally { $this->finish($sif,$web,$attempted); }
    }

    /** Called after HMAC, route and economic-role verification. The existing
     * canonical bridge validates the case ACL and exact UC028 approval. */
    public function registration(PDO $sif,array $config,array $identity,array $cmd): array
    {
        $identity=self::economicIdentity($identity);
        self::strict($sif);
        $web=$this->fence->openWeb(false);
        self::strict($web);
        PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;$freshAttempted=false;$freshScope=null;$fresh=null;$closed=false;
        $acquire=function(PDO $s,PDO $w,array $scope) use(&$attempted):bool {
            return $this->acquire($s,$w,$scope,$attempted);
        };
        $held=fn(PDO $s,PDO $w,array $scope):bool=>$this->fence->held($s,$w,$scope)===true;
        $finish=function(PDO $s,PDO $w) use($sif,$web,&$attempted,&$closed):bool {
            if ($s!==$sif || $w!==$web || $s->inTransaction()) {
                throw new \RuntimeException('Original FAC044 scope not committed');
            }
            $closed=true;
            return $this->finish($s,$w,$attempted);
        };
        try {
            if (!$web->beginTransaction() || !$web->inTransaction()) {
                throw new \RuntimeException('FAC044 baseline transaction unavailable');
            }
            if (($cmd['action']??null)==='preview_registration') {
                return PendingRefundRegistration::handleWithFencedBaseline($sif,$web,$config,$identity,$cmd,$acquire,$held);
            }
            try {
                $result=PendingRefundRegistration::confirmAndRecover($sif,$web,$config,$identity,$cmd,$acquire,$held,$finish,
                function() use($sif,&$fresh):array {
                    return $fresh=$this->openPair($sif);
                },
                function(PDO $s,PDO $w,array $manifest) use(&$freshAttempted,&$freshScope):bool {
                    $freshScope=$manifest;
                    return $this->acquire($s,$w,$manifest,$freshAttempted);
                },$held);
                if ($freshAttempted && ($freshScope===null || $fresh===null
                    || !$this->fence->held($fresh[0],$fresh[1],$freshScope))) {
                    throw new \RuntimeException('FAC044 recovery lease lost after ACK');
                }
                return $result;
            } catch (\Throwable $e) {
                // A CONFIRM may have committed UC028 or PREPARE already.
                throw new \RuntimeException('FAC044 confirmation requires original-return review',0,$e);
            }
        } finally {
            try {
                if (!$closed) $this->finish($sif,$web,$attempted);
            } finally {
                if ($fresh!==null) $this->finish($fresh[0],$fresh[1],$freshAttempted);
            }
        }
    }

    /** Operational queue of independently published claims. The scan does
     * not create a case or hold funds. Only IDs that have passed the exact
     * same signed intake and original-case ACL are returned to this editor.
     * An already incorporated receipt is shown as a review of its original
     * case; invalid/withdrawn/foreign entries never disclose their ID. */
    public static function listDirectRequests(PDO $sif,array $identity,string $after='',?array $selected=null):array
    {
        self::assertRouteGrant($identity);
        self::strict($sif);
        $ids=PendingRefundApprovedIntake::publishedIds(dirname(__DIR__,2).'/private/fac044-intake',$after);
        return self::directRequestPage($ids,static fn(string $id):array=>self::previewDirectRequest($sif,$identity,$id,$selected));
    }

    /** Shared page builder; the verifier must perform the live intake/ACL
     * re-read. The continuation is only the last VISIBLE request, never a
     * filename that failed ACL. No cursor may authorize a mutation. */
    public static function directRequestPage(array $ids,\Closure $verify):array
    {
        $requests=[];$more=false;
        foreach ($ids as $id) {
            try {
                $result=$verify($id);
            } catch (\DomainException|\JsonException) {
                continue;
            }
            if (($result['status']??null)==='REVIEW_EXISTING') {
                $row=['request_id'=>$id,'status'=>'REVIEW_EXISTING','case_id'=>$result['case_id']];
            } elseif (($result['status']??null)==='READY_FOR_REVIEW') {
                $row=['request_id'=>$id,'status'=>'READY_FOR_REVIEW','preview'=>$result['preview']];
            } else {
                throw new \RuntimeException('FAC044 queue verification incomplete');
            }
            if (count($requests)===20) {$more=true;break;}
            $requests[]=$row;
        }
        $out=['ok'=>true,'requests'=>$requests];
        if ($more) $out['next_cursor']=$requests[count($requests)-1]['request_id'];
        return $out;
    }

    /** Existing-case review can proceed without a WEB writer/fence because
     * it has no financial effect. Keep the approved source lease and the
     * FLOW/ACL locks through lookup. New reservations still need the owner. */
    public static function reviewDirectRequest(PDO $sif,array $identity,string $id,?array $selected=null):?array
    {
        return self::inspectDirectRequest($sif,$identity,$id,false,$selected);
    }

    /** Preview the independently attested facts for the current authorized
     * operator, or the original already-visible case. Not a monetary approval. */
    public static function previewDirectRequest(PDO $sif,array $identity,string $id,?array $selected=null):array
    {
        return self::inspectDirectRequest($sif,$identity,$id,true,$selected)
            ?? throw new \LogicException('FAC044 preview unavailable');
    }

    public static function directSelection(mixed $selected):array
    {
        if (!is_array($selected)||count($selected)!==2||!is_int($selected['id']??null)
            ||$selected['id']<1||$selected['id']>2147483647||!is_string($selected['dni']??null)
            ||trim($selected['dni'])===''||strlen($selected['dni'])>150)
            throw new \DomainException('Invalid selected intake');
        return $selected;
    }

    private static function assertDirectSelection(array $request,?array $selected):void
    {
        if ($selected!==null && (($request['enrollment_id']??null)!==$selected['id']
            ||($request['display']['dni']??null)!==$selected['dni']))
            throw new \DomainException('Request outside selected enrollment');
    }

    private static function inspectDirectRequest(PDO $sif,array $identity,string $id,bool $preview,?array $selected):?array
    {
        $identity=self::economicIdentity($identity);
        self::strict($sif);
        return PendingRefundApprovedIntake::withCurrent($id,$identity['actor_id'],
            static function(PendingRefundApprovedIntake $intake,\Closure $checkpoint)use($sif,$identity,$preview,$selected):?array {
                if (!$sif->beginTransaction() || !$sif->inTransaction())
                    throw new \RuntimeException('FAC044 review transaction unavailable');
                try {
                    CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
                    $request=$intake->request();
                    self::assertDirectSelection($request,$selected);
                    $case=(new PendingRefundCases($sif))->existingDirectReceiptCase($request,$identity['actor_id']);
                    if ($case!==null) {
                        $result=['ok'=>true,'status'=>'REVIEW_EXISTING','case_id'=>$case];
                    } elseif ($preview) {
                        $display=$request['display'];
                        foreach (['student','course'] as $field) {
                            if (!is_string($display[$field]??null) || trim($display[$field])===''
                                || mb_strlen($display[$field])>1000) throw new \DomainException('FAC044 preview incomplete');
                        }
                        $result=['ok'=>true,'status'=>'READY_FOR_REVIEW','preview'=>[
                            'kind'=>$request['kind'],'cents'=>$request['requested_cents'],
                            'student'=>$display['student'],'course'=>$display['course'],
                            'payment'=>$request['uuid_payment']],
                            'review_token'=>$intake->reviewToken($identity['actor_id'])];
                    } else $result=null;
                    $checkpoint();
                    CourseReceiptOwnershipJournal::assertEvidenceSifConnection($sif);
                    return $result;
                } finally {
                    if (!$sif->inTransaction() || !$sif->rollBack() || $sif->inTransaction())
                        throw new \RuntimeException('FAC044 review cleanup uncertain');
                }
            });
    }

    /** Incorporate an already-approved direct request. The browser only
     * supplies its opaque ID. No new economic approval or money movement. */
    /** Intranet's current route editor is the commercial source. A preview
     * is not a reservation; confirmation rebuilds it under the same locks. */
    public function operatorRequest(PDO $sif,array $identity,array $cmd):array
    {
        $identity=self::economicIdentity($identity);
        $actor=$identity['actor_id']??null;
        $create=($cmd['action']??null)==='create_operator_request';
        $keys=['action','name','enrollment_id','payment','kind','duplicate_of','cents','reason'];
        // Existing FAC044 callers omit intent and retain the original pending-decision flow.
        if(array_key_exists('intent',$cmd)){
            if(!in_array($cmd['intent'],['RETURN_REQUESTED','DECIDE_LATER'],true))
                throw new \DomainException('Invalid FAC044 operator intent');
            $keys[]='intent';
        }
        if($create)$keys[]='review_token';
        if(count($cmd)!==count($keys)||array_diff($keys,array_keys($cmd))!==[]
            ||!in_array($cmd['action']??null,['preview_operator_request','create_operator_request'],true)
            ||!is_string($actor)||trim($actor)===''||in_array('PAYMENT_CHANNEL',$identity['roles'],true)
            ||!is_int($cmd['enrollment_id'])||$cmd['enrollment_id']<1||$cmd['enrollment_id']>2147483647
            ||!is_int($cmd['cents'])||$cmd['cents']<1||$cmd['cents']>2147483647
            ||!is_string($cmd['reason'])||trim($cmd['reason'])===''||mb_strlen($cmd['reason'])>500
            ||!is_string($cmd['name'])||trim($cmd['name'])===''||mb_strlen($cmd['name'])>200
            ||!in_array($cmd['kind'],['EXCESS','DUPLICATE','PRICE_REDUCTION'],true)
            ||($cmd['kind']!=='DUPLICATE'&&$cmd['duplicate_of']!==null)
            ||($create&&!CourseReceiptOwnershipJournal::sha($cmd['review_token'])))
            throw new \DomainException('Invalid FAC044 operator action');
        $intra=ConnectionFactory::makeLegacyIntranet($this->base);
        $authority=new EnrollmentCancellationRouteAuthority($intra);
        $grants=$authority->refundGrants($actor);
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;
        try {
            if(!$web->beginTransaction()||!$sif->beginTransaction())throw new \RuntimeException('FAC044 transaction unavailable');
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            $id=$cmd['enrollment_id'];
            SensitiveDiscountPaymentFence::lockAndAssertIds($sif,[$id]);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$id]);
            $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
            $scope=[$id=>['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']]];
            if(!$this->acquire($sif,$web,$scope,$attempted))throw new \DomainException('FAC044_OPERATOR_FENCE_UNAVAILABLE');
            $cmd['payment']=self::operatorPayment($sif,$cmd['payment']);
            if($cmd['kind']==='DUPLICATE')$cmd['duplicate_of']=self::operatorPayment($sif,$cmd['duplicate_of']);
            $cases=new PendingRefundCases($sif);
            $prior=$cases->operatorReceiptCase($id,$cmd['payment'],$actor);
            if($prior!==null)return ['ok'=>true,'status'=>'REVIEW_EXISTING','case_id'=>$prior];
            $plan=PendingRefundIntakePreparation::operatorPlan($sif,$web,$cmd,$actor,$cmd['name'],$grants);
            $token=hash('sha256',json_encode([$plan,$actor],JSON_THROW_ON_ERROR));
            if(!$create)return ['ok'=>true,'status'=>'READY_FOR_REVIEW','review_token'=>$token,
                'display'=>$plan['approval']['display'],'cents'=>$plan['approval']['requested_cents']];
            if(!hash_equals($token,$cmd['review_token']))throw new \DomainException('FAC044_OPERATOR_PREVIEW_CHANGED');
            $case=$cases->reserveApprovedDirectRequest($web,$id,$cmd['payment'],$actor,$cmd['name'],
                static fn():array=>$plan['approval'],
                static fn(PDO $s,PDO $w,array $actual):array=>$actual===$plan['source']?$plan['protection']:[],
                static fn():bool=>false,null,$plan['scope']);
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
            if($authority->refundGrants($actor)!==$grants||!$this->fence->held($sif,$web,$scope)
                ||!$sif->inTransaction()||!$web->inTransaction())throw new \RuntimeException('FAC044 authority or lease changed');
            if(!$sif->commit()||$sif->inTransaction())throw new \RuntimeException('FAC044 commit uncertain');
            if(!$web->inTransaction()||!$this->fence->held($sif,$web,$scope))
                throw new \RuntimeException('FAC044 committed; review original receipt');
            return ['ok'=>true,'status'=>'INCORPORATED','case_id'=>$case];
        }finally{$this->finish($sif,$web,$attempted);}
    }

    private static function operatorPayment(PDO $db,mixed $reference):string
    {
        if(!is_string($reference)||trim($reference)!==$reference||$reference===''||strlen($reference)>128
            ||preg_match('/[\\x00-\\x1f\\x7f]/',$reference))throw new \DomainException('Invalid receipt reference');
        $q=$db->prepare("SELECT UUID_PAYMENT FROM payment_transaction WHERE TIPUS_MOVIMENT='CHARGE'
            AND ESTAT='CONFIRMED' AND (BINARY UUID_PAYMENT=BINARY ? OR BINARY DS_ORDER=BINARY ?
                OR BINARY REFERENCIA_BANCARIA=BINARY ?) LIMIT 2 FOR UPDATE");
        $q->execute([$reference,$reference,$reference]);$rows=$q->fetchAll(PDO::FETCH_COLUMN);
        if(count($rows)!==1||!CourseReceiptOwnershipJournal::uuid($rows[0]))
            throw new \DomainException('FAC044_OPERATOR_RECEIPT_NOT_FOUND');
        return $rows[0];
    }

    public function directRequest(PDO $sif,array $identity,string $name,string $id,string $reviewToken,?array $selected=null):array
    {
        $identity=self::economicIdentity($identity);
        $actor=$identity['actor_id']??'';
        self::strict($sif);
        return PendingRefundApprovedIntake::withCurrent($id,$actor,function(PendingRefundApprovedIntake $intake,
            \Closure $checkpoint) use($sif,$actor,$name,$reviewToken,$selected):array {
            // Revalidate the exact preview under the same publisher lease
            // before a new reservation. Renewed evidence requires review.
            $intake->assertReviewed($actor,$reviewToken);
            $a=$intake->request();
            self::assertDirectSelection($a,$selected);
            $web=$this->fence->openWeb(false);
            self::strict($web);
            $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
            $attempted=false;$scope=null;
            try {
                if (!$web->beginTransaction() || !$sif->beginTransaction()
                    || !$web->inTransaction() || !$sif->inTransaction()) {
                    throw new \RuntimeException('FAC044 intake transaction unavailable');
                }
                CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
                $cases=new PendingRefundCases($sif);
                // Between the preliminary review and this transaction,
                // another authorized editor may have created the case. Recheck
                // under FLOW here and hold it through reservation/commit.
                $prior=$cases->existingDirectReceiptCase($a,$actor);
                $checkpoint();
                if ($prior!==null) {
                    PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                    return ['ok'=>true,'status'=>'REVIEW_EXISTING','case_id'=>$prior];
                }
                $caseId=$cases->reserveApprovedDirectRequest($web,$a['enrollment_id'],$a['uuid_payment'],
                    $actor,$name,function(PDO $s, PDO $w,int $enrollment,string $payment,string $operator)
                        use($intake,$checkpoint,&$scope,&$attempted,$sif,$web,$selected):array {
                        if ($s!==$sif || $w!==$web || $operator!==$intake->request()['actor_id']
                            || $enrollment!==$intake->request()['enrollment_id'] || $payment!==$intake->request()['uuid_payment'])
                            throw new \LogicException('FAC044 intake scope changed');
                        $checkpoint();
                        // The canonical receiver already owns FLOW.
                        $row=TransitionalEnrollmentCommercialEvidence::lockedIndividual($w,$enrollment);
                        $intake->assertSource($row);
                        if ($selected!==null) {
                            $q=$w->prepare('SELECT ID FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ? FOR UPDATE');
                            if (!$q->execute([$enrollment,$selected['dni']])||count($q->fetchAll(PDO::FETCH_COLUMN))!==1)
                                throw new \DomainException('Selected enrollment changed');
                        }
                        $scope=[$enrollment=>['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']]];
                        if (!$this->acquire($s,$w,$scope,$attempted)) throw new \DomainException('FAC044 all-channel fence unavailable');
                        return $intake->request();
                    },$intake->protection(...),$intake->receipt(...),$intake);
                $checkpoint();
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                if ($scope===null || !$sif->inTransaction() || !$web->inTransaction()
                    || !$this->fence->held($sif,$web,$scope)) throw new \RuntimeException('FAC044 intake lease lost');
                if (!$sif->commit() || $sif->inTransaction()) throw new \RuntimeException('FAC044 intake commit uncertain');
                try {
                    $checkpoint();
                    PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                } catch (\Throwable $e) {
                    throw new \RuntimeException('FAC044 intake committed; review original request',0,$e);
                }
                if (!$web->inTransaction() || !$this->fence->held($sif,$web,$scope))
                    throw new \RuntimeException('FAC044 intake lease lost after commit');
                return ['ok'=>true,'status'=>'INCORPORATED','case_id'=>$caseId];
            } finally {
                $this->finish($sif,$web,$attempted);
            }
        });
    }

    /** Private owner-to-owner CUR010 reconciliation, no academic execution.
     * The same provisioned all-channel fence and FAC044 ACL own the commit. */
    public function reconcileCourseCancellationChild(PDO $sif,array $identity,array $cmd,?array $refundConfig=null):array
    {
        $identity=self::economicIdentity($identity);
        $actor=$identity['actor_id']??null;
        $event=$cmd['event_id']??null;$edition=$cmd['edition']??null;$enrollment=$cmd['enrollment_id']??null;
        if (getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || !$this->fence instanceof PendingRefundCourseCancellationHandoffProvider
            || count($cmd)!==5 || ($cmd['action']??null)!=='reconcile_course_cancellation_child'
            || !CourseReceiptOwnershipJournal::uuid($event)|| !is_string($edition)
            || !preg_match('/^20[0-9]{2}:(0[1-9]|1[0-2]):[A-Za-z0-9_-]{1,50}$/D',$edition)
            || !is_int($enrollment)||$enrollment<1 || $enrollment>2147483647
            || !is_string($actor)||trim($actor)==='' || !is_string($cmd['name']??null)
            || trim($cmd['name'])==='' || mb_strlen($cmd['name'])>200)
            throw new \DomainException('CUR010 shared handoff unavailable');
        self::strict($sif);$web=$this->fence->openWeb(false);self::strict($web);
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;
        try {
            if (!$web->beginTransaction() || !$sif->beginTransaction()) throw new \RuntimeException('CUR010 transaction unavailable');
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,[$enrollment]);
            $source=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment,true);
            $scope=[$enrollment=>['idpag'=>$source['idpag'],'before_cents'=>$source['payment_cents']]];
            if (!$this->acquire($sif,$web,$scope,$attempted)) throw new \DomainException('CUR010 shared fence unavailable');
            $producer=new CourseCancellationPendingDecision($sif);
            $repository=new \Prisma\Sif\Repository\EditionCancellationManifestRepository();
            $child=$repository->child($sif,$event,$edition,$enrollment,$actor);
            $receipt=$repository->childAck($sif,$child);
            $reused=$receipt!==null;
            if ($receipt===null) {
                $case=$producer->executeCommittedChild(
                    $web,$event,$edition,$enrollment,$actor,$cmd['name'],
                    fn(PDO $s,PDO $w,string $e,string $edition,int $id):array=>
                        $this->fence->readCommittedCourseCancellation($s,$w,$e,$edition,$id,$actor),
                    fn(PDO $s,PDO $w,array $row):array=>$this->fence->courseCancellationProtection($s,$w,$row,$event,$actor),
                    fn(PDO $s,PDO $w,array $proof):bool=>$this->fence->courseCancellationReceiptApproval($s,$w,$proof,$event,$actor),
                    fn(PDO $s,PDO $w,array $locked):bool=>$locked===$scope && $this->fence->held($s,$w,$locked),
                    $refundConfig);
                $receipt=$repository->childAck($sif,$child);
            } else {
                // Recovery is lookup only: an ACK is a historical receipt of
                // the original reconciliation, not current available funds.
                // No replay of a reserve/reuse mutation after uncertainty.
                $case=$receipt['proof']['case_id']??null;
            }
            $committed=$producer->readCommittedChild($event,$edition,$enrollment,$actor);
            if ($receipt===null || ($receipt['proof']['case_id']??null)!==$case
                || ($receipt['proof']['baixa_decision_hash']??null)!==$committed['baixa_decision_hash']
                || ($receipt['proof']['uuid_academic_event']??null)!==$committed['uuid_academic_event'])
                throw new \DomainException('CUR010 canonical receipt differs');
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
            if (!$this->fence->held($sif,$web,$scope)) throw new \RuntimeException('CUR010 lease lost before commit');
            if (!$sif->commit() || $sif->inTransaction()) throw new \RuntimeException('CUR010 commit uncertain; recover original');
            if (!$web->inTransaction() || !$this->fence->held($sif,$web,$scope))
                throw new \RuntimeException('CUR010 lease lost after commit; recover original');
            if ($repository->childAck($sif,$child)!==$receipt)
                throw new \RuntimeException('CUR010 receipt commit unavailable; recover original');
            return ['ok'=>true,'status'=>$case===null?'NO_CASE_VERIFIED':'CASE_RECONCILED','case_id'=>$case,
                'reservation'=>$receipt['proof']['reservation'],'fac044_evidence_ref'=>$receipt['uuid'],
                'baixa_request'=>$child['baixa_request'],'baixa_decision_hash'=>$committed['baixa_decision_hash'],
                'uuid_academic_event'=>$committed['uuid_academic_event'],'idempotency_reused'=>$reused,
                'individual_notice_excluded'=>$committed['individual_notice_excluded']];
        } finally { $this->finish($sif,$web,$attempted); }
    }

    /** Explicit non-bank disposition of an existing hold. The browser
     * selects an already accredited agreement; the original owner reads
     * persistent protection and receipt proof under the same channel lease.
     * Neither a preview nor the submitted agreement is itself protection. */
    public function retainProtected(PDO $sif,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if (getenv('SIF_ENV')!=='development' || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RETENTION_DEV')!=='1') {
            throw new \DomainException('FAC044 protected retention unavailable');
        }
        [$id,$version,$name,$reason,$action,$selected]=self::protectedDispositionCommand($cmd);
        $actor=$identity['actor_id']??null;
        if (!is_string($actor) || trim($actor)==='') throw new \DomainException('FAC044 decision actor required');
        self::strict($sif);
        $web=$this->fence->openWeb(false);
        self::strict($web);
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;$baseline=null;$decision=null;$source=null;$proof=null;$receipts=[];
        // These checkpoints work on the same pair/lease; never renew it.
        $held=function()use($sif,$web,$session,&$attempted,&$baseline):void {
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
            if (!$attempted || $baseline===null || !$web->inTransaction()
                || !$this->fence->held($sif,$web,$baseline))
                throw new \RuntimeException('FAC044 retention lease lost');
        };
        try {
            if (!$sif->beginTransaction() || !$web->beginTransaction()
                || !$sif->inTransaction() || !$web->inTransaction())
                throw new \RuntimeException('FAC044 retention transaction unavailable');
            $queue=new PendingRefundCases($sif);
            $q=$sif->prepare('SELECT display_json FROM pending_refund_case WHERE case_id=?');$q->execute([$id]);
            $display=json_decode((string)$q->fetchColumn(),true,16,JSON_THROW_ON_ERROR);
            $native=Fac044NativeDisposition::receiptScope($display['original_tpv_scope']??null,$display['enrollment_ids'][0]??0);
            if($native){
                $receipt=null;
                $queue->transitionWithNativeRetention($web,$actor,$name,$id,$version,$action,$reason,$selected,
                    function(array $row,array $scope)use($sif,$web,&$attempted,&$baseline,&$source,&$proof,&$receipt,$held):void {
                        $source=$row;$receipt=$scope;
                        $baseline=[$row['enrollment_id']=>['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']]];
                        if(!$this->acquire($sif,$web,$baseline,$attempted))throw new \DomainException('FAC044 all-channel fence unavailable');
                        $held();$proof=Fac044NativeDisposition::fiscal($sif,$receipt);
                    });
                if(!$attempted)return ['ok'=>true,'status'=>'REUSED'];
                $held();
                if(TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$source['enrollment_id'])!==$source
                    ||Fac044NativeDisposition::fiscal($sif,$receipt)!==$proof||!$sif->commit()||$sif->inTransaction())
                    throw new \RuntimeException('FAC044 native retention result uncertain');
                $held();return ['ok'=>true,'status'=>$action==='split'?'SPLIT':'RETAINED'];
            }
            if(!$this->fence instanceof PendingRefundRetentionEvidenceProvider)throw new \DomainException('FAC044 retention requires review');
            $queue->transitionWithProtectedRetention($web,$actor,$name,$id,$version,$action,$reason,$selected,
                function(PDO $s,PDO $w,array $row,array $scope)use($sif,$web,&$attempted,&$baseline,&$decision,&$source,&$proof,$held):array {
                    if ($s!==$sif || $w!==$web || !$s->inTransaction() || !$w->inTransaction()
                        || $attempted || ($row['enrollment_id']??null)!==($scope['enrollment_id']??null))
                        throw new \LogicException('FAC044 retention scope changed');
                    // The canonical guard already holds FLOW and the original
                    // case/lot locks. Acquire the independent channel lease
                    // before reading protection or touching any reserve.
                    $baseline=[$scope['enrollment_id']=>['idpag'=>$row['idpag'],'before_cents'=>$row['payment_cents']]];
                    $decision=$scope;$source=$row;
                    if (!$this->acquire($s,$w,$baseline,$attempted)) throw new \DomainException('FAC044 all-channel fence unavailable');
                    $held();
                    if (TransitionalEnrollmentCommercialEvidence::lockedIndividual($w,$scope['enrollment_id'])!==$row)
                        throw new \DomainException('FAC044 retention baseline changed');
                    $proof=$this->fence->retentionProtection($s,$w,$row,$scope);
                    $held();
                    return $proof;
                },
                function(PDO $s,PDO $w,array $scope)use($sif,$web,$held,&$receipts):bool {
                    if ($s!==$sif || $w!==$web || !$s->inTransaction() || !$w->inTransaction()
                        || !is_string($scope['lot_uuid']??null) || isset($receipts[$scope['lot_uuid']]))
                        throw new \LogicException('FAC044 receipt scope changed');
                    $held();
                    $approved=$this->fence->retentionReceiptApproval($s,$w,$scope);
                    $held();
                    if ($approved) $receipts[$scope['lot_uuid']]=$scope;
                    return $approved;
                },true);
            // An exact protected historical replay performed no guarded disposition.
            // Roll back its read/lock transaction; never issue a second release.
            if (!$attempted) return ['ok'=>true,'status'=>'REUSED'];
            if ($proof===null || $decision===null || $source===null || !$sif->inTransaction())
                throw new \RuntimeException('FAC044 retention decision missing');
            $this->assertRetentionStillProtected($sif,$web,$source,$decision,$proof,$receipts,$held);
            if (!$sif->inTransaction() || !$sif->commit() || $sif->inTransaction())
                throw new \RuntimeException('FAC044 retention commit uncertain; review original case');
            $held();
            return ['ok'=>true,'status'=>$action==='split'?'SPLIT':'RETAINED'];
        } finally {
            $this->finish($sif,$web,$attempted);
        }
    }

    /** Recheck not only the retained amount but also every independently
     * approved receipt after the guarded transition, before the owning COMMIT.
     * An approval (e.g. managed payer mandate) may have expired/revoked during
     * the decision even when the protection amount is unchanged. All scopes
     * are the exact ones returned by the locked canonical receipt reader. */
    private function assertRetentionStillProtected(PDO $sif,PDO $web,array $source,array $decision,array $proof,
        array $receipts,\Closure $held):void
    {
        $checkpoint=static function()use($sif,$web,$held):void {
            if (!$sif->inTransaction() || !$web->inTransaction())
                throw new \LogicException('FAC044 retention transaction lost');
            $held();
        };
        $before=$decision['before'];
        if (!$this->fence instanceof PendingRefundRetentionEvidenceProvider || $receipts===[]
            || array_diff_key($before,$receipts)!==[] || array_diff_key($receipts,$before)!==[])
            throw new \DomainException('FAC044 retention receipt scope incomplete');
        $checkpoint();
        $current=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$decision['enrollment_id']);
        if ($current!==$source || $this->fence->retentionProtection($sif,$web,$current,$decision)!==$proof)
            throw new \DomainException('FAC044 retention protection changed');
        $checkpoint();
        foreach ($receipts as $lot=>$receipt) {
            if (($receipt['lot_uuid']??null)!==$lot || ($receipt['current_enrollment_id']??null)!==$decision['enrollment_id']
                || ($receipt['current_idpag']??null)!==$current['idpag']
                || ($receipt['remaining_cents']??null)!==$before[$lot]
                || !$this->fence->retentionReceiptApproval($sif,$web,$receipt))
                throw new \DomainException('FAC044 retention receipt approval changed');
            $checkpoint();
        }
    }

    /** Only the case, expected version and exact agreed reason are input.
     * Amounts, lots, beneficiary, evidence object and actor never come from UI. */
    public static function retentionCommand(array $cmd):array
    {
        $parsed=self::protectedDispositionCommand($cmd);
        if ($parsed[4]!=='retain') throw new \DomainException('Invalid FAC044 retention command');
        return array_slice($parsed,0,4);
    }

    public static function protectedDispositionCommand(array $cmd):array
    {
        if (count($cmd)!==6 || !in_array($cmd['action']??null,['retain_protected','split_protected'],true)
            || !is_string($cmd['case_id']??null) || !CourseReceiptOwnershipJournal::uuid($cmd['case_id'])
            || !is_int($cmd['version']??null) || $cmd['version']<1 || $cmd['version']>4294967295
            || !is_string($cmd['name']??null) || trim($cmd['name'])==='' || mb_strlen($cmd['name'])>200
            || !is_string($cmd['reason']??null) || trim($cmd['reason'])==='' || mb_strlen($cmd['reason'])>850
            || !PendingRefundCases::hasAgreementReference(trim($cmd['reason']))
            || !is_array($cmd['selected']??null) || !array_is_list($cmd['selected'])
            || count($cmd['selected'])>100) throw new \DomainException('Invalid FAC044 retention command');
        $split=$cmd['action']==='split_protected';
        if (!$split && $cmd['selected']!==[]) throw new \DomainException('Invalid FAC044 retention command');
        $total=0;
        foreach ($cmd['selected'] as $cents) {
            if (!is_int($cents)||$cents<0||$cents>999999999999-$total)
                throw new \DomainException('Invalid FAC044 split selection');
            $total+=$cents;
        }
        if ($split && $total<=0) throw new \DomainException('FAC044 split selection required');
        return [$cmd['case_id'],$cmd['version'],$cmd['name'],$cmd['reason'],$split?'split':'retain',$cmd['selected']];
    }

    /** Both the existing receipt-link command and gap reconciliation use
     * the same owner. No extra registration, balance or bank command. */
    public function linkReceipt(PDO $sif,array $config,array $identity,array $cmd):array
    {
        $result=$this->settleExisting($sif,$config,$identity,$cmd['case_id'],
            static fn(PendingRefundCases $queue,array $economic,\Closure $before):array=>
                $queue->matchReceipt($economic['actor_id'],$cmd['name'],$cmd,$config,true,$economic,$before));
        if ($result===null) throw new \LogicException('Committed receipt required');
        return ['ok'=>true,'review'=>$result];
    }

    public function recoverUnlinked(PDO $sif,array $config,array $identity,string $name,array $cmd):array
    {
        if (($cmd['action']??null)!=='recover_unlinked_registration' || trim($name)==='' || mb_strlen($name)>200)
            throw new \DomainException('Original case required');
        [$caseId,$version]=self::recoveryCommand($cmd);
        $result=$this->settleExisting($sif,$config,$identity,$caseId,
            static function(PendingRefundCases $queue,array $economic,\Closure $before)use($caseId,$version,$name,$config):?array {
                $op=$queue->reconcileCurrentUnlinkedRegistration($caseId,$version,$economic,$name,$config,$before);
                return $op===null?null:['projection_operation'=>$op];
            });
        return ['ok'=>true,'status'=>$result===null?'NO_UNLINKED_REGISTRATION':'ACKNOWLEDGED'];
    }

    /** Bind the original stored UC028 baseline to live, locked WEB rows.
     * A new lease is for reconciliation of an existing durable effect, not
     * evidence that the historical lease was continuous. If WEB differs,
     * even if already reduced, a missing PREPARE is an integrity incident. */
    public static function assertGapBaseline(array $baseline,array $rows):void
    {
        if ($baseline===[] || array_keys($baseline)!==array_keys($rows))
            throw new \DomainException('FAC044 original recovery scope differs');
        foreach ($baseline as $id=>$scope) {
            $row=$rows[$id];
            if (!is_int($id) || $id<1 || !is_array($scope) || count($scope)!==(isset($scope['shared_family'])?3:2)
                || !is_int($scope['idpag']??null) || $scope['idpag']<1
                || !is_int($scope['before_cents']??null) || $scope['before_cents']<0
                || ($row['enrollment_id']??null)!==$id
                || ($row['idpag']??null)!==$scope['idpag']
                || ($row['payment_cents']??null)!==$scope['before_cents']
                || ($row['shared_family']??null)!==($scope['shared_family']??null))
                throw new \DomainException('FAC044 original WEB baseline changed');
        }
    }

    /** Commit settlement + PREPARE with the real channel lease held, then
     * recover the exact committed operation on different strict sessions.
     * No retry or release of the original reserve on an uncertain outcome. */
    private function settleExisting(PDO $sif,array $config,array $identity,string $caseId,\Closure $settle):?array
    {
        $economic=self::economicIdentity($identity);
        $policy=$config['refund_registration']??[];
        $allowed=array_map('strtoupper',array_filter($policy['write_roles']??[],'is_string'));
        if (getenv('SIF_ENV')!=='development'
            || getenv('SIF_PENDING_REFUNDS_RUNTIME_OWNER_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_WRITE_DEV')!=='1'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1'
            || ($policy['enabled']??null)!==true || ($policy['transitional_only']??null)!==true
            || !array_intersect($allowed,$economic['roles']))
            throw new \DomainException('FAC044 reconciliation unavailable');
        self::strict($sif);
        $web=$this->fence->openWeb(false);
        self::strict($web);
        $session=PendingRefundRegistration::devSessionIdentity($sif,$web);
        $attempted=false;$scope=null;$result=null;
        try {
            if (!$sif->beginTransaction() || !$web->beginTransaction()
                || !$sif->inTransaction() || !$web->inTransaction())
                throw new \RuntimeException('FAC044 reconciliation transaction unavailable');
            $read=static function(array $baseline)use($sif,$web,$session):void {
                if (!$sif->inTransaction() || !$web->inTransaction())
                    throw new \RuntimeException('FAC044 reconciliation transaction lost');
                PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
                $rows=[];
                foreach ($baseline as $enrollment=>$row){
                    if(isset($row['shared_family'])){
                        $f=RefundRegistrationSharedFamily::web($web,$enrollment,$row['idpag'],$row['shared_family']);
                        CourseCancellationSpecialistLease::assertIdlePay($sif,$f);
                        $rows[$enrollment]=['enrollment_id'=>$enrollment,'idpag'=>$f['idpag'],
                            'payment_cents'=>$f['members'][$enrollment]['payment_cents'],'shared_family'=>$row['shared_family']];
                    }else $rows[$enrollment]=TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$enrollment);
                }
                self::assertGapBaseline($baseline,$rows);
            };
            $before=function(array $baseline)use($sif,$web,&$attempted,&$scope,$read):bool {
                $read($baseline);
                $scope=$baseline;
                if (!$this->acquire($sif,$web,$scope,$attempted)) return false;
                if(array_filter($scope,static fn(array $r):bool=>isset($r['shared_family'])))
                    RefundRegistrationSharedFamily::assertLocks($sif,$web,$scope);
                $read($scope);
                return $this->fence->held($sif,$web,$scope)===true;
            };
            $result=$settle(new PendingRefundCases($sif),$economic,$before);
            if ($result===null) {
                if ($attempted) throw new \LogicException('Unexpected empty settlement after acquiring lease');
                return null; // Finally rolls back; absence is never authorization to refund.
            }
            $operation=$result['projection_operation']??null;
            if (!is_string($operation) || !preg_match('/^[a-f0-9]{64}$/D',$operation))
                throw new \RuntimeException('FAC044 original projection not prepared');
            if ($attempted) {
                if ($scope===null) throw new \RuntimeException('FAC044 original recovery scope missing');
                $read($scope);
                if (!$this->fence->held($sif,$web,$scope))
                    throw new \RuntimeException('FAC044 reconciliation lease lost');
            }
            if (!$sif->inTransaction() || !$web->inTransaction() || !$sif->commit() || $sif->inTransaction())
                throw new \RuntimeException('FAC044 settlement commit uncertain; review original return');
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$session);
            if (!$web->inTransaction() || ($attempted && !$this->fence->held($sif,$web,$scope)))
                throw new \RuntimeException('FAC044 settlement committed; projection requires recovery');
        } finally {
            $this->finish($sif,$web,$attempted);
        }
        $this->recover($sif,$config,$identity,$caseId,null,$operation,$session[1]);
        return $result;
    }

    /** Recover the original reserved-transfer journal, independently of UC028.
     * The same provisioned all-channel owner and fresh sessions are mandatory. */
    public function recoverTransfer(PDO $original,array $identity,array $cmd):array
    {
        self::assertRouteGrant($identity);
        if (($cmd['action']??null)!=='recover_transfer_projection'
            || getenv('SIF_PENDING_REFUNDS_RECONCILE_DEV')!=='1') throw new \DomainException('Transfer recovery unavailable');
        [$caseId,$version]=self::recoveryCommand($cmd);
        [$sif,$web]=$this->openPair($original);
        $attempted=false;$scope=null;
        try {
            $result=PendingRefundCases::recoverReservedTransfer($sif,$web,$caseId,$version,$identity,$this->base,
                function(PDO $s,PDO $w,array $manifest)use(&$attempted,&$scope):bool {
                    $scope=$manifest;
                    return $this->acquire($s,$w,$manifest,$attempted);
                },fn(PDO $s,PDO $w,array $manifest):bool=>$this->fence->held($s,$w,$manifest)===true);
            if ($attempted && ($scope===null || !$this->fence->held($sif,$web,$scope)))
                throw new \RuntimeException('FAC044 transfer recovery lease lost after ACK');
            return ['ok'=>true]+$result;
        } finally {
            $this->finish($sif,$web,$attempted);
        }
    }

    /** Postcommit handoff, or manual recovery for the exact historical event.
     * No new registration, settlement or payment. */
    public function recover(PDO $original,array $config,array $identity,string $caseId,
        ?int $version,?string $operation=null,?string $previousWebSession=null): array
    {
        $identity=self::economicIdentity($identity);
        if (($version===null)===($operation===null)) throw new \LogicException('One recovery identity required');
        [$sif,$web]=$this->openPair($original,$previousWebSession);
        $attempted=false;$scope=null;
        $fence=function(PDO $s,PDO $w,array $manifest) use(&$attempted,&$scope):bool {
            $scope=$manifest;
            return $this->acquire($s,$w,$manifest,$attempted);
        };
        $held=fn(PDO $s,PDO $w,array $manifest):bool=>$this->fence->held($s,$w,$manifest)===true;
        try {
            $result=$version!==null
                ? PendingRefundCases::recoverSettlement($sif,$web,$caseId,$version,$identity,$config,$fence,$held)
                : PendingRefundCases::recoverCommittedProjection($sif,$web,$caseId,$operation,$identity,$config,$fence,$held);
            if ($attempted && ($scope===null || !$this->fence->held($sif,$web,$scope)))
                throw new \RuntimeException('FAC044 recovery lease lost after ACK');
            if (($result['status']??null)!=='ACKNOWLEDGED') throw new \RuntimeException('Original projection not confirmed');
            return ['ok'=>true,'status'=>'ACKNOWLEDGED'];
        } finally {
            $this->finish($sif,$web,$attempted);
        }
    }
}
