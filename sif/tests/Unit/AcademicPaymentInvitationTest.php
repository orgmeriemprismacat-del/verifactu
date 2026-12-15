<?php
declare(strict_types=1);

require_once dirname(__DIR__,2).'/src/autoload.php';
require_once dirname(__DIR__,3).'/web/app/inc/LegacyPaymentToken.php';

use Prisma\Sif\Service\HistoricalPaymentAccess;
use Prisma\Sif\Service\CoursePaymentContinuationLink;

final class AcademicInvitationStmt extends PDOStatement
{
    public function __construct(private array $rows, private ?array $expected = null, private bool $scopeLookup = false) {}
    public function execute(?array $params=null): bool {
        if ($this->expected !== null && $params !== $this->expected) {
            if ($this->scopeLookup) { $this->rows = []; return true; }
            throw new LogicException('Unexpected SQL parameters');
        }
        return true;
    }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array {
        return $mode === PDO::FETCH_COLUMN
            ? array_map(static fn($r)=>is_array($r)?array_values($r)[0]:$r,$this->rows)
            : $this->rows;
    }
    public function fetchColumn(int $column=0): mixed {
        return isset($this->rows[0]) ? (is_array($this->rows[0])?array_values($this->rows[0])[$column]:$this->rows[0]) : false;
    }
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0): mixed {
        return array_shift($this->rows) ?? false;
    }
    public function errorCode(): ?string { return '00000'; }
}

final class AcademicInvitationDb extends PDO
{
    public array $reads = [];
    public function __construct(public string $schema, public array $members, public bool $revoked=false,
        public bool $contactRevoked=false, public string $editionState='1', public bool $transaction=false) {}
    public function inTransaction(): bool { return $this->transaction; }
    public function getAttribute(int $attr): mixed {
        if ($attr === PDO::ATTR_ERRMODE) return PDO::ERRMODE_EXCEPTION;
        throw new LogicException('Unexpected PDO attribute');
    }
    public function query(string $sql,?int $fetchMode=null,mixed ...$args): PDOStatement|false {
        if ($sql !== 'SELECT DATABASE()') throw new LogicException('Unexpected query');
        return new AcademicInvitationStmt([$this->schema]);
    }
    public function prepare(string $sql,array $options=[]): PDOStatement|false {
        $this->reads[]=$sql;
        if (str_contains($sql,'information_schema.TABLES')) return new AcademicInvitationStmt([0],['group_school_payer_assumption']);
        if (str_contains($sql,'payment_link_source_block')) return new AcademicInvitationStmt($this->revoked?[[1]]:[]);
        if (str_contains($sql,'payment_access_contact')) {
            if (str_contains($sql,"STATUS = 'ACTIVE'")||str_contains($sql,"STATUS='ACTIVE'")) return new AcademicInvitationStmt([]);
            if (str_contains($sql,'COUNT(*)')) return new AcademicInvitationStmt([$this->contactRevoked?1:0]);
            return new AcademicInvitationStmt($this->contactRevoked?[[1]]:[]);
        }
        if (str_contains($sql,'FROM curs WHERE')) return new AcademicInvitationStmt([$this->editionState],[2026,'12','ABC']);
        if (str_contains($sql,'FROM respGrups')) return new AcademicInvitationStmt([[
            'NOM'=>'Responsable','COGNOMS'=>'Prova','DNI'=>'GROUPTEST','CORREU'=>'responsable@example.invalid'
        ]],[99]);
        if (str_contains($sql,'FROM params')) return new AcademicInvitationStmt([['VALOR'=>'synthetic-invitation-key']],['keyEncriptar']);
        if (str_contains($sql,'COUNT(*) FROM inscripcions')) return new AcademicInvitationStmt([count($this->members)],[99]);
        if (str_contains($sql,'FROM inscripcions WHERE ID = ? AND IDPAG = ?')) return new AcademicInvitationStmt([$this->members[0]],[9,99]);
        if (str_contains($sql,'FROM inscripcions WHERE IDPAG=?')) return new AcademicInvitationStmt($this->members,[99],true);
        throw new LogicException('Unexpected SQL: '.$sql);
    }
}
$count=0;
function invitationCheck(bool $ok): void {
    global $count;
    if (!$ok) throw new RuntimeException('Assertion failed #'.($count+1));
    ++$count;
}
function invitationDenied(callable $fn): void {
    try { $fn(); } catch (RuntimeException $e) { invitationCheck(true); return; }
    invitationCheck(false);
}
foreach ([
    'SIF_ENV'=>'development',
    HistoricalPaymentAccess::FLAG=>'1',
    'SIF_PAYMENT_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_GROUPED_ACCESS_OTP_ENABLED'=>'1',
    'SIF_PAYMENT_LINK_REVOCATION_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_GROUPED_PAYMENT_TOKEN_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_PACK_BILLING_CONFIRM_ENABLED'=>'1',
    'SIF_REDSYS_GROUP_CUTOVER_ENABLED'=>'1',
    'SIF_REDSYS_GROUP_LEGACY_DRAIN_CONFIRMED'=>'1',
    'SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED'=>'0',
    'SIF_PAYMENT_ACCESS_OTP_SECRET'=>str_repeat('synthetic-a',4),
    'UC014_COURSE_CHECKOUT_HMAC_SECRET'=>str_repeat('synthetic-b',4),
    'SIF_UC015_PACK_CHECKOUT_HMAC_SECRET'=>str_repeat('synthetic-c',4),
    'SIF_UC014_GROUP_CHECKOUT_HMAC_SECRET'=>str_repeat('synthetic-d',4),
] as $k=>$v) putenv($k.'='.$v);
$row=['ID'=>9,'IDPAG'=>99,'TIPUS_INSC'=>'I','INSC CURS'=>'0','ANY'=>2026,'MES'=>'12','CURS'=>'ABC',
    'NOM'=>'Alumna','COGNOMS'=>'Prova','DNI'=>'TEST','CORREU'=>'alumna@example.invalid','A_PAGAR'=>'100.00','PAGAMENT'=>'40.00',
    'TIPUS_DESC'=>'0','VALID_DESC'=>'0','correu_pendent_inici'=>'1','correu_pendent_inici_gen'=>'0'];
$notice=['operation_id'=>'fixture-event','edition_id'=>'2026ABC12','enrollment_id'=>'9','idpag'=>'99',
    'enrollment_type'=>'I','student_email'=>'alumna@example.invalid','total_cents'=>10000,'paid_cents'=>4000,'outstanding_cents'=>6000];
$sif=new AcademicInvitationDb('sif_dev',[]);
foreach (['I'=>'CURS','P'=>'PACK','G'=>'GRUP'] as $type=>$source) {
    $member=array_replace($row,['TIPUS_INSC'=>$type]);
    $rows=[$member];
    if ($source==='PACK') $rows[]=array_replace($member,['ID'=>10,'CURS'=>'OTHER']);
    $web=new AcademicInvitationDb('web_dev',$rows);
    $svc=new HistoricalPaymentAccess($web,$sif,[]);
    $scope=array_replace($notice,['enrollment_type'=>$type]);
    $url=$svc->issueEnrollmentInvitation($scope,'development');
    $parts=parse_url($url);
    invitationCheck($parts['host']==='pay-dev.prisma.cat');
    invitationCheck($parts['path']===($source==='CURS'?'/pagament/':'/pagaments/'));
    invitationCheck(HistoricalPaymentAccess::legacyShape(rawurldecode($parts['fragment'])));
    invitationCheck(LegacyPaymentToken::decode(rawurldecode($parts['fragment']),'synthetic-invitation-key')===99);
}
$web=new AcademicInvitationDb('web_dev',[$row]);
$svc=new HistoricalPaymentAccess($web,$sif,[]);
foreach ([
    ['idpag'=>'100'], ['enrollment_id'=>'10'], ['edition_id'=>'2026OTHER12'], ['student_email'=>'other@example.invalid'],
    ['outstanding_cents'=>0], ['outstanding_cents'=>7000], ['paid_cents'=>3000], ['total_cents'=>11000], ['enrollment_type'=>'P'],
] as $bad) invitationDenied(fn()=> $svc->issueEnrollmentInvitation(array_replace($notice,$bad),'development'));
$web->transaction=true;
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$web->transaction=false;
$sif->transaction=true;
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$sif->transaction=false;
$web->members=[array_replace($row,['correu_pendent_inici'=>'0','correu_pendent_inici_gen'=>'0'])];
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$web->members=[array_replace($row,['TIPUS_DESC'=>'4','VALID_DESC'=>'0'])];
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$web->members=[$row];
$web->editionState='P';
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$web->editionState='1';
$sif->revoked=true;
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$sif->revoked=false;
$sif->contactRevoked=true;
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$sif->contactRevoked=false;
$web->members=[array_replace($row,['PAGAMENT'=>null])];
$unpaid=array_replace($notice,['paid_cents'=>0,'outstanding_cents'=>10000]);
invitationCheck(str_starts_with($svc->issueEnrollmentInvitation($unpaid,'development'),'https://pay-dev.prisma.cat/pagament/#'));
$web->members=[array_replace($row,['PAGAMENT'=>'100.00'])];
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$web->members=[$row];
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'production'));
putenv(HistoricalPaymentAccess::FLAG.'=0');
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
putenv(HistoricalPaymentAccess::FLAG.'=1');
$web->schema='web_pre';
invitationDenied(fn()=> $svc->issueEnrollmentInvitation($notice,'development'));
$web->schema='web_dev';
$old=CoursePaymentContinuationLink::url(99,'synthetic-invitation-key','production');
invitationCheck(str_starts_with($old,'https://pay.prisma.cat/pagament/#'));
echo "PASS $count assertions (fake PDO, no SMTP, no OTP session)\n";
