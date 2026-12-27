<?php
declare(strict_types=1);
// Generated selective PAY release. Do not edit; see sif/scripts/build-cur010-release.cjs.
require_once __DIR__.'/IntranetCourseStateManager.php';
final class IntranetCourseStateCommand
{
    private static function fields(array $input,array $keys): bool
    { return count($input)===count($keys) && array_diff(array_keys($input),$keys)===[]; }
    public static function parse(string $body): array
    {
        if (strlen($body)>8192) throw new RuntimeException('Petició massa gran',413);
        try {$input=json_decode($body,true,12,JSON_THROW_ON_ERROR);}
        catch (JsonException $e) {throw new RuntimeException('JSON invàlid',422,$e);}
        if (!is_array($input) || !is_array($input['edition']??null) || !is_string($input['action']??null))
            throw new RuntimeException('Ordre invàlida',422);
        $action=$input['action'];
        $keys=match($action) {
            'preview_cancellation'=>['action','edition','from'],
            'confirm','resume_cancellation'=>['action','edition','from','to','reason','request_id','fingerprint','confirmed'],
            default=>throw new RuntimeException('Ordre desconeguda',422)
        };
        if (!self::fields($input,$keys)) throw new RuntimeException('Camps no admesos',422);
        $input['edition']=IntranetCourseStateManager::edition($input['edition']);
        foreach (array_diff($keys,['action','edition','confirmed','fingerprint']) as $field)
            if (!is_string($input[$field])) throw new RuntimeException('Camp invàlid',422);
        if ($action==='confirm' || $action==='resume_cancellation') {
            if ($input['confirmed']!==true) throw new RuntimeException('Cal confirmació explícita',422);
            if ($action==='resume_cancellation' && ($input['to']!=='ANUL·LAT' || $input['fingerprint']!==null))
                throw new RuntimeException('Recuperació només de l’anul·lació original',422);
            IntranetCourseStateManager::transition($input['from'],$input['to']);
            IntranetCourseStateManager::requestId($input['request_id']);
            if ($input['to']==='ANUL·LAT') {
                if ($input['fingerprint']!==null && (!is_string($input['fingerprint']) || !preg_match('/^[a-f0-9]{64}$/D',$input['fingerprint'])))
                    throw new RuntimeException('Fingerprint invàlid',422);
            } elseif ($input['fingerprint']!==null) {
                throw new RuntimeException('Camp no aplicable',422);
            }
        } else {
            IntranetCourseStateManager::transition($input['from'],'ANUL·LAT');
        }
        return $input;
    }
}
