<?php
declare(strict_types=1);
use Prisma\Sif\Service\{CoursePayerInvitation,CoursePaymentContinuationLink};
foreach (['TransitionalCourseTerms','CoursePayerV2','CoursePaymentContinuationLink','CoursePayerInvitation'] as $name) {
    require_once dirname(__DIR__).'/src/Service/'.$name.'.php';
}
function invitationCheck(bool $ok):void { if (!$ok) throw new RuntimeException('Unexpected invitation result'); }
$row=['ID'=>5,'IDPAG'=>27,'active'=>'1','TIPUS_INSC'=>'I','TIPUS_DESC'=>'1','VALID_DESC'=>'1','A_PAGAR'=>'100','PAGAMENT'=>'0'];
$job=['enrollment_id'=>5,'idpag'=>27,'pending_cents'=>10000];
$profile=['rotate'=>false,'send'=>true];
invitationCheck(CoursePayerInvitation::eligible($row,$job,$profile));
foreach (['ID'=>6,'IDPAG'=>12,'active'=>'X','TIPUS_INSC'=>'G','TIPUS_DESC'=>'4','VALID_DESC'=>'2','PAGAMENT'=>'10'] as $k=>$v) {
    invitationCheck(!CoursePayerInvitation::eligible([$k=>$v]+$row,$job,$profile));
}
invitationCheck(!CoursePayerInvitation::eligible(['TIPUS_DESC'=>'6','VALID_DESC'=>'0']+$row,$job,$profile));
invitationCheck(!CoursePayerInvitation::eligible($row,$job,['rotate'=>true]+$profile));
invitationCheck(!CoursePayerInvitation::eligible($row,$job,['send'=>false]+$profile));
invitationCheck(CoursePayerInvitation::eligible(['PAGAMENT'=>'40']+$row,['pending_cents'=>6000]+$job,$profile));
$db=new PDO('sqlite::memory:');
$db->exec("CREATE TABLE params(TIPUS TEXT,VALOR TEXT,DATAI TEXT,DATAF TEXT)");
$issuer=new CoursePaymentContinuationLink();
invitationCheck($issuer->bookmarkableInvitationUrl($db,27,'development')===null);
$db->exec("INSERT INTO params VALUES('keyEncriptar','test-key-2179','2000-01-01',NULL)");
$url=$issuer->bookmarkableInvitationUrl($db,27,'development');
invitationCheck(is_string($url)&&str_starts_with($url,'https://pay-dev.prisma.cat/pagament/#')&&filter_var($url,FILTER_VALIDATE_URL)!==false);
foreach (['PACK','GRUP'] as $source) {
    $groupUrl=$issuer->bookmarkableInvitationUrl($db,27,'development',$source);
    invitationCheck(is_string($groupUrl)&&str_starts_with($groupUrl,'https://pay-dev.prisma.cat/pagaments/#'));
}
$db->exec("INSERT INTO params SELECT * FROM params");
invitationCheck($issuer->bookmarkableInvitationUrl($db,27,'development')===null);
echo "Invitation policy and UC058 link OK\n";
