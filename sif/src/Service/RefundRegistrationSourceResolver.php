<?php

declare(strict_types=1);
namespace Prisma\Sif\Service;

use PDO;
use Prisma\Sif\Exception\SifException;

/** Read and lock the attested money origins. Fiscal recipient is never an ownership proof. */
final class RefundRegistrationSourceResolver
{
    public static function cents(mixed $value): int
    {
        if (!is_string($value) || !preg_match('/^(0|[1-9][0-9]{0,9})\.([0-9]{2})$/D', $value, $match)) {
            throw SifException::conflict('Refund money must be an exact decimal amount');
        }
        return (int) $match[1] * 100 + (int) $match[2];
    }

    public static function amount(int $cents): string
    {
        if ($cents < 0) throw SifException::conflict('Negative refund money is not allowed');
        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** A signed part belongs to exactly one economic owner. USOC entity
     * is not a student's enrollment lot even though it identifies the member. */
    public static function kind(array $p):string
    {
        if(array_key_exists('usoc_entity_account',$p)){
            if($p['usoc_entity_account']!==true||array_key_exists('uc004_entity_line',$p))
                throw SifException::conflict('Invalid USOC entity source selector');
            return 'USOC';
        }
        if(array_key_exists('uc004_entity_line',$p))
            return (isset($p['credit_ownership_bindings'])||Fac044OriginalTpvReturn::independentPart($p))?'FREE':'NATIVE';
        return 'MEMBER';
    }

    public static function selectKind(array $evidence,string $kind):array
    {
        $parts=array_values(array_filter($evidence['allocations']??[],static fn($p)=>is_array($p)&&self::kind($p)===$kind));
        return self::slice($evidence,$parts);
    }

    public static function slice(array $evidence,array $parts):array
    {
        if($parts===($evidence['allocations']??null))return $evidence;
        $evidence['allocations']=$parts;
        $evidence['amount']=self::amount(array_sum(array_map(static fn($p)=>self::cents($p['amount']??null),$parts)));
        return $evidence;
    }

    public static function subset(array $evidence,bool $entity):array
    {
        return self::slice($evidence,array_values(array_filter($evidence['allocations']??[],
            static fn($p)=>is_array($p)&&(self::kind($p)!=='MEMBER')===$entity)));
    }

    public static function specialist(array $evidence):array
    {
        return self::slice($evidence,array_values(array_filter($evidence['allocations']??[],
            static fn($p)=>is_array($p)&&in_array(self::kind($p),['FREE','USOC'],true))));
    }

    public static function applicationIdentity(array $part):string
    {
        if(array_key_exists('uuid_application',$part)){
            self::uuid($part['uuid_application']);
            if(!isset($part['credit_ownership_bindings'])||!in_array(self::kind($part),['FREE','USOC'],true))
                throw SifException::conflict('Application selector requires an independent credit part');
            return $part['uuid_application'];
        }
        $bindings=$part['credit_ownership_bindings']??null;
        return is_array($bindings)&&is_array($bindings[0]??null)?($bindings[0]['uuid_credit']??'DIRECT'):'DIRECT';
    }

    /** Complete signed receipt, independently grouped into fiscal allocations.
     * Each credit application is an explicit part with its own amount. */
    public function receiptPlan(array $evidence):array
    {
        RefundRegistrationReservationScope::selectors($evidence['allocations']??[]);
        $entity=self::subset($evidence,true);
        if($entity['allocations']===[])return $this->plan($evidence);
        if(($evidence['version']??null)!=='UC028-EXTERNAL-REFUND-v1'||($evidence['status']??null)!=='SETTLED'
            ||($evidence['currency']??null)!=='EUR'||!is_array($evidence['allocations']??null)
            ||!array_is_list($evidence['allocations']))throw SifException::conflict('Invalid UC004 settled receipt header');
        $member=self::subset($evidence,false);
        $plan=$member['allocations']===[]?['parts'=>[],'allocations'=>[],'amount'=>'0.00']:$this->plan($member);
        $directFree=Fac044OriginalTpvReturn::receiptDestination($evidence['beneficiary']['type']??null);
        if($directFree){
            Fac044OriginalTpvReturn::assertEvidence($evidence);
            if(count($entity['allocations'])!==1||$member['allocations']!==[]||!Fac044OriginalTpvReturn::independentPart($entity['allocations'][0]))
                throw SifException::conflict('A direct independent receipt cannot be mixed');
        }
        if(($evidence['environment']??null)!=='development'||(!$directFree&&!in_array($evidence['beneficiary']['type']??null,['PERSON','ENTITY'],true))
            ||!in_array($evidence['method']??null,['TRANSFERENCIA','REDSYS'],true)
            ||count($entity['allocations'])+count($member['allocations'])!==count($evidence['allocations'])
            ||count($evidence['allocations'])>50)throw SifException::conflict('Invalid UC004 receipt scope');
        $totals=[];$rootKinds=[];
        foreach($plan['allocations'] as $a){$totals[$a['uuid_factura']]=self::cents($a['amount']);$rootKinds[$a['uuid_factura']]='MEMBER';}
        $seen=[];
        foreach($entity['allocations'] as $p){
            self::uuid($p['uuid_factura']??null);
            $kind=self::kind($p);$root=$p['uuid_factura'];$origins=$p['origin_payment_uuids']??null;
            $indirect=isset($p['credit_ownership_bindings']);
            if(($kind==='USOC'?(!is_int($p['source_enrollment_id']??null)||$p['source_enrollment_id']<1):
                (($p['source_enrollment_id']??null)!==null||!is_int($p['uc004_entity_line'])||$p['uc004_entity_line']<($indirect||$directFree?1:2)))
                ||!in_array($p['owner_type']??null,$directFree?[Fac044OriginalTpvReturn::BENEFICIARY,Fac044OriginalTpvReturn::TRANSFER]:($kind==='FREE'?['PERSON','ENTITY']:['ENTITY']),true)
                ||(($p['ownership_basis']??null)!=='DIRECT'&&$evidence['method']!=='TRANSFERENCIA')||($p['uuid_credit']??null)!==null
                ||!is_array($origins)||!array_is_list($origins)||$origins===[]||count($origins)>100
                ||count(array_unique($origins))!==count($origins)
                ||($indirect?(!is_array($p['credit_ownership_bindings'])||!array_is_list($p['credit_ownership_bindings'])||count($p['credit_ownership_bindings'])!==1):
                    (($kind==='NATIVE'||$directFree)&&count($origins)!==1))
                ||self::cents($p['amount']??null)<1)
                throw SifException::conflict('Invalid UC004 independent receipt part');
            foreach($origins as $origin)self::uuid($origin);
            IndependentInvoiceRefundLedger::assertOwnerRight($p,$evidence['beneficiary']);
            $application=self::applicationIdentity($p);
            $identity=$kind==='NATIVE'?$origins[0]:$application;
            if($indirect){
                $binding=$p['credit_ownership_bindings'][0];
                self::uuid($binding['uuid_credit']??null);
                IndependentInvoiceRefundLedger::assertReceiptMethod($evidence);
                IndependentInvoiceRefundLedger::assertRights($p,$binding,$evidence['beneficiary']);
            }
            // Native member/free targets may share a root. Independent
            // specialist invoice accounts must never overlap enrollment funds.
            if(isset($rootKinds[$root])&&$rootKinds[$root]!==$kind
                &&!in_array([$rootKinds[$root],$kind],[['MEMBER','NATIVE'],['NATIVE','MEMBER']],true))
                throw SifException::conflict('Independent and member invoice scopes overlap');
            $rootKinds[$root]=$kind;
            $target=$kind==='USOC'?'USOC:'.$p['source_enrollment_id']:'E:'.$p['uc004_entity_line'];
            $key=$root.'|'.$target.'|'.$identity;
            if(isset($seen[$key]))throw SifException::conflict('Duplicated UC004 entity receipt part');
            $seen[$key]=true;$totals[$root]=($totals[$root]??0)+self::cents($p['amount']);
            $plan['parts'][]=$p;
        }
        if(array_sum($totals)!==self::cents($evidence['amount']??null))throw SifException::conflict('UC004 receipt does not conserve its total');
        ksort($totals,SORT_STRING);$plan['allocations']=[];
        foreach($totals as $uuid=>$cents)$plan['allocations'][]=['uuid_factura'=>$uuid,'amount'=>self::amount($cents),'allocation_type'=>'INVOICE_REFUND'];
        $plan['amount']=self::amount(array_sum($totals));return $plan;
    }

    public static function memberCents(array $evidence):int
    {
        return self::cents(self::subset($evidence,false)['amount']);
    }

    public function plan(array $evidence): array
    {
        if(Fac044OriginalTpvReturn::receiptDestination($evidence['beneficiary']['type']??null)){
            try{Fac044OriginalTpvReturn::assertEvidence($evidence);}
            catch(\DomainException $e){throw SifException::conflict('Direct receipt return requires the exact original charge');}
        }
        if (($evidence['version'] ?? null) !== 'UC028-EXTERNAL-REFUND-v1'
            || ($evidence['status'] ?? null) !== 'SETTLED' || ($evidence['currency'] ?? null) !== 'EUR'
            || !in_array($evidence['method'] ?? null, ['REDSYS', 'TRANSFERENCIA', 'MANUAL'], true)
            || !is_array($evidence['allocations'] ?? null) || !array_is_list($evidence['allocations'])
            || count($evidence['allocations']) < 1 || count($evidence['allocations']) > 50) {
            throw SifException::conflict('Refund requires verified settled evidence and a complete source plan');
        }
        $parts = $evidence['allocations'];
        $total = 0; $invoices = []; $identities = []; $creditIds = []; $creditBindingCount = 0;
        foreach ($parts as &$part) {
            if (!is_array($part) || self::kind($part)!=='MEMBER'||array_key_exists('uuid_application',$part)||!is_int($part['source_enrollment_id'] ?? null)
                || $part['source_enrollment_id'] < 1 || self::cents($part['amount'] ?? null) < 1
                || !is_array($part['origin_payment_uuids'] ?? null) || $part['origin_payment_uuids'] === []) {
                throw SifException::conflict('Refund source plan is malformed');
            }
            self::uuid($part['uuid_factura'] ?? null);
            foreach ($part['origin_payment_uuids'] as $uuid) self::uuid($uuid);
            sort($part['origin_payment_uuids'], SORT_STRING);
            if (count(array_unique($part['origin_payment_uuids'])) !== count($part['origin_payment_uuids'])) {
                throw SifException::conflict('Refund source payment is duplicated');
            }
            $ownerMatches = ($part['owner_type'] ?? null) === ($evidence['beneficiary']['type'] ?? null)
                && ($part['owner_ref'] ?? null) === ($evidence['beneficiary']['ref'] ?? null);
            if (!in_array($part['ownership_basis'] ?? null, ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
                || !is_string($part['ownership_evidence_ref'] ?? null) || $part['ownership_evidence_ref'] === ''
                || ($part['ownership_basis'] === 'DIRECT' && !$ownerMatches)
                || ($part['ownership_basis'] !== 'DIRECT' && (!is_string($part['consent_evidence_ref'] ?? null)
                    || $part['consent_evidence_ref'] === ''))) {
                throw SifException::conflict('Refund source ownership is not attested');
            }
            $part['uuid_credit'] ??= null;
            if ($part['uuid_credit'] !== null) {
                self::uuid($part['uuid_credit']);
                // One credit has one original invoice/enrollment. Splitting its consumption obscures that identity.
                if (isset($creditIds[$part['uuid_credit']])) throw SifException::conflict('Refund monetary credit is duplicated');
                $creditIds[$part['uuid_credit']] = true;
            }
            if (array_key_exists('credit_ownership_bindings', $part)) {
                $bindings = $part['credit_ownership_bindings'];
                if (!is_array($bindings) || !array_is_list($bindings) || count($bindings) < 1 || count($bindings) > 50) {
                    throw SifException::conflict('Intermediate credit ownership bindings are malformed');
                }
                $seenBindings = [];
                foreach ($bindings as $binding) {
                    if (!is_array($binding)) throw SifException::conflict('Intermediate credit ownership binding is malformed');
                    self::uuid($binding['uuid_credit'] ?? null);
                    if (isset($seenBindings[$binding['uuid_credit']]) || $binding['uuid_credit'] === $part['uuid_credit']
                        || ($binding['owner_type'] ?? null) !== $part['owner_type'] || ($binding['owner_ref'] ?? null) !== $part['owner_ref']
                        || !in_array($binding['ownership_basis'] ?? null, ['DIRECT', 'THIRD_PARTY', 'ASSIGNMENT'], true)
                        || !is_string($binding['ownership_evidence_ref'] ?? null) || $binding['ownership_evidence_ref'] === ''
                        || ($binding['ownership_basis'] === 'DIRECT' && !$ownerMatches)
                        || ($binding['ownership_basis'] !== 'DIRECT' && (!is_string($binding['consent_evidence_ref'] ?? null)
                            || $binding['consent_evidence_ref'] === ''))) {
                        throw SifException::conflict('Intermediate monetary credit ownership is not attested');
                    }
                    $seenBindings[$binding['uuid_credit']] = true;
                    if (++$creditBindingCount > 100) throw SifException::conflict('Refund has too many intermediate credit ownership bindings');
                }
                // Preserve the signed values and their ordering; the evidence hash is never rewritten here.
            }
            $key = $part['uuid_factura'] . '|' . $part['source_enrollment_id'] . '|' . ($part['uuid_credit'] ?? 'DIRECT');
            if (isset($identities[$key])) throw SifException::conflict('Refund source allocation is duplicated');
            $identities[$key] = true;
            $total += self::cents($part['amount']);
            $invoices[$part['uuid_factura']] = ($invoices[$part['uuid_factura']] ?? 0) + self::cents($part['amount']);
        }
        unset($part);
        if ($total !== self::cents($evidence['amount'] ?? null)) throw SifException::conflict('Refund plan does not equal the external return');
        usort($parts, static fn ($a, $b) => [$a['uuid_factura'], $a['source_enrollment_id'], $a['uuid_credit'] ?? '']
            <=> [$b['uuid_factura'], $b['source_enrollment_id'], $b['uuid_credit'] ?? '']);
        ksort($invoices, SORT_STRING);
        $allocations = [];
        foreach ($invoices as $uuid => $cents) {
            $allocations[] = ['uuid_factura' => $uuid, 'amount' => self::amount($cents), 'allocation_type' => 'INVOICE_REFUND'];
        }
        return ['parts' => $parts, 'allocations' => $allocations, 'amount' => self::amount($total)];
    }

    public function resolve(PDO $db, array $evidence, ?array $reservationCaps = null, array $partCaps = []): array
    {
        self::transaction($db);
        $plan = $this->plan($evidence);
        $snapshot = $this->lockOrigins($db, $plan);
        $snapshot['credit_ownership_bindings'] = [];
        $directByEnrollment = [];
        foreach ($plan['parts'] as $part) {
            if (isset($part['credit_ownership_bindings'])) {
                $identity = $part['uuid_factura'] . '|' . $part['source_enrollment_id'] . '|' . ($part['uuid_credit'] ?? 'DIRECT');
                $snapshot['credit_ownership_bindings'][$identity] = $part['credit_ownership_bindings'];
            }
            if ($part['uuid_credit'] !== null) {
                $snapshot['credits'][$part['uuid_credit']] = (new RefundRegistrationCreditConsumer())->inspect($db, $part, $this);
                continue;
            }
            $enrollment = $part['source_enrollment_id'];
            $snapshot['lineage'][$part['uuid_factura'] . '|' . $enrollment] =
                (new RefundRegistrationMonetaryLineage($db, $part))->availableSources($partCaps[RefundRegistrationReservationScope::identity($part)] ?? ($reservationCaps === null ? null : ($reservationCaps[$enrollment] ?? [])));
            $directByEnrollment[$enrollment] = ($directByEnrollment[$enrollment] ?? 0) + self::cents($part['amount']);
        }
        foreach ($directByEnrollment as $enrollment => $requested) {
            $available = 0;
            $snapshot['funds'][$enrollment]=array_map([\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::class,'stableRow'],$snapshot['funds'][$enrollment]);
            foreach ($snapshot['funds'][$enrollment] as $row) {
                $amount = self::cents($row['IMPORT']);
                $type = $row['MOVEMENT_TYPE'];
                if (in_array($type, ['EXTERNAL_ALLOCATION', 'COMPENSATION_ALLOCATION', 'INTERNAL_TRANSFER'], true)
                    && (int) $row['ID_INSC_DESTI'] === $enrollment) $available += $amount;
                if (in_array($type, ['REFUND_EXIT', 'CREDIT_CREATE', 'NON_RETURN_EXIT', 'INTERNAL_TRANSFER'], true)
                    && (int) $row['ID_INSC_ORIGEN'] === $enrollment) $available -= $amount;
            }
            if ($available < $requested) throw SifException::conflict('Refund exceeds available enrollment money');
        }
        return $snapshot;
    }

    /** Verify persisted effects on replay, without spending the current balance a second time. */
    public function verifyRecorded(PDO $db, array $evidence, string $uuidPayment, string $caseId): array
    {
        self::transaction($db);
        $plan = $this->plan($evidence);
        $this->lockOrigins($db, $plan);
        $rows = RefundRegistrationSql::rows($db, "SELECT * FROM enrollment_fund_movement
            WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='REFUND_EXIT' ORDER BY ID FOR UPDATE", [$uuidPayment]);
        $expected = array_values(array_filter($plan['parts'], static fn ($p) => $p['uuid_credit'] === null));
        if (count($rows) !== count($expected)) throw SifException::conflict('Recorded refund does not have its complete source plan');
        $matched = []; $proofs = []; $bindingHashes = [];
        foreach ($expected as $part) {
            $found = null;
            foreach ($rows as $row) {
                if ($row['UUID_FACTURA'] === $part['uuid_factura'] && (int) $row['ID_INSC_ORIGEN'] === $part['source_enrollment_id']
                    && self::cents($row['IMPORT']) === self::cents($part['amount']) && $row['CURRENCY'] === 'EUR') {
                    if ($found !== null || isset($matched[$row['UUID_MOVEMENT']])) throw SifException::conflict('Ambiguous recorded refund source');
                    $found = $row;
                }
            }
            if ($found === null) throw SifException::conflict('Recorded refund source is missing');
            $matched[$found['UUID_MOVEMENT']] = true;
            $proof = $this->verifyProvenance($db, $found, $part);
            $proofs[] = $proof;
            if ($proof['binding_hashes'] !== []) $bindingHashes[$this->partIdentity($part)] = $proof['binding_hashes'];
        }
        $creditProofs = [];
        foreach ($plan['parts'] as $part) {
            if ($part['uuid_credit'] !== null) {
                $credit = (new RefundRegistrationCreditConsumer())->verifyRecorded($db, $caseId, $uuidPayment, $part, $this);
                $creditProofs[] = $credit;
                if ($credit['source_binding_hashes'] !== []) $bindingHashes[$this->partIdentity($part)] = $credit['source_binding_hashes'];
            }
        }
        ksort($bindingHashes, SORT_STRING);
        // Every reader of committed effects, including the private notification worker,
        // must prove the same immutable origin bindings. Current spendable balances may differ.
        $journal = new RefundRegistrationJournal();
        $case = $journal->load($db, $caseId);
        if ($case !== null && $case['state'] === 'COMPLETED') {
            $approved = array_key_exists('source_binding_hashes', $case) ? $case['source_binding_hashes'] : [];
            if (($case['result']['uuid_payment'] ?? null) !== $uuidPayment || !is_array($approved)
                || !hash_equals($journal->hash($approved), $journal->hash($bindingHashes))) {
                throw SifException::conflict('Recorded refund origin binding changed or lacks its immutable approval');
            }
        }
        return ['funds' => $rows, 'provenance' => $proofs, 'credit_consumptions' => $creditProofs, 'source_binding_hashes' => $bindingHashes];
    }

    private function partIdentity(array $part): string
    {
        return $part['uuid_factura'] . '|' . $part['source_enrollment_id'] . '|' . ($part['uuid_credit'] ?? 'DIRECT');
    }

    public function verifyProvenance(PDO $db, array $consumer, array $part): array
    {
        return (new RefundRegistrationMonetaryLineage($db, $part))->verifyConsumer($consumer);
    }

    private function lockOrigins(PDO $db, array $plan): array
    {
        $snapshot = ['invoices' => [], 'payments' => [], 'funds' => [], 'consumption' => [], 'credits' => []];
        foreach ($plan['allocations'] as $allocation) {
            $row = RefundRegistrationSql::one($db, 'SELECT UUID_FACTURA, NUM_VISIBLE, TOTAL, ESTAT_FACTURA, DATA_EMISSIO FROM factura WHERE UUID_FACTURA=? FOR UPDATE', [$allocation['uuid_factura']]);
            if ($row === null || !in_array($row['ESTAT_FACTURA'], ['ISSUED', 'RECTIFIED'], true)
                || !is_string($row['NUM_VISIBLE'] ?? null) || $row['NUM_VISIBLE'] === '' || empty($row['DATA_EMISSIO'])) {
                throw SifException::conflict('Refund requires an already issued source invoice');
            }
            $snapshot['invoices'][] = $row;
        }
        $payments = []; $enrollments = [];
        foreach ($plan['parts'] as $part) {
            foreach ($part['origin_payment_uuids'] as $uuid) $payments[$uuid] = true;
            $enrollments[$part['source_enrollment_id']] = true;
        }
        ksort($payments, SORT_STRING); ksort($enrollments, SORT_NUMERIC);
        foreach (array_keys($enrollments) as $enrollment) \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::lockEnrollment($db,$enrollment);
        foreach (array_keys($payments) as $uuid) {
            $row = RefundRegistrationSql::one($db, 'SELECT * FROM payment_transaction WHERE UUID_PAYMENT=? FOR UPDATE', [$uuid]);
            if ($row === null || $row['TIPUS_MOVIMENT'] !== 'CHARGE' || $row['ESTAT'] !== 'CONFIRMED') throw SifException::conflict('Refund origin is not a confirmed money charge');
            $allocations = RefundRegistrationSql::rows($db, 'SELECT * FROM payment_allocation WHERE UUID_PAYMENT=? ORDER BY UUID_FACTURA, ID FOR UPDATE', [$uuid]);
            $lots = RefundRegistrationSql::rows($db, \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::sql($db,"SELECT * FROM enrollment_fund_movement WHERE UUID_PAYMENT=? AND MOVEMENT_TYPE='EXTERNAL_ALLOCATION' ORDER BY ID,UUID_MOVEMENT FOR UPDATE"), [$uuid]);
            $lots=array_map([\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::class,'stableRow'],$lots);
            $allocationAmounts = []; $lotAmounts = []; $total = 0;
            foreach ($allocations as $allocation) {
                if (!in_array($allocation['TIPUS_ASSIGNACIO'], ['INVOICE_PAYMENT', 'INSTALLMENT_PAYMENT'], true)) throw SifException::conflict('Refund origin has an incompatible payment allocation');
                $cents = self::cents($allocation['IMPORT_ASSIGNAT']); $total += $cents;
                $allocationAmounts[$allocation['UUID_FACTURA']] = ($allocationAmounts[$allocation['UUID_FACTURA']] ?? 0) + $cents;
            }
            foreach ($lots as $lot) {
                if ($lot['CURRENCY'] !== 'EUR') throw SifException::conflict('Refund origin currency is inconsistent');
                $lotAmounts[$lot['UUID_FACTURA']] = ($lotAmounts[$lot['UUID_FACTURA']] ?? 0) + self::cents($lot['IMPORT']);
            }
            if ($total > self::cents($row['IMPORT'])) throw SifException::conflict('Refund origin allocations exceed its charge');
            foreach ($lotAmounts as $invoice => $amount) {
                if ($amount > ($allocationAmounts[$invoice] ?? 0)) throw SifException::conflict('Refund source lots exceed their invoice allocation');
            }
            foreach(array_keys($lotAmounts) as $invoice){
                if(GroupedUc004Coverage::isShared($db,$invoice,true)){
                    (new PaymentFundAttributionIntegrityGuard())->assertCompleteCharge($db,$uuid);
                    break;
                }
            }
            $snapshot['payments'][$uuid] = ['payment' => $row, 'allocations' => $allocations, 'lots' => $lots];
        }
        foreach (array_keys($enrollments) as $enrollment) {
            $snapshot['funds'][$enrollment] = RefundRegistrationSql::rows($db, \Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::sql($db,"SELECT m.* FROM enrollment_fund_movement m
                WHERE (m.ID_INSC_ORIGEN=? OR m.ID_INSC_DESTI=?) AND m.MOVEMENT_TYPE <> 'REVERSAL'
                AND NOT EXISTS (SELECT 1 FROM enrollment_fund_movement r WHERE r.MOVEMENT_TYPE='REVERSAL'
                    AND r.REVERSES_UUID_MOVEMENT=m.UUID_MOVEMENT) ORDER BY m.ID,m.UUID_MOVEMENT FOR UPDATE"), [$enrollment, $enrollment]);
            $snapshot['funds'][$enrollment]=array_map([\Prisma\Sif\Repository\HistoricalFiscalLotProvenanceRepository::class,'stableRow'],$snapshot['funds'][$enrollment]);
            foreach ($snapshot['funds'][$enrollment] as $row) {
                if ($row['CURRENCY'] !== 'EUR') throw SifException::conflict('Enrollment money currency is inconsistent');
            }
        }
        return $snapshot;
    }

    private static function uuid(mixed $value): void
    {
        if (!is_string($value) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}$/D', $value)) {
            throw SifException::conflict('Refund source UUID is invalid');
        }
    }

    private static function transaction(PDO $db): void
    {
        if (!$db->inTransaction()) throw new \LogicException('Refund source checks require a transaction');
    }
}
