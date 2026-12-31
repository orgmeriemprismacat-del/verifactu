<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Repository\EnrollmentFundMovementRepository;
use Prisma\Sif\Repository\GiftRedemptionEvidenceReader;
use Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository as LogicalLots;

/** Selected-member wallet only. Shared receipts are not fungible family cash.
 * This reader is never a transfer, reservation or refund approval. */
final class StudentWalletFamilyEvidence
{
    /** Discovery precedes any WEB row lock so all family FLOW locks can be
     * acquired in numerical order. Repeat under the owning transactions. */
    public static function discover(PDO $web,int $id,string $dni):?array
    {
        $lock=$web->inTransaction()?' FOR SHARE':'';
        $q=$web->prepare('SELECT ID,IDPAG,TIPUS_INSC,TIPUS_DESC,`ANY`,MES,CURS,OBSERVACIONS,pag_observacions
            FROM inscripcions WHERE ID=? AND BINARY DNI=BINARY ?'.$lock);
        if (!$q->execute([$id,$dni])||count($rows=$q->fetchAll(PDO::FETCH_ASSOC))!==1)
            throw new \DomainException('Selected enrollment changed');
        $row=$rows[0];
        $q=$web->prepare('SELECT g.ID FROM regal g JOIN inscripcions i ON i.ID=g.USAT
            WHERE i.ID=? OR (? > 0 AND i.IDPAG=?) LIMIT 2'.$lock);
        if (!$q->execute([$id,$row['IDPAG'],$row['IDPAG']])) throw new \RuntimeException('Gift association unavailable');
        $linked=$q->fetchAll(PDO::FETCH_COLUMN)!==[];
        // A newly published REGAL destination can be awaiting the USAT CAS.
        // Never reinterpret its explicit original marker as ordinary cash.
        $marker=$row['TIPUS_INSC']==='I'&&stripos((string)$row['OBSERVACIONS'],'CURS REGAL')!==false
            &&trim((string)$row['pag_observacions'])!=='';
        $owner=self::classify($row['TIPUS_INSC'],$row['TIPUS_DESC'],$linked||$marker);
        if ($owner===null) return null;
        return CourseCancellationSpecialistLease::load($web,['enrollment_id'=>$id,'owner'=>$owner,
            'edition_id'=>sprintf('%s:%02d:%s',$row['ANY'],(int)$row['MES'],$row['CURS'])]);
    }

    public static function classify(mixed $type,mixed $discount,bool $gift):?string
    {
        $owners=[];
        if ($type==='P') $owners[]='PACK';
        if ($type==='G') $owners[]='GRUP';
        if ((string)$discount==='4') $owners[]='USOC';
        if ($type==='R'||$gift) $owners[]='REGAL';
        if (count($owners)>1) throw new \DomainException('Ambiguous wallet owner');
        return $owners[0]??null;
    }

    public static function baselineFamily(?array $scope):array
    {
        if ($scope===null || $scope['owner']==='REGAL'
            || ($scope['owner']==='USOC'&&$scope['members'][$scope['enrollment_id']]['usoc_model']==='AFFILIATE_DISCOUNT'))
            return [];
        $id=$scope['enrollment_id'];
        return [$id=>RefundRegistrationSharedFamily::normalize(['owner'=>$scope['owner'],
            'members'=>array_column($scope['members'],'edition','id')],$id)];
    }

    /** Only monetary selected members may enter the FAC044 free transfer.
     * REGAL is an entitlement, not an enrollment credit. A normal affiliate
     * discount is still an individual CURS receipt. */
    public static function transferFamilies(array $scopes,?int $multiDestination=null):array
    {
        if ($multiDestination!==null&&($multiDestination<1||!array_key_exists($multiDestination,$scopes)||count($scopes)<3))
            throw new \DomainException('REVIEW: invalid multi-origin family scope');
        $families=[];
        foreach ($scopes as $id=>$scope) {
            if ($scope===null) continue;
            if ($scope['enrollment_id']!==$id||$scope['owner']==='REGAL')
                throw new \DomainException('REVIEW: entitlement is not cash');
            $families+=self::baselineFamily($scope);
        }
        foreach ($families as $id=>$family)
            foreach ($scopes as $other=>$_)
                if ($id!==$other&&isset($family['members'][$other])) {
                    // Only two sources of an aggregate may share the exact
                    // native family. Direct transfers and the target remain
                    // disjoint; no family payment is treated as fungible.
                    if ($multiDestination===null||$id===$multiDestination||$other===$multiDestination
                        ||($families[$other]??null)!==$family
                        ||!is_int($scopes[$id]['idpag']??null)||$scopes[$id]['idpag']<1
                        ||$scopes[$id]['idpag']!==($scopes[$other]['idpag']??null))
                        throw new \DomainException('REVIEW: same commercial payment family');
                }
        return $families;
    }

    /** All family members are locked before WEB rows. The selected rows
     * alone are projected; sibling monetary states are never modified. */
    public static function transferLockIds(array $scopes,?int $multiDestination=null):array
    {
        $ids=array_keys($scopes);
        foreach (self::transferFamilies($scopes,$multiDestination) as $family)
            $ids=array_merge($ids,array_keys($family['members']));
        $ids=array_values(array_unique($ids));sort($ids,SORT_NUMERIC);
        if (count($ids)>200) throw new \DomainException('REVIEW: wallet family scope too large');
        return $ids;
    }

    /** Discover all prior inbound enrollment scopes before acquiring any
     * FLOW or WEB row locks. Include exhausted/reversed history: discovery
     * is a conservative lock set, never a proof of available funds. */
    public static function historyIds(PDO $sif,array $ids,bool $locked=false,bool $activeOnly=false):array
    {
        if ($locked&&!$sif->inTransaction()) throw new \LogicException('Locked history required');
        $queue=array_values(array_unique($ids));$seen=[];$edges=0;
        while ($queue!==[]) {
            $id=array_shift($queue);
            if (!is_int($id)||$id<1||$id>2147483647) throw new \DomainException('REVIEW: invalid wallet ancestor');
            if (isset($seen[$id])) continue;
            $seen[$id]=true;
            if (count($seen)>200) throw new \DomainException('REVIEW: transfer history too large');
            $rows=RefundRegistrationSql::rows($sif,"SELECT m.ID_INSC_ORIGEN FROM enrollment_fund_movement m
                WHERE m.ID_INSC_DESTI=? AND m.MOVEMENT_TYPE='INTERNAL_TRANSFER'"
                .($activeOnly?" AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r
                    WHERE r.MOVEMENT_TYPE='REVERSAL' AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT)":"")
                ." ORDER BY m.ID LIMIT 257".($locked?' FOR UPDATE':''),[$id]);
            $edges+=count($rows);
            if ($edges>256) throw new \DomainException('REVIEW: transfer history too large');
            foreach ($rows as $row) {
                $parent=$row['ID_INSC_ORIGEN'];
                if (!ctype_digit((string)$parent)||(int)$parent<1||(int)$parent===$id)
                    throw new \DomainException('REVIEW: invalid wallet ancestry');
                if (!isset($seen[(int)$parent])) $queue[]=(int)$parent;
            }
        }
        $all=array_keys($seen);sort($all,SORT_NUMERIC);return $all;
    }

    /** Discover only receipts touching this wallet/its ancestors, not all
     * unrelated transactions of other recipients. No sibling data is projected.
     * The exact map is re-read after acquiring all FLOW locks. */
    public static function accountingReceiptMembers(PDO $sif,array $history,bool $locked=false,?string $onlyPayment=null):array
    {
        if($history===[]||count($history)>200||($locked&&!$sif->inTransaction()))
            throw new \DomainException('REVIEW: invalid accounting discovery scope');
        $marks=implode(',',array_fill(0,count($history),'?'));
        $sql="SELECT m.UUID_PAYMENT,m.ID_INSC_DESTI FROM enrollment_fund_movement m
            JOIN payment_transaction p ON p.UUID_PAYMENT=m.UUID_PAYMENT
            WHERE m.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND p.TIPUS_MOVIMENT='CHARGE'
            AND p.ESTAT='CONFIRMED' AND (p.METODE='TRANSFERENCIA' OR p.SOURCE_CHANNEL='MIGRACIO')
            AND (p.DS_ORDER IS NULL OR p.DS_ORDER='')
            AND EXISTS (SELECT 1 FROM enrollment_fund_movement a WHERE a.UUID_PAYMENT=m.UUID_PAYMENT
                AND a.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND a.ID_INSC_DESTI IN ($marks))
            AND EXISTS (SELECT 1 FROM enrollment_fund_movement b WHERE b.UUID_PAYMENT=m.UUID_PAYMENT
                AND b.MOVEMENT_TYPE='EXTERNAL_ALLOCATION' AND b.ID_INSC_DESTI<>m.ID_INSC_DESTI)";
        if($onlyPayment!==null){$sql.=' AND m.UUID_PAYMENT=?';$history[]=$onlyPayment;}
        $rows=RefundRegistrationSql::rows($sif,$sql.' ORDER BY m.UUID_PAYMENT,m.ID LIMIT 1001'.($locked?' FOR UPDATE':''),$history);
        if(count($rows)>1000)throw new \DomainException('REVIEW: accounting receipt scope exceeds bound');
        $map=[];
        foreach($rows as $row){
            $pay=$row['UUID_PAYMENT'];$id=(int)$row['ID_INSC_DESTI'];
            if(!CourseReceiptOwnershipJournal::uuid($pay)||$id<1||$id>2147483647)
                throw new \DomainException('REVIEW: invalid accounting receipt member');
            $map[$pay][$id]=true;
        }
        foreach($map as &$members){$members=array_keys($members);sort($members,SORT_NUMERIC);}unset($members);
        ksort($map,SORT_STRING);
        return $map;
    }

    public static function accountingPlanIds(array $history,array $receipts):array
    {
        foreach($receipts as $members)$history=array_merge($history,$members);
        $history=array_values(array_unique($history));sort($history,SORT_NUMERIC);
        if(count($history)>200)throw new \DomainException('REVIEW: accounting member scope too large');
        return $history;
    }

    /** All ancestor WEB rows are locked in the same order as the FLOW
     * mutexes. An added ancestor requires restarting discovery, never
     * acquiring a smaller ID after the selected rows are already locked. */
    public static function lockHistory(PDO $sif,PDO $web,array $ids,array $history,array $additional=[]):void
    {
        $locks=array_values(array_unique(array_merge($history,$additional)));sort($locks,SORT_NUMERIC);
        if (count($locks)>200) throw new \DomainException('REVIEW: historical family scope too large');
        SensitiveDiscountPaymentFence::lockAndAssertIds($sif,$locks);
        if (self::historyIds($sif,$ids,true)!==$history)
            throw new \DomainException('REVIEW: wallet ancestry changed');
        foreach ($locks as $id) {
            $q=$web->prepare('SELECT ID FROM inscripcions WHERE ID=? FOR UPDATE');
            if (!$q->execute([$id])||(string)$q->fetchColumn()!==(string)$id||$q->fetchColumn()!==false)
                throw new \DomainException('REVIEW: missing historical enrollment');
        }
    }

    /** One representative per verified payment family for the existing
     * all-channel read lease. Sibling locks protect the origin, not access to
     * another student's wallet. No historical family is restated as cash. */
    public static function historicalReadPlan(PDO $web,int $selected,string $dni,array $history,?array $selectedScope):array
    {
        $order=array_values(array_unique(array_merge([$selected],$history)));
        $byPay=[];$reps=[];$families=[];$members=[];$shared=[];$idpags=[];
        foreach ($order as $id) {
            $q=$web->prepare('SELECT IDPAG,DNI FROM inscripcions WHERE ID=?'.($web->inTransaction()?' FOR SHARE':''));
            if (!$q->execute([$id])||count($rows=$q->fetchAll(PDO::FETCH_ASSOC))!==1
                ||!ctype_digit((string)$rows[0]['IDPAG'])||(int)$rows[0]['IDPAG']<1
                ||!is_string($rows[0]['DNI'])||trim($rows[0]['DNI'])==='')
                throw new \DomainException('REVIEW: historical enrollment payment identity unavailable');
            $pay=(int)$rows[0]['IDPAG'];
            if ($id===$selected&&$rows[0]['DNI']!==$dni) throw new \DomainException('Selected enrollment changed');
            if (isset($byPay[$pay])) {
                if (!isset($byPay[$pay]['members'][$id]))
                    throw new \DomainException('REVIEW: ambiguous historical payment scope');
                continue;
            }
            $scope=$id===$selected?$selectedScope:self::discover($web,$id,$rows[0]['DNI']);
            if (($scope['owner']??null)==='REGAL') throw new \DomainException('REVIEW: gift entitlement is not cash');
            if ($scope!==null&&($scope['idpag']!==$pay||!isset($scope['members'][$id])))
                throw new \DomainException('REVIEW: historical family changed');
            $family=self::baselineFamily($scope);
            $ids=$family===[]?[$id]:array_keys($family[$id]['members']);
            $byPay[$pay]=['members'=>array_fill_keys($ids,true)];
            $reps[]=$id;$families+=$family;
            foreach ($ids as $member) {
                if (isset($members[$member])) throw new \DomainException('REVIEW: overlapping historical families');
                $members[$member]=true;$idpags[$member]=$pay;
                if ($family!==[]) $shared[$member]=['idpag'=>$pay,'shared_family'=>$family[$id]];
            }
        }
        $locks=array_keys($members);sort($locks,SORT_NUMERIC);sort($reps,SORT_NUMERIC);
        ksort($families,SORT_NUMERIC);ksort($shared,SORT_NUMERIC);ksort($idpags,SORT_NUMERIC);
        if (count($locks)>200) throw new \DomainException('REVIEW: historical family scope too large');
        return ['representatives'=>$reps,'families'=>$families,'locks'=>$locks,'shared'=>$shared,'idpags'=>$idpags];
    }

    /** Logical source lots may represent a fiscal slice of one immutable
     * historical receipt. Verify the physical row and the exact durable
     * slice, instead of treating its logical UUID as a non-existent payment. */
    public static function assertLogicalHistoryRow(array $logical,array $physical,?array $slice):void
    {
        $lot=$logical['UUID_MOVEMENT']??null;$raw=$physical['UUID_MOVEMENT']??null;
        $amount=self::cents($logical['IMPORT']??null);$gross=self::cents($physical['IMPORT']??null);
        if(!CourseReceiptOwnershipJournal::uuid($lot)||!CourseReceiptOwnershipJournal::uuid($raw)
            ||($logical['ORIGINAL_UUID_MOVEMENT']??$lot)!==$raw||$amount===null||$gross===null
            ||$amount<=0||$amount>$gross)throw new \DomainException('REVIEW: invalid logical historical lot');
        foreach(['UUID_PAYMENT','MOVEMENT_TYPE','ID_INSC_ORIGEN','ID_INSC_DESTI','CURRENCY'] as $f)
            if(!array_key_exists($f,$logical)||!array_key_exists($f,$physical)||($logical[$f]===null)!==($physical[$f]===null)||(string)$logical[$f]!==(string)$physical[$f])
                throw new \DomainException('REVIEW: physical historical receipt differs');
        if($lot===$raw){
            if($slice!==null||$amount!==$gross)throw new \DomainException('REVIEW: unexpected historical slice');
            if($logical['MOVEMENT_TYPE']==='INTERNAL_TRANSFER')foreach(['UUID_OPERATION','SOURCE_UUID_FACTURA','DESTINATION_UUID_FACTURA'] as $f)
                if(!array_key_exists($f,$logical)||!array_key_exists($f,$physical)||$logical[$f]!==$physical[$f])
                    throw new \DomainException('REVIEW: historical transfer scope differs');
            return;
        }
        if($logical['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||$slice===null
            ||($slice['UUID_LOT']??null)!==$lot||($slice['UUID_MOVEMENT']??null)!==$raw
            ||($slice['UUID_FACTURA']??null)!==($logical['UUID_FACTURA']??null)
            ||(int)($slice['ID_FACTURA_LINIA']??0)!==(int)($logical['ID_FACTURA_LINIA']??0)
            ||self::cents($slice['IMPORT']??null)!==$amount
            ||LogicalLots::lotUuid($raw,(int)$slice['ID_FACTURA_LINIA'])!==$lot)
            throw new \DomainException('REVIEW: historical fiscal slice differs');
    }
    private static function logicalHistoryRow(PDO $sif,string $lot):array
    {
        $q=LogicalLots::prepareRead($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2');
        if(!$q||!$q->execute([$lot])||count($rows=$q->fetchAll(PDO::FETCH_ASSOC))!==1)
            throw new \DomainException('REVIEW: missing historical lot');
        $logical=$rows[0];$raw=$logical['ORIGINAL_UUID_MOVEMENT']??$lot;
        $physical=RefundRegistrationSql::rows($sif,'SELECT * FROM enrollment_fund_movement WHERE UUID_MOVEMENT=? LIMIT 2 FOR UPDATE',[$raw]);
        if(count($physical)!==1)throw new \DomainException('REVIEW: missing physical historical movement');
        $slice=null;
        if($raw!==$lot){
            $slices=RefundRegistrationSql::rows($sif,'SELECT UUID_LOT,UUID_MOVEMENT,UUID_FACTURA,ID_FACTURA_LINIA,IMPORT
                FROM historical_fund_fiscal_slice WHERE UUID_LOT=? LIMIT 2 FOR UPDATE',[$lot]);
            if(count($slices)!==1)throw new \DomainException('REVIEW: missing historical fiscal slice');
            $slice=$slices[0];
        }
        self::assertLogicalHistoryRow($logical,$physical[0],$slice);
        if(!$q->execute([$lot])||$q->fetchAll(PDO::FETCH_ASSOC)!==[$logical])
            throw new \DomainException('REVIEW: historical logical lot changed');
        return $logical;
    }

    /** Recheck the terminal edge under the same locks at fiscal handoff.
     * historicalReceipt verifies the full DAG, live receipt and consent earlier. */
    public static function assertFiscalArrival(PDO $db,string $lot,array $root,int $member):void
    {
        $move=self::logicalHistoryRow($db,$lot);
        if($move['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'||(int)$move['ID_INSC_DESTI']!==$member
            ||$move['DESTINATION_UUID_FACTURA']!==$root['current_invoice_uuid']
            ||$move['CURRENCY']!=='EUR'||$move['UUID_MOVEMENT']!==$lot)
            throw new \DomainException('REVIEW: fiscal arrival differs');
        StudentWalletDirectTransfer::historicalChild($db,$move,$root['root_movement_uuid']);
    }

    /** A later transfer consumes ONLY the current residual lot. Walk the
     * actual immutable parent DAG; every previous scoped operation must have
     * its original signed scope and complete projection ACK. The original
     * receipt's live approval is then revalidated, not copied from the old
     * transfer or inferred from the current student's DNI. */
    private static function historicalReceipt(PDO $sif,PDO $web,string $lot,array $root,array $source,array $providers,?StudentWalletHistoricalReadEvidence $historicalRead=null):array
    {
        $physical=$root['root_movement_uuid']??null;$original=$root['root_enrollment_id']??null;
        if (!CourseReceiptOwnershipJournal::uuid($physical)||$lot===$physical
            ||($root['incoming_transfer_uuid']??null)!==$lot||!is_int($original)||$original<1
            ||!CourseReceiptOwnershipJournal::uuid($root['current_invoice_uuid']??null)
            ||!is_int($root['remaining_cents']??null)||$root['remaining_cents']<1)
            throw new \DomainException('REVIEW: missing incoming lot identity');
        $queue=[$lot];$seen=[];$rootRow=null;
        while ($queue!==[]) {
            $id=array_pop($queue);
            if (isset($seen[$id])) continue;
            $seen[$id]=true;
            if (count($seen)>256) throw new \DomainException('REVIEW: excessive wallet ancestry');
            $m=self::logicalHistoryRow($sif,$id);
            if ($id===$physical) {
                if ($m['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||(int)$m['ID_INSC_DESTI']!==$original
                    ||$m['UUID_PAYMENT']!==$root['uuid_payment']||$m['UUID_FACTURA']!==$root['uuid_factura']
                    ||(int)$m['ID_FACTURA_LINIA']!==$root['line_id']||$m['CURRENCY']!=='EUR')
                    throw new \DomainException('REVIEW: original receipt differs');
                $rootRow=$m;continue;
            }
            if ($m['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'||($id===$lot&&((int)$m['ID_INSC_DESTI']!==$source['enrollment_id']
                ||($historicalRead!==null?$historicalRead->scope($sif,$m)['destination']:$m['DESTINATION_UUID_FACTURA'])!==$root['current_invoice_uuid'])))
                throw new \DomainException('REVIEW: unsupported incoming provenance');
            if ($historicalRead!==null&&TransitionalEnrollmentFundSnapshot::currentInvoiceScope($m)===null) {
                // The native legacy producer proves the complete graph and
                // fiscal binding. traceRoot independently checks exact parts,
                // unique root and the active residual before this owner read.
                $historicalRead->scope($sif,$m);
                $q=LogicalLots::prepareRead($sif,"SELECT UUID_SOURCE_MOVEMENT FROM enrollment_fund_movement_provenance
                    WHERE UUID_MOVEMENT=? AND RELATION_TYPE='CONSUMES' ORDER BY ORDRE,ID LIMIT 257 FOR UPDATE");
                if (!$q||!$q->execute([$id])) throw new \DomainException('REVIEW: missing legacy transfer parents');
                $parts=$q->fetchAll(PDO::FETCH_ASSOC);
                if ($parts===[]||count($parts)>256) throw new \DomainException('REVIEW: missing legacy transfer parents');
                foreach ($parts as $part) $queue[]=$part['UUID_SOURCE_MOVEMENT'];
            } else {
                $child=StudentWalletDirectTransfer::historicalChild($sif,$m,$physical);
                foreach (array_keys($child['parts']) as $parent) $queue[]=$parent;
            }
        }
        if ($rootRow===null) throw new \DomainException('REVIEW: original receipt absent');
        return self::originalHistoricalReceipt($sif,$web,$lot,$root,$source,$providers,$rootRow,$historicalRead);
    }

    /** Revalidate a physical allocation independently of the receiving lot.
     * The mixed historical reader calls this once for each exact root share. */
    private static function originalHistoricalReceipt(PDO $sif,PDO $web,string $lot,array $root,array $source,array $providers,array $rootRow,?StudentWalletHistoricalReadEvidence $historicalRead):array
    {
        $physical=$root['root_movement_uuid'];$original=$root['root_enrollment_id'];
        if ($rootRow['MOVEMENT_TYPE']!=='EXTERNAL_ALLOCATION'||(int)$rootRow['ID_INSC_DESTI']!==$original
            ||$rootRow['UUID_PAYMENT']!==$root['uuid_payment']||$rootRow['UUID_FACTURA']!==$root['uuid_factura']
            ||(int)$rootRow['ID_FACTURA_LINIA']!==$root['line_id']||$rootRow['CURRENCY']!=='EUR')
            throw new \DomainException('REVIEW: original receipt differs');
        // Original commercial ownership must be revalidated independently.
        // Complex shared-root attribution needs its specialist proof; never
        // degrade a REGAL/USOC entity receipt to an individual certificate.
        $historical=self::historicalMember($web,$original,$source['enrollment_id']);
        $baseline=$historicalRead!==null?$historicalRead->sharedBaseline($original):[];
        if($baseline===[]&&(string)$historical['TIPUS_DESC']==='4'){
            $family=self::discover($web,$original,(string)$historical['DNI']);
            $baseline=self::historicalUsocBaseline($family,$original);
            CourseCancellationSpecialistLease::assertIdlePay($sif,$family);
        }
        $ownerRow=self::lockedMember($web,$original,$baseline);
        if(isset($baseline['shared_family'])){
            if ($baseline['shared_family']['owner']==='USOC') self::assertUsocObligation($sif,$ownerRow);
            (new TransitionalEnrollmentPaymentProjection())->assertNoPending($sif,array_keys($baseline['shared_family']['members']));
        }
        $originalCents=self::cents($rootRow['IMPORT']);
        if ($originalCents===null||$originalCents<$root['remaining_cents']) throw new \DomainException('REVIEW: invalid original receipt amount');
        $originalRoot=$root;
        unset($originalRoot['incoming_transfer_uuid']);
        $originalRoot['remaining_cents']=$originalCents;
        $originalRoot['current_invoice_uuid']=$root['uuid_factura'];
        // Re-enter only with the direct, locked original allocation. The
        // specialist requires the native STUDENT invoice before either the
        // accounting or TPV certificate can establish the economic owner.
        $proof=self::transferReceipt($sif,$web,$baseline,$physical,$originalRoot,$ownerRow,$providers,$historicalRead);
        if (TransitionalEnrollmentCommercialEvidence::verifiedOwner($physical,$originalRoot,$ownerRow,null,$proof)===null)
            throw new \DomainException('REVIEW: original receipt approval no longer current');
        // Rebind the independently verified physical owner to the current
        // residual. The next destination still needs its own live consent.
        $proof['lot_uuid']=$lot;$proof['current_enrollment_id']=$source['enrollment_id'];
        $proof['current_idpag']=$source['idpag'];$proof['remaining_cents']=$root['remaining_cents'];
        return $proof;
    }

    /** Student identity limits visibility of historical arrivals; it is not
     * the approval of the economic holder. */
    private static function historicalMember(PDO $web,int $original,int $selected):array
    {
        $q=$web->prepare("SELECT a.ID,a.DNI,a.TIPUS_DESC FROM inscripcions a JOIN inscripcions b ON BINARY a.DNI=BINARY b.DNI
            WHERE a.ID=? AND b.ID=? AND TRIM(a.DNI)<>''
            AND NOT EXISTS (SELECT 1 FROM regal g WHERE g.USAT=a.ID) FOR UPDATE");
        if (!$q->execute([$original,$selected])||count($historical=$q->fetchAll(PDO::FETCH_ASSOC))!==1)
            throw new \DomainException('REVIEW: historical individual owner scope differs');
        return $historical[0];
    }

    /** Verify an original atomic compensation lot, not a CHARGE and not an
     * invented cash payer. Its entire credit-holder chain is re-read. */
    private static function verifyHistoricalCompensation(PDO $sif,PDO $web,array $root,array $source,StudentWalletHistoricalReadEvidence $read):bool
    {
        $physical=$root['root_movement_uuid']??null;$member=$root['root_enrollment_id']??null;
        if(!CourseReceiptOwnershipJournal::uuid($physical)||!is_int($member)||$member<1
            ||!is_int($root['remaining_cents']??null)||$root['remaining_cents']<1)
            throw new \DomainException('REVIEW: historical compensation root differs');
        self::historicalMember($web,$member,$source['enrollment_id']);
        $row=self::logicalHistoryRow($sif,$physical);
        if($row['MOVEMENT_TYPE']!=='COMPENSATION_ALLOCATION'||self::cents($row['IMPORT'])<$root['remaining_cents'])
            throw new \DomainException('REVIEW: historical compensation amount differs');
        $expected=$root;unset($expected['current_invoice_uuid'],$expected['remaining_cents'],$expected['incoming_transfer_uuid']);
        if(TransitionalEnrollmentFundSnapshot::compensationRoot($sif,$row,$read)!==$expected
            ||!CourseReceiptOwnershipJournal::sha($root['credit_owner_key']??null))
            throw new \DomainException('REVIEW: historical compensation owner changed');
        $read->restrict();
        return true;
    }

    private static function verifyCompensationArrival(PDO $sif,PDO $web,string $lot,array $root,array $source,StudentWalletHistoricalReadEvidence $read):bool
    {
        $movement=self::logicalHistoryRow($sif,$lot);
        if(($root['incoming_transfer_uuid']??null)!==$lot||$movement['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'
            ||(int)$movement['ID_INSC_DESTI']!==$source['enrollment_id']
            ||$read->scope($sif,$movement)['destination']!==($root['current_invoice_uuid']??null)
            ||self::cents($movement['IMPORT'])<($root['remaining_cents']??PHP_INT_MAX))
            throw new \DomainException('REVIEW: compensation arrival differs');
        return self::verifyHistoricalCompensation($sif,$web,$root,$source,$read);
    }

    /** Only the typed read adapter can consume the exact partition produced
     * by traceRoot. No synthetic owner of an aggregate lot is returned. */
    private static function verifyMixedHistoricalReceipt(PDO $sif,PDO $web,string $lot,array $root,array $source,array $providers,StudentWalletHistoricalReadEvidence $read):bool
    {
        $parts=$root['historical_receipt_parts'];
        TransitionalEnrollmentFundSnapshot::assertHistoricalWholeLot($root['remaining_cents'],$parts);
        if (($root['incoming_transfer_uuid']??null)!==$lot) throw new \DomainException('REVIEW: mixed lot identity differs');
        $movement=self::logicalHistoryRow($sif,$lot);
        if ($movement['MOVEMENT_TYPE']!=='INTERNAL_TRANSFER'||(int)$movement['ID_INSC_DESTI']!==$source['enrollment_id']
            ||TransitionalEnrollmentFundSnapshot::currentInvoiceScope($movement)!==null
            ||$read->scope($sif,$movement)['destination']!==$root['current_invoice_uuid']
            ||self::cents($movement['IMPORT'])!==$root['remaining_cents'])
            throw new \DomainException('REVIEW: mixed historical arrival differs');
        foreach ($parts as $physical=>$part) {
            $original=$part['root']+['remaining_cents'=>$part['cents']];
            if(isset($original['compensation_receipt_uuid']))
                self::verifyHistoricalCompensation($sif,$web,$original,$source,$read);
            else self::originalHistoricalReceipt($sif,$web,$lot,$original,$source,$providers,self::logicalHistoryRow($sif,$physical),$read);
            // originalHistoricalReceipt throws unless the original independent
            // approval is current and bound to the exact physical allocation.
        }
        return true;
    }

    /** Routing only. A financed student must pass the native receipt
     * verifier, even when the remaining amount equals the entity quota. */
    public static function historicalUsocBaseline(?array $family,int $original):array
    {
        $member=$family['members'][$original]??null;
        if(($family['owner']??null)!=='USOC'||($family['enrollment_id']??null)!==$original
            ||!is_array($member)||count($family['members'])!==1||($member['id']??null)!==$original
            ||!is_int($family['idpag']??null)||$family['idpag']<1||($member['idpag']??null)!==$family['idpag']
            ||($family['gift_id']??null)!==null)
            throw new \DomainException('REVIEW: invalid historical USOC membership');
        return match($member['usoc_model']??null){
            'AFFILIATE_DISCOUNT'=>[],
            'ENTITY_FINANCING'=>['idpag'=>$family['idpag'],'shared_family'=>self::baselineFamily($family)[$original]],
            default=>throw new \DomainException('REVIEW: unidentified historical USOC model')
        };
    }

    public static function lockedMember(PDO $web,int $id,?array $baseline=null):array
    {
        if (!isset($baseline['shared_family'])) return TransitionalEnrollmentCommercialEvidence::lockedIndividual($web,$id);
        $scope=RefundRegistrationSharedFamily::web($web,$id,$baseline['idpag'],$baseline['shared_family']);
        $q=$web->prepare('SELECT `INSC CURS` FROM inscripcions WHERE ID=? FOR UPDATE');
        if (!$q->execute([$id])||count($states=$q->fetchAll(PDO::FETCH_COLUMN))!==1
            ||!in_array((string)$states[0],['0','1','M','X','C'],true))
            throw new \DomainException('REVIEW: invalid wallet member state');
        $member=$scope['members'][$id];
        return ['enrollment_id'=>$id,'idpag'=>$scope['idpag'],'state'=>(string)$states[0],
            'payment_cents'=>$member['payment_cents'],'price_cents'=>$member['price_cents']];
    }

    /** Same exact original receipt and current independent approval used by
     * the consent journal, extended only to an attested selected family
     * member. No shared payer inference, historical overlay or incoming lot. */
    public static function transferReceipt(PDO $sif,PDO $web,array $baseline,string $lot,array $root,array $source,array $providers,?StudentWalletHistoricalReadEvidence $historicalRead=null):array
    {
        $id=$source['enrollment_id'];
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        if (isset($root['incoming_transfer_uuid']))
            return self::historicalReceipt($sif,$web,$lot,$root,$source,$providers,$historicalRead);
        if (!isset($baseline['shared_family'])) {
            return CourseTermsFundEvidence::verifiedReceiptReader($providers['ownership_receipt_approval'],true,
                $providers['ownership_accounting_receipt_approval']??null,$historicalRead)($sif,$web,$lot,$root,$source);
        }
        $scope=RefundRegistrationSharedFamily::web($web,$id,$baseline['idpag'],$baseline['shared_family']);
        if (($root['root_movement_uuid']??null)!==$lot||($root['root_enrollment_id']??null)!==$id
            ||isset($root['incoming_transfer_uuid'])||!CourseReceiptOwnershipJournal::uuid($root['current_invoice_uuid']??null)
            ||$root['current_invoice_uuid']!==($root['uuid_factura']??null))
            throw new \DomainException('REVIEW: family lot is not a direct receipt');
        if ($scope['owner']==='USOC')
            RefundRegistrationSharedFamily::assertStudentInvoice($sif,$id,$scope['idpag'],$root['uuid_factura']);
        $accounting=$providers['ownership_accounting_receipt_approval']??null;
        $bank=$accounting instanceof \Closure?AccountingReceiptOwnership::read($sif,$web,$lot,$root,$source,$accounting,
            $historicalRead!==null?$baseline['shared_family']:null,$historicalRead):null;
        if ($bank!==null) {
            if (TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$bank)===null)
                throw new \DomainException('REVIEW: unverified accounting owner');
            return $bank;
        }
        // Native specialist receipt verification checks full original charge,
        // exact owner certificates and student/entity separation.
        $native=CourseCancellationSpecialistFac044::verifiedReceiptOwner($sif,$web,$scope,$lot,$root);
        $r=(new LateDiscountVerifiedReceiptPayerReader())->receiptScope($sif,$root['uuid_payment'],$id,false);
        $g=$r['global'];$route=$r['route'];
        if (RefundRegistrationSharedFamily::fromParts($sif,[['source_enrollment_id'=>$id,
            'origin_payment_uuids'=>[$root['uuid_payment']],'uuid_factura'=>$root['uuid_factura']]],$id,$scope['idpag'])!==$baseline['shared_family'])
            throw new \DomainException('REVIEW: frozen receipt membership changed');
        $owner=(new SharedReceiptVerifiedOwnerResolver())->resolve($sif,$route,$r['expected'],true)['owners'][$id]??null;
        if (!is_array($owner)||!is_int($g['by_enrollment_recorded'][$id]??null)
            ||!CourseReceiptOwnershipJournal::sha($g['snapshot_fingerprint']??null)
            ||($owner['certificate_fingerprint']??null)!==$native['certificate_fingerprint']
            ||hash('sha256',$owner['type'].'|'.$owner['ref'])!==$native['owner_key'])
            throw new \DomainException('REVIEW: family receipt certificate changed');
        $rows=(new EnrollmentFundMovementRepository(new UuidGenerator()))->findLogicalExternalAllocationsForPayment($sif,$root['uuid_payment'],true);
        $matched=array_values(array_filter($rows,static fn(array $m):bool=>$m['UUID_MOVEMENT']===$lot));
        if (count($matched)!==1||count($rows)>200) throw new \DomainException('REVIEW: missing family receipt root');
        $m=$matched[0];$original=self::cents($m['IMPORT']);
        if ($m['UUID_PAYMENT']!==$root['uuid_payment']||$m['UUID_FACTURA']!==$root['uuid_factura']
            ||(string)$m['ID_FACTURA_LINIA']!==(string)$root['line_id']||(string)$m['ID_INSC_DESTI']!==(string)$id
            ||$m['CURRENCY']!=='EUR'||$original===null||$original<$root['remaining_cents'])
            throw new \DomainException('REVIEW: family receipt root differs');
        $proof=['verified'=>true,'evidence_source'=>$owner['evidence_source'],'evidence_ref'=>$owner['evidence_ref'],
            'owner_key'=>$native['owner_key'],'lot_uuid'=>$lot,'root_movement_uuid'=>$lot,'uuid_payment'=>$root['uuid_payment'],
            'uuid_factura'=>$root['uuid_factura'],'line_id'=>$root['line_id'],'root_enrollment_id'=>$id,
            'current_enrollment_id'=>$id,'current_idpag'=>$scope['idpag'],'remaining_cents'=>$root['remaining_cents']];
        $anchors=['certificate_fingerprint'=>$native['certificate_fingerprint'],'coverage_fingerprint'=>$g['snapshot_fingerprint']];
        $approval=$proof+$anchors+['confirmed_charge_cents'=>$g['confirmed_charge_cents'],'original_lot_cents'=>$original,
            'original_idpag'=>$scope['idpag'],'receipt_reference'=>$route['receipt_reference'],'uuid_operation'=>$r['operation']];
        if (isset($owner['managed_approval'])) $approval['managed_approval']=$owner['managed_approval'];
        if (TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof)===null
            ||($providers['ownership_receipt_approval'])($sif,$web,$approval)!==true)
            throw new \DomainException('REVIEW: family receipt approval not current');
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        return $proof+['_private_receipt'=>$anchors];
    }

    /** Member-specific commercial evidence, including authenticated consent
     * for the whole candidate lot and same owner at the intended destination. */
    public static function transferEvidence(PDO $web,array $providers,array $baseline,bool $fiscalPartition=false,?StudentWalletHistoricalReadEvidence $historicalRead=null,?int $firstTarget=null,?string $request=null):\Closure
    {
        // A historical wallet reader is source-only. It never uses the
        // commercial destination provider; do not instantiate a writer's
        // consent service for this read. Mutating paths are unchanged.
        $individual=$historicalRead===null?CourseTermsFundEvidence::commercialEvidence($web,$providers):null;
        $consent=$historicalRead===null?$providers['destination_consent_service']->provider():null;
        return static function(PDO $sif,int $id,array $roots,?int $destination=null)use($web,$providers,$baseline,$individual,$consent,$fiscalPartition,$historicalRead,$firstTarget,$request):array {
            if ($historicalRead!==null&&$destination!==null) throw new \DomainException('Historical wallet evidence is read only');
            if (!isset($baseline[$id])||($destination!==null&&!isset($baseline[$destination])))
                throw new \DomainException('REVIEW: unexpected family endpoint');
            $incoming=false;
            foreach ($roots as $root) if (isset($root['incoming_transfer_uuid'])) {$incoming=true;break;}
            if ($historicalRead===null&&!$incoming&&!isset($baseline[$id]['shared_family'])&&($destination===null||!isset($baseline[$destination]['shared_family'])))
                {
                $ordinary=$individual($sif,$id,$roots,$destination);
                if (!$fiscalPartition||$destination===null||!in_array(false,$ordinary['verified_lots'],true)) return $ordinary;
            }
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
            $source=self::lockedMember($web,$id,$baseline[$id]);
            $target=$destination===null?null:self::lockedMember($web,$destination,$baseline[$destination]);
            if (($baseline[$id]['shared_family']['owner']??null)==='USOC') {
                $first=$id===$firstTarget&&$request!==null&&$destination===null
                    ?Fac044UsocStudentTransfer::quote($sif,$web,$id,$baseline[$id],$request):null;
                if($historicalRead!==null&&$destination===null&&$incoming)
                    $first=Fac044UsocStudentTransfer::quote($sif,$web,$id,$baseline[$id],null);
                if($first===null)self::assertUsocObligation($sif,$source);
            }
            if ($target!==null&&($baseline[$destination]['shared_family']['owner']??null)==='USOC') {
                $first=$destination===$firstTarget&&$request!==null
                    ?Fac044UsocStudentTransfer::quote($sif,$web,$destination,$baseline[$destination],$request):null;
                if($first===null)self::assertUsocObligation($sif,$target);
            }
            $protection=($providers['protection'])($sif,$web,$source);
            $protected=TransitionalEnrollmentCommercialEvidence::protectedAmount($source,is_array($protection)?$protection:[]);
            $verified=[];$owners=[];$byLot=[];
            foreach ($roots as $lot=>$root) {
                if (isset($root['historical_receipt_parts'])) {
                    if ($historicalRead===null||$destination!==null) throw new \DomainException('REVIEW: mixed historical lot is read only');
                    $verified[$lot]=self::verifyMixedHistoricalReceipt($sif,$web,$lot,$root,$source,$providers,$historicalRead);
                    continue;
                }
                if(isset($root['compensation_receipt_uuid'])){
                    if($historicalRead===null||$destination!==null||!isset($root['incoming_transfer_uuid']))
                        throw new \DomainException('REVIEW: indirect compensation is read only');
                    $verified[$lot]=self::verifyCompensationArrival($sif,$web,$lot,$root,$source,$historicalRead);
                    continue;
                }
                $proof=self::transferReceipt($sif,$web,$baseline[$id],$lot,$root,$source,$providers,$historicalRead);
                $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,null,$proof);
                if ($owner!==null&&$target!==null) {
                    $anchors=$proof['_private_receipt']??null;unset($proof['_private_receipt']);
                    $grant=$consent($sif,$web,$lot,$root,$source,$target,$owner,$proof,$anchors);
                    $owner=TransitionalEnrollmentCommercialEvidence::verifiedOwner($lot,$root,$source,$target,$proof+$grant);
                }
                $verified[$lot]=$owner!==null;
                if ($owner!==null) {$owners[$owner]=true;$byLot[$lot]=$owner;}
            }
            $partition=[];
            if ($destination!==null&&count($owners)>1) {
                if ($fiscalPartition&&count($byLot)===count($roots)) {
                    ksort($byLot,SORT_STRING);$partition=['fiscal_owners_by_lot'=>$byLot];
                } else $verified=array_fill_keys(array_keys($roots),false);
            }
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
            return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,'verified_lots'=>$verified,
                'verified_destination_enrollment_id'=>$destination]+$partition;
        };
    }

    public static function assertUsocObligation(PDO $sif,array $row):void
    {
        $case=(new \Prisma\Sif\Repository\UsocFinancingCaseRepository(new UuidGenerator()))
            ->findByInscriptionAndIdpag($sif,$row['enrollment_id'],$row['idpag'],true);
        if (!is_array($case)||self::cents($case['STUDENT_AMOUNT']??null)!==$row['price_cents'])
            throw new \DomainException('USOC student obligation differs');
    }

    /** Gift entitlement does not establish a cash balance for its holder.
     * No gift identity, buyer or purchase amount is returned. */
    public static function gift(PDO $sif,PDO $web,array $scope):array
    {
        CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
        CourseCancellationSpecialistLease::assertIdlePay($sif,$scope);
        $id=$scope['enrollment_id'];
        return in_array((new GiftRedemptionEvidenceReader())->read($web,$sif,$id,$scope['gift_id']),
            [GiftRedemptionEvidenceReader::VERIFIED,GiftRedemptionEvidenceReader::RIGHT_TRANSFERRED],true)
            ?StudentWalletSummary::giftEntitlement($id):StudentWalletSummary::review($id);
    }

    /** Current source obligation and direct member roots under the same
     * transactions/fence. Independent evidence is still mandatory. */
    public static function evidence(PDO $web,array $providers,array $scope):\Closure
    {
        $protect=$providers['protection']??null;
        if (!$protect instanceof \Closure) throw new \LogicException('Wallet protection provider unavailable');
        return static function(PDO $sif,int $id,array $roots,?int $destination=null)use($web,$protect,$scope):array {
            if ($destination!==null||$scope['enrollment_id']!==$id
                ||!in_array($scope['owner'],['PACK','GRUP','USOC'],true))
                throw new \DomainException('Shared wallet is not a debit permit');
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            $sessions=PendingRefundRegistration::devSessionIdentity($sif,$web);
            $member=$scope['members'][$id];
            $q=$web->prepare('SELECT `INSC CURS` FROM inscripcions WHERE ID=? FOR UPDATE');
            if (!$q->execute([$id])||count($states=$q->fetchAll(PDO::FETCH_COLUMN))!==1)
                throw new \DomainException('Wallet member state unavailable');
            $source=['enrollment_id'=>$id,'idpag'=>$scope['idpag'],'state'=>(string)$states[0],
                'payment_cents'=>$member['payment_cents'],'price_cents'=>$member['price_cents']];
            // USOC entity funding and student cash are separate. Do not treat
            // any entity funding as a student residual, even if WEB is mixed.
            if ($scope['owner']==='USOC') {
                self::assertUsocObligation($sif,$source);
            }
            $proof=$protect($sif,$web,$source);
            $protected=TransitionalEnrollmentCommercialEvidence::protectedAmount($source,is_array($proof)?$proof:[]);
            CourseReceiptOwnershipJournal::assertEvidenceConnections($sif,$web);
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
            $verified=[];
            foreach ($roots as $lot=>$root) {
                $owner=CourseCancellationSpecialistFac044::verifiedReceiptOwner($sif,$web,$scope,$lot,$root);
                $verified[$lot]=CourseReceiptOwnershipJournal::sha($owner['certificate_fingerprint']??null);
            }
            PendingRefundRegistration::assertDevSessionIdentity($sif,$web,$sessions);
            return ['web_cents'=>$source['payment_cents'],'protected_cents'=>$protected,'verified_lots'=>$verified];
        };
    }

    private static function cents(mixed $value):?int
    {
        if ((!is_string($value)&&!is_int($value))||preg_match('/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/D',(string)$value,$m)!==1)
            return null;
        return (int)$m[1]*100+(int)str_pad($m[2]??'',2,'0');
    }
}
