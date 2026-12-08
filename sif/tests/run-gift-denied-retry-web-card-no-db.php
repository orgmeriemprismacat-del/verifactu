<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Service\RedsysDeniedPaymentRetryLink;
use Prisma\Sif\Service\WebGiftCardReservationCustody;

$check = static function (bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
};
$method = new ReflectionMethod(RedsysDeniedPaymentRetryLink::class, 'giftCardReadyForRetry');
$run = static fn(array $gift, array $snapshot, callable $metadata): bool =>
    $method->invoke(null, 42, $gift, $snapshot, $metadata);
$env = ['SIF_ENV'=>'development','SIF_GIFT_WEB_CARD_ENABLED'=>'0',
    'SIF_GIFT_WEB_CARD_HTTPS_ENABLED'=>'0','SIF_GIFT_WEB_CARD_ROOT'=>''];
$old = [];
foreach ($env as $key=>$value) {$old[$key]=getenv($key);putenv($key.'='.$value);}
try {
    $gift = ['CCURS'=>'COM','NOM_CURS'=>'Comunicació','ESTIL'=>2,'DESTI'=>'Destinatari',
        'DEDICATORIA'=>'Felicitats','ORIGEN'=>'Comprador','CODI'=>'SYNTHETIC_GIFT'];
    $fields = WebGiftCardReservationCustody::fields($gift);
    $proof = ['version'=>1,'environment'=>'development','gift_id'=>42,
        'card_sha256'=>WebGiftCardReservationCustody::cardHash($fields),
        'pdf_sha256'=>str_repeat('a',64),'size'=>1000];
    $calls=0;
    $valid = static function (int $id,array $actual,?array $p) use (&$calls,$fields,$proof): array {
        ++$calls;
        if ($id!==42 || $actual!==$fields || ($p!==null && $p!==$proof)) {
            throw new RuntimeException('Unexpected metadata request');
        }
        return ['proof'=>array_reverse($proof,true)];
    };
    $check($run($gift,[],$valid) && $calls===0,'unmarked legacy order needs no metadata');
    $snapshot=['web_gift_card'=>$proof];
    $check($run($gift,$snapshot,$valid) && $calls===1,'pinned order verified even with flags off');
    $check(!$run($gift,['web_gift_card'=>null],$valid) && $calls===1,'malformed pin never calls metadata');
    $check(!$run(array_replace($gift,['DEDICATORIA'=>'Changed']),$snapshot,$valid) && $calls===1,'changed personalization blocks');
    $check(!$run($gift,$snapshot,static fn()=>['proof'=>array_replace($proof,['pdf_sha256'=>str_repeat('b',64)])]),'different PDF hash blocks');
    $check(!$run($gift,$snapshot,static fn()=>['proof'=>array_replace($proof,['size'=>1001])]),'different PDF size blocks');
    $check(!$run($gift,$snapshot,static fn()=>['proof'=>array_replace($proof,['environment'=>'preproduction'])]),'different environment blocks');
    $check(!$run($gift,$snapshot,static fn()=>['proof'=>array_replace($proof,['gift_id'=>43])]),'different gift blocks');
    $check(!$run($gift,$snapshot,static fn()=>[]),'missing metadata blocks');
    $check(!$run($gift,$snapshot,static function(){throw new RuntimeException('Synthetic timeout');}),'transport failure blocks');
    foreach (['SIF_GIFT_WEB_CARD_ENABLED'=>'1','SIF_GIFT_WEB_CARD_HTTPS_ENABLED'=>'1','SIF_GIFT_WEB_CARD_ROOT'=>'/synthetic/private'] as $key=>$value) {
        putenv($key.'='.$value);
        $check($run($gift,[],$valid),'unmarked order with '.$key.' requires valid metadata');
        $check(!$run($gift,[],static fn()=>[]),'unmarked order with '.$key.' blocks absent metadata');
        putenv($key.'='.$env[$key]);
    }
} finally {
    foreach ($old as $key=>$value) putenv($value===false?$key:$key.'='.$value);
}
