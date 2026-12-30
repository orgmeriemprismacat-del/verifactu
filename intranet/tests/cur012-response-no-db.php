<?php
declare(strict_types=1);
require_once __DIR__.'/../app/PendingCourseResponse.php';
function responseCheck(bool $ok,string $label): void {
    if (!$ok) throw new LogicException($label);
    echo "PASS $label\n";
}
function rejected(callable $fn,int $code): bool {
    try { $fn(); return false; } catch (RuntimeException $e) { return $e->getCode()===$code; }
}
final class ResponseFakeMail {
    public $Subject,$CharSet,$Timeout,$Body,$From,$Port,$SMTPSecure,$SMTPDebug,$Debugoutput,$AuthType,$Host,$SMTPAuth,$Username,$Password,$Helo,$Sender;
    public string $address='', $reply='';
    public int $calls=0;
    public bool $accept=true;
    public function isSMTP():void {}
    public function msgHTML(string $html):void {$this->Body=$html;}
    public function setFrom($from,$name,$auto):bool {$this->From=$from; return true;}
    public function addReplyTo($address,$name):bool {$this->reply=$address; return true;}
    public function addAddress($address,$name):bool {$this->address=$address; return true;}
    public function getToAddresses():array {return [[$this->address,'']];}
    public function getReplyToAddresses():array {return [[$this->reply,'']];}
    public function getCcAddresses():array {return [];}
    public function getBccAddresses():array {return [];}
    public function getAttachments():array {return [];}
    public function send():bool {$this->calls++; return $this->accept;}
}
$row=['ID'=>19,'CURS'=>'ABC','ANY'=>'2099','MES'=>'01','NOM'=>'Anna <script>','CORREU'=>'student@example.org',
    'NOM_CURS'=>'Curs & aula','DATAI'=>'2099-01-20','ESTAT'=>'P','INSC CURS'=>'0','A_PAGAR'=>'100','PAGAMENT'=>'10',
    'correu_pendent_inici'=>1];
$now=new DateTimeImmutable('2099-01-01',new DateTimeZone('Europe/Madrid'));
$draft=IntranetPendingCourseMailComposer::composeResponse($row,$now);
responseCheck($draft['subject']==='Resposta enregistrada | Curs pendent de començar (Curs & aula)'
    && str_contains($draft['body_html'],"Pots esperar a la confirmació per fer l'ingrés")
    && str_contains($draft['body_html'],'Anna &lt;script&gt;') && !str_contains($draft['body_html'],'<script>'),'original unpaid acknowledgement and escaping even after previous notice');
$paid=IntranetPendingCourseMailComposer::composeResponse(['PAGAMENT'=>'100']+$row,$now);
responseCheck(!str_contains($paid['body_html'],"fer l'ingrés"),'paid variant');
responseCheck(str_contains(IntranetPendingCourseMailComposer::composeResponse($row,new DateTimeImmutable('2099-01-25'))['body_html'],'Tan aviat com tinguem una decisió'),'no promise of past opening');
responseCheck(rejected(fn()=>IntranetPendingCourseMailComposer::composeResponse(['ESTAT'=>'A']+$row,$now),409),'nonpending edition denied');
responseCheck(rejected(fn()=>IntranetPendingCourseMailComposer::composeResponse(['PAGAMENT'=>'unknown']+$row,$now),422),'bad payment denied');
$input=['action'=>'preview','any'=>'2099','curs'=>'ABC','mes'=>'01','id_insc'=>19,'version'=>str_repeat('a',64),'response'=>'Interessada'];
responseCheck(PendingCourseResponse::input($input)===$input && rejected(fn()=>PendingCourseResponse::input(['recipient'=>'x@example.org']+$input),422),'strict input no recipient injection');
responseCheck(rejected(fn()=>PendingCourseResponse::input(['response'=>'   ']+$input),422),'blank note denied');

$private=sys_get_temp_dir().'/cur012-response-'.bin2hex(random_bytes(6));
mkdir($private,0700); mkdir($private.'/fitxers',0700);
$legacy=$private.'/fitxers/observacions-cursos-pendents-2099-01-ABC.txt';
$old='19_###_Històric_||_19_###_Segon històric_||_';
file_put_contents($legacy,$old);
$view=static fn()=>PendingCourseNoticeHistory::views($row,[19],$private)[19];
$first=$view();
responseCheck($first['text']==='Segon històric' && $first['state']==='LEGACY' && !file_exists($private.'/cur012-responses'),'historic last match and no writes on read');
responseCheck(PendingCourseNoticeHistory::responses($row,$private)===[19=>true],'CUR013 historic boolean');
$draft['body_html']=IntranetPendingCourseMailComposer::signedHtml($draft['body_html'],['Prova Secretaria','Secretaria']);
$hash=hash('sha256',serialize($draft));
$record=static fn(string $version,string $note,string $digest)=>PendingCourseNoticeHistory::record($row,19,$version,$note,$digest,'qa-operator',$private);
try {
    $saved=$record($first['version'],'Resposta nova _||_ amb delimitadors',$hash);
    responseCheck($saved['created'] && $view()['state']==='PENDING' && $view()['history_count']===2
        && file_get_contents($legacy)===$old,'atomic independent new response, history untouched');
    responseCheck(PendingCourseNoticeHistory::responses($row,$private)===[19=>true]
        && PendingCourseNoticeHistory::responses(['MES'=>'02']+$row,$private)===[]
        && PendingCourseNoticeHistory::inspect($row,$private)['status']==='journal_valid','CUR013 exact edition and only boolean');
    $unpaid=['PAGAMENT'=>'0','ENTITAT'=>'','legacy_response'=>PendingCourseNoticeHistory::responses($row,$private)[19]];
    responseCheck(IntranetPendingCourseMailComposer::generalVariant('students',$unpaid)==='two','CUR013 two alternatives after response');
    responseCheck(!$record($first['version'],'Resposta nova _||_ amb delimitadors',$hash)['created']
        && rejected(fn()=>$record($first['version'],'Concurrent',$hash),409)
        && rejected(fn()=>$record($view()['version'],'Different',$hash),409),'idempotence and optimistic concurrency');
    $_SERVER['HTTP_HOST']='intranet-dev.prisma.cat';
    putenv('SIF_ENV=development'); putenv('SIF_NOTIFICATION_SMTP_ENABLED=1'); putenv('SIF_DEV_SMTP_TEST_RECIPIENT=qa@prisma.cat');
    $mails=[];
    $factory=static function()use(&$mails){$m=new ResponseFakeMail();$mails[]=$m;return $m;};
    $send=static fn(callable $current)=>PendingCourseResponse::deliver($saved,$draft,'qa@prisma.cat',['secretaria@prisma.cat','','Secretaria'],$factory,$current);
    $checks=0;
    responseCheck($send(static function()use(&$checks){return ++$checks===1;})==='notice_stale'
        && $view()['state']==='NOTICE_PENDING' && $mails[0]->calls===1 && $mails[1]->calls===0,'copy accepted, stale student not sent');
    responseCheck($send(static fn()=>true)==='sent' && $view()['state']==='SENT'
        && array_sum(array_column($mails,'calls'))===2,'resume missing student, no repeated copy');
    responseCheck($send(static fn()=>true)==='sent' && array_sum(array_column($mails,'calls'))===2,'repeat after acceptance sends nothing');
    foreach ($mails as $mail) responseCheck($mail->address==='qa@prisma.cat' && $mail->reply==='qa@prisma.cat'
        && str_contains($mail->Subject,'Resposta enregistrada') && str_contains($mail->Body,'avis-legal'),'QA envelope and corporate signature');
    $sent=$view();
    $changed=$record($sent['version'],'Nova resposta confirmada',$hash);
    responseCheck($changed['created'] && $view()['history_count']===3,'new revision after confirmed pair');
    $copy=PendingCourseNoticeHistory::claim($changed['journal'],$changed['event'],'copy');
    file_put_contents($copy,'');
    responseCheck($view()['state']==='REVIEW' && rejected(fn()=>$record($view()['version'],'Nova resposta confirmada',$hash),409),'uncertain claim not replayed');
    file_put_contents($changed['journal'],'bad json');
    responseCheck(PendingCourseNoticeHistory::views($row,[19],$private)===null
        && PendingCourseNoticeHistory::responses($row,$private)===null,'corrupt journal fails closed');
} finally {
    foreach (glob($private.'/cur012-responses/*')?:[] as $path) unlink($path);
    rmdir($private.'/cur012-responses'); unlink($legacy); rmdir($private.'/fitxers'); rmdir($private);
}
echo "CUR012 response PASS\n";
