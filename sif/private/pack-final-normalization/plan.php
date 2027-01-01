<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/checkout-release/inc/PackEnrollmentMoneyAllocator.php';

/** DEC-MIG-PACK-FINAL-2027-01-01-01. Pure commercial proposal, never a fiscal writer. */
final class PackFinalPlan
{
    const FORMAT = 'PROD_PACK_FINAL_NORMALIZATION_PREVIEW_V1';
    const VERSION = '20270101-PACK-COMPOSITION-03';
    const PAGE = 12;
    const MAX_MEMBERS = 200;
    const OPERATIONAL='OPERATIONAL_UNPAID';
    const HISTORICAL='HISTORICAL';
    static function scopeMode(array $c):string {
        $scope=$c['scope']??self::HISTORICAL;
        self::check(in_array($scope,[self::OPERATIONAL,self::HISTORICAL],true),'PACK_SCOPE');
        return $scope;
    }
    static function operationalCandidate(array $p):bool {
        return ($p['status']??null)==='CANDIDATE_COMMERCIAL_ONLY'&&($p['totals']['before_pagament_cents']??null)===0
            &&($p['totals']['proposed_pagament_cents']??null)===0&&($p['totals']['fees_cents']??null)===0;
    }

    static function check(bool $ok, string $code): void {
        if (!$ok) throw new DomainException($code);
    }
    static function hash(mixed $value): string {
        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    static function cents(mixed $value): int {
        self::check(is_string($value) && preg_match('/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D', $value) === 1, 'MONEY_INVALID');
        [$whole, $fraction] = array_pad(explode('.', $value), 2, '');
        return (int)$whole * 100 + (int)str_pad($fraction, 2, '0', STR_PAD_RIGHT);
    }
    static function id(mixed $id): int {
        self::check(is_string($id) && preg_match('/^[1-9][0-9]{0,9}$/D', $id) === 1, 'ID_INVALID');
        return (int)$id;
    }
    static function money(int $value): string {
        return intdiv($value, 100).'.'.str_pad((string)($value % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Proportional price in exact cents. Largest remainder, ties numeric enrollment ID. */
    static function allocate(int $total, array $bases): array {
        self::check(count($bases) >= 2 && count($bases) <= self::MAX_MEMBERS, 'SCOPE_INVALID');
        ksort($bases, SORT_NUMERIC);
        foreach ($bases as $id=>$x)
            self::check(is_int($id) && $id > 0 && is_int($x) && $x > 0 && $x <= 999999999999, 'BASE_INVALID');
        $sum = array_sum($bases);
        self::check($total > 0 && $total <= $sum && $total <= 999999999999, 'PACK_PRICE_INVALID');
        $result = array_combine(array_keys($bases), PackEnrollmentMoneyAllocator::splitCents($total,array_values($bases)));
        self::check(array_sum($result) === $total, 'PACK_PRICE_NOT_CONSERVED');
        return $result;
    }

    static function isPack(array $r): bool {
        return strtoupper((string)$r['TIPUS_INSC']) === 'P'
            || preg_match('/(?:^|\s)PACK\|[1-9][0-9]*(?:\s|$)/i', (string)$r['OBSERVACIONS']) === 1;
    }
    static function state(array $r): string {return strtoupper((string)$r['STATE']);}
    static function active(string $state):bool {return in_array(strtoupper($state),['0','1','M'],true);}
    static function noLegacyPayment(array $r):bool {
        return self::cents($r['PAGAMENT'])===0&&in_array($r['FACTURA_RELACIONADA']??null,[null,'','0'],true)
            &&($r['DATA_PAG']??null)===null&&($r['FORMA_PAGAMENT_PRESENT']??'0')==='0';
    }
    /** For A only, an archived course may remain outside the allocation if
     * it is economically inert, or its original pack identity is explicit.
     * Even then the active cohort must independently prove its complete
     * composition and original contracted total, and the entire family is
     * fenced against any payment/document/fund/intent. Never modify C/X. */
    static function historyMayBePreserved(array $historic,array $active):bool {
        $markers=[];$student=null;foreach($active as $r){$m=self::marker($r);if($m!==null)$markers[$m]=true;$student??=(string)$r['DNI'];}
        if(count($markers)>1)return false;
        foreach($historic as $r){
            if((string)$r['DNI']!==$student||!self::noLegacyPayment($r)||self::feeMarker($r)||self::snapshot($r)
                ||!in_array($r['FRACCIONAT']??null,[null,'0'],true))return false;
            $m=self::marker($r);
            if($m!==null&&($markers&&!isset($markers[$m])))return false;
            if(self::cents($r['A_PAGAR'])!==0&&($m===null||!isset($markers[$m])))return false;
        }
        return true;
    }
    /** Complete native snapshot is evidence of the original price, not
     * permission to rewrite an immutable snapshot. PACK_TOTAL is per line. */
    static function snapshotStatus(array $rows):?array {
        if(!array_filter($rows,fn($r)=>self::snapshot($r)))return null;
        $snap=[];$pack=null;$request=null;$fingerprint=null;$total=0;
        foreach($rows as $id=>$row){
            $fields=[];self::check(!self::feeMarker($row),'FEE_EVIDENCE_REQUIRED');
            foreach(preg_split('/\s+/',trim((string)$row['OBSERVACIONS']))?:[] as $token){
                $a=explode('|',$token,2);if(count($a)!==2)continue;
                $key=strtoupper($a[0]);if(!in_array($key,['PACK','PACK_ORDINAL','PACK_BASE','PACK_DISCOUNT','PACK_DISCOUNT_PCT','PACK_TOTAL','RID','RH1'],true))continue;
                self::check(!isset($fields[$key]),'AMBIGUOUS_CHECKOUT_SNAPSHOT');$fields[$key]=$a[1];
            }
            foreach(['PACK','PACK_ORDINAL','PACK_BASE','PACK_DISCOUNT','PACK_DISCOUNT_PCT','PACK_TOTAL','RID','RH1'] as $k)
                self::check(isset($fields[$k]),'INCOMPLETE_CHECKOUT_SNAPSHOT');
            $p=self::id($fields['PACK']);$o=self::id($fields['PACK_ORDINAL']);$base=self::cents($fields['PACK_BASE']);
            $discount=self::cents($fields['PACK_DISCOUNT']);$net=self::cents($fields['PACK_TOTAL']);$pct=self::cents($fields['PACK_DISCOUNT_PCT']);
            self::check($base>0&&$base===$net+$discount&&$pct===intdiv($discount*10000+intdiv($base,2),$base)
                &&!isset($snap[$o])&&$fields['RID']!==''&&preg_match('/^[a-f0-9]{64}$/D',$fields['RH1'])===1,'INVALID_CHECKOUT_SNAPSHOT');
            $pack??=$p;$request??=$fields['RID'];$fingerprint??=$fields['RH1'];
            self::check($pack===$p&&$request===$fields['RID']&&$fingerprint===$fields['RH1'],'MIXED_CHECKOUT_SNAPSHOT');
            $snap[$o]=['id'=>$id,'base'=>$base,'net'=>$net,'actual'=>self::cents($row['A_PAGAR'])];$total+=$net;
        }
        ksort($snap,SORT_NUMERIC);self::check(array_keys($snap)===range(1,count($rows))&&$total>0&&$total<=999999999999,'INCOMPLETE_CHECKOUT_SNAPSHOT');
        $proposed=PackEnrollmentMoneyAllocator::splitCents($total,array_column($snap,'base'));
        $actual=array_column($snap,'actual');$net=array_column($snap,'net');
        return ['status'=>$proposed===$net&&$net===$actual?'ALREADY_NORMALIZED':'REVIEW_CHECKOUT_SNAPSHOT',
            'pack_id'=>$pack,'composition_evidence'=>'ORIGINAL_CHECKOUT_SNAPSHOT','contract_total_cents'=>$total,'apply_authorized'=>false];
    }
    static function feeMarker(array $r): bool {
        return preg_match('/DESPESES\s+(?:DE\s+)?GESTI(?:Ó|O)/iu', (string)$r['OBSERVACIONS']) === 1;
    }
    static function marker(array $r): ?int {
        $n = preg_match_all('/(?:^|\s)PACK\|([1-9][0-9]*)(?=\s|$)/i', (string)$r['OBSERVACIONS'], $m);
        self::check($n !== false && $n <= 1, 'PACK_MARKER_AMBIGUOUS');
        return $n === 1 ? self::id($m[1][0]) : null;
    }
    static function snapshot(array $r): bool {
        return preg_match('/(?:^|\s)PACK_(?:BASE|ORDINAL|TOTAL|DISCOUNT|DISCOUNT_PCT)\|/i', (string)$r['OBSERVACIONS']) === 1;
    }

    /** Input is exact observed cohort, including excluded rows. D is never economic evidence. */
    static function scope(array $source, array $target,bool $operational=false): array {
        self::check(count($source) <= self::MAX_MEMBERS && count($target) <= self::MAX_MEMBERS, 'COHORT_TOO_LARGE');
        $keep = static fn(array $rows): array => array_values(array_filter($rows, static fn(array $r): bool => self::state($r) !== 'D'));
        $s=$keep($source); $t=$keep($target);
        $d=['source_d'=>count($source)-count($s),'target_d'=>count($target)-count($t)];
        if (!$s && !$t) return ['status'=>'EXCLUDED_DUPLICATES','rows'=>[]]+$d;
        self::check($s === $t, 'SOURCE_TARGET_DRIFT');
        // Invariant: all rows of an IDPAG must agree; never partially reprice a mixed cohort.
        $eligible=[]; $historic=[]; $seen=[]; $student=null;
        foreach ($s as $r) {
            $id=self::id($r['ID']);
            self::check(!isset($seen[$id]), 'MIXED_OR_DUPLICATED_COHORT');
            $seen[$id]=true;
            $st=self::state($r);
            self::check(self::active($st)||in_array($st,['C','X'],true), 'UNKNOWN_MEMBER_STATE');
            if ($st==='C'||$st==='X') {
                self::check($operational||self::isPack($r),'MIXED_OR_DUPLICATED_COHORT');$historic[$id]=$r;continue;
            }
            self::check(strtoupper((string)$r['TIPUS_INSC'])==='P','MIXED_OR_DUPLICATED_COHORT');
            $student ??= (string)$r['DNI'];
            self::check($student!=='' && $student===(string)$r['DNI'], 'MULTI_STUDENT_OR_UNKNOWN');
            $eligible[$id]=$r;
        }
        if (!$eligible) return ['status'=>'PRESERVE_HISTORY','rows'=>[]]+$d;
        // A change/exit can alter the contracted composition/fee; retain it and
        // request case-specific reconciliation rather than pretending it is a new pack.
        if ($historic&&(!$operational||!self::historyMayBePreserved($historic,$eligible))) return ['status'=>'REVIEW_HISTORICAL_MEMBERS','rows'=>[]]+$d;
        self::check(count($eligible)>=2,'INCOMPLETE_PACK');
        ksort($eligible,SORT_NUMERIC);
        ksort($historic,SORT_NUMERIC);
        return ['status'=>'ACTIVE','rows'=>$eligible,'history_ids'=>array_keys($historic)]+$d;
    }

    /**
     * $prices: historical original individual prices by enrollment ID (cents).
     * $fees: separately evidenced fees, kept on their original enrollment (cents).
     * $sif: read-only evidence counts, never proof that zero implies no payment.
     */
    static function propose(array $members, array $prices, int $packTotal, array $fees, array $sif): array {
        ksort($members,SORT_NUMERIC); ksort($prices,SORT_NUMERIC);
        self::check(array_keys($members)===array_keys($prices),'BASE_SCOPE');
        $feeTotal=$oldPrice=$oldPaid=0; $overages=[]; $old=[]; $hasSnapshot=false; $fiscal=false;
        foreach ($members as $id=>$r) {
            $price=self::cents($r['A_PAGAR']);$paid=self::cents($r['PAGAMENT']);
            $fee=$fees[$id]??0;
            self::check(is_int($fee)&&$fee>=0&&$fee<=$price,'FEE_INVALID');
            self::check(self::feeMarker($r) === ($fee>0),'FEE_EVIDENCE_REQUIRED');
            self::check(($r['FRACCIONAT']??null)==='0' || ($r['FRACCIONAT']??null)===null,'FRACTION_EXCEPTION_REVIEW');
            $old[$id]=[$price,$paid,$fee];$feeTotal+=$fee;$oldPrice+=$price;$oldPaid+=$paid;
            if ($paid>$price) $overages[$id]=$paid-$price;
            if (self::snapshot($r)) {
                $hasSnapshot=true;$fields=[];
                foreach(preg_split('/\s+/',trim((string)$r['OBSERVACIONS']))?:[] as $token){
                    $parts=explode('|',$token,2);
                    if(count($parts)!==2)continue;
                    $key=strtoupper($parts[0]);
                    if(!in_array($key,['PACK','PACK_ORDINAL','PACK_BASE','PACK_DISCOUNT','PACK_DISCOUNT_PCT','PACK_TOTAL','RID','RH1'],true))continue;
                    self::check(!isset($fields[$key]),'AMBIGUOUS_CHECKOUT_SNAPSHOT');$fields[$key]=true;
                }
            }
            if (($r['FACTURA_RELACIONADA']??null)!==null && !in_array($r['FACTURA_RELACIONADA'],['','0'],true)) $fiscal=true;
            if (($r['DATA_PAG']??null)!==null || ($r['FORMA_PAGAMENT_PRESENT']??'0')!=='0') $fiscal=true;
        }
        self::check($oldPrice===$packTotal+$feeTotal,'CONTRACT_TOTAL_NOT_PROVEN');
        $lines=self::allocate($packTotal,$prices);
        $netExcess=max(0,$oldPaid-$oldPrice);
        // Existing excess is never transferred to a different enrollment.
        // If apparent per-line excess cannot be reconciled to total excess, review instead.
        self::check(array_sum($overages)===$netExcess,'EXCESS_ATTRIBUTION_REVIEW');
        $remaining=$oldPaid-$netExcess;$result=[];$oldPending=$newPending=0;$newPrice=$newPaid=0;$changed=false;
        foreach ($members as $id=>$r) {
            [$before,$paid,$fee]=$old[$id];
            $after=$lines[$id]+$fee;
            $pay=min($remaining,$after);$remaining-=$pay;$pay+=$overages[$id]??0;
            $oldPending+=max(0,$before-$paid);$newPending+=max(0,$after-$pay);
            $newPrice+=$after;$newPaid+=$pay;
            $changed=$changed||$before!==$after||$paid!==$pay;
            $result[]=['id'=>$id,'base_cents'=>$prices[$id],'fee_cents'=>$fee,
                'before_a_pagar_cents'=>$before,'after_a_pagar_cents'=>$after,
                'before_pagament_cents'=>$paid,'proposed_pagament_cents'=>$pay,
                'preserved_excess_cents'=>$overages[$id]??0,'precondition_sha256'=>self::hash($r)];
        }
        self::check($remaining===0&&$newPrice===$oldPrice&&$newPaid===$oldPaid&&$newPending===$oldPending,'TOTALS_NOT_CONSERVED');
        $linked=$fiscal||$oldPaid>0||array_sum($sif)>0;
        return ['status'=>!$changed?'ALREADY_NORMALIZED':($hasSnapshot?'REVIEW_CHECKOUT_SNAPSHOT':($linked?'REVIEW_FISCAL_OR_PAYMENT':'CANDIDATE_COMMERCIAL_ONLY')),
            'changed'=>$changed,'lines'=>$result,'sif_observed'=>$sif,
            'totals'=>['pack_cents'=>$packTotal,'fees_cents'=>$feeTotal,'before_a_pagar_cents'=>$oldPrice,'after_a_pagar_cents'=>$newPrice,
                'before_pagament_cents'=>$oldPaid,'proposed_pagament_cents'=>$newPaid,
                'before_pending_cents'=>$oldPending,'after_pending_cents'=>$newPending,'preserved_excess_cents'=>$netExcess],
            'apply_authorized'=>false];
    }

    static function audit(array $r,int $expectedPlans): void {
        $plans=$r['plans']??null;
        $hashes=is_array($plans)?array_column($plans,'hash'):[];
        self::check(($r['format']??null)==='PROD_SIF_FINAL_RECONCILIATION_V1'&&($r['status']??null)==='FINISHED'
            &&($r['plan_chain_complete']??null)===true&&($r['stable_two_passes']??null)===true
            &&$expectedPlans>0&&($r['expected_plans']??null)===$expectedPlans&&is_array($plans)&&array_is_list($plans)&&count($plans)===$expectedPlans
            &&count($hashes)===$expectedPlans&&count(array_unique($hashes))===$expectedPlans
            &&!array_filter($hashes,static fn($h)=>!is_string($h)||preg_match('/^[a-f0-9]{64}$/D',$h)!==1)
            &&in_array($r['assessment']??null,['RECONCILED_OBSERVATION','REVIEW_REQUIRED'],true)
            &&($r['go']??null)==='NO_GO'&&($r['apply_authorized']??null)===false
            &&($r['database_writes']??null)===0,'FINAL_AUDIT_NOT_STABLE_COMPLETE');
    }
}

