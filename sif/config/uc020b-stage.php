<?php
declare(strict_types=1);

// UC020b private WEB→SIF operation staging. No default category or role.
if(getenv('SIF_ENV')!=='development'
    ||getenv('SIF_UC020B_WEB_STAGE_DEV_ENABLED')!=='1') {
    throw new RuntimeException('UC020b WEB commercial staging is disabled.',503);
}
$decode=static function(string $key):array{
    $raw=getenv($key);
    if(!is_string($raw)||$raw===''||strlen($raw)>12000)throw new RuntimeException('UC020b staging policy missing.',503);
    try{$value=json_decode($raw,true,16,JSON_THROW_ON_ERROR);}
    catch(JsonException $e){throw new RuntimeException('UC020b staging policy invalid.',503);}
    if(!is_array($value)||$value===[])throw new RuntimeException('UC020b staging policy empty.',503);
    return $value;
};
$label=static function(string $key):string {
    $value=getenv($key);
    if(!is_string($value)||preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D',$value)!==1){
        throw new RuntimeException('UC020b operation classification unapproved.',503);
    }
    return $value;
};
return [
    'roles'=>$decode('SIF_UC020B_WEB_STAGE_ROLES_JSON'),
    'type_products'=>$decode('SIF_UC020B_WEB_STAGE_TYPE_PRODUCTS_JSON'),
    'operation_type'=>$label('SIF_UC020B_WEB_STAGE_OPERATION_TYPE'),
    'classification'=>$label('SIF_UC020B_WEB_STAGE_CLASSIFICATION'),
    'classification_reason'=>$label('SIF_UC020B_WEB_STAGE_CLASSIFICATION_REASON'),
    'pending_status'=>$label('SIF_UC020B_WEB_STAGE_PENDING_STATUS'),
    'beneficiary_role'=>$label('SIF_UC020B_WEB_STAGE_BENEFICIARY_ROLE'),
];
