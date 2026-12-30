<?php
declare(strict_types=1);
// Pure metadata checks. NO MySQL connection, SMTP, migrations or writes.
require_once dirname(__DIR__) . '/app/IntranetPendingNoticeOutboxSchemaGuard.php';

$cols = [
    'ID'=>['bigint','bigint(20) unsigned'],
    'IDEMPOTENCY_KEY'=>['char','char(64)','ascii_bin'],
    'ID_INSC'=>['int','int(10) unsigned'],
    'COURSE_CODE'=>['varchar','varchar(32)','utf8mb4_bin'],
    'EDITION_YEAR'=>['smallint','smallint(5) unsigned'],
    'EDITION_MONTH'=>['tinyint','tinyint(3) unsigned'],
    'RECIPIENT_SHA256'=>['char','char(64)','ascii_bin'],
    'CREATED_BY'=>['varchar','varchar(120)'],
    'STUDENT_STATUS'=>['enum',
        "enum('QUEUED','HOLD_PAYMENT_LINK','HOLD_REVIEW','CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED')"],
    'SECRETARIA_STATUS'=>['enum',
        "enum('WAIT_STUDENT','QUEUED','CLAIMED','QA_QUEUED','QA_CLAIMED','QA_SENT','SENT','REVIEW','CANCELLED')"],
    'REASON_CODE'=>['varchar','varchar(80)'],
    'STUDENT_ATTEMPTS'=>['tinyint','tinyint(3) unsigned'],
    'SECRETARIA_ATTEMPTS'=>['tinyint','tinyint(3) unsigned'],
    'STUDENT_CLAIMED_AT'=>['datetime','datetime(6)'],
    'STUDENT_ACCEPTED_AT'=>['datetime','datetime(6)'],
    'SECRETARIA_CLAIMED_AT'=>['datetime','datetime(6)'],
    'SECRETARIA_ACCEPTED_AT'=>['datetime','datetime(6)'],
    'LAST_ERROR_CODE'=>['varchar','varchar(80)'],
    'CREATED_AT'=>['datetime','datetime(6)'],
    'UPDATED_AT'=>['datetime','datetime(6)'],
];
$columns = [];
foreach ($cols as $name=>$fields) {
    $columns[] = [
        'COLUMN_NAME'=>$name, 'DATA_TYPE'=>$fields[0],
        'COLUMN_TYPE'=>$fields[1],
        'COLLATION_NAME'=>$fields[2] ?? null,
        'IS_NULLABLE'=>in_array($name,[
            'STUDENT_CLAIMED_AT','STUDENT_ACCEPTED_AT',
            'SECRETARIA_CLAIMED_AT','SECRETARIA_ACCEPTED_AT',
            'LAST_ERROR_CODE',
        ],true) ? 'YES' : 'NO',
    ];
}
$indexes = [
    ['INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'ID'],
    ['INDEX_NAME'=>'UQ_INTRA_COURSE_NOTICE_KEY','NON_UNIQUE'=>0,
        'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'IDEMPOTENCY_KEY'],
    ['INDEX_NAME'=>'IDX_INTRA_COURSE_NOTICE_STUDENT','NON_UNIQUE'=>1,
        'SEQ_IN_INDEX'=>1,'COLUMN_NAME'=>'STUDENT_STATUS'],
];

$count=0;
$ok=static function(bool $value,string $name)use(&$count):void{
    if(!$value){fwrite(STDERR,'FAIL '.$name.PHP_EOL);exit(1);}
    echo 'PASS '.$name.PHP_EOL; ++$count;
};
$reject=static function(array $c,array $i,array $t,string $name)use($ok):void{
    try{IntranetPendingNoticeOutboxSchemaGuard::assertMetadata($c,$i,$t);}
    catch(RuntimeException $e){
        $ok((int)$e->getCode()===503,$name);
        return;
    }
    $ok(false,$name);
};

IntranetPendingNoticeOutboxSchemaGuard::assertMetadata($columns,$indexes,[]);
$ok(true,'exact migration metadata accepted');
$invalid=$columns;unset($invalid[5]);
$reject($invalid,$indexes,[],'missing column denied');
$invalid=$columns;$invalid[]=$columns[0];
$reject($invalid,$indexes,[],'duplicated metadata denied');
$invalid=$columns;$invalid[1]['COLUMN_TYPE']='char(40)';
$reject($invalid,$indexes,[],'shortened idempotency hash rejected');
$invalid=$columns;$invalid[6]['COLUMN_TYPE']='char(60)';
$reject($invalid,$indexes,[],'shortened recipient hash rejected');
$invalid=$columns;$invalid[1]['COLLATION_NAME']='ascii_general_ci';
$reject($invalid,$indexes,[],'case insensitive hash rejected');
$invalid=$columns;$invalid[3]['COLLATION_NAME']='utf8mb4_unicode_ci';
$reject($invalid,$indexes,[],'course code collation drift rejected');
$invalid=$columns;$invalid[8]['COLUMN_TYPE']="enum('QUEUED','REVIEW')";
$reject($invalid,$indexes,[],'missing student QA state rejected');
$invalid=$columns;$invalid[9]['COLUMN_TYPE']="enum('WAIT_STUDENT','SENT')";
$reject($invalid,$indexes,[],'missing Secretaria QA state rejected');
$invalid=$columns;$invalid[1]['IS_NULLABLE']='YES';
$reject($invalid,$indexes,[],'nullable unique identity rejected');
$invalid=$columns;$invalid[11]['DATA_TYPE']='int';
$reject($invalid,$indexes,[],'incorrect attempts storage rejected');
$reject($columns,[],[],'missing indexes rejected');
$invalid=$indexes;$invalid[1]['NON_UNIQUE']=1;
$reject($columns,$invalid,[],'nonunique idempotency rejected');
$invalid=$indexes;$invalid[1]['COLUMN_NAME']='RECIPIENT_SHA256';
$reject($columns,$invalid,[],'incorrect uniqueness column rejected');
$invalid=$indexes;$invalid[]=[
    'INDEX_NAME'=>'UQ_INTRA_COURSE_NOTICE_KEY','NON_UNIQUE'=>0,
    'SEQ_IN_INDEX'=>2,'COLUMN_NAME'=>'EDITION_YEAR'
];
$reject($columns,$invalid,[],'composite uniqueness rejected');
$invalid=$indexes;$invalid[]=[
    'INDEX_NAME'=>'PRIMARY','NON_UNIQUE'=>0,'SEQ_IN_INDEX'=>2,'COLUMN_NAME'=>'COURSE_CODE'
];
$reject($columns,$invalid,[],'composite primary key rejected');
$reject($columns,$indexes,[['TRIGGER_NAME'=>'write_elsewhere']],
    'unreviewed trigger rejected');
// The worker writes LAST_ERROR_CODE to a code or NULL after its SMTP claim;
// omitting or constraining it must fail BEFORE any message can be claimed.
$invalid=array_values(array_filter($columns,static fn(array $col):bool =>
    $col['COLUMN_NAME']!=='LAST_ERROR_CODE'
));
$reject($invalid,$indexes,[],'missing QA acknowledgement error column denied');
$invalid=$columns;
foreach($invalid as &$column) {
    if($column['COLUMN_NAME']==='LAST_ERROR_CODE') {
        $column['COLUMN_TYPE']='varchar(12)';
        break;
    }
}
unset($column);
$reject($invalid,$indexes,[],'shortened acknowledgement error code rejected');
$invalid=$columns;
foreach($invalid as &$column) {
    if($column['COLUMN_NAME']==='LAST_ERROR_CODE') {
        $column['IS_NULLABLE']='NO';
        break;
    }
}
unset($column);
$reject($invalid,$indexes,[],'nonnullable QA acknowledgement error code rejected');
$ok($count===20,'all metadata contracts checked');
echo $count.' schema metadata checks PASS; no database opened'.PHP_EOL;
