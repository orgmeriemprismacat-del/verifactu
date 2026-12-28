<?php
declare(strict_types=1);
use Prisma\Sif\Service\CourseTermsStorage as Terms;
require dirname(__DIR__).'/src/Service/CourseTermsStorage.php';
require dirname(__DIR__).'/config/SifDatabaseCredentialBoundary.php';
require dirname(__DIR__).'/src/Database/ConnectionFactory.php';

function reject(callable $fn):void {
    try {$fn();} catch (RuntimeException|LogicException) {return;}
    throw new RuntimeException('Unexpected acceptance');
}
final class IdentityStatement extends PDOStatement {
    public function __construct(private array $identity) {}
    public function fetch(int $mode=PDO::FETCH_DEFAULT,int $cursorOrientation=PDO::FETCH_ORI_NEXT,int $cursorOffset=0):mixed
    {return $this->identity;}
}
final class IdentitySession extends PDO {
    public function __construct(private array $identity,private bool $transaction=false) {}
    public function inTransaction():bool {return $this->transaction;}
    public function query(string $query,?int $fetchMode=null,mixed ...$fetchModeArgs):PDOStatement|false
    {
        if ($query!=='SELECT DATABASE(), @@server_uuid') throw new RuntimeException('Unexpected statement');
        return new IdentityStatement($this->identity);
    }
}
$uuid='c95dd2a5-65a0-4510-9ddd-47119788eb65';
$web=new IdentitySession(['web_dev',$uuid]);
$intra=new IdentitySession(['intra_dev',$uuid]);
Terms::assertTopology($web,$intra);
foreach ([
    [$web,$web],[$web,new IdentitySession(['intra_pre',$uuid])],
    [$web,new IdentitySession(['intra_dev','c95dd2a5-65a0-4510-9ddd-47119788eb66'])],
    [new IdentitySession(['web_pre',$uuid]),$intra],
    [$web,new IdentitySession(['intra_dev',''])],
    [new IdentitySession(['web_dev',$uuid],true),$intra],
] as [$a,$b]) reject(static fn()=>Terms::assertTopology($a,$b));
foreach ([
    'SELECT GET_LOCK(?, 8)',
    'UPDATE inscripcions SET A_PAGAR=?,FRACCIONAT=? WHERE ID=? AND IDPAG=? AND DNI=?',
    "INSERT INTO intra_dev.intra_course_terms\n (request_key,digest,actor,enrollment_id,idpag,command_json,result_json,mail_digest,mail_state)\n VALUES (?,?,?,?,?,?,?,?,?)",
    "UPDATE intra_dev.intra_course_terms SET mail_state='REVIEW' WHERE request_key=? AND mail_state='PENDING'",
    "UPDATE intra_dev.intra_course_terms SET mail_state='SENT' WHERE request_key=? AND mail_digest=? AND mail_state='REVIEW'",
] as $sql) Terms::assertStatement($sql);
foreach (['TransitionalCourseTerms','CourseTermsMailWorker'] as $name) {
    $source=file_get_contents(dirname(__DIR__).'/src/Service/'.$name.'.php');
    preg_match_all('~self::(?:query|run)\(\$\w+,([\x27\x22])(.*?)\1,~s',$source,$matches);
    if (count($matches[2])<6) throw new RuntimeException('Statement coverage missing');
    foreach ($matches[2] as $sql) Terms::assertStatement($sql);
}
foreach ([
    'UPDATE inscripcions SET PAGAMENT=? WHERE ID=?',
    'UPDATE inscripcions SET A_PAGAR=?,FRACCIONAT=? WHERE ID=?',
    'UPDATE intra_course_terms SET mail_state=? WHERE request_key=?',
    'DELETE FROM intra_dev.intra_course_terms',
    'SELECT * FROM intra_dev.intra_student_edit_audit',
    "SELECT 'anything' INTO OUTFILE '/tmp/file'",
    'UPDATE intra_dev.intra_student_edit_audit SET actor=?',
    "UPDATE intra_dev.intra_course_terms SET mail_state='SENT' WHERE request_key=?",
] as $sql) reject(static fn()=>Terms::assertStatement($sql));

putenv('SIF_ENV=development');putenv('SIF_AEAT_ENABLED=0');putenv('SIF_FISCAL_QR_ENABLED=0');putenv('SIF_COURSE_TERMS_DEV=1');
$bundle=static fn(string $db)=>['dsn'=>'mysql:host=localhost;dbname='.$db,'user'=>'existing-dev','password'=>'fixture-not-real'];
$config=['env'=>'development','shared_dev_owner'=>'COURSE_TERMS','db'=>$bundle('sif_dev'),
    'legacy_db'=>$bundle('web_dev'),'legacy_intranet_db'=>$bundle('intra_dev')];
SifDatabaseCredentialBoundary::assertSafe($config);
if (!SifDatabaseCredentialBoundary::sharedDevOwner($config)) throw new RuntimeException('Existing DEV owner rejected');
$wrong=$config;$wrong['legacy_intranet_db']=$bundle('intra_pre');
reject(static fn()=>SifDatabaseCredentialBoundary::assertSafe($wrong));
foreach (['SIF_COURSE_TERMS_DEV','SIF_AEAT_ENABLED','SIF_FISCAL_QR_ENABLED'] as $name) {
    $old=getenv($name);putenv($name.'='.($old==='1'?'0':'1'));
    if (SifDatabaseCredentialBoundary::sharedDevOwner($config)) throw new RuntimeException('Ineligible owner '.$name);
    reject(static fn()=>Prisma\Sif\Database\ConnectionFactory::makeCourseTermsSessions($config));
    putenv($name.'='.$old);
}
$wrong=$config;$wrong['shared_dev_owner']='UC004';
reject(static fn()=>Prisma\Sif\Database\ConnectionFactory::makeCourseTermsSessions($wrong));
$wrong=$config;$wrong['env']='preproduction';
reject(static fn()=>Prisma\Sif\Database\ConnectionFactory::makeCourseTermsSessions($wrong));
echo "PASS: same-server identity, existing DEV credentials, gates and fixed SQL boundary\n";
