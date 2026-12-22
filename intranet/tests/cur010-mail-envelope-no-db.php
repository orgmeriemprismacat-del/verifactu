<?php
declare(strict_types=1);
require __DIR__.'/../app/MailSMTPComvive.php';
$m=['recipient'=>'student@example.org','from'=>'secretary@example.org','reply_to'=>'reply@example.org',
    'recipient_name'=>'Student','from_name'=>'Secretaria','reply_to_name'=>'Secretaria',
    'subject'=>'Inici del curs','signature_name'=>'A <B>','signature_department'=>'Secretaria & suport',
    'html'=>'<p>Text original</p>','idempotency_key'=>'original'];
$check=static function(bool $v):void {if (!$v) throw new RuntimeException('FAIL mail envelope');};
$r=MailSMTPComvive::prepareEnvelope($m);
$check(str_starts_with($r['html'],$m['html']));
$check(str_contains($r['html'],'A &lt;B&gt;') && str_contains($r['html'],'Secretaria &amp; suport'));
$check(substr_count($r['html'],'www.prisma.cat</a>')===1);
$check(array_diff_assoc(array_diff_key($r,['html'=>true]),array_diff_key($m,['html'=>true]))===[]);
$check(!class_exists('PHPMailer',false));
foreach (['recipient'=>"bad\r\n@example.org",'subject'=>"bad\r\nheader",'html'=>'[URL_PAGAMENT_CONFIRMADA]'] as $key=>$v) {
    try {MailSMTPComvive::prepareEnvelope(array_replace($m,[$key=>$v]));}
    catch (InvalidArgumentException $e) {continue;}
    throw new RuntimeException('Rejected field unexpectedly accepted: '.$key);
}
echo "PASS shared signed envelope (no SMTP or credentials)\n";
$qa='qa@example.org';
$q=MailSMTPComvive::qaEnvelope($r,$qa);
$check($q['recipient']===$qa && $q['reply_to']===$qa);
$check($q['html']===$r['html'] && $q['subject']==='[DEV QA CUR010] '.$r['subject']);
$check(!in_array($r['recipient'],$q,true) && !in_array($r['reply_to'],$q,true));
try {MailSMTPComvive::qaEnvelope($r,$r['recipient']);throw new RuntimeException('Natural destination accepted');}
catch (InvalidArgumentException $e) {}
putenv('SIF_ENV=development');
putenv('SIF_NOTIFICATION_SMTP_ENABLED=0');
$never=new class {public function getAuthSMTP_Secretaria():array {throw new RuntimeException('Credentials must not be read');}};
$check(MailSMTPComvive::sendQaEnvelope($r,$never)==='not_sent');
$check(!class_exists('PHPMailer',false));
echo "PASS QA envelope redirect and disabled transport (no SMTP)\n";
