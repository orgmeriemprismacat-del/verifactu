<?php
declare(strict_types=1);

/** Private consumer of the canonical, independently accredited SIF queue.
 * No amount, grant or source evidence is authored by this consumer. */
final class PendingRefundAutomaticIntake
{
    private static function uuid(mixed $v):bool
    {
        return is_string($v) && preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$v)===1;
    }

    private static function ready(array $row):bool
    {
        $p=$row['preview']??null;
        return ($row['status']??null)==='READY_FOR_REVIEW' && is_array($p)
            && in_array($p['kind']??null,['EXCESS','DUPLICATE','PRICE_REDUCTION'],true)
            && is_int($p['cents']??null) && $p['cents']>0 && $p['cents']<=999999999999
            && self::uuid($p['payment']??null);
    }

    /** Dispatch is private and must revalidate real route ACL for each call. */
    public static function run(callable $dispatch,bool $apply,?callable $progress=null):array
    {
        $counts=['apply'=>$apply,'eligible'=>0,'incorporated'=>0,'existing'=>0,'review'=>0];
        $report=static function(string $stage)use(&$counts,$progress):void {
            if ($progress!==null) $progress($stage,$counts);
        };
        $after='';
        for ($pages=0;$pages<100;++$pages) {
            $report('list_page');
            $page=$dispatch(['action'=>'list_direct_requests','after'=>$after]);
            $rows=$page['requests']??null;
            if (!is_array($rows) || !array_is_list($rows) || count($rows)>20)
                throw new RuntimeException('Invalid intake page');
            // Validate the entire page before starting any write.
            foreach ($rows as $row) {
                if (!is_array($row) || !self::uuid($row['request_id']??null)
                    || strcmp($row['request_id'],$after)<=0
                    || !(self::ready($row) || (($row['status']??null)==='REVIEW_EXISTING'
                        && self::uuid($row['case_id']??null))))
                    throw new RuntimeException('Invalid intake item');
                $after=$row['request_id'];
            }
            $next=$page['next_cursor']??null;
            if ($next!==null && (count($rows)!==20 || $next!==$after))
                throw new RuntimeException('Invalid intake continuation');
            foreach ($rows as $row) {
                if ($row['status']==='REVIEW_EXISTING') { ++$counts['existing'];continue; }
                ++$counts['eligible'];
                if (!$apply) continue;
                $id=$row['request_id'];
                $report('preview_item');
                try {
                    $preview=$dispatch(['action'=>'preview_direct_request','request_id'=>$id]);
                } catch (RuntimeException $e) {
                    // This is a read-only preview; a definite conflict cannot
                    // have created a case. Do not lose other approved requests.
                    // A transport failure or uncertain create always stops.
                    if ($e->getCode()!==409||$e->getMessage()!=='FAC044_SIF_HTTP_409') throw $e;
                    ++$counts['review'];$report('preview_conflict');continue;
                }
                if (($preview['status']??null)==='REVIEW_EXISTING' && self::uuid($preview['case_id']??null)) {
                    ++$counts['existing'];continue;
                }
                $token=$preview['review_token']??null;
                if (!self::ready($preview) || !is_string($token) || preg_match('/^[a-f0-9]{64}$/D',$token)!==1)
                    throw new RuntimeException('Invalid current intake proof');
                $report('create_item');
                $result=$dispatch(['action'=>'create_direct_request','request_id'=>$id,'review_token'=>$token]);
                if (!self::uuid($result['case_id']??null)
                    || !in_array($result['status']??null,['INCORPORATED','REVIEW_EXISTING'],true))
                    throw new RuntimeException('Unconfirmed intake');
                ++$counts[$result['status']==='INCORPORATED'?'incorporated':'existing'];
                $report('item_acknowledged');
            }
            if ($next===null) return $counts;
        }
        // No blind replay or silent truncation. Subsequent runs re-read SIF.
        throw new RuntimeException('Intake batch limit exceeded');
    }
}
