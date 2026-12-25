<?php
declare(strict_types=1);

/** Ephemeral read-only navigation context, not a payment or fiscal authorization. */
final class IntranetTpvManualHandoff
{
    private const SLOT='_tpv_manual_handoff';
    private const TTL=900;

    public static function clear(array &$session):void { unset($session[self::SLOT]); }

    public static function remember(array &$session,string $actor,array &$result):void
    {
        self::clear($session);
        if (($result['sif_available']??null)!==true || ($result['history_available']??null)!==true) return;
        $map=[];
        foreach ($result['rows'] as &$row) {
            $holder=trim((string)($row['holder']??''));
            $order=$row['order']??null;
            $date=$row['date']??null;
            $amount=$row['eur_cents']??null;
            if (($row['type']??null)!=='AUTHORIZATION'||($row['status']??null)!=='MISSING_SOURCE'
                ||($row['legacy_status']??null)!=='NOT_FOUND'||($row['sif_status']??null)!=='MISSING_SOURCE'
                ||($row['sif_movement_count']??null)!==0||!is_string($order)||!preg_match('/^[A-Za-z0-9]{1,32}$/D',$order)
                ||preg_match('/^0+$/D',$order)||!preg_match('/^[A-Za-z0-9 .\/-]{3,30}$/D',$holder)
                ||!is_int($amount)||$amount<=0||!is_string($date)||!preg_match('/^\d{4}-\d{2}-\d{2}$/D',$date)) continue;
            $concept=(string)($row['concept']??'');
            if(strlen($concept)>1000 || preg_match('//u',$concept)!==1) $concept='';
            $id=bin2hex(random_bytes(16));
            $map[$id]=['holder'=>$holder,'order'=>$order,'amount'=>sprintf('%d.%02d',intdiv($amount,100),$amount%100),
                'date'=>$date,'concept'=>$concept,'method'=>'TPV'];
            $row['manual_handoff']=$id;
        }
        unset($row);
        if($map!==[])$session[self::SLOT]=['actor'=>$actor,'at'=>time(),'rows'=>$map];
    }

    public static function resolve(array $session,string $actor,mixed $token):array
    {
        $entry=$session[self::SLOT]??null;$now=time();
        if(!is_string($token)||!preg_match('/^[a-f0-9]{32}$/D',$token)||!is_array($entry)
            ||($entry['actor']??null)!==$actor||!is_int($entry['at']??null)||$entry['at']>$now
            ||$now-$entry['at']>self::TTL||!is_array($entry['rows'][$token]??null))
            throw new RuntimeException('La referència TPV ha caducat o no és vàlida. Torna a analitzar el fitxer.',409);
        return $entry['rows'][$token];
    }

    /** Merge both authorized searches; the same partially paid scope is not two candidates. */
    public static function mergeSearches(array $pending,array $historical):array
    {
        $map=[];$review=(int)$pending['requires_review']+(int)$historical['requires_review'];
        // Prefer normal selection over historical-only for the same scope,
        // but only if both reads have the same fingerprint.
        $ambiguous=[];
        foreach (array_merge($pending['scopes'],$historical['scopes']) as $scope) {
            $key=$scope['key'];
            if(isset($ambiguous[$key]))continue;
            if(isset($map[$key])){
                if($map[$key]['fingerprint']!==$scope['fingerprint']){
                    unset($map[$key]);$ambiguous[$key]=true;$review++;
                }
                continue;
            }
            $map[$key]=$scope;
        }
        return ['scopes'=>array_values($map),'requires_review'=>$review];
    }

    private static function normalized(string $value):string
    {
        $value=trim((string)preg_replace('/\s+/u',' ',$value));
        return function_exists('mb_strtolower')?mb_strtolower($value,'UTF-8'):strtolower($value);
    }

    /** Only an unambiguous exact holder/course match is a UI suggestion.
     * Never infer an enrollment from the amount or date or authorize an issue. */
    public static function suggest(array $handoff,array $read,bool $specialistsUncertain):?string
    {
        if($specialistsUncertain||($read['requires_review']??null)!==0)return null;
        $holder=self::normalized($handoff['holder']);$concept=trim($handoff['concept']);
        $parts=explode('|',$concept,2);
        if(count($parts)===2&&self::normalized($parts[0])===$holder)$concept=trim($parts[1]);
        $title=self::normalized($concept);
        if($title==='')return null;
        $matches=[];
        foreach($read['scopes'] as $scope) {
            foreach($scope['members'] as $m) {
                if(self::normalized((string)$m['dni'])===$holder&&self::normalized((string)$m['title'])===$title){
                    $matches[$scope['key']]=$scope;
                    break;
                }
            }
        }
        if(count($matches)!==1)return null;
        $scope=array_values($matches)[0];
        return $scope['kind']==='CURS'&&count($scope['members'])===1?$scope['key']:null;
    }
}
