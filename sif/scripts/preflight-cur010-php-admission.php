<?php
declare(strict_types=1);
// Operational diagnostic only. No approval file, DDL, flag or business write.
if (PHP_SAPI!=='cli') {http_response_code(404);exit;}
require dirname(__DIR__).'/src/autoload.php';
use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Service\Cur010PhpAdmissionReadiness as Readiness;
$sifSharedDevOwner='CUR010';
$config=require dirname(__DIR__).'/config/sif.php';
$exitCode=0;$a=$b=null;$name='cur010:probe:'.bin2hex(random_bytes(16));
function lockProbe(PDO $db,string $sql,string $name):mixed {
    $q=$db->prepare($sql);$q->execute([$name]);return $q->fetchColumn();
}
try {
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV_ONLY');
    $a=ConnectionFactory::makeLegacy($config);$b=ConnectionFactory::makeLegacy($config);
    $server=(string)$a->query('SELECT @@server_uuid')->fetchColumn();
    $first=(int)$a->query('SELECT CONNECTION_ID()')->fetchColumn();
    $second=(int)$b->query('SELECT CONNECTION_ID()')->fetchColumn();
    if ($server===''||$server!==$b->query('SELECT @@server_uuid')->fetchColumn()||$first===$second
        ||$a->query('SELECT DATABASE()')->fetchColumn()!=='web_dev'||$b->query('SELECT DATABASE()')->fetchColumn()!=='web_dev')
        throw new RuntimeException('CUR010_PROBE_SESSION_SCOPE');
    $schema=Readiness::schemaDigest($a);$release=Readiness::releaseDigest();
    if ((string)lockProbe($a,'SELECT GET_LOCK(?,0)',$name)!=='1') throw new RuntimeException('CUR010_PROBE_LOCK');
    $blocked=(string)lockProbe($b,'SELECT GET_LOCK(?,0)',$name)==='0';
    if ((string)lockProbe($a,'SELECT RELEASE_LOCK(?)',$name)!=='1') throw new RuntimeException('CUR010_PROBE_RELEASE');
    $after=(string)lockProbe($b,'SELECT GET_LOCK(?,0)',$name)==='1';
    if (!$blocked||!$after) throw new RuntimeException('CUR010_PROBE_CONCURRENCY');
    echo json_encode(['diagnostic_only'=>true,'qualified'=>false,'database'=>'web_dev','server_uuid'=>$server,
        'schema_sha256'=>$schema,'pay_release_sha256'=>$release,'first_session'=>$first,'second_session'=>$second,
        'contender_blocked'=>$blocked,'contender_after_release'=>$after,
        'actual_writer_cases'=>'NOT_TESTED_BY_THIS_DIAGNOSTIC'],JSON_THROW_ON_ERROR|JSON_PRETTY_PRINT)."\n";
} catch (Throwable $e) {
    fwrite(STDERR,"CUR010 preflight unavailable: ".get_class($e)."\n");$exitCode=1;
} finally {
    foreach ([$a,$b] as $db) if ($db instanceof PDO) try {lockProbe($db,'SELECT RELEASE_LOCK(?)',$name);}catch(Throwable){}
}
exit($exitCode);
