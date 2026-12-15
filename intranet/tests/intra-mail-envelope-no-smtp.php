<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/MailSMTPComvive.php';

final class OfflineEnvelopeMailer {
    public $CharSet, $Port, $SMTPSecure, $SMTPDebug, $Debugoutput, $AuthType, $SMTPOptions;
    public $Host, $SMTPAuth, $Username, $Password, $Helo, $Sender, $Subject;
    public array $headers=[];
    public string $body='';
    public int $calls=0;
    public bool $accept=true;
    public function isSMTP(): void {}
    public function setFrom($a,$n): bool { $this->headers['from']=[$a,$n]; return true; }
    public function addReplyTo($a,$n): bool { $this->headers['reply']=[$a,$n]; return true; }
    public function addAddress($a,$n): bool { $this->headers['to']=[$a,$n]; return true; }
    public function msgHTML($html): void { $this->body=$html; }
    public function send(): bool { ++$this->calls; return $this->accept; }
}
final class OfflineEnvelope extends MailSMTPComvive {
    public static ?OfflineEnvelopeMailer $last=null;
    protected function createMailer(): object { return self::$last=new OfflineEnvelopeMailer(); }
}
$count=0;
function verify(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Assertion failed #'.($count+1));
    ++$count;
}
function rejects(callable $fn): void {
    try { $fn(); } catch (InvalidArgumentException $e) { verify(true); return; }
    verify(false);
}
$auth=['secretaria@formacio.prisma.cat','synthetic-only','Secretaria PrisMa'];
$m=['from'=>$auth[0],'from_name'=>$auth[2],'recipient'=>'student@example.invalid','recipient_name'=>'Alumna Prova',
    'reply_to'=>$auth[0],'reply_to_name'=>$auth[2],'subject'=>'Activació curs','html'=>'<p>Correu de prova</p>',
    'signature_name'=>'Operadora & Prova','signature_department'=>'Secretaria'];
$prepared=OfflineEnvelope::prepareEnvelope($m,$auth);
$t=OfflineEnvelope::$last;
verify($t->calls===0 && $prepared->isPrepared() && !$prepared->wasSent());
verify($t->headers['from']===[$m['from'],$m['from_name']]);
verify($t->headers['to']===[$m['recipient'],$m['recipient_name']]);
verify($t->headers['reply']===[$m['reply_to'],$m['reply_to_name']]);
verify($t->Subject===$m['subject'] && str_starts_with($t->body,$m['html']));
verify(str_contains($t->body,'Operadora &amp; Prova<br>Secretaria'));
verify($prepared->sendPrepared() && $prepared->wasSent() && $t->calls===1);
verify(!$prepared->sendPrepared() && $t->calls===1 && !$prepared->isPrepared());
$failed=OfflineEnvelope::prepareEnvelope($m,$auth);
$t=OfflineEnvelope::$last; $t->accept=false;
verify(!$failed->sendPrepared() && !$failed->wasSent());
verify(!$failed->sendPrepared() && $t->calls===1);
$archive=OfflineEnvelope::prepareEnvelope(array_replace($m,['recipient'=>'resguard.secretaria@formacio.prisma.cat']),$auth);
verify(OfflineEnvelope::$last->calls===0 && $archive->isPrepared());
verify(OfflineEnvelope::$last->body===$t->body);
foreach ([
    ['from'=>'other@formacio.prisma.cat'],['from_name'=>'Other'],
    ['recipient'=>'not-an-email'],['subject'=>"test\r\nBcc: other@example.invalid"],
    ['html'=>'[URL_PAGAMENT_CONFIRMADA]'],
] as $bad) rejects(fn()=>OfflineEnvelope::prepareEnvelope(array_replace($m,$bad),$auth));
$legacy=new OfflineEnvelope($auth[0],$auth[1],$auth[2],$auth[0],$auth[2],$auth[0],
    $m['recipient_name'],$m['recipient'],$m['subject'],$m['html'],'Operadora','Secretaria');
verify($legacy->wasSent() && OfflineEnvelope::$last->calls===1);
$workspace=['secretaria@prisma.cat','','Secretaria PrisMa'];
$blocked=OfflineEnvelope::prepareEnvelope(array_replace($m,['from'=>$workspace[0]]),$workspace);
verify(!$blocked->isPrepared() && !$blocked->sendPrepared() && OfflineEnvelope::$last->calls===0);
echo "PASS $count assertions (fake transport; no SMTP)\n";
