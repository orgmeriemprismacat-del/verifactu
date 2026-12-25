<?php
declare(strict_types=1);

/** Opaque session-bound scope choices; never a fiscal confirmation. */
final class ManualInvoiceEnrollmentSelection
{
    private const SLOT='_manual_invoice_enrollment_candidates';
    private const TTL=900;

    public static function clear(array &$session):void { unset($session[self::SLOT]); }

    public static function remember(array &$session,string $actor,array $scopes):string
    {
        self::clear($session);
        $search=bin2hex(random_bytes(16));$map=[];
        foreach($scopes as $scope) {
            $key=$scope['key']??null;
            if(!is_string($key)||isset($map[$key])||!is_int($scope['root_id']??null)
                ||!is_string($scope['fingerprint']??null)
                ||preg_match('/^[a-f0-9]{64}$/D',$scope['fingerprint'])!==1)
                throw new RuntimeException('Candidats d’inscripció ambigus',409);
            $map[$key]=['key'=>$key,'root_id'=>$scope['root_id'],'fingerprint'=>$scope['fingerprint']]+(($scope['historical_search']??false)===true?['historical_search'=>true]:[]);
            if(isset($scope['invoice_lookup_uuid'])){
                if(!is_string($scope['invoice_lookup_uuid'])||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$scope['invoice_lookup_uuid']))
                    throw new RuntimeException('Número fiscal no verificat',409);
                $map[$key]['invoice_lookup_uuid']=$scope['invoice_lookup_uuid'];
            }
        }
        $session[self::SLOT]=['actor'=>$actor,'search'=>$search,'at'=>time(),'scopes'=>$map];
        return $search;
    }

    public static function resolve(array $session,string $actor,mixed $search,mixed $key):array
    {
        $entry=$session[self::SLOT]??null;
        $now=time();
        if(!is_array($entry)||($entry['actor']??null)!==$actor
            ||!is_string($search)||!is_string($entry['search']??null)||!hash_equals($entry['search'],$search)
            ||!is_int($entry['at']??null)||$entry['at']>$now||$now-$entry['at']>self::TTL
            ||!is_string($key)||!is_array($entry['scopes'][$key]??null))
            throw new RuntimeException('La selecció ha caducat o ha canviat. Torna a cercar.',409);
        return $entry['scopes'][$key];
    }
}

