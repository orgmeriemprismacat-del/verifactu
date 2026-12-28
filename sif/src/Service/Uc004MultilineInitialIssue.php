<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Repository\LegacyUsocSnapshotRepository;
use Prisma\Sif\Repository\Uc091FrozenGroupQuoteReader;
use Prisma\Sif\Repository\Uc004MultilineEconomicJournal as Journal;

/**
 * Direct UC004 V7 initial owner. A browser cannot provide this capability:
 * it is alive only during the existing cross-channel lease, bound to the
 * accepted fiscal payload and to the independently read commercial scope.
 */
final class Uc004MultilineInitialIssue
{
    private bool $active=true;
    private bool $scopeLocked=false;
    private bool $graphAuthorized=false;
    private ?string $boundInvoice=null;
    private function __construct(private PDO $sif,private PDO $web,private string $hash,
        private array $plan,private \Closure $checkpoint) {}

    private static function runtime(PDO $sif,PDO $web):void
    {
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_UC004_TRANSITIONAL_DEV_ENABLED')!=='1'
            ||!ManualLinkedRuntime::fenceEnabled()||$sif===$web)
            throw SifException::conflict(Uc004MultilineModel::ISSUE_BLOCK);
        TransitionalBusinessRuntime::assertDatabase($sif,'sif');
        TransitionalBusinessRuntime::assertDatabase($web,'web');
    }

    /** Read-only initial qualification; never creates a receipt or a reservation. */
    public static function inspect(PDO $sif,PDO $web,array $payload):array
    {
        $phase='RUNTIME';$own=!$sif->inTransaction();
        try{
            self::runtime($sif,$web);
            $phase='SIF_TRANSACTION';
            if($own&&!$sif->beginTransaction())throw SifException::unavailable('UC004 initial SIF read unavailable');
            $phase='WEB_SNAPSHOT';
            return Uc091FrozenGroupQuoteReader::withUc004Snapshot($web,
                static function(Uc091FrozenGroupQuoteReader $reader)use($sif,$web,$payload,&$phase):array{
                    return self::inspectLocked($sif,$web,$payload,$reader,$phase);
                });
        }catch(\PDOException $error){
            throw new SifException('UC004_SQL_'.$phase,503,$error);
        }finally{
            if($own&&$sif->inTransaction())$sif->rollBack();
        }
    }

    private static function inspectLocked(PDO $sif,PDO $web,array $payload,Uc091FrozenGroupQuoteReader $reader,string &$phase):array
    {
        $phase='WEB_ENROLLMENT_ENGINE';
        $engine=InvoicePaymentLinkService::rows($web,"SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'",[]);
        if(count($engine)!==1||strtoupper((string)$engine[0]['ENGINE'])!=='INNODB')
            throw SifException::conflict('UC004 initial WEB table must be transactional');
        $targets=Uc004MultilineEconomicPlan::targets($payload);
        $account=['targets'=>$targets,'context'=>$payload['uc004_context'],'billing'=>$payload['billing']];
        $ids=Uc004MultilinePaymentOwner::memberIds($targets);
        $phase='WEB_ENROLLMENT_SCOPE';
        $scope=Uc004MultilineWebProjection::initialScope($web,$account);
        $families=[];$quotes=[];
        foreach($scope as $id=>$row){
            $target=$targets['M:'.$id];
            if($row['kind']==='USOC'){
                $phase='WEB_USOC_QUOTE';
                $quotes[$id]=Uc004MultilineUsocQuota::approvedProof($account,$id,
                    (new LegacyUsocSnapshotRepository())->loadApprovedStudent($web,$target['idpag'],$id));
            }elseif($row['kind']!==null){
                $families[$row['kind'].':'.$target['idpag']]=[$row['kind'],$target['idpag']];
            }
        }
        // The financing case has a unique student-invoice key and an
        // independent student fiscal identity. One funded quota can coexist
        // with ordinary and shared products; never merge two student cases.
        if(count($quotes)>1)throw SifException::conflict('UC004 multiple financed student cases require independent fiscal identities');
        $idpags=array_values(array_unique(array_column(array_column($scope,'image'),'idpag')));
        $phase='SIF_REDSYS_ATTEMPTS';
        foreach($idpags as $idpag){
            // Unlike the historical CURS guard, shared attempts use IDPAG.
            // Never issue while an unexpired or notified attempt can still
            // produce money, even if a different member started the attempt.
            $sql="SELECT i.UUID_INTENT FROM redsys_payment_intent i
                LEFT JOIN redsys_notifications n ON n.DS_ORDER=i.DS_ORDER
                WHERE i.IDPAG=? AND (n.ID IS NOT NULL OR i.EXPIRES_AT IS NULL OR i.EXPIRES_AT>=UTC_TIMESTAMP())
                AND (n.STATUS IS NULL OR n.STATUS<>'ERROR')
                AND NOT (COALESCE(n.STATUS,'')='PROCESSED' AND EXISTS (
                    SELECT 1 FROM payment_transaction p WHERE p.DS_ORDER=i.DS_ORDER AND p.IDPAG=i.IDPAG AND p.ESTAT='CONFIRMED' AND p.TIPUS_MOVIMENT='CHARGE')) LIMIT 1";
            if(InvoicePaymentLinkService::rows($sif,$sql.($sif->inTransaction()?' FOR UPDATE':''),[$idpag])!==[])
                throw SifException::conflict('UC004 unresolved shared or individual TPV attempt');
        }
        $originalGroup = $account['context']['group_original_pricing'] ?? null;
        if ($originalGroup !== null && count(array_filter($scope, static fn($r)=>$r['kind']==='GRUP'))!==count($scope))
            throw SifException::conflict('UC004 original group prices require homogeneous GRUP scope');
        $commercial=[];$leaseIds=$ids;
        if($families!==[]){
            if(!(new SharedReceiptRuntimePolicy())->enabled())
                throw SifException::conflict('UC004 initial commercial family unavailable');
            ksort($families,SORT_STRING);
            foreach($families as [$kind,$idpag]){
                $phase='WEB_COMMERCIAL_FAMILY';
                $raw=$kind==='PACK'?(new LegacyPackSnapshotRepository())->loadCommercialByIdpag($web,$idpag):
                    (new LegacyGroupSnapshotRepository())->loadCommercialByIdpag($web,$idpag);
                $phase='SIF_COMMERCIAL_HISTORY';
                $history=Uc004MultilineCommercialBinding::existingDebt($sif,$kind,$idpag,$kind==='PACK'?(int)$raw['pack']['ID_PACK']:null);
                $snapshot=$raw;
                if($kind==='GRUP'){
                    $phase='WEB_GROUP_QUOTE';
                    $read=$reader->readUc004Snapshot($web,$idpag,$history['debt']??null);
                    $snapshot=Uc091FrozenGroupSnapshotEnricher::enrichOriginal($raw,$read,$idpag,$history['debt']??null);
                }
                $native=$kind==='PACK'?(new LegacyPackInvoicePayloadBuilder())->build($snapshot):
                    (new LegacyGroupInvoicePayloadBuilder())->build($snapshot);
                $familyScope=array_filter($scope,static fn($r)=>$r['kind']===$kind&&$r['image']['idpag']===$idpag);
                $family=self::qualifyFamily($account,$familyScope,$kind,$idpag,$raw,$native,$history,$kind==='GRUP');
                if($kind==='GRUP'){
                    $phase='SIF_GROUP_COMMERCIAL_ADMISSION';
                    (new GroupInvoiceCommercialStager(new UuidGenerator()))->assertExistingSnapshot($sif,$snapshot,$native,$idpag,
                        ['billing'=>$payload['billing'],'ids'=>array_keys($familyScope)]);
                }
                $family['raw_snapshot']=$raw;$family['snapshot']=$snapshot;
                if($history!==null){
                    $recipient=\Prisma\Sif\Repository\SharedInstallmentCommercialCoverageRepository::billingIdentity($payload['billing'])['recipient_key'];
                    if($history['recipient']!==$recipient)throw SifException::conflict('UC004 existing family requires its verified fiscal recipient');
                }
                $commercial[$idpag]=$family;
                $leaseIds=array_merge($leaseIds,$family['family_ids']);
            }
        }
        if ($originalGroup===null && $scope!==[] && count(array_filter($scope, static fn($r)=>$r['kind']==='GRUP'))===count($scope)
            && count(array_filter($commercial, static fn($f)=>$f['history']!==null))===0)
            throw SifException::conflict('UC004 original group pricing unavailable; rebuild preview');
        $leaseIds=array_values(array_unique($leaseIds));sort($leaseIds,SORT_NUMERIC);
        // A processed notification is not, by itself, fiscal coverage.
        // Every old receipt on this IDPAG must have a proven family owner.
        $phase='SIF_RECEIPT_HISTORY';
        foreach($idpags as $idpag)foreach(InvoicePaymentLinkService::rows($sif,
            'SELECT UUID_PAYMENT FROM payment_transaction WHERE IDPAG=? FOR UPDATE',[$idpag]) as $receipt){
            $f=$commercial[$idpag]??null;
            if($f===null||$f['history']===null)
                throw SifException::conflict('UC004 existing IDPAG receipt requires owner reconciliation');
            $verified=(new SharedReceiptLegacyProjectionService())->readDebtFamily($sif,$f['history']['operation'],$receipt['UUID_PAYMENT'],$f['kind'],$idpag);
            if($verified!==$f['history']['debt'])throw SifException::conflict('UC004 historical receipt attribution changed');
        }
        // A legacy IDPAG is not a proof of ownership. No undisclosed active
        // enrollment may share the payer scope selected for the initial issue.
        $phase='WEB_IDPAG_SCOPE';
        foreach($idpags as $idpag){
            $rows=InvoicePaymentLinkService::rows($web,"SELECT ID FROM inscripcions WHERE IDPAG=? AND `INSC CURS` IN ('0','1','M') ORDER BY ID",[$idpag]);
            $actual=array_map(static fn(array $r):int=>(int)$r['ID'],$rows);
            $expected=[];foreach($scope as $id=>$row)if($row['image']['idpag']===$idpag)$expected[]=$id;
            if(isset($commercial[$idpag]))$expected=$commercial[$idpag]['family_ids'];
            sort($expected,SORT_NUMERIC);
            if($actual!==$expected)throw SifException::conflict('UC004 incomplete active IDPAG scope');
        }
        if(count($leaseIds)>256)throw SifException::conflict('UC004 initial commercial family exceeds lease limit');
        $relations=static fn(array $ids):array=>array_map(static fn(int $id):array=>['source_type'=>'INSCRIPCIO','source_id'=>$id],$ids);
        $phase='SIF_EXISTING_COVERAGE';
        $guard=new \Prisma\Sif\Repository\InvoiceBeforePaymentRedsysGuardRepository();
        $guard->assertNoExistingSifInvoices($sif,$relations($ids),true);
        $guard->assertNoBlockingCourseIntents($sif,$relations($ids),true);
        $covered=[];
        foreach($commercial as $f)foreach(array_keys($f['history']['bound']??[]) as $id)$covered[$id]=true;
        foreach(array_diff($leaseIds,$ids) as $id){
            if(isset($covered[$id]))continue;
            $guard->assertNoExistingSifInvoices($sif,$relations([$id]),true);
            $guard->assertNoBlockingCourseIntents($sif,$relations([$id]),true);
            if(InvoicePaymentLinkService::rows($sif,'SELECT UUID_MOVEMENT FROM enrollment_fund_movement WHERE ID_INSC_ORIGEN=? OR ID_INSC_DESTI=? LIMIT 1 FOR UPDATE',[$id,$id])!==[])
                throw SifException::conflict('UC004 uncovered family member has historical funds');
        }
        return ['ids'=>$ids,'lease_ids'=>$leaseIds,'scope'=>$scope,'quotes'=>$quotes,'commercial'=>$commercial];
    }

    /** Complete real source family and exact product prices. The source payer
     * is retained from the specialist builder, not copied from the F1 entity. */
    public static function qualifyFamily(array $account,array $scope,string $kind,int $idpag,array $snapshot,array $native,?array $history=null,bool $frozenGroup=false):array
    {
        $products=[];$nativePrices=[];
        foreach($native['lines'] as $line){
            $id=(int)$line['source_id'];
            if(isset($products[$id]))throw SifException::conflict('UC004 duplicate commercial product');
            $products[$id]=Uc004MultilineEconomicPlan::cents($line['total']);
            $nativePrices[$id]=[$line['import_base']??null,$line['discount_amount']??null,$line['total']??null];
        }
        $expected=array_keys($scope);sort($expected,SORT_NUMERIC);ksort($products,SORT_NUMERIC);
        if(array_diff($expected,array_keys($products))!==[])throw SifException::conflict('UC004 selected member missing from complete commercial family');
        $items=[];
        foreach($snapshot['items'] as $item){
            $i=$item['inscription'];$id=(int)$i['ID'];
            $bound=isset($history['bound'][$id]);$debt=$history['debt'][$id]??null;
            $due=$debt['cap']??($products[$id]??null);$paid=$debt['paid']??0;
            if(isset($items[$id])||($i['TIPUS_INSC']??null)!==($kind==='PACK'?'P':'G')||(int)$i['IDPAG']!==$idpag
                ||(!in_array($i['FACTURA_RELACIONADA']??null,[null,'',0,'0'],true)
                    &&(!$bound||isset($scope[$id])||!in_array((string)$i['FACTURA_RELACIONADA'],$history['legacy_refs'][$id]??[],true)))
                ||($bound&&isset($scope[$id]))||(!$bound&&($paid!==0||$due!==($products[$id]??null)))
                ||Uc004MultilineEconomicPlan::cents((string)$i['PAGAMENT'])!==$paid
                ||Uc004MultilineEconomicPlan::cents((string)$i['A_PAGAR'])!==$due)
                throw SifException::conflict('UC004 commercial family member is not a verified original product');
            $items[$id]=true;
        }
        ksort($items,SORT_NUMERIC);
        if(array_keys($items)!==array_keys($products))throw SifException::conflict('UC004 native product scope changed');
        $original=$account['context']['group_original_pricing']??null;
        $declared=$original===null?[]:array_column($original,null,'id_insc');
        foreach($products as $id=>$net){
            if(!isset($scope[$id]))continue;
            if ($original!==null && ($kind!=='GRUP'||!$frozenGroup||!isset($declared[$id])
                ||[$declared[$id]['base'],$declared[$id]['discount'],$declared[$id]['net']]!==$nativePrices[$id]))
                throw SifException::conflict('UC004 original group pricing differs from accepted quote');
            $t=$account['targets']['M:'.$id];
            if($scope[$id]['kind']!==$kind||$t['idpag']!==$idpag||$t['gross']!==$net
                ||!Uc004MultilineCommercialBinding::matchesPrice($t,$net)
                // GRUP needs independent accepted UC091 original pricing.
                ||($kind==='GRUP'&&$t['discount']!==0&&!$frozenGroup))
                throw SifException::conflict('UC004 specialist price or family differs from accepted draft');
        }
        return ['kind'=>$kind,'idpag'=>$idpag,'snapshot'=>$snapshot,'native'=>$native,'family_ids'=>array_keys($products),'history'=>$history];
    }

    public static function run(PDO $sif,PDO $web,array $payload,\Closure $issue):array
    {
        self::runtime($sif,$web);
        $initial=self::inspect($sif,$web,$payload);
        return TransitionalProjectionIngress::runOrdinaryScope($sif,$web,$initial['lease_ids'],
            static function(callable $checkpoint)use($sif,$web,$payload,$issue,$initial):array{
                $plan=self::inspect($sif,$web,$payload);
                if($plan!==$initial)throw SifException::conflict('UC004 commercial scope changed before lease');
                $owner=new self($sif,$web,(new PayloadIdempotencyValidator())->calculateHash($payload),$plan,\Closure::fromCallable($checkpoint));
                try{return $issue($owner);}finally{$owner->active=false;}
            });
    }

    public function assertPayload(array $payload):void
    {
        if(!$this->active)throw SifException::conflict('UC004 initial owner expired');
        self::runtime($this->sif,$this->web);
        ($this->checkpoint)();
        (new PayloadIdempotencyValidator())->assertMatches($payload,$this->hash);
    }

    /** FLOW must be taken for all original products, even those not included
     * in this F1 (same-course/edition fiscal selection is not a PACK boundary). */
    public function lockInitialScope(PDO $db,array $payload):void
    {
        $this->assertPayload($payload);
        if($db!==$this->sif||!$db->inTransaction()||$this->scopeLocked||$this->graphAuthorized)
            throw SifException::conflict('UC004 initial FLOW transaction missing or already admitted');
        $ids=$this->plan['lease_ids'];
        SensitiveDiscountPaymentFence::lockAndAssertIds($db,$ids);
        foreach($ids as $id)TransitionalProjectionIngress::assertNoForeignOwner($db,$id);
        if(self::inspect($db,$this->web,$payload)!==$this->plan)
            throw SifException::conflict('UC004 initial commercial evidence changed under FLOW');
        $this->scopeLocked=true;
    }

    /** One fiscal graph, in the same owning transaction after FLOW admission.
     * This capability is never serialized into the accepted fiscal payload. */
    public function authorizeGraphWrite(PDO $db,array $payload):void
    {
        if(!$this->active||$db!==$this->sif||!$db->inTransaction()||!$this->scopeLocked||$this->graphAuthorized)
            throw SifException::conflict('UC004 fiscal graph owner missing or already used');
        $this->assertPayload($payload);
        $this->graphAuthorized=true;
    }

    /** Called after UC069 and ALTA, before the owning SIF transaction commits. */
    public function bind(PDO $db,array $invoice,array $payload,string $actor):void
    {
        $this->assertPayload($payload);
        if($db!==$this->sif||!$db->inTransaction()||!$this->graphAuthorized||$this->boundInvoice!==null)
            throw SifException::conflict('UC004 initial owner needs authorized fiscal graph');
        $account=(new Journal())->account($db,$invoice['uuid_factura']);
        if(!hash_equals($this->hash,$account['hash'])||$account['events']!==[])
            throw SifException::conflict('UC004 initial fiscal account changed');
        $fresh=$this->plan;
        if(Uc004MultilineWebProjection::initialScope($this->web,$account)!==$fresh['scope'])throw SifException::conflict('UC004 initial WEB evidence changed');
        foreach($fresh['ids'] as $id)Uc004MultilineWebProjection::assertNativeFunds($db,$account,$id);
        // The freshly inserted claim would make a second full admission
        // reject its own new invoice. Re-read all original WEB products and
        // accepted prices instead, while the same cross-channel lease lives.
        Uc091FrozenGroupQuoteReader::withUc004Snapshot($this->web,
            function(Uc091FrozenGroupQuoteReader $reader)use($fresh):void{
                foreach($fresh['commercial'] as $f){
                    $raw=$f['kind']==='PACK'?(new LegacyPackSnapshotRepository())->loadCommercialByIdpag($this->web,$f['idpag']):
                        (new LegacyGroupSnapshotRepository())->loadCommercialByIdpag($this->web,$f['idpag']);
                    if($raw!==$f['raw_snapshot'])throw SifException::conflict('UC004 complete WEB family changed before ALTA');
                    if($f['kind']==='GRUP'){
                        $read=$reader->readUc004Snapshot($this->web,$f['idpag'],$f['history']['debt']??null);
                        if(Uc091FrozenGroupSnapshotEnricher::enrichOriginal($raw,$read,$f['idpag'],$f['history']['debt']??null)!==$f['snapshot'])
                            throw SifException::conflict('UC004 accepted GRUP quote changed before ALTA');
                    }
                }
            });
        foreach($fresh['commercial'] as $commercial){
            $snapshot=$commercial['snapshot'];$native=$commercial['native'];$idpag=$commercial['idpag'];
            if($commercial['kind']==='PACK'){
                $snapshot['billing']=$native['billing'];
                $op=(new PackPaymentCommercialStager(new UuidGenerator()))->stage($db,$snapshot,$idpag,$native['totals']['total'],$actor)['uuid_operation'];
            }else{
                $native['created_by']=$actor;
                $selected=array_keys(array_filter($fresh['scope'],static fn($r)=>$r['kind']==='GRUP'&&$r['image']['idpag']===$idpag));
                $op=(new GroupInvoiceCommercialStager(new UuidGenerator()))->stageAndEnrich($db,$snapshot,$native,$idpag,true,'INTRANET',
                    ['billing'=>$account['billing'],'ids'=>$selected])['uuid_operation'];
            }
            Uc004MultilineCommercialBinding::assertLinked($db,$account,$op,$commercial['kind'],$idpag);
            if($commercial['history']!==null&&$commercial['history']['operation']!==$op)throw SifException::conflict('UC004 existing operation changed');
        }
        Uc004MultilineCommercialBinding::linkedFamilies($db,$account);
        Uc004MultilineCommercialBinding::partitionFamily($db,$account);
        foreach($fresh['ids'] as $id){
            if(isset($fresh['quotes'][$id])){
                $proof=Uc004MultilineUsocQuota::verify($db,$this->web,$account,$id,true);
                if($proof!==$fresh['quotes'][$id])throw SifException::conflict('UC004 approved USOC quote changed');
            }else Uc004MultilineUsocQuota::assertOrdinary($db,$account,$id);
        }
        ($this->checkpoint)();
        $this->boundInvoice=$account['uuid'];
    }

    /** Initial projection on the same lease: no second ownership acquisition. */
    public function project(array $invoice,array $payload):array
    {
        $this->assertPayload($payload);
        return (new Uc004MultilineWebProjection())->syncInitialOwned($this->sif,$this->web,
            $invoice['uuid_factura'],$this->plan['ids'],$this->checkpoint,$this);
    }

    public function assertProjection(PDO $sif,PDO $web,array $ids,string $invoice):string
    {
        if(!$this->active||$sif!==$this->sif||$web!==$this->web||$ids!==$this->plan['ids']||$invoice!==$this->boundInvoice)
            throw SifException::conflict('UC004 initial projection owner mismatch');
        ($this->checkpoint)();
        return $this->hash;
    }
}

