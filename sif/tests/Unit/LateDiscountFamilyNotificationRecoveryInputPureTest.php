<?php

declare(strict_types=1);

require dirname(__DIR__,2).'/src/autoload.php';

use Prisma\Sif\Service\LateDiscountFamilyNotificationReconciliationService as Recovery;

$case='UC090.FAMILY.'.str_repeat('a',64);
$uuid='11111111-1111-4111-8111-111111111111';
$proof='discount-evidence/22222222-2222-4222-8222-222222222222.bin';
$base=[
    'action'=>'preview','case_id'=>$case,
    'request_id'=>$uuid,
    'provider_ref'=>'SMTP-ACCEPTANCE-123456',
    'evidence_ref'=>$proof,
    'evidence_hash'=>str_repeat('b',64),
    'evidence_size'=>123,
    'review_statement'=>str_repeat('Validació independent d’acceptació del proveïdor SMTP. ',2),
];
$n=0;
$ok=static function(bool $v,string $label)use(&$n):void{
    if(!$v)throw new RuntimeException('UC090 family SMTP recovery '.$label);
    ++$n;
};
$deny=static function(Closure $call,string $label)use($ok):void{
    try{$call();}
    catch(DomainException|InvalidArgumentException|TypeError $error){
        $ok(true,$label);return;
    }
    throw new RuntimeException('Expected UC090 SMTP recovery reject '.$label);
};
$ok(Recovery::parse(['action'=>'inspect','case_id'=>$case])['action']==='inspect',
    'read-only inspect has minimal fields');
$ok(Recovery::parse($base)===$base,'preview has independent provider proof shape');
$confirm=$base;$confirm['action']='confirm';
$confirm['expected_fingerprint']=str_repeat('f',64);
$ok(Recovery::parse($confirm)===$confirm,'explicit confirmation carries expected hash');
$bad=$base;$bad['action']='send';
$deny(fn()=>Recovery::parse($bad),'no email sending action');
$bad=$base;$bad['amount_cents']=999999;
$deny(fn()=>Recovery::parse($bad),'cannot pass money amount');
$bad=$base;$bad['case_id']='UC090.FAMILY.invalid';
$deny(fn()=>Recovery::parse($bad),'case must be exact');
$bad=$base;$bad['request_id']='new-request';
$deny(fn()=>Recovery::parse($bad),'request UUID immutable');
$bad=$base;$bad['provider_ref']='none';
$deny(fn()=>Recovery::parse($bad),'provider acceptance reference required');
$bad=$base;$bad['evidence_ref']='../../another.bin';
$deny(fn()=>Recovery::parse($bad),'private proof path traversal denied');
$bad=$base;$bad['evidence_hash']='fake';
$deny(fn()=>Recovery::parse($bad),'private evidence digest required');
$bad=$base;$bad['evidence_size']=123.0;
$deny(fn()=>Recovery::parse($bad),'float proof size denied');
$bad=$base;$bad['evidence_size']=2097153;
$deny(fn()=>Recovery::parse($bad),'oversized private proof denied');
$bad=$base;$bad['review_statement']='staff said so';
$deny(fn()=>Recovery::parse($bad),'specific independent provider review mandatory');
$bad=$confirm;$bad['expected_fingerprint']='not-hex';
$deny(fn()=>Recovery::parse($bad),'stale or malformed preview rejected');
$bad=['action'=>'inspect','case_id'=>$case,'provider_ref'=>'accepted'];
$deny(fn()=>Recovery::parse($bad),'read action cannot claim provider ACK');
echo "$n PASS / 0 FAIL\n";
