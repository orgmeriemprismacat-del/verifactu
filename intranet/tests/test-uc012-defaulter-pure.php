<?php
declare(strict_types=1);
require __DIR__.'/../app/Uc012DefaulterReadModel.php';
require __DIR__.'/../../sif/src/autoload.php';
use Prisma\Sif\Service\DebtClaimDefaulterSource as Source;
use Prisma\Sif\Service\DebtClaimPolicy;
function check(bool $ok,string $label): void { if (!$ok) throw new RuntimeException($label); }
$cats=[
    ['entity'=>'E123','certificate'=>'abc','expected'=>'DEFAULTER_ENTITY'],
    ['entity'=>null,'certificate'=>null,'expected'=>'DEFAULTER_STUDENT_NO_CERT'],
    ['entity'=>'','certificate'=>'','expected'=>'DEFAULTER_STUDENT_NO_CERT'],
    ['entity'=>null,'certificate'=>'2025-01','expected'=>'DEFAULTER_STUDENT_CERT'],
];
foreach($cats as $c) {
    check(Uc012DefaulterReadModel::category($c)===$c['expected'],'WEB category');
    check(Source::reason(['ENTITAT'=>$c['entity'],'CERTIFICAT'=>$c['certificate']])===$c['expected'],'SIF category');
}
check(Source::money(['INSC CURS'=>'M','A_PAGAR'=>'100.30','PAGAMENT'=>'20.10'])===['100.30','20.10','80.20'],'partial payment');
foreach ([
    ['INSC CURS'=>'1','A_PAGAR'=>'100.00','PAGAMENT'=>'0.00'],
    ['INSC CURS'=>'M','A_PAGAR'=>'100.00','PAGAMENT'=>'100.00'],
    ['INSC CURS'=>'M','A_PAGAR'=>'100.00','PAGAMENT'=>null],
    ['INSC CURS'=>'M','A_PAGAR'=>'100.00','PAGAMENT'=>'-1.00'],
] as $row) {
    $blocked=false; try { Source::money($row); } catch(Throwable) { $blocked=true; }
    check($blocked,'invalid debt');
}
check(Uc012DefaulterReadModel::nextNotice('2026-01-01 10:00:00')==='2026-01-31 10:00:00','30 day legacy window');
check(Uc012DefaulterReadModel::nextNotice('')===null,'missing date');
check(Uc012DefaulterReadModel::nextNotice('2026-02-31')===null,'invalid calendar date');
$tz=new DateTimeZone('Europe/Madrid');
$policy=new DebtClaimPolicy();
$last=new DateTimeImmutable('2026-01-01 10:00:00',$tz);
$context=['enrollment_state'=>'M','pending_amount'=>'80.20','payer_type'=>'INDIVIDUAL','reason_code'=>'DEFAULTER_STUDENT_NO_CERT','certificate_present'=>false];
check($policy->evaluate('DEFAULTER',$last,false,new DateTimeImmutable('2026-01-31 09:59:59',$tz),$context)['allowed']===false,'too early');
check($policy->evaluate('DEFAULTER',$last,false,new DateTimeImmutable('2026-01-31 10:00:00',$tz),$context)['allowed']===true,'due');
check($policy->evaluate('DEFAULTER',$last,true,new DateTimeImmutable('2026-01-31 10:00:00',$tz),$context)['allowed']===false,'extension');
echo "UC012 FAC028 pure tests PASS\n";
