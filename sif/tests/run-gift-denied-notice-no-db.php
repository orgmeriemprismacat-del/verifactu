<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';

use Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy as Policy;
use Prisma\Sif\Service\RedsysDeniedPaymentNoticePlanner as Planner;
use Prisma\Sif\Service\OriginalPaymentMailTemplate as Template;
use Prisma\Sif\Service\NotificationPhpMailerTransport as Transport;

function checkGiftDenied(bool $ok,string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS: $label\n";
}
function rejectGiftDenied(callable $fn,string $label): void {
    $rejected=false;
    try {$fn();} catch (Throwable) {$rejected=true;}
    checkGiftDenied($rejected,$label);
}
$env=['SIF_ENV'=>'development','SIF_GIFT_DENIED_NOTICE_ENABLED'=>'1','SIF_REDSYS_GIFT_CUTOVER_ENABLED'=>'1','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'=>'1'];
$prodFlags=['SIF_NOTIFICATION_ALLOW_PRODUCTION','SIF_NOTIFICATION_SMTP_ENABLED','SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED','SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED'];
$old=[];
foreach($env as $k=>$v){$old[$k]=getenv($k);putenv($k.'='.$v);}
foreach($prodFlags as $flag){$old[$flag]=getenv($flag);putenv($flag.'=0');}
try {
    checkGiftDenied(Policy::giftEnabled(),'explicit gift gate');
    foreach(array_keys($env) as $k){
        putenv($k.'=0');
        checkGiftDenied(!Policy::giftEnabled(),$k.' disabled');
        putenv($k.'='.$env[$k]);
    }
    // Pure transport guard: no PHPMailer instance, DB or SMTP connection.
    $archive = ['to'=>'resguard.gestio@formacio.prisma.cat','attachments'=>[],'archive_payment_copy'=>false];
    Transport::assertDeniedGiftResguardEnvelope($archive,'development','qa@example.test');
    checkGiftDenied(true,'KO archive accepts isolated DEV envelope');
    foreach (['resguard.gestio@formacio.prisma.cat',' RESGUARD.GESTIO@PRISMA.CAT '] as $alias) {
        rejectGiftDenied(fn()=>Transport::assertDeniedGiftResguardEnvelope($archive,'development',$alias),'KO archive rejects actual archive as DEV destination');
    }
    foreach (['to'=>'other@example.test','attachments'=>[['name'=>'targeta.pdf']],'archive_payment_copy'=>true] as $field=>$value) {
        rejectGiftDenied(fn()=>Transport::assertDeniedGiftResguardEnvelope(array_replace($archive,[$field=>$value]),'development','qa@example.test'),'KO archive rejects unsafe '.$field);
    }
    rejectGiftDenied(fn()=>Transport::assertDeniedGiftResguardEnvelope($archive,'preproduction',$archive['to']),'KO archive rejects environment mismatch');
    putenv('SIF_GIFT_DENIED_NOTICE_ENABLED=0');
    rejectGiftDenied(fn()=>Transport::assertDeniedGiftResguardEnvelope($archive,'development','qa@example.test'),'KO archive rejects disabled policy');
    putenv('SIF_GIFT_DENIED_NOTICE_ENABLED=1');
    putenv('SIF_ENV=preproduction');
    Transport::assertDeniedGiftResguardEnvelope($archive,'preproduction',$archive['to']);
    checkGiftDenied(true,'KO archive retains existing PRE policy and exact destination');
    rejectGiftDenied(fn()=>Transport::assertDeniedGiftResguardEnvelope($archive,'preproduction','other@example.test'),'KO archive rejects unrelated PRE destination');
    putenv('SIF_ENV=development');
    $snapshot=['gift'=>['ID'=>42,'MAILC'=>' Buyer@example.test ','NOMC'=>'Nom <prova>',
        'NOM_CURS'=>'Curs <script>','IMPORT'=>'120.00','CODI'=>'ABCDEFGH23']];
    $row=['SOURCE_TYPE'=>'REGAL','SOURCE_ID'=>'42','IDPAG'=>null,'DS_ORDER'=>'1234GIFT',
        'SNAPSHOT_JSON'=>json_encode($snapshot,JSON_THROW_ON_ERROR),'BANK_STATUS'=>'ERROR',
        'SIGNATURE_VALID'=>1,'RESPONSE_CODE'=>'0101','EVIDENCE_STATUS'=>'CAPTURED',
        'PAYLOAD_HASH'=>str_repeat('a',64),'EVIDENCE_HASH'=>str_repeat('a',64),
        'EVIDENCE_RESPONSE'=>'0101','BANK_AMOUNT'=>'120.00','EVIDENCE_AMOUNT'=>'120.00',
        'EXPECTED_AMOUNT'=>'120.00','INTENT_CURRENCY'=>'EUR','CURRENCY_CODE'=>'978','INTENT_STATUS'=>'PENDING',
        'TERMINAL'=>'1','INTENT_TERMINAL'=>'1','BANK_ID'=>9];
    $verified=Policy::verifyBankRow($row);
    checkGiftDenied($verified===$snapshot,'gift source without IDPAG');
    $messages=Planner::messages($row,$verified);
    checkGiftDenied(count($messages)===2,'two independent notifications');
    $internal=$messages[1];
    checkGiftDenied($internal['template_code']===Policy::GIFT_RESGUARD && $internal['recipient_type']==='RESGUARD','separate internal role');
    checkGiftDenied($internal['recipient_hash']===hash('sha256','resguard.gestio@formacio.prisma.cat'),'approved internal recipient');
    checkGiftDenied($internal['idempotency_key']==='NOTIFY|REDSYS_DENIED|GIFT_TPV_DENEGAT_RESGUARD|ORDER:1234GIFT','separate stable internal key');
    checkGiftDenied($internal['uuid_factura']===null && $internal['uuid_payment']===null,'internal no fiscal mutation');
    checkGiftDenied(!str_contains(json_encode($internal),'ABCDEFGH23'),'no internal secret in outbox');
    checkGiftDenied(Planner::messages($row,$verified)===$messages,'stable replay for both roles');
    $message=$messages[0];
    checkGiftDenied($message['recipient_hash']===hash('sha256','buyer@example.test'),'frozen buyer hash');
    checkGiftDenied($message['uuid_factura']===null && $message['uuid_payment']===null,'no fiscal record or payment');
    checkGiftDenied($message['idempotency_key']==='NOTIFY|REDSYS_DENIED|GIFT_TPV_DENEGAT_COMPRADOR|ORDER:1234GIFT','stable key');
    checkGiftDenied(!str_contains(json_encode($message),'ABCDEFGH23'),'no redeem code in outbox');
    foreach(['IDPAG'=>42,'SOURCE_ID'=>'43','BANK_STATUS'=>'RECEIVED','SIGNATURE_VALID'=>0,
        'RESPONSE_CODE'=>'0000','EVIDENCE_STATUS'=>'REVIEW','EVIDENCE_HASH'=>str_repeat('b',64),
        'BANK_AMOUNT'=>'121.00','INTENT_TERMINAL'=>'2','INTENT_STATUS'=>'REVIEW'] as $k=>$v){
        $bad=$row;$bad[$k]=$v;
        rejectGiftDenied(fn()=>Policy::verifyBankRow($bad),$k.' rejected');
    }
    $bad=$row;$bad['TERMINAL']='';$bad['INTENT_TERMINAL']='';
    rejectGiftDenied(fn()=>Policy::verifyBankRow($bad),'missing terminal rejected even when equal');
    $bad=$row;unset($bad['INTENT_STATUS']);
    rejectGiftDenied(fn()=>Policy::verifyBankRow($bad),'missing intent state rejected');
    $cancelled=$row;$cancelled['INTENT_STATUS']='CANCELLED';
    checkGiftDenied(Policy::verifyBankRow($cancelled)===$snapshot,'retired intent with definitive evidence');
    putenv('SIF_GIFT_DENIED_NOTICE_ENABLED=0');
    rejectGiftDenied(fn()=>Policy::verifyBankRow($row),'disabled gift refuses direct bank verification');
    putenv('SIF_GIFT_DENIED_NOTICE_ENABLED=1');
    $notice=Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,null);
    checkGiftDenied(str_contains($notice['text'],'revisar l’estat del pagament'),'contact fallback when retry unavailable');
    checkGiftDenied(!str_contains($notice['html'],'/regal/pagament/'),'no invalid retry link');
    checkGiftDenied(str_contains($notice['html'],'&lt;script&gt;')&&!str_contains($notice['html'],'<script>'),'escaped course');
    checkGiftDenied($notice['subject']==='Error en el pagament del val regal ABCDEFGH23','original KO buyer subject');
    checkGiftDenied(!str_contains($notice['html'],'ABCDEFGH23') && !str_contains($notice['text'],'ABCDEFGH23'),'no redemption credential in buyer body');
    checkGiftDenied(!str_contains($notice['html'],'Beneficiari:') && !str_contains($notice['html'],'REGAL-42') && !str_contains($notice['text'],'dos dies laborables'),'no alternative payment without verified link');
    $url='https://pay-dev.prisma.cat/regal/pagament/v2.'.str_repeat('a',40);
    $copy=Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,null,'RESGUARD');
    checkGiftDenied(str_contains($copy['subject'],'1234GIFT') && str_contains($copy['text'],'Denegat 0101'),'internal metadata only');
    checkGiftDenied(!str_contains(implode(' ',$copy),'no ha generat cap factura') && !str_contains(implode(' ',$copy),'Consulta l’estat actual al SIF'),'no technical instructions in internal mail');
    checkGiftDenied(!str_contains(implode(' ',$copy),'ABCDEFGH23') && !str_contains(implode(' ',$copy),'/regal/pagament/') && !str_contains(implode(' ',$copy),'Buyer@example.test'),'internal copy excludes credentials and contact');
    $valid = $snapshot;
    $valid['gift']['NOMC'] = 'Compradora de prova';
    $valid['gift']['NOM_CURS'] = 'Curs de prova';
    $safeCopy = Template::giftDenied($valid,'1234GIFT','120.00','0101','28/11/2026 10:00:00',null,'RESGUARD');
    checkGiftDenied($safeCopy['subject']==='Error en el pagament del val regal - 1234GIFT','original safe KO subject');
    foreach (['html','text'] as $field) {
        checkGiftDenied(str_contains($safeCopy[$field],'Compradora de prova') && str_contains($safeCopy[$field],'Curs de prova'),'safe original operational fields');
        checkGiftDenied(str_contains($safeCopy[$field],'28/11/2026 10:00:00') && str_contains($safeCopy[$field],'Departament de Formació'),'date and corporate signature');
    }
    $valid['gift']['NOMC'] = 'prefix ABCDEFGH23';
    $valid['gift']['NOM_CURS'] = 'https://example.test/targetes-regal/ABCDEFGH23';
    $redacted = Template::giftDenied($valid,'1234GIFT','120.00','0101',null,null,'RESGUARD');
    checkGiftDenied(!str_contains(implode(' ',$redacted),'ABCDEFGH23') && !str_contains(implode(' ',$redacted),'example.test/targetes-regal/'),'redact injected credentials in operational fields');
    rejectGiftDenied(fn()=>Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,$url,'RESGUARD'),'internal token rejected');
    $linked=Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,$url);
    checkGiftDenied(str_contains($linked['html'],$url)&&str_contains($linked['text'],$url),'authorized PAY link in both formats');
    checkGiftDenied(str_contains($linked['html'],'Pagar amb targeta') && str_contains($linked['html'],'background-color:#285691') && str_contains($linked['text'],'dos dies laborables'),'retry and transfer options');
    checkGiftDenied(!str_contains($copy['text'],'transferència bancària'),'no transfer instructions in internal copy');
    checkGiftDenied(str_contains($linked['html'],'Opció 1. Pagament amb targeta') && str_contains($linked['html'],'Opció 2. Transferència o ingrés bancari'),'same payment options as CURS');
    checkGiftDenied(!str_contains($notice['html'],'>Pagar amb targeta</a>') && !str_contains($notice['html'],'[URL_PAGAMENT]'),'no card button without verified URL');
    checkGiftDenied(str_contains($linked['html'],'Beneficiari:') && str_contains($linked['html'],'CaixaBank (La Caixa)') && str_contains($linked['html'],'BBVA') && str_contains($linked['html'],'«REGAL-42»') && str_contains($linked['text'],'«REGAL-42»'),'original accounts and approved public gift transfer concept');
    checkGiftDenied(!str_contains($linked['html'],'NIF/NIE/Passaport') && !str_contains($linked['html'],'[CODI]') && !str_contains($linked['html'],'[CONCEPTE_BANCARI]'),'no course concept or unresolved placeholders');
    checkGiftDenied(!str_contains($copy['html'],'Beneficiari:') && !str_contains($copy['html'],'ABCDEFGH23'),'no transfer details or credentials in archive');
    checkGiftDenied(!str_contains($linked['html'],'ABCDEFGH23') && !str_contains($linked['text'],'ABCDEFGH23'),'redemption credential not used as transfer concept');
    $badId = $snapshot; $badId['gift']['ID'] = '42<script>';
    rejectGiftDenied(fn()=>Template::giftDenied($badId,'1234GIFT','120.00','0101',null,$url),'invalid public gift reference rejected');
    rejectGiftDenied(fn()=>Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,str_replace('pay-dev','pay-pre',$url)),'cross-environment link rejected');
    rejectGiftDenied(fn()=>Template::giftDenied($snapshot,'1234GIFT','120.00','0000',null,null),'successful payment cannot render KO');
    putenv('SIF_ENV=production');
    checkGiftDenied(!Policy::giftEnabled(),'PROD blocked by default');
    checkGiftDenied(!in_array(Policy::GIFT_BUYER,Policy::codes(),true) && !in_array(Policy::GIFT_RESGUARD,Policy::codes(),true),'both roles disabled');
    putenv('SIF_NOTIFICATION_ALLOW_PRODUCTION=1');
    checkGiftDenied(Policy::giftEnabled() && Policy::codes()===Policy::codesFor('REGAL'),'PROD REGAL-only scope');
    $old['SIF_LEGACY_DB_DSN']=getenv('SIF_LEGACY_DB_DSN');
    foreach (['gestio','web'] as $schema) {
        putenv('SIF_LEGACY_DB_DSN=mysql:host=fixture.invalid;dbname='.$schema);
        checkGiftDenied(Policy::sifDatabase()==='factures' && Policy::webDatabases()===[$schema],'PROD exact runtime database boundary');
    }
    checkGiftDenied(!Policy::enqueueAllowed() && !Policy::smtpAllowed(),'PROD explicit queue and SMTP flags required');
    putenv('SIF_GIFT_DENIED_NOTICE_ENQUEUE_PROD_ENABLED=1');
    checkGiftDenied(Policy::enqueueAllowed() && !Policy::smtpAllowed(),'PROD queue independent from SMTP');
    putenv('SIF_NOTIFICATION_SMTP_ENABLED=1');
    putenv('SIF_GIFT_DENIED_NOTICE_SMTP_PROD_ENABLED=1');
    checkGiftDenied(Policy::smtpAllowed(),'PROD SMTP authorized');
    Transport::assertDeniedGiftResguardEnvelope($archive,'production',$archive['to']);
    $prodUrl=str_replace('pay-dev','pay',$url);
    $prodNotice=Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,$prodUrl);
    checkGiftDenied(str_contains($prodNotice['html'],$prodUrl),'PROD canonical URL rendered');
    rejectGiftDenied(fn()=>Template::giftDenied($snapshot,'1234GIFT','120.00','0101',null,$url),'PROD rejects DEV URL');
    $nonGift=$row;$nonGift['SOURCE_TYPE']='CURS';
    rejectGiftDenied(fn()=>Policy::verifyBankRow($nonGift),'PROD refuses non-REGAL evidence');
    rejectGiftDenied(fn()=>Planner::messages($nonGift,$snapshot),'PROD refuses non-REGAL enqueue');
    foreach ($prodFlags as $flag) {
        putenv($flag.'=0');
        checkGiftDenied(!Policy::smtpAllowed(),'PROD send fails closed without '.$flag);
        putenv($flag.'=1');
    }
    foreach (['SIF_GIFT_DENIED_NOTICE_ENABLED','SIF_REDSYS_GIFT_CUTOVER_ENABLED','SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED'] as $flag) {
        putenv($flag.'=0');
        checkGiftDenied(!Policy::giftEnabled() && !Policy::smtpAllowed(),'PROD fails closed without '.$flag);
        putenv($flag.'=1');
    }
    putenv('SIF_ENV=test');
    checkGiftDenied(!Policy::environmentAllowed() && !Policy::smtpAllowed(),'TEST remains blocked');
} finally {foreach($old as $k=>$v)putenv($v===false?$k:$k.'='.$v);}
