<?php
declare(strict_types=1);
require __DIR__.'/../app/IntranetPayerContactResponse.php';

function check(bool $valid,string $label):void {
    if (!$valid) throw new RuntimeException($label);
}
$history=[['STATUS'=>'ACTIVE','PAYER_NAME'=>'Example']];
$data=['id_insc'=>8,'idpag'=>12,'history'=>$history,'deliveries'=>[],'changed'=>false];
$response=['ok'=>true,'_http_status'=>200,'result'=>$data];
$inspect=static fn(array $reply,string $action='READ'):array=>IntranetPayerContactResponse::inspect($reply,8,$action);
check($inspect($response)===['status'=>200,'data'=>$data],'valid read');
check($inspect(array_replace($response,['result'=>array_replace($data,['history'=>[]])]))['status']===200,'real empty history');
foreach ([401,403,404,409,422] as $status) {
    $reply=['ok'=>false,'_http_status'=>$status,'error'=>'private detail'];
    check($inspect($reply)===['status'=>$status,'stage'=>'OWNER_STATUS','http'=>$status],'read status '.$status);
    foreach (['SET','REVOKE'] as $action)
        check($inspect($reply,$action)['status']===503,'uncertain '.$action.' '.$status);
}
foreach ([0,301,429,500,502,503,504,'403',null] as $status)
    check($inspect(['ok'=>false,'_http_status'=>$status])['status']===503,'non-authoritative status');
foreach ([
    ['id_insc'=>9],['id_insc'=>'8'],['idpag'=>0],['idpag'=>null],['idpag'=>'12'],
] as $patch)
    check($inspect(array_replace($response,['result'=>array_replace($data,$patch)]))['stage']==='OWNER_SCOPE','wrong scope');
foreach ([
    ['history'=>null],['history'=>['STATUS'=>'ACTIVE']],['history'=>[false]],['deliveries'=>null],
    ['deliveries'=>[[]]],['changed'=>true],['changed'=>null]
] as $patch)
    check($inspect(array_replace($response,['result'=>array_replace($data,$patch)]))['stage']==='OWNER_RESPONSE','invalid result');
check($inspect(array_replace($response,['ok'=>false]))['stage']==='OWNER_RESPONSE','unconfirmed response');
foreach (['SET','REVOKE'] as $action) {
    check($inspect($response,$action)['status']===503,'write must be acknowledged');
    check($inspect(array_replace($response,['result'=>array_replace($data,['changed'=>true])]),$action)['status']===200,'confirmed write');
}
echo "PASS payer contact owner response: exact scope, complete lists, read status, uncertain writes.\n";
