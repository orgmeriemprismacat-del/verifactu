<?php
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\DiscountValidationEnrollmentMailComposer as Composer;
use Prisma\Sif\Service\DiscountValidationEnrollmentMailContext as Context;

$passed = 0;
function check(bool $ok, string $why): void {
    global $passed;
    if (!$ok) throw new RuntimeException($why);
    $passed++;
}
function denied(callable $f, string $why): void {
    try { $f(); } catch (Throwable $e) { check(true, $why); return; }
    throw new RuntimeException('Expected refusal: ' . $why);
}
function enrollment(array $overrides = []): array {
    return array_replace([
        'id_insc'=>101, 'idpag'=>9001, 'student_email'=>'student@example.test',
        'student_name'=>'Joana <script>bad()</script>', 'student_surname'=>'Prova',
        'student_document'=>'TEST0001', 'student_phone'=>'000000000',
        'student_address'=>'Carrer de Proves 1', 'student_postcode'=>'00000', 'student_town'=>'Proves',
        'profile'=>'Altres', 'qualification'=>'sóc estudiant de Magisteri',
        'course_code'=>'JASOM', 'course_month'=>'NOV', 'course_year'=>2026,
        'course_title'=>'Curs de prova & educació', 'course_start'=>'2027-01-11', 'course_end'=>'2027-02-01',
        'course_hours'=>'30', 'course_school_year'=>'2026-2027', 'course_recognized'=>true,
        'course_alert_html'=>'<p onclick="bad()">Avís <strong>del curs</strong> <a href="javascript:bad()">més</a></p>',
        'discount_type'=>5, 'discount_status'=>1, 'novice_status'=>null,
        'amount_cents'=>8000, 'paid_cents'=>0, 'base_amount_cents'=>10000,
        'installments'=>false, 'mailing_consent'=>true,
    ], $overrides);
}
function event(array $overrides = []): array {
    return array_replace([
        'channel'=>'DOCUMENTARY', 'decision'=>'APPROVED', 'recipient_type'=>'ALUMNE',
        'secretary_sender_email'=>'secretaria@example.test',
        'secretary_recipient_email'=>Composer::SECRETARIA, 'environment'=>'development',
        'payment_url'=>'https://pay-dev.prisma.cat/pagament/#v2.synthetic-token-for-enrollment-101',
        'original_discount_type'=>5,
    ], $overrides);
}

// Actual shared composer and promoted original payment template, no mocks.
$categories = [5=>'discapacitat',6=>'família nombrosa',7=>'família monoparental',8=>'violència de gènere'];
foreach ($categories as $type=>$label) {
    foreach (['APPROVED','REJECTED'] as $decision) {
        $approved = $decision === 'APPROVED';
        $context = enrollment(['discount_type'=>$approved?$type:1, 'discount_status'=>$approved?1:2,
            'amount_cents'=>$approved?8000:9000]);
        $messages = [];
        foreach (['ALUMNE','SECRETARIA'] as $role) {
            $m = Composer::compose($context, event(['decision'=>$decision,'recipient_type'=>$role,'original_discount_type'=>$type]));
            check($m['subject']==='Inscripció al curs Curs de prova & educació', 'original enrollment subject');
            check($m['to']===($role==='ALUMNE'?'student@example.test':Composer::SECRETARIA), 'independent original recipient');
            check($m['reply_to']===($role==='ALUMNE'?'secretaria@example.test':'student@example.test'), 'per-recipient original reply-to');
            check(str_contains($m['html'], $label), 'documentary reason is present in restricted body');
            check(!str_contains($m['subject'],$label), 'sensitive reason absent from subject');
            check(str_contains($m['html'],'https://pay-dev.prisma.cat/pagament/#v2.'), 'verified PAY access in full body');
            check(str_contains($m['text'],event()['payment_url']), 'plain-text alternative preserves the usable PAY token URL');
            check(str_contains($m['html'],'ES30 2100 4279 21 2200080678'), 'original transfer template retained');
            check(str_contains($m['html'],$approved?'80 euros':'90 euros'), 'applied amount shown');
            check(str_contains($m['html'],'de l’11 de gener a l’1 de febrer de 2027'), 'course dates');
            check(str_contains($m['html'],'Carrer de Proves 1') && str_contains($m['html'],'30 hores'), 'personal and course details');
            check(str_contains($m['html'],'rebre correus electrònics informatius'), 'mailing consent preserved');
            check(!str_contains($m['html'],'<script>') && !str_contains($m['html'],'onclick=') && !str_contains($m['html'],'javascript:'), 'HTML escapes student and sanitizes course alert');
            check($m['attachments']===[], 'no proof attachment');
            if (!$approved) check(str_contains($m['html'],'Secretaria tramitarà la baixa'), 'denial keeps enrollment; opt-out replies to Secretariat');
            $messages[]=$m;
        }
        check($messages[0]['html']===$messages[1]['html'], 'same enrollment details in student and resguard copies');
    }
}
foreach (['AFFILIATE_DISCOUNT','ENTITY_FINANCING'] as $model) {
    foreach (['APPROVED','REJECTED'] as $decision) {
        $approved=$decision==='APPROVED';
        $amount=$approved&&$model==='ENTITY_FINANCING'?1000:8000;
        $m=Composer::compose(enrollment(['discount_type'=>$approved?4:0,'discount_status'=>$approved?1:2]),
            event(['channel'=>'USOC','decision'=>$decision,'original_discount_type'=>4,'payment_model'=>$model,
                'student_amount_cents'=>$amount]));
        check(str_contains($m['html'],$approved?'confirmat la teva afiliació':'no els consta la teva afiliació'), 'USOC decision-specific explanation');
        check(str_contains($m['html'],$amount===1000?'10 euros':'80 euros'), 'USOC model-specific student contribution');
        check(!str_contains($m['html'],'DEV / simulació'), 'no placeholder simulation body');
        check($m['subject']==='Inscripció al curs Curs de prova & educació','USOC original subject');
    }
}
// A long payment URL must be clickable in HTML and complete in text/plain,
// including the original token, without being visible as the HTML link label.
$longPaymentUrl = 'https://pay-dev.prisma.cat/pagament/usoc2.' . str_repeat('Ab7_9Z-', 45);
$longMail = Composer::compose(
    enrollment(['discount_type'=>4,'discount_status'=>1]),
    event(['channel'=>'USOC','original_discount_type'=>4,'payment_url'=>$longPaymentUrl])
);
check(str_contains($longMail['html'], 'Pagar amb targeta</a>'), 'Payment button has concise accessible label');
check(str_contains($longMail['html'], 'href=\'' . $longPaymentUrl . '\''), 'Full unchanged token remains in CTA href');
check(!str_contains($longMail['html'], '>' . $longPaymentUrl . '</a>'), 'Long token not visible as link text');
check(str_contains($longMail['text'], 'Enllaç de pagament amb targeta: ' . $longPaymentUrl),
    'Full token appears in multipart text/plain');
check(str_contains($longMail['html'], 'ES30 2100 4279 21 2200080678')
    && str_contains($longMail['html'], 'ES04 0182 5117 00 0201534816'),
    'USOC approved retains both bank transfer accounts');
check(str_contains($longMail['html'], 'JASOM-NOV+'), 'USOC transfer concept remains unmodified');

// The long-lived encrypted-IDPAG invitation is the mail entry point.
// PAY creates a new v1 checkout token only when the link is opened.
$encryptionKey = 'synthetic-only-mail-invitation-key';
$bookmarkable = \Prisma\Sif\Service\CoursePaymentContinuationLink::url(9001, $encryptionKey, 'development');
$bookmarkableMail = Composer::compose(enrollment(), event(['payment_url'=>$bookmarkable]));
check(str_contains($bookmarkableMail['html'], 'href=\'' . $bookmarkable . '\''),
    'documentary mail preserves canonical encrypted link in CTA');
check(str_contains($bookmarkableMail['text'], 'Enllaç de pagament amb targeta: ' . $bookmarkable),
    'documentary mail preserves canonical encrypted link in text/plain');
require_once dirname(__DIR__, 2) . '/web/app/inc/LegacyPaymentToken.php';
$bookmarkableFragment = parse_url($bookmarkable, PHP_URL_FRAGMENT);
check(is_string($bookmarkableFragment)
    && LegacyPaymentToken::decode(rawurldecode($bookmarkableFragment), $encryptionKey) === 9001,
    'PAY legacy reader decodes bookmarkable invitation without an emailed checkout expiry');
denied(fn()=>Composer::compose(enrollment(), event([
    'payment_url'=>'https://pay-dev.prisma.cat/pagament/#%0A' . str_repeat('a', 65)
])), 'mail rejects arbitrary percent escape in fragment');

// Both decision orders: pending other validation cannot leak payment access.
foreach (range(0,8) as $type) {
    foreach (['APPROVED','REJECTED'] as $decision) {
        foreach ($type>=4?[0,1]:[1] as $discountStatus) {
            $m=Composer::compose(enrollment(['discount_type'=>$type,'discount_status'=>$discountStatus,
                'novice_status'=>$decision==='APPROVED'?1:2]),
                event(['channel'=>'NOVICE','decision'=>$decision,'original_discount_type'=>$type]));
            $waiting=$type>=4&&$discountStatus===0;
            check(str_contains($m['html'],'De moment no has de fer cap pagament.')===$waiting,'novice/discount combination explained');
            check(str_contains($m['html'],'/pagament/#v2.')===!$waiting,'novice/discount payment URL fenced');
            check(str_contains($m['html'],'ES30 2100')===!$waiting,'no bank instructions while another validation pending');
            check(!str_contains($m['html'],'codi personal i intransferible'),'no superseded promotional-code promise');
            if ($waiting && $type===4) check(str_contains($m['html'],'Quan des de la USOC'),'pending USOC original explanation');
        }
    }
}
$m=Composer::compose(enrollment(['novice_status'=>0]),event());
check(str_contains($m['html'],'titulació de docent novell encara està pendent'),'discount-first does not implicitly deny novice');
check(!str_contains($m['html'],'/pagament/')&&!str_contains($m['html'],'ES30 2100'),'discount-first does not permit payment early');
$m=Composer::compose(enrollment(['course_code'=>'ALTRE','novice_status'=>1,'discount_type'=>0]),
    event(['channel'=>'NOVICE','original_discount_type'=>0]));
check(!str_contains($m['html'],'saldo promocional'),'non-JASOM does not grant or promise a promotion');
$m=Composer::compose(enrollment(['paid_cents'=>8000]),event(['payment_url'=>null]));
check(str_contains($m['html'],'No tens cap import pendent'),'paid enrollment is not asked to pay again');
$m=Composer::compose(enrollment(['course_recognized'=>false]),event());
check(!str_contains($m['html'],'2020-2021')&&!str_contains($m['html'],'ha sol·licitat'),'does not invent recognition for a historic school year');
check(Composer::dates('2026-12-02','2027-01-11')==='del 2 de desembre de 2026 a l’11 de gener de 2027','cross-year Catalan dates');
check(Composer::dates('2027-04-04','2027-04-30')==='del 4 al 30 d’abril de 2027','same-month Catalan dates');
foreach ([
    ['payment_url'=>'https://pay.prisma.cat/pagament/#v2.synthetic-token-for-enrollment-101'],
    ['payment_url'=>'javascript:alert(1)'],
    ['payment_url'=>'https://evil.example.test/pagament/#v2.synthetic-token-for-enrollment-101'],
    ['payment_url'=>null],
    ['secretary_sender_email'=>"a@example.test\r\nBcc:x@example.test"],
    ['environment'=>'test'],
    ['recipient_type'=>'INSCRIPCIONS'],
] as $bad) denied(fn()=>Composer::compose(enrollment(),event($bad)),'invalid mail context cannot send');
denied(fn()=>Composer::compose(enrollment(['discount_status'=>0]),event()),'stale decision rejected');
denied(fn()=>Composer::compose(enrollment(['course_title'=>"Course\r\nBcc:x@example.test"]),event()),'header injection rejected');
foreach (['student_name','student_surname'] as $field) {
    denied(fn()=>Composer::compose(enrollment([$field=>"Name\nInjected"]),event()),'student header name fails before claim');
}
denied(fn()=>Composer::compose(enrollment(),event(['secretary_name'=>"Name\rInjected"])), 'secretary header name fails before claim');
foreach (['APPROVED','REJECTED'] as $decision) {
    $m=Composer::compose(enrollment(['discount_type'=>4,'discount_status'=>1,'amount_cents'=>1000,
        'usoc_payment_model'=>'ENTITY_FINANCING','installments'=>true,'novice_status'=>$decision==='APPROVED'?1:2]),
        event(['channel'=>'NOVICE','decision'=>$decision,'original_discount_type'=>4]));
    check(str_contains($m['html'],'10 euros'),'Novice correspondence retains financed student share');
    check(!str_contains($m['html'],'Perquè puguem fraccionar'),'Financed share is not offered installment terms after novice decision');
    check(str_contains($m['html'],'Les places són limitades'),'Financed seat condition survives either novice decision');
}

foreach([5,6,7,8] as $originalType){
    foreach([0,1] as $finalType){
        $legacy=enrollment(['discount_type'=>$finalType,'discount_status'=>1]);
        $legacyEvent=event(['decision'=>'REJECTED','original_discount_type'=>$originalType,'legacy_documentary_projection'=>true]);
        $m=Composer::compose($legacy,$legacyEvent);
        check(str_contains($m['html'],$categories[$originalType]),'Verified UC116 v1 denial retains its original reason');
        check(str_contains($m['text'],$legacyEvent['payment_url']),'Verified UC116 v1 denial retains working payment access');
        $notVerified=$legacyEvent;unset($notVerified['legacy_documentary_projection']);
        denied(fn()=>Composer::compose($legacy,$notVerified),'Status1 denial is rejected without UC116 v1 lineage assertion');
    }
}
denied(fn()=>Composer::compose(enrollment(['discount_type'=>0,'discount_status'=>1]),event([
    'decision'=>'REJECTED','legacy_documentary_projection'=>'true'])),'Legacy projection assertion must be strict boolean');
denied(fn()=>Composer::compose(enrollment(['discount_type'=>5,'discount_status'=>1]),event([
    'decision'=>'REJECTED','legacy_documentary_projection'=>true])),'Legacy assertion cannot deny a currently approved sensitive category');

// Production context reader against a narrow PDO spy, including failed reads.
final class MailContextPdo extends PDO {
    public bool $tx=false; public int $commits=0; public int $rollbacks=0;
    public string $failure=''; public bool $duplicateNovice=false;
    public array $enrollment; public array $course;
    public function __construct() {
        $this->enrollment=['ID'=>101,'ANY'=>2026,'MES'=>'NOV','CURS'=>'JASOM','NOM'=>'Joana','COGNOMS'=>'Prova',
            'DNI'=>'TEST0001','CORREU'=>'student@example.test','TELEFON'=>'0','ADRECA'=>'Carrer 1','Codi_Postal'=>'00000','Poblacio'=>'Prova',
            'PERFIL'=>'Docent','Titulacio'=>'Magisteri','TIPUS_DESC'=>5,'VALID_DESC'=>1,'A_PAGAR'=>'80.00','PAGAMENT'=>'0.00',
            'IDPAG'=>9001,'FRACCIONAT'=>0,'INSC_MAILING'=>1];
        $this->course=['NOM_CURS'=>'Curs','DATAI'=>'2027-01-11','DATAF'=>'2027-02-01','HORES'=>30,'ID_PREU'=>1,'DATA_RESOL'=>'2026-09-01','CURS_ESCOLAR'=>'2026-2027'];
    }
    public function getAttribute(int $attribute):mixed{return PDO::ERRMODE_EXCEPTION;}
    public function inTransaction():bool{return $this->tx;}
    public function beginTransaction():bool{$this->tx=true;return true;}
    public function commit():bool{$this->commits++;$this->tx=false;return true;}
    public function rollBack():bool{$this->rollbacks++;$this->tx=false;return true;}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new MailContextStmt($this,$query);}
}
final class MailContextStmt extends PDOStatement {
    public function __construct(private MailContextPdo $db,private string $sql){}
    public function execute(?array $params=null):bool {
        if ($this->db->failure==='execute') return false;
        check(str_starts_with($this->sql,'SELECT '),'context is read-only SQL');
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {
        if (str_contains($this->sql,'FROM inscripcions')) return [$this->db->enrollment];
        if (str_contains($this->sql,'FROM curs')) return [$this->db->course];
        if (str_contains($this->sql,'FROM recent_titulat')) return $this->db->duplicateNovice?[['ID'=>1,'VALIDAT'=>0],['ID'=>2,'VALIDAT'=>1]]:[];
        if (str_contains($this->sql,'FROM preu')) return [['IMPORT'=>'100.00']];
        if (str_contains($this->sql,'FROM params')) return [];
        throw new RuntimeException('Unexpected query');
    }
    public function errorCode():?string{return $this->db->failure==='sqlstate'?'HY000':'00000';}
}
$db=new MailContextPdo();$ctx=Context::load($db,101);
check($ctx['amount_cents']===8000&&$ctx['paid_cents']===0&&$ctx['base_amount_cents']===10000,'context never reprices persisted enrollment');
check($ctx['novice_status']===null&&$ctx['student_email']==='student@example.test','bound enrollment identity');
check(!$db->tx&&$db->commits===1,'context releases owned transaction before SMTP');
foreach (['execute','sqlstate'] as $failure) {
    $db=new MailContextPdo();$db->failure=$failure;
    denied(fn()=>Context::load($db,101),'technical read failure is not incomplete mail success');
    check(!$db->tx&&$db->rollbacks===1,'failed context rolls back owned read');
}
$db=new MailContextPdo();$db->duplicateNovice=true;
denied(fn()=>Context::load($db,101),'ambiguous novice state rejected');
check(!$db->tx,'ambiguous context transaction released');
$db=new MailContextPdo();$db->tx=true;Context::load($db,101);
check($db->tx&&$db->commits===0,'reader preserves caller-owned transaction');
echo "Original discount/novice enrollment mail: {$passed} PASS / 0 FAIL; synthetic PDO, no SMTP.\n";
