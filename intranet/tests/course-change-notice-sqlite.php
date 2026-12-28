<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetCourseChangeNotice.php';
// Standalone local test. Only emulate the DEV connection probe. No SMTP.
final class NoticeTestConnection extends PDO
{
    public function getAttribute(int $attribute):mixed
    {
        return $attribute===PDO::ATTR_DRIVER_NAME?'mysql':parent::getAttribute($attribute);
    }
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false
    {
        if (in_array($query,["SELECT DATABASE()='web_dev' AND @@autocommit=1","SELECT DATABASE()='web_dev'"],true)) return parent::query('SELECT 1');
        // Fixture metadata only. Real SQL operations target attached INTRA,
        // never the default WEB database; detect an old live source.
        if (str_contains($query,'information_schema.tables')) return parent::query(
            "SELECT COUNT(*) FROM intra_dev.sqlite_master WHERE type='table' AND name='intra_course_change_notice_2007'
                AND NOT EXISTS (SELECT 1 FROM main.sqlite_master WHERE type='table' AND name='intra_course_change_notice_2007')");
        return parent::query($query,$fetchMode,...$args);
    }
}
putenv('SIF_ENV=development');
$db=new NoticeTestConnection('sqlite::memory:');
$db->exec("ATTACH DATABASE ':memory:' AS intra_dev");
$db->exec('CREATE TABLE intra_dev.intra_course_change_notice_2007(event_id TEXT PRIMARY KEY,scope_sha256 TEXT,manifest TEXT,revision INTEGER,progress TEXT)');
$event='11111111-1111-4111-8111-111111111111';
$c=['schema'=>'UC071_TRANSITIONAL_NOTICE_CONTEXT_V1','origin'=>11,'destination'=>12,
    'origin_idpag'=>101,'destination_idpag'=>102,'approval_sha256'=>str_repeat('a',64),
    'projection_sha256'=>str_repeat('b',64),'source_state'=>'1','price_cents'=>8000,'fee_cents'=>0,
    'original_paid_cents'=>3000,'destination_paid_cents'=>3000,'reserved_at_origin_cents'=>0,
    'refund_cents'=>0,'treatment'=>'','surplus_case_id'=>null];
$fields=['NOM'=>'Laia','COGNOMS'=>'Ferrer','ARTICLE'=>'el ','TUTOR'=>'Anna','AULA'=>'A','INICI'=>'1 de novembre de 2026',
    'ORIGEN'=>'Curs A','DESTI'=>'Curs B','CORREU'=>'alumne@example.org','DOCUMENT'=>'EXEMPLE','TELEFON'=>'-',
    'DATES_ORIGEN'=>'novembre','DATES_DESTI'=>'febrer','CODI'=>'AC','MES'=>'02'];
$roles=['tutor-origen','resguard-tutor','alumne','inscripcions','resguard-alumne'];
$time=new DateTimeImmutable('2026-12-01',new DateTimeZone('Europe/Madrid'));
$v=['approved'=>true,'send_student'=>true,'kind'=>1,'fields'=>$fields,'end'=>$time,'at'=>$time,
    'recipients'=>array_combine($roles,array_map(fn($r)=>$r.'@example.org',$roles))]+$c;
$c['notice_data_sha256']=CanviCursMail::authorizedDataDigest($v);
$check=static function(bool $ok):void {if (!$ok) throw new RuntimeException('Unexpected delivery');};
$deny=static function(Closure $f):void {
    try {$f();} catch (DomainException) {return;}
    throw new RuntimeException('Expected review');
};
$log=[];$fail=false;$payCalls=0;
$send=static function($key,$manifest,$job,$recipient)use(&$log,&$fail,$check,$v) {
    $log[]=$key;
    $check(!$job['preview'] && strlen($manifest)===64 && str_ends_with($key,':'.$job['role'])
        && $recipient===$v['recipients'][$job['role']]);
    return $fail?null:'receipt-'.$key;
};
$pay=static function(...$args)use($check,&$payCalls) {
    ++$payCalls;
    $check(array_slice($args,1)===[12,102,'alumne@example.org',5000]);
    return 'https://pay-dev.prisma.cat/example?token=test';
};
$run=static fn($id,$patch=[],$link=null,$lookup=null,$contextPatch=[])=>IntranetCourseChangeNotice::deliver($db,$id,
    fn($e)=>$contextPatch+['event'=>$e]+$c,fn($e)=>$patch+['event'=>$e]+$v,$link??$pay,$send,$lookup);
$deny(fn()=>$run($event,['fields'=>['DESTI'=>'Curs no autoritzat']+$fields]));
$deny(fn()=>$run($event,['kind'=>2]));
$deny(fn()=>$run($event,['at'=>$time->modify('+16 days')]));
$deny(fn()=>$run($event,['end'=>$time->modify('-16 days')]));
$deny(fn()=>$run($event,['send_student'=>false]));
$deny(fn()=>$run($event,['recipients'=>['tutor-origen'=>'other@example.org']+$v['recipients']]));
$deny(fn()=>$run($event,[],null,null,['notice_data_sha256'=>null]));
$db->exec('CREATE TABLE main.intra_course_change_notice_2007(event_id TEXT PRIMARY KEY)');
$deny(static fn()=>$run($event));
$db->exec('DROP TABLE main.intra_course_change_notice_2007');
$check(!$log && $payCalls===0 && (int)$db->query('SELECT COUNT(*) FROM intra_dev.intra_course_change_notice_2007')->fetchColumn()===0);
$check(CanviCursMail::authorizedDataDigest(array_replace($v,['fields'=>array_reverse($fields,true),
    'recipients'=>array_reverse($v['recipients'],true)]))===$c['notice_data_sha256']);
$deny(fn()=>$run($event,['destination_idpag'=>101]));
$deny(fn()=>$run($event,[],fn()=>'https://intranet-dev.prisma.cat/private'));
$check(!$log && $run($event)['count']===5 && $run($event)['reused']===5 && count($log)===5);
$scope=IntranetCourseChangeNotice::scopeDigest($event,$c['approval_sha256'],$c['projection_sha256'],$c['notice_data_sha256']);
$check($db->query('SELECT scope_sha256 FROM intra_dev.intra_course_change_notice_2007')->fetchColumn()===$scope);
$db->exec("UPDATE intra_dev.intra_course_change_notice_2007 SET scope_sha256=NULL");
$deny(fn()=>$run($event));
$restore=$db->prepare('UPDATE intra_dev.intra_course_change_notice_2007 SET scope_sha256=? WHERE event_id=?');
$restore->execute([$scope,$event]);
$check(count($log)===5);
$deny(fn()=>$run($event,['send_student'=>false]));
$deny(fn()=>$run($event,['recipients'=>['tutor-origen'=>'other@example.org']+$v['recipients']]));
$skip=['send_student'=>false]+$v;
$check($run('21111111-1111-4111-8111-111111111111',$skip,fn()=>throw new RuntimeException(),null,
    ['notice_data_sha256'=>CanviCursMail::authorizedDataDigest($skip)])['count']===2);
$fail=true;
$next='31111111-1111-4111-8111-111111111111';
$deny(fn()=>$run($next));
$fail=false;
$deny(fn()=>$run($next));
$check(count($log)===8);
$proof=static fn($key,$manifest)=>compact('key','manifest')+['accepted'=>true,'receipt'=>'signed-acceptance'];
$deny(fn()=>$run($next,[],null,fn($key,$manifest)=>['key'=>'different']+$proof($key,$manifest)));
$check(count($log)===8 && $run($next,[],null,$proof)['reused']===1 && count($log)===12);
$check(count(array_unique($log))===12 && $run($next)['reused']===5);
$raw=json_encode($db->query('SELECT * FROM intra_dev.intra_course_change_notice_2007')->fetchAll());
$check(!str_contains($raw,'example.org')&&!str_contains($raw,'token=')&&!str_contains($raw,'Laia'));
echo "PASS notice journal\n";
