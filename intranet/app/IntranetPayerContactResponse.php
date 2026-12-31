<?php
declare(strict_types=1);

/** UC-1764 only: validate a legacy contact administration response before
 * exposing history or reporting a write. No change to owner ACL or commands. */
final class IntranetPayerContactResponse
{
    public static function inspect(array $response,int $id,string $action):array
    {
        $raw=$response['_http_status']??null;
        $http=is_int($raw)&&$raw>=100&&$raw<=599?$raw:0;
        if ($http!==200) {
            // A read can report the actual denial/conflict. A write with no
            // confirmed result stays uncertain; don't invite blind retries.
            $status=$action==='READ'&&in_array($http,[401,403,404,409,422],true)?$http:503;
            return ['status'=>$status,'stage'=>'OWNER_STATUS','http'=>$http];
        }
        $data=$response['result']??null;
        if (($response['ok']??null)!==true||!is_array($data)
            ||!is_array($data['history']??null)||!array_is_list($data['history'])
            ||!is_array($data['deliveries']??null)||!array_is_list($data['deliveries'])
            ||($data['changed']??null)!==($action!=='READ')) {
            return ['status'=>503,'stage'=>'OWNER_RESPONSE','http'=>$http];
        }
        foreach (array_merge($data['history'],$data['deliveries']) as $row) {
            if (!is_array($row)||array_is_list($row))
                return ['status'=>503,'stage'=>'OWNER_RESPONSE','http'=>$http];
        }
        if (($data['id_insc']??null)!==$id||!is_int($data['idpag']??null)||$data['idpag']<=0) {
            return ['status'=>503,'stage'=>'OWNER_SCOPE','http'=>$http];
        }
        return ['status'=>200,'data'=>$data];
    }
}
