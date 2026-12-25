<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/ManualInvoiceEntitySessionJournal.php';
function entityJournalCheck(bool $ok, string $label): void
{
    if (!$ok) throw new RuntimeException('FAIL: '.$label);
}
function entityJournalReject(callable $fn, string $label): void
{
    try {$fn();} catch (RuntimeException|InvalidArgumentException $e) {
        entityJournalCheck(in_array($e->getCode(),[409,422],true),$label.' code');
        return;
    }
    throw new RuntimeException('FAIL: not rejected '.$label);
}
$session=[];
$id='11111111-1111-4111-8111-111111111111';
$request=['action'=>'CREATE_ENTITY','command_id'=>$id,'entity_id'=>null,
    'expected_revision'=>null,'billing'=>['name'=>'Test centre','nif'=>'B12345678'],
    'contact'=>['email'=>'person@example.org']];
ManualInvoiceEntitySessionJournal::reserve($session,'operator',$request);
$current=ManualInvoiceEntitySessionJournal::current($session,'operator');
entityJournalCheck($current['state']==='DISPATCHED','pending visible');
$journalKey=array_key_first($session);
$session[$journalKey]['at']=time()-10000;
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'operator')['state']
    ==='DISPATCHED','pending remains recoverable after TTL');
entityJournalCheck(!array_key_exists('billing',$current),'no PII in status');
entityJournalCheck(!str_contains(json_encode($session),'B12345678'),'no fiscal PII in PHP session');
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'other')===null,
    'other actor cannot see command');
ManualInvoiceEntitySessionJournal::reserve($session,'operator',$request);
$other=$request;
$other['billing']['name']='Changed';
entityJournalReject(static function() use (&$session,$other) {
    ManualInvoiceEntitySessionJournal::reserve($session,'operator',$other);
},'no changed payload replay');
$other=$request;
$other['command_id']='22222222-2222-4222-8222-222222222222';
entityJournalReject(static function() use (&$session,$other) {
    ManualInvoiceEntitySessionJournal::reserve($session,'operator',$other);
},'no second command before reconciliation');
$result=['entity_id'=>42,'revision'=>hash('sha256','saved')];
ManualInvoiceEntitySessionJournal::reconcile($session,'operator',$id,$result);
$current=ManualInvoiceEntitySessionJournal::current($session,'operator');
entityJournalCheck($current['state']==='COMPLETED' && $current['entity_id']===42,
    'audited result recoverable');
entityJournalCheck($current['revision']===$result['revision'],'revision preserved');
$modified=$request;
$modified['billing']['name']='Tampered completed command';
entityJournalReject(static function() use (&$session,$modified) {
    ManualInvoiceEntitySessionJournal::reserve($session,'operator',$modified);
},'completed UUID cannot be redefined');
ManualInvoiceEntitySessionJournal::reserve($session,'operator',$other);
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'operator')['state']
    ==='DISPATCHED','new command allowed after completion');
entityJournalReject(static function() use (&$session,$request,$result) {
    ManualInvoiceEntitySessionJournal::complete($session,'operator',$request,$result);
},'prior result cannot overwrite new command');
ManualInvoiceEntitySessionJournal::complete($session,'operator',$other,$result);
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'operator')['state']
    ==='COMPLETED','current save completed');
$session[$journalKey]['at']=time()-10000;
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'operator')===null,
    'completed recovery expires but uncertain one does not');
$extra=$request;$extra['action']='ADD_ENTITY_CONTACT';$extra['billing']=[];
$extra['entity_id']=42;$extra['expected_revision']=$result['revision'];
$extra['command_id']='33333333-3333-4333-8333-333333333333';
ManualInvoiceEntitySessionJournal::reserve($session,'operator',$extra);
$changed=$extra;$changed['contact']['email']='different@example.org';
entityJournalReject(static function()use(&$session,$changed){
    ManualInvoiceEntitySessionJournal::reserve($session,'operator',$changed);
},'contact command cannot be changed');
$extraResult=$result+['contact_hash'=>hash('sha256','contact')];
ManualInvoiceEntitySessionJournal::complete($session,'operator',$extra,$extraResult);
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'operator')['state']==='COMPLETED','additional contact recovery journal');
entityJournalCheck(ManualInvoiceEntitySessionJournal::current($session,'operator')['contact_hash']===$extraResult['contact_hash'],'additional contact audit proof retained');
echo "Manual invoice entity session journal: PASS\n";
