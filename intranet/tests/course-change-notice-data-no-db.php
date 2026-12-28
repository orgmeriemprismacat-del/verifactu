<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeNoticeData.php';
use IntranetCourseChangeNoticeData as Data;
$zone=new DateTimeZone('Europe/Madrid');
$at=new DateTimeImmutable('2026-12-19 10:00:00',$zone);
$end=new DateTimeImmutable('2026-12-18',$zone);
$old=new DateTimeImmutable('2026-11-30',$zone);
$student='test@example.org';$tutor='tutor@example.org';
$check=static function(bool $ok):void {if(!$ok)throw new RuntimeException('Unexpected notice data');};
$s=Data::recipients('0',$end,$at,true,$student,null);
$check(array_keys($s)===['alumne','inscripcions','resguard-alumne']&&$s['alumne']===$student);
$check(Data::recipients('0',$end,$at,false,'',null)===[]);
$t=Data::recipients('1',$end,$at,false,'',$tutor);
$check(array_keys($t)===['tutor-origen','resguard-tutor']&&$t['tutor-origen']===$tutor);
$check(Data::recipients('1',$end,$at,true,$student,$tutor)===$t+$s);
$check(Data::recipients('1',$old,$at,true,$student,null)===$s);
foreach ([['1',false,'','invalid'],['0',true,'invalid',null]] as [$state,$send,$email,$tutorEmail]) {
    $ok=false;try{Data::recipients($state,$end,$at,$send,$email,$tutorEmail);}catch(DomainException){$ok=true;}
    $check($ok);
}
$fields=IntranetCourseChangePreview::noticeFields(
    ['NOM'=>'Laia','COGNOMS'=>'Ferrer','CORREU'=>$student,'TELEFON'=>'','DNI'=>'TEST'],
    ['start'=>'2026-12-01','end'=>'2026-12-18','title'=>'Origen'],
    ['start'=>'2027-01-11','end'=>'2027-01-28','title'=>'Destí','course'=>'B','month'=>'01'],'A','Anna');
$check($fields['ARTICLE']==='l’'&&$fields['DATES_ORIGEN']==='de l’1 al 18 de desembre de 2026'
    &&$fields['DATES_DESTI']==='de l’11 al 28 de gener de 2027'&&$fields['TUTOR']==='Anna');
$v=['kind'=>1,'send_student'=>true,'end'=>$end,'at'=>$at,'fields'=>$fields,'recipients'=>$t+$s];
$hash=CanviCursMail::authorizedDataDigest($v);
$v['recipients']['tutor-origen']='different@example.org';
$check($hash!==CanviCursMail::authorizedDataDigest($v));
// Query fixtures only: exercise the reader before an enrollment exists and
// after real identities must be checked, without running a DB or transport.
final class NoticeFixtureStatement extends PDOStatement
{
    private array $result=[];
    public function __construct(private Closure $respond) {}
    public function execute(?array $params=null):bool {$this->result=($this->respond)($params??[]);return true;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array {return $this->result;}
    public function fetchColumn(int $column=0):mixed {return array_values($this->result[0]??[])[$column]??false;}
}
final class NoticeFixtureDatabase extends PDO
{
    public array $enrollments=[];
    public array $journal=[];
    public array $courseRows=[];
    public array $tutors=[];
    public bool $transaction=true;
    public function __construct() {}
    public function inTransaction():bool {return $this->transaction;}
    public function getAttribute(int $attribute):mixed {return PDO::ERRMODE_EXCEPTION;}
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {
        if ($query!=="SELECT DATABASE()='web_dev'") throw new RuntimeException('Unexpected fixture query');
        $q=new NoticeFixtureStatement(static fn(array $p):array=>[[1]]);$q->execute();return $q;
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false
    {
        return new NoticeFixtureStatement(function(array $p)use($query):array {
            if (str_contains($query,'FROM intra_course_change_request_2007')) return $p===[11]?[$this->journal]:[];
            if (str_contains($query,'FROM inscripcions')) return isset($this->enrollments[$p[0]])?[$this->enrollments[$p[0]]]:[];
            if (str_contains($query,'FROM curs c JOIN aula')) return $this->tutors;
            if (str_contains($query,'FROM curs WHERE')) return $this->courseRows[implode(':',$p)]??[];
            throw new RuntimeException('Unexpected fixture prepare');
        });
    }
}
putenv('SIF_ENV=development');
$db=new NoticeFixtureDatabase();
$input=['target'=>['year'=>2027,'month'=>'01','course'=>'B'],'draft'=>['kind'=>1,'skip'=>false]];
$request=['source_id'=>11,'source_idpag'=>101,'actor'=>'secretaria','operation_key'=>'cc2007:fixture',
    'input_hash'=>hash('sha256',json_encode(['UC071_REQUEST_V1','secretaria',11,101,$input],
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES))];
$db->journal=$request+['reviewed_input'=>json_encode($input,JSON_THROW_ON_ERROR),'created_at'=>'2026-12-19 10:00:00'];
$db->enrollments[11]=['ID'=>11,'IDPAG'=>101,'DNI'=>'TEST','NOM'=>'Laia','COGNOMS'=>'Ferrer','CORREU'=>$student,
    'TELEFON'=>'','ANY'=>2026,'MES'=>'12','CURS'=>'A','Grup'=>'A','state'=>'1'];
$db->courseRows=['2026:12:A'=>[['title'=>'Origen','start'=>'2026-12-01','end'=>'2026-12-18','course'=>'A','month'=>'12']],
    '2027:01:B'=>[['title'=>'Destí','start'=>'2027-01-11','end'=>'2027-01-28','course'=>'B','month'=>'01']]];
$db->tutors=[['DNI_TUTOR'=>'TEST-T','NOM'=>'Anna','COGNOMS'=>'','MAIL_PRISMA'=>$tutor]];
$before=Data::originalDigest($db,$request);$check($before===$hash);
$ctx=['origin'=>11,'destination'=>12,'origin_idpag'=>101,'destination_idpag'=>102,'source_state'=>'1','notice_data_sha256'=>$before];
$reject=static function(Closure $f)use($check):void{
    try{$f();}catch(DomainException){$check(true);return;}throw new RuntimeException('Invalid notice data accepted');
};
$reject(fn()=>Data::read($db,$ctx,$request)); // Cannot deliver before closure.
$db->enrollments[12]=array_replace($db->enrollments[11],['ID'=>12,'IDPAG'=>102,'ANY'=>2027,'MES'=>'01','CURS'=>'B','state'=>'0']);
$db->enrollments[11]['state']='C';$db->transaction=false;
$check(Data::read($db,$ctx,$request)['approved']===true);
$db->enrollments[12]['CORREU']='other@example.org';$reject(fn()=>Data::read($db,$ctx,$request));
$db->enrollments[12]['CORREU']=$student;$db->tutors[0]['MAIL_PRISMA']='other@example.org';
$reject(fn()=>Data::read($db,$ctx,$request));
$db->tutors[0]['MAIL_PRISMA']=$tutor;$db->journal['reviewed_input']=json_encode(array_replace($input,['draft'=>['kind'=>1,'skip'=>true]]));
$reject(fn()=>Data::read($db,$ctx,$request));
$reject(fn()=>Data::originalDigest($db,$request)); // Independent read requires a transaction.
echo "PASS canonical course change notice routing and data\n";
