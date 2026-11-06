<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli' || count($argv)!==6) exit(2);
try {
    if (getenv('C51_INTRA_SQL_APPLY_APPROVED')!=='YES') throw new RuntimeException('RBAC_APPROVAL_REQUIRED');
    $read=static function(string $file,string $sha):string {
        if (!is_file($file) || is_link($file) || realpath($file)!==$file || (fileperms($file)&0077)!==0
            || !preg_match('/^[a-f0-9]{64}$/D',$sha) || !hash_equals($sha,hash_file('sha256',$file))) {
            throw new RuntimeException('REVIEWED_RBAC_SQL_CHANGED');
        }
        return file_get_contents($file);
    };
    $rollback=$read($argv[2],$argv[3]);$commit=$read($argv[4],$argv[5]);
    require $argv[1].'/sif/src/autoload.php';require __DIR__.'/rbac-executor.php';
    $prefix='PRISMA_MIGRATION_INTRA_DB_';
    $host=getenv($prefix.'HOST');$port=getenv($prefix.'PORT')?:'3306';
    $user=getenv($prefix.'USER');$password=getenv($prefix.'PASSWORD');$uuid=getenv($prefix.'SERVER_UUID');
    if (!is_string($host) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9.-]*$/D',$host)
        || !ctype_digit($port) || (int)$port<1 || (int)$port>65535
        || !is_string($user) || $user==='' || !is_string($password) || $password==='' || !is_string($uuid) || $uuid==='') {
        throw new RuntimeException('EXPLICIT_INTRA_CONNECTION_REQUIRED');
    }
    $db=new PDO('mysql:host='.$host.';port='.$port.';dbname=intra_dev;charset=utf8mb4',$user,$password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>true,
         PDO::MYSQL_ATTR_MULTI_STATEMENTS=>true,PDO::MYSQL_ATTR_USE_BUFFERED_QUERY=>true]);
    echo json_encode(c51ExecuteRbac($db,'intra_dev',$uuid,$rollback,$commit),JSON_THROW_ON_ERROR),"\n";
} catch (Throwable $e) {
    echo json_encode(['status'=>'REVIEW_REQUIRED','reason'=>preg_match('/^[A-Z0-9_]+$/D',$e->getMessage())?$e->getMessage():get_class($e),
        'permissions_reconciled'=>false,'ready_for_cutover'=>false],JSON_THROW_ON_ERROR),"\n";
    exit(2);
}
