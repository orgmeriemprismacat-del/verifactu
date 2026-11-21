<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/IntranetRoutinePaymentInstructions.php';
putenv('SIF_ENV=development');

$pending=['source'=>'WEB_INSCRIPCIONS','status'=>'PENDING',
    'payment_instructions_allowed'=>true,'amount_due'=>'60.00'];
$covered=['source'=>'WEB_INSCRIPCIONS','status'=>'COVERED',
    'payment_instructions_allowed'=>false,'amount_due'=>'0.00'];
$review=['source'=>'WEB_INSCRIPCIONS','status'=>'REVIEW',
    'payment_instructions_allowed'=>false,'amount_due'=>null];
$original='<p>Bon dia, recorda el curs.</p>';
$uc106='https://pay-dev.prisma.cat/pagament/#v1.123.456.1800000000.'
    .str_repeat('A',43);
$uc107='https://pay-dev.prisma.cat/confirmacio/#uc107v2.'
    .str_repeat('A',42);
$count=0;
$assert=static function(bool $v,string $label)use(&$count):void{
    if(!$v){fwrite(STDERR,'FAIL: '.$label.PHP_EOL);exit(1);}
    $count++;echo 'PASS: '.$label.PHP_EOL;
};
$refuse=static function(array $economic,?string $url,string $expected,
    ?string $body=null)use($assert,$original):void{
    $body ??= $original;
    try{IntranetRoutinePaymentInstructions::append(
        $body,$economic,$url,'Formació psicopedagògica','ABC','11'
    );}
    catch(RuntimeException $error){
        $assert($error->getCode()===409&&$error->getMessage()===$expected,$expected);
        return;
    }
    $assert(false,'email block should not be rendered without a durable link');
};
$assert(IntranetRoutinePaymentInstructions::append($original,$covered,null,'','','')===$original,
    'covered payment retains original message unchanged');
$refuse($pending,null,'NOTICE_PAYMENT_EMAIL_LINK_MISSING');
$refuse($pending,$uc106,'NOTICE_PAYMENT_UC106_TOKEN_TOO_SHORT_FOR_EMAIL');
$refuse($pending,$uc107,'NOTICE_PAYMENT_UC107_NEEDS_VERIFIED_HOLDER');
$refuse($pending,'https://pay-dev.prisma.cat/fake','NOTICE_PAYMENT_EMAIL_URL_NOT_APPROVED');
$refuse($pending,'https://pay.prisma.cat/pagament/#v1.123.456.1800000000.'.str_repeat('A',43),
    'NOTICE_PAYMENT_EMAIL_URL_NOT_APPROVED');
$refuse($review,$uc106,'NOTICE_PAYMENT_REVIEW_REQUIRED');
$refuse($pending,$uc106,'NOTICE_PAYMENT_BLOCK_ALREADY_APPENDED',
    $original.'<!-- PRISMA_ROUTINE_PAYMENT_BLOCK -->');
$other=$pending;$other['source']='SIF_LEDGER';
$refuse($other,$uc106,'NOTICE_PAYMENT_SOURCE_NOT_VERIFIED');
$invalid=$pending;$invalid['amount_due']='100.001';
$refuse($invalid,$uc106,'NOTICE_PAYMENT_SCOPE_NOT_VERIFIED');
$invalid=$pending;$invalid['payment_instructions_allowed']=false;
$refuse($invalid,$uc106,'NOTICE_PAYMENT_SCOPE_NOT_VERIFIED');

$src=file_get_contents(dirname(__DIR__) . '/app/IntranetRoutinePaymentInstructions.php');
$assert(is_string($src)&&str_contains($src,'missatgeTextManeresPagar.php'),
    'original transfer/card methods template retained for future approved link');
$assert(is_string($src)&&str_contains($src,
    'IntranetPendingNoticePaymentLinkPolicy::assertEmailSafe'),
    'email link safety guard enforced before HTML template');
$assert(is_string($src)&&!preg_match('/MailSMTP|->send\s*\(/',$src),
    'template helper cannot send SMTP');
echo $count.' fail-closed payment-template checks PASS'.PHP_EOL;
