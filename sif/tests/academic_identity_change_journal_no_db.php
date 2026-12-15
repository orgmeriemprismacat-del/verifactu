<?php
declare(strict_types=1);
// Prepared, not run; synthetic values and pure planning only.
require dirname(__DIR__).'/src/autoload.php';

use Prisma\Sif\Repository\AcademicIdentityChangeJournal as Journal;
use Prisma\Sif\Service\AcademicIdentityWebCasWriter as Writer;

function checkIdentityChange(bool $ok): void {
    if (!$ok) throw new RuntimeException('Identity change assertion failed');
}
function rejectedIdentityChange(callable $fn): void {
    try { $fn(); } catch (\Prisma\Sif\Exception\SifException $error) { return; }
    throw new RuntimeException('Expected identity change rejection');
}

$oldSecret=getenv('SIF_ACADEMIC_IDENTITY_AUDIT_HMAC_SECRET');
putenv('SIF_ACADEMIC_IDENTITY_AUDIT_HMAC_SECRET='.str_repeat('x',32));
try {
    $old=['dni'=>'12345678Z','correu'=>'old@example.test','type'=>'DNI','country'=>'ES'];
    $new=$old; $new['correu']='new@example.test';
    $doc=$new; $doc['dni']='00000000T';
    $oldHash=Journal::fingerprint(...array_values($old));
    $newHash=Journal::fingerprint(...array_values($new));
    checkIdentityChange($oldHash!==$newHash);
    checkIdentityChange($newHash===Journal::fingerprint(...array_values($new)));
    checkIdentityChange($newHash!==Journal::fingerprint($new['dni'],null,'DNI','ES'));
    checkIdentityChange(Journal::classifyObservation(1,$newHash,'2',$newHash)==='WEB_APPLIED');
    checkIdentityChange(Journal::classifyObservation(1,$newHash,'1',$oldHash)==='UNCERTAIN');
    checkIdentityChange(Journal::classifyObservation(1,$newHash,'3',$newHash)==='UNCERTAIN');
    checkIdentityChange(Journal::classifyObservation(1,$newHash,'2',$oldHash)==='UNCERTAIN');
    checkIdentityChange(Journal::classifyObservation(1,$newHash,null,null)==='UNCERTAIN');
    checkIdentityChange(Journal::lockNames(12)===['sif:uc014:course:12','prisma:payment-otp:CURS:12']);
    rejectedIdentityChange(fn()=>Journal::revision('01'));
    rejectedIdentityChange(fn()=>Journal::revision('0'));
    $email=Writer::plan('enrollment',12,34,'1',$old,$new);
    checkIdentityChange(!str_contains($email['sql'],'destination.DNI'));
    checkIdentityChange(str_contains($email['sql'],'sibling.ID IS NULL'));
    checkIdentityChange(str_contains($email['sql'],'i.ACADEMIC_IDENTITY_REVISION=?'));
    checkIdentityChange(!str_contains($email['sql'],'new@example.test'));
    checkIdentityChange(substr_count($email['sql'],'?')===count($email['params']));
    $document=Writer::plan('general',12,34,'1',$old,$doc);
    checkIdentityChange(str_contains($document['sql'],'newer.ID IS NULL'));
    checkIdentityChange(str_contains($document['sql'],'old_group.ID IS NULL AND destination.ID IS NULL'));
    checkIdentityChange(substr_count($document['sql'],'?')===count($document['params']));
    $foreign=$new; $foreign['country']='FR';
    rejectedIdentityChange(fn()=>Writer::plan('general',12,34,'1',$old,$foreign));
    rejectedIdentityChange(fn()=>Writer::plan('all',12,34,'1',$old,$new));
    rejectedIdentityChange(fn()=>Writer::plan('general',12,34,'1',$old,$old));
    \Prisma\Sif\Service\AcademicIdentityChangeCoordinator::assertCandidateChange($old,$new);
    rejectedIdentityChange(fn()=>\Prisma\Sif\Service\AcademicIdentityChangeCoordinator::assertCandidateChange($old,$doc));
    rejectedIdentityChange(fn()=>\Prisma\Sif\Service\AcademicIdentityChangeCoordinator::assertCandidateChange($old,$old));
    $invalid=$old; $invalid['correu']='not-an-email';
    rejectedIdentityChange(fn()=>\Prisma\Sif\Service\AcademicIdentityChangeCoordinator::assertCandidateChange($old,$invalid));
    $tooLong=$old; $tooLong['correu']=str_repeat('a',250).'@example.test';
    rejectedIdentityChange(fn()=>\Prisma\Sif\Service\AcademicIdentityChangeCoordinator::assertCandidateChange($old,$tooLong));
    echo "27 pure checks passed\n";
} finally {
    if ($oldSecret===false) putenv('SIF_ACADEMIC_IDENTITY_AUDIT_HMAC_SECRET');
    else putenv('SIF_ACADEMIC_IDENTITY_AUDIT_HMAC_SECRET='.$oldSecret);
}
