<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountRefundSettlementHttpPolicy as Policy;

$n=0;
$ok=static function(bool $yes,string $what)use(&$n):void{
    if(!$yes)throw new RuntimeException('UC090 refund HTTP '.$what);
    ++$n;
};
$deny=static function(array $input,string $what)use($ok):void{
    try{Policy::parse(json_encode($input,JSON_THROW_ON_ERROR));}
    catch(InvalidArgumentException|JsonException|DomainException $e){
        $ok(true,$what);return;
    }
    throw new RuntimeException('UC090 expected refund HTTP denial: '.$what);
};
$case='UC090-APPROVAL-12345';
$req='11111111-1111-4111-8111-111111111111';
$sha=str_repeat('a',64);
$preview=['action'=>'preview','case_id'=>$case];
$confirm=['action'=>'confirm','case_id'=>$case,
    'request_id'=>$req,'expected_fingerprint'=>$sha];
$status=['action'=>'status','case_id'=>$case,'request_id'=>$req];
$ok(Policy::parse(json_encode($preview))===$preview,'preview accepted');
$ok(Policy::parse(json_encode($confirm))===$confirm,'confirm accepted');
$ok(Policy::parse(json_encode($status))===$status,'status accepted');
$deny($preview+['amount'=>'20.00'],'cannot type amount');
$deny($preview+['bank_confirmation'=>true],'cannot type bank-confirmed flag');
$deny($preview+['payer_party_key'=>'payer-id'],'cannot choose payer');
$deny($preview+['external_reference'=>'reference'],'cannot type bank reference');
$deny($preview+['invoice_uuid'=>$req],'cannot redirect fiscal invoice');
$deny(['action'=>'refund','case_id'=>$case],'cannot call a bank from this endpoint');
$deny(['action'=>'confirm','case_id'=>$case],'confirm requires signed receipt UUID and preview');
$deny($confirm+['bank_refund_confirmed'=>true],'extra confirmation claim denied');
$bad=$confirm;$bad['request_id']='11111111-1111-1111-1111-111111111111';
$deny($bad,'request must be stable UUIDv4');
$bad=$confirm;$bad['expected_fingerprint']='invalid';
$deny($bad,'changed fingerprint denied');
$bad=$confirm;$bad['case_id']='';
$deny($bad,'empty case denied');
$bad=$confirm;$bad['action']='status';
$deny($bad,'status may not inherit confirm fingerprint');
$bad=$status;$bad['expected_fingerprint']=$sha;
$deny($bad,'status only accepts idempotency request');
echo "$n PASS / 0 FAIL\n";
