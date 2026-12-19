<?php
declare(strict_types=1);
use Prisma\Sif\Service\CoursePayerV2;
use Prisma\Sif\Exception\SifException;
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/intranet/app/PayerV2Template.php';

$p=['invoice'=>true,'email'=>'contact@example.org','company'=>'Centre','nif'=>'EXAMPLE','address'=>'Carrer',
    'zip'=>'08001','city'=>'Barcelona','province'=>'Barcelona','country'=>'Espanya','reason'=>'PRIVAT'];
$b=CoursePayerV2::billing($p,$p['email']);
if ($b['country']!=='ES'||$b['name']!=='Centre'||isset($b['reason'])) throw new RuntimeException();
try {
    CoursePayerV2::billing($p,'other@example.org');
    throw new RuntimeException('Unexpected grant');
} catch (SifException $expected) {}
$p['invoice']=false;
if (CoursePayerV2::billing($p,$p['email'])!==null) throw new RuntimeException();
$mail=(new PayerV2Template())->message('Joana','Curs',1234,'[ENLLAC_PAY]');
if (substr_count($mail['text'],'[ENLLAC_PAY]')!==1||!str_contains($mail['text'],'12,34 €')) throw new RuntimeException();
putenv('SIF_ENV=development');
putenv('SIF_PAYER_V2_SMTP_DEV=1');
putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@example.test');
$native=['use_dev_smtp'=>true,'recheck'=>static fn()=>true];
if (!CoursePayerV2::nativeMailAvailable($native)) throw new RuntimeException('Native SMTP not advertised');
if (CoursePayerV2::nativeMailAvailable($native+['deliver'=>static fn()=>null])
    || CoursePayerV2::nativeMailAvailable(['use_dev_smtp'=>true])
    || CoursePayerV2::nativeMailAvailable($native+['use_terms_transport'=>true])) {
    throw new RuntimeException('Ambiguous or incomplete SMTP accepted');
}
putenv('SIF_PAYER_V2_SMTP_DEV=0');
if (CoursePayerV2::nativeMailAvailable($native)) throw new RuntimeException('SMTP kill switch ignored');
echo "OK\n";
