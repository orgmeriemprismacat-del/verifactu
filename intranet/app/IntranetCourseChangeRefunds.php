<?php
declare(strict_types=1);

/** #2007 consumes the ACL-filtered view of #2179 / #2181. Never create or reserve money here. */
final class IntranetCourseChangeRefunds
{
    public static function read(Usuari $user, string $actor, string $dni, int $id): ?array
    {
        $reader=__DIR__.'/IntranetEnrollmentRefundSummary.php';
        if (!is_file($reader)) return null;
        try {
            require_once $reader;
            return self::project(IntranetEnrollmentRefundSummary::read($user,$actor,$dni),$id);
        } catch (Throwable) {
            return null;
        }
    }

    public static function project(array $view, int $id): ?array
    {
        if (($view['enabled']??false)!==true || !is_array($view['items']??null) || !array_is_list($view['items'])) return null;
        $rows=[];
        foreach ($view['items'] as $item) {
            if (!is_int($item['id']??null)) return null;
            if ($item['id']!==$id) continue;
            if (!is_bool($item['open']??null) || !is_string($item['reference']??null)
                || !is_string($item['label']??null)) return null;
            foreach (['reserved','authorized','confirmed'] as $key) {
                if (!array_key_exists($key,$item) || ($item[$key]!==null && (!is_int($item[$key]) || $item[$key]<0))) return null;
            }
            $rows[]=array_intersect_key($item,array_flip(['reference','label','open','reserved','authorized','confirmed']));
        }
        usort($rows,static fn($a,$b)=>strcmp($a['reference'],$b['reference']));
        return $rows;
    }

    /** Expose a single versioned FAC044 action only for a closed withdrawal.
     * FAC044 still selects receipts, checks ownership and executes the transfer. */
    public static function transferSource(array $view,array $source,?string $linked):?array
    {
        if (($source['state']??null)!=='X'||($source['kind']??null)!=='I'
            ||($source['shared_idpag']??null)!==false||($source['gift_relation']??null)!==false
            ||!array_key_exists('change_progress',$source)
            ||!in_array($source['change_progress'],[null,'CANCELLED'],true)
            ||($view['enabled']??false)!==true||!is_array($view['items']??null)||!array_is_list($view['items'])) return null;
        $matches=[];
        foreach ($view['items'] as $item) {
            if (($item['id']??null)!==($source['id']??null)||($item['open']??null)===false) continue;
            $matches[]=$item;
        }
        if (count($matches)!==1) return null;
        $item=$matches[0];
        if (($item['open']??null)!==true||!is_string($item['case_id']??null)
            ||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$item['case_id'])
            ||($linked!==null&&$item['case_id']!==$linked)
            ||!is_int($item['withdrawal_transfer_version']??null)||$item['withdrawal_transfer_version']<1
            ||!is_int($item['reserved']??null)||$item['reserved']<=0
            ||($item['authorized']??null)!==0||($item['confirmed']??null)!==0) return null;
        return array_intersect_key($item,array_flip(['id','case_id','reserved','withdrawal_transfer_version']));
    }

    /** Exact ACL-filtered pending case, not an authorization to use its funds. */
    public static function pendingCase(array $view, int $id, string $caseId): ?array
    {
        if (($view['enabled']??false)!==true || !is_array($view['items']??null)
            || !array_is_list($view['items'])) return null;
        $matches=[];
        foreach ($view['items'] as $item) {
            if (($item['id']??null)===$id && ($item['case_id']??null)===$caseId) {
                $matches[]=$item['pending_change']??null;
            }
        }
        return count($matches)===1 && is_array($matches[0]) ? $matches[0] : null;
    }

    public static function needsReview(?array $rows): bool
    {
        // An unavailable or unauthorized FAC044 read is not an empty
        // result. Only the canonical reader's verified empty/closed rows
        // permit ordinary UC071 confirmation.
        if ($rows === null || !array_is_list($rows)) return true;
        foreach ($rows as $r) {
            if (!is_array($r) || ($r['open']??null)!==false
                || ($r['reserved']??null)!==0 || ($r['confirmed']??null)!==0
                || !is_int($r['authorized']??null) || $r['authorized']<0) return true;
        }
        return false;
    }

    /** A reserved withdrawal is a quotation candidate, never a transfer authorization.
     * The #2179 summary does not attest cancellation origin, case version or lot ownership.
     */
    public static function withdrawnQuote(array $source, ?array $rows, ?array $handoff=null): ?array
    {
        $linked=$source['pending_refund_case']??null;
        $phase=$source['change_progress']??null;
        // A versioned owner handoff is already restricted to the exact individual
        // enrollment and one open case. A completed cancellation is not a new
        // change in progress. Closed historical rows must not mask this case.
        $ownerMatch=$handoff!==null && ($handoff['id']??null)===($source['id']??null)
            && is_int($handoff['withdrawal_transfer_version']??null)
            && $handoff['withdrawal_transfer_version']>0;
        if (($source['state']??null)!=='X'
            || (!in_array($phase,[null,'UNAVAILABLE'],true)&&!($phase==='CANCELLED'&&(is_array($linked)||$ownerMatch)))
            || $rows===null) return null;
        if ($ownerMatch) {
            $rows=array_values(array_filter($rows,static fn($r)=>($r['open']??null)!==false));
        }
        if (count($rows)!==1) return null;
        $r=$rows[0];
        if ($ownerMatch && ($r['reserved']??null)!==($handoff['reserved']??null)) return null;
        if (($r['open']??null)!==true || !is_int($r['reserved']??null)
            || $r['reserved']<=0 || ($r['authorized']??null)!==0
            || ($r['confirmed']??null)!==0) return null;
        if ($linked!==null && (!is_array($linked)||($linked['reference']??null)!==$r['reference']
            ||($linked['reserved_cents']??null)!==$r['reserved']
            ||!in_array($linked['discount_percent']??null,[0,25],true))) return null;
        return ['status'=>'RESERVED_REVIEW','reference'=>$r['reference'],
            'reserved_cents'=>$r['reserved'],'transferable_cents'=>null,
            'origin_verified'=>false,'fiscal_status'=>'REVIEW'];
    }

    /** Catalogue-only comparison for a closed individual WEB registration.
     * Neither lack of a case nor a failed read authorizes a transfer, new
     * enrollment, refund or a financial review. Never project paid amounts.
     */
    public static function withdrawnComparison(array $source, ?array $rows): ?array
    {
        if (($source['state']??null)!=='X'||($source['kind']??null)!=='I'
            ||($source['shared_idpag']??null)!==false||($source['gift_relation']??null)!==false
            ||!array_key_exists('change_progress',$source)
            ||!in_array($source['change_progress'],[null,'CANCELLED','UNAVAILABLE'],true)
            ||isset($source['pending_refund_case'])) return null;
        $reason=$rows===null?'UNAVAILABLE':'NO_CASE';
        foreach ($rows??[] as $r) {
            if (($r['open']??null)!==false || !is_int($r['reserved']??null) || $r['reserved']!==0) {
                $reason='REVIEW';
                break;
            }
        }
        return ['status'=>'TARIFF_ONLY','reason'=>$reason];
    }

    /** Informational only. Compare against the ordinary tariff without
     * compounding a prior promotion or changing a single reserved cent. */
    public static function offerQuote(array $case,array $tariff):?array
    {
        $base=$tariff['standard_cents']??null;
        if (($case['discount_percent']??null)!==25||($tariff['status']??null)!=='ESTIMATE_ONLY'
            ||!is_int($base)||$base<=0||$base>9999999999) return null;
        $net=intdiv(3*$base+2,4);
        return ['base_cents'=>$base,'discount_cents'=>$base-$net,'net_cents'=>$net];
    }

    // Staleness check only. Never an authorization or a reusable confirmation token.
    public static function revision(array $result): string
    {
        return hash('sha256',json_encode([$result['source'],$result['target'],$result['commercial_preview']],JSON_THROW_ON_ERROR));
    }
}
