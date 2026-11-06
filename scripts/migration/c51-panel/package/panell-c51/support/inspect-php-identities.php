<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') exit(2);
$results=[];
foreach (['web'=>'web_dev','gestio'=>'gestio_dev','intra'=>'intra_dev','sif'=>'sif_dev'] as $channel=>$schema) {
    $db=null;
    try {
        if ($channel==='sif') {
            $dsn=getenv('SIF_DB_DSN');$user=getenv('SIF_DB_USER');$password=getenv('SIF_DB_PASSWORD');
            if (!is_string($dsn) || preg_match('~^mysql:(?:unix_socket=/[^;\x00-\x20]+|host=[A-Za-z0-9][A-Za-z0-9.-]*;port=[1-9][0-9]{0,4});dbname=sif_dev;charset=utf8mb4$~D',$dsn)!==1) {
                throw new RuntimeException('CANONICAL_SIF_DEV_DSN_REQUIRED');
            }
        } else {
            $prefix='PRISMA_MIGRATION_'.strtoupper($channel).'_DB_';
            $host=getenv($prefix.'HOST');$port=getenv($prefix.'PORT')?:'3306';
            if (!is_string($host) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]*$/D',$host) || !ctype_digit($port)) {
                throw new RuntimeException('CHANNEL_HOST_REQUIRED');
            }
            $dsn='mysql:host='.$host.';port='.$port.';dbname='.$schema.';charset=utf8mb4';
            $user=getenv($prefix.'USER');$password=getenv($prefix.'PASSWORD');
        }
        if (!is_string($dsn) || !is_string($user) || $user==='' || !is_string($password) || $password==='') {
            throw new RuntimeException('CHANNEL_CREDENTIALS_REQUIRED');
        }
        $db=new PDO($dsn,$user,$password,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>false,
            PDO::ATTR_TIMEOUT=>8]);
        $db->exec('SET TRANSACTION READ ONLY');$db->beginTransaction();
        $row=$db->query('SELECT DATABASE() AS schema_name,@@server_uuid AS server_uuid,VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
        if ($row['schema_name']!==$schema) throw new RuntimeException('WRONG_DATABASE');
        $db->rollBack();$results[$channel]=['status'=>'OBSERVED',...$row,'database_writes'=>false];
    } catch (Throwable $e) {
        if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
        $results[$channel]=['status'=>'NOT_QUALIFIED','error_type'=>get_class($e),'database_writes'=>false];
    }
}
echo json_encode($results,JSON_THROW_ON_ERROR),"\n";
