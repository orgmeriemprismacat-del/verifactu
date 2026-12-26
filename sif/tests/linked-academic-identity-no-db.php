<?php
declare(strict_types=1);
// No configuration changes, no database, no network. Pure contract tests.
require dirname(__DIR__).'/src/autoload.php';
require dirname(__DIR__,2).'/intranet/app/IntranetLinkedAcademicIdentityWriter.php';
use Prisma\Sif\Service\LinkedAcademicIdentity as Linked;
use Prisma\Sif\Service\AcademicIdentityCheckoutFence as Fence;
use Prisma\Sif\Service\GroupedPaymentAccessIdentity as Group;
function ok(bool $condition,string $message):void { if (!$condition) throw new LogicException($message); }
function reject(callable $fn):void {
    try { $fn(); } catch (RuntimeException $e) { return; }
    throw new LogicException('unsafe input accepted');
}
$values=['12345678Z','corrected@example.invalid','DNI','ES'];
$manifest=['schema'=>'LINKED_ACADEMIC_IDENTITY_V1','enrollment_id'=>17,'idpag'=>123,'source'=>'CURS',
    'projection_revision'=>2,'anchor_sha256'=>str_repeat('a',64),
    'identity_sha256'=>IntranetLinkedAcademicIdentityWriter::identityHash(...$values),'moodle'=>null];
$canonical=json_encode($manifest,JSON_THROW_ON_ERROR);
$event=['RESULT'=>'SUCCESS','RESOURCE_ID'=>'17','UUID_EVENT'=>'12345678-1234-4123-a123-123456789012',
    'AFTER_HASH'=>hash('sha256',$canonical),'CHANGESET_JSON'=>json_encode(['canonical_json'=>$canonical],JSON_THROW_ON_ERROR)];
ok(Linked::decode($event,17,123,'CURS')===$manifest,'read committed seal');
reject(fn()=>Linked::decode($event,17,124,'CURS'));
reject(fn()=>Linked::decode($event,17,123,'PACK'));
reject(fn()=>Linked::decode(array_replace($event,['AFTER_HASH'=>str_repeat('b',64)]),17,123,'CURS'));
reject(fn()=>Linked::decode(array_replace($event,['RESULT'=>'FAILURE']),17,123,'CURS'));
$revision=Linked::token('1',$event);
ok(Linked::validRevision($revision)&&!Linked::validRevision('l1:foo'),'version namespace');
ok($revision!==Linked::token('2',$event),'historical revision change');
ok($revision!==Linked::token('1',array_replace($event,['UUID_EVENT'=>'12345678-1234-4123-a123-123456789013'])),'ABA linked correction');
ok(Fence::matches(Fence::proof(17,123,$revision),17,123,$revision),'native PAY proof');
ok(!Fence::matches(Fence::proof(17,123,'1'),17,123,$revision),'old proof expired');
$group=[['ID'=>17,'ACADEMIC_IDENTITY_REVISION'=>'1'],['ID'=>18,'ACADEMIC_IDENTITY_REVISION'=>'1']];
$base=str_repeat('a',64);$before=Group::revisionBoundHash($base,$group);
$group[0]['ACADEMIC_IDENTITY_REVISION']=$revision;
ok($before!==Group::revisionBoundHash($base,$group),'whole grouped scope changes');
$writer=IntranetLinkedAcademicIdentityWriter::class;
ok($writer::changesPayRecipient('CURS','ACADEMIC','old@example.invalid','new@example.invalid'),'actual CURS change');
ok(!$writer::changesPayRecipient('CURS','ACADEMIC','OLD@example.invalid','old@example.invalid'),'same canonical email');
ok(!$writer::changesPayRecipient('CURS','AUTHORIZED','old@example.invalid','new@example.invalid'),'authorized payer unaffected');
ok(!$writer::changesPayRecipient('CURS','REVOKED','old@example.invalid','new@example.invalid'),'revoked payer is not restored');
ok(!$writer::changesPayRecipient('PACK','SHARED','old@example.invalid','new@example.invalid'),'PACK shared contact preserved');
ok(!$writer::changesPayRecipient('GRUP','SHARED','old@example.invalid','new@example.invalid'),'group responsible preserved');
ok(!$writer::changesPayRecipient('NONE','NONE','old@example.invalid','new@example.invalid'),'no PAY scope');
reject(fn()=>$writer::changesPayRecipient('CURS','ACADEMIC','old@example.invalid',null));
ok($writer::nextPayBasis(null,false)===null,'first audit-only correction retains base');
ok($writer::nextPayBasis(null,true)==='SELF','actual change creates new revision');
$anchor=['uuid'=>$event['UUID_EVENT'],'sha256'=>$event['AFTER_HASH']];
ok($writer::nextPayBasis(['pay_revision_basis'=>$anchor],false)===$anchor,'audit-only correction preserves previous effective revision');
ok(Linked::revisionForManifest('1',$event,['pay_revision_basis'=>null,'pay_recipient_changes'=>false])==='1','base proof preserved');
$newEvent=array_replace($event,['UUID_EVENT'=>'12345678-1234-4123-a123-123456789014','AFTER_HASH'=>str_repeat('c',64)]);
ok(Linked::revisionForManifest('1',$newEvent,['pay_revision_basis'=>$anchor,'pay_recipient_changes'=>false])===$revision,'previous proof preserved exactly');
ok(Linked::revisionForManifest('1',$newEvent,['pay_revision_basis'=>'SELF','pay_recipient_changes'=>true])!==$revision,'A-B-A cannot revive old proof');
reject(fn()=>Linked::revisionForManifest('1',$newEvent,['pay_revision_basis'=>['uuid'=>'invalid','sha256'=>str_repeat('c',64)],'pay_recipient_changes'=>false]));
ok(IntranetLinkedAcademicIdentityWriter::paySource(['IDPAG'=>'123','TIPUS_INSC'=>'P'])==='PACK','PACK scope');
ok(IntranetLinkedAcademicIdentityWriter::paySource(['IDPAG'=>'123','TIPUS_INSC'=>'G'])==='GRUP','GRUP scope');
reject(fn()=>IntranetLinkedAcademicIdentityWriter::paySource(['IDPAG'=>'123','TIPUS_INSC'=>'T']));
ok(Linked::recipientEmail(null,'OLD@example.invalid')==='old@example.invalid','historical default before a linked correction');
ok(Linked::recipientEmail(['linked'=>true,'email'=>null],'old@example.invalid')==='','null correction cannot revive historical recipient');
ok(Linked::recipientEmail(['linked'=>true,'email'=>'NEW@example.invalid'],'old@example.invalid')==='new@example.invalid','committed linked recipient');
echo "PASS linked academic seal, OTP proofs, group binding and independent payer contacts\n";
