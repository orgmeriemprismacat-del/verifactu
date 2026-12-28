<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/app/ManualInvoiceEntitySnapshot.php';
require_once dirname(__DIR__).'/app/ManualInvoiceIssueSessionJournal.php';

function assertManual(bool $assertion,string $label):void
{
    if(!$assertion)throw new RuntimeException('FAIL '.$label);
}
function expectReject(callable $callback,string $label,array $codes=[409,422]):void
{
    try {$callback();}
    catch (InvalidArgumentException|RuntimeException $error) {
        assertManual(in_array($error->getCode(),$codes,true),$label.' code');
        return;
    }
    throw new RuntimeException('FAIL not rejected '.$label);
}
$input=[
    'billing'=>[
        'name'=>'Centre de prova','nif'=>'B12345678',
        'address'=>'Carrer Exemple 1','cp'=>'08001','city'=>'Barcelona',
        'province'=>'Barcelona','country'=>'ES','id_type'=>'NIF','id_country'=>'',
    ],
    'contact'=>['name'=>'Pere','surname'=>'Riera','email'=>'responsable@example.org'],
];
$normalized=ManualInvoiceEntitySnapshot::input($input);
assertManual($normalized['billing']['nif']==='B12345678','normalized NIF');
assertManual($normalized['contact']['email']==='responsable@example.org','confirmed contact');
$needsNormalization=$input;
$needsNormalization['billing']['nif']='b-12345678';
$needsNormalization['contact']['email']='RESPONSABLE@EXAMPLE.ORG';
$normalizedFromForm=ManualInvoiceEntitySnapshot::input($needsNormalization);
assertManual($normalizedFromForm['billing']['nif']==='B12345678',
    'saved NIF is canonical, not the submitted browser value');
assertManual($normalizedFromForm['contact']['email']==='responsable@example.org',
    'saved contact email is lowercase, not the submitted browser value');
$sha=ManualInvoiceEntitySnapshot::revision(3,7,40,'2026-11-16 08:05:00',
    $normalized['billing'],$normalized['contact']);
assertManual(preg_match('/^[a-f0-9]{64}$/D',$sha)===1,'revision sha256');
$changed=$normalized;
$changed['contact']['email']='another@example.org';
assertManual(!hash_equals($sha,ManualInvoiceEntitySnapshot::revision(
    3,7,40,'2026-11-16 08:05:00',$changed['billing'],$changed['contact']
)),'contact revision');
$foreign=$input;
$foreign['billing']['country']='FR';
expectReject(static fn()=>ManualInvoiceEntitySnapshot::input($foreign),'reject foreign legacy ID');
$bad=$input;$bad['contact']['email']='not-email';
expectReject(static fn()=>ManualInvoiceEntitySnapshot::input($bad),'reject invalid email');
$bad=$input;$bad['billing']['cp']='123456';
expectReject(static fn()=>ManualInvoiceEntitySnapshot::input($bad),'reject long CP');
$session=[];
$actor='operator';
$id='11111111-1111-4111-8111-111111111111';
$hash=hash('sha256','draft-v1');$fingerprint=hash('sha256','sif-v1');
ManualInvoiceIssueSessionJournal::preview($session,$actor,$id,$hash,$fingerprint,true);
assertManual(ManualInvoiceIssueSessionJournal::current($session,$actor)===null,
    'preview not disclosed as historical invoice');
assertManual(ManualInvoiceIssueSessionJournal::ready($session,$actor,$id,$hash)===$fingerprint,
    'preview fingerprint');
expectReject(static fn()=>ManualInvoiceIssueSessionJournal::ready(
    $session,$actor,$id,hash('sha256','draft-v2')),'reject changed draft');
assertManual(ManualInvoiceIssueSessionJournal::reserve($session,$actor,$id,$hash)===$fingerprint,
    'reserve once');
assertManual(ManualInvoiceIssueSessionJournal::current($session,$actor)['state']==='DISPATCHED',
    'dispatched command recoverable');
$invoiceSessionKey=array_key_first($session);
$session[$invoiceSessionKey]['at']=time()-10000;
assertManual(ManualInvoiceIssueSessionJournal::current($session,$actor)['state']==='DISPATCHED',
    'uncertain fiscal ISSUE remains recoverable after TTL');
assertManual(ManualInvoiceIssueSessionJournal::current($session,$actor)['offer_optional_mail']===true,
    'mail preference preserved');
expectReject(static function()use(&$session,$actor,$id,$hash){
    ManualInvoiceIssueSessionJournal::reserve($session,$actor,$id,$hash);
},'reject duplicate ISSUE');
expectReject(static function()use(&$session,$actor,$id,$hash,$fingerprint){
    ManualInvoiceIssueSessionJournal::preview($session,$actor,$id,$hash,$fingerprint);
},'reject re-arming after dispatch');
ManualInvoiceIssueSessionJournal::statusAllowed($session,$actor,$id);
ManualInvoiceIssueSessionJournal::markCompleted($session,$actor,$id);
assertManual(ManualInvoiceIssueSessionJournal::current($session,$actor)['state']==='COMPLETED',
    'completed command recoverable');
assertManual(ManualInvoiceIssueSessionJournal::current($session,'another')===null,
    'other actor cannot recover');
expectReject(static fn()=>ManualInvoiceIssueSessionJournal::ready(
    $session,$actor,$id,$hash),'completed cannot be replayed');
expectReject(static fn()=>ManualInvoiceIssueSessionJournal::statusAllowed(
    $session,'another',$id),'reject other actor status',[403]);
// Only the explicit SIF closure ACK can retire an unsuccessful ISSUE.
$second='22222222-2222-4222-8222-222222222222';
ManualInvoiceIssueSessionJournal::preview($session,$actor,$second,$hash,$fingerprint);
expectReject(fn()=>ManualInvoiceIssueSessionJournal::assertClosable($session,$actor,$second),'preview cannot be closed');
ManualInvoiceIssueSessionJournal::reserve($session,$actor,$second,$hash);
expectReject(fn()=>ManualInvoiceIssueSessionJournal::assertClosable($session,'another',$second),'foreign closure',[403]);
ManualInvoiceIssueSessionJournal::markClosed($session,$actor,$second);
ManualInvoiceIssueSessionJournal::markClosed($session,$actor,$second);
assertManual(ManualInvoiceIssueSessionJournal::current($session,$actor)===null,'closed issue no longer blocks new commands');
expectReject(fn()=>ManualInvoiceIssueSessionJournal::ready($session,$actor,$second,$hash),'closed cannot be reissued');
expectReject(function()use(&$session,$actor,$second,$hash,$fingerprint){ManualInvoiceIssueSessionJournal::preview($session,$actor,$second,$hash,$fingerprint);},'closed cannot be rearmed');
$third='33333333-3333-4333-8333-333333333333';
ManualInvoiceIssueSessionJournal::preview($session,$actor,$third,$hash,$fingerprint);
assertManual(ManualInvoiceIssueSessionJournal::ready($session,$actor,$third,$hash)===$fingerprint,'new command allowed after terminal closure');
echo "Manual invoice entity and fiscal session journal: PASS\n";

