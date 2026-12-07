<?php

declare(strict_types=1);

require dirname(__DIR__, 2) . '/src/Exception/SifException.php';
require dirname(__DIR__, 2) . '/src/Database/Uc047LegacyWebWriterConnection.php';

use Prisma\Sif\Database\Uc047LegacyWebWriterConnection as Writer;
use Prisma\Sif\Exception\SifException;

$passed = 0;
function uc047WriterCheck(bool $ok, string $name): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL: ' . $name);
    $passed++;
    echo "[PASS] {$name}\n";
}
function uc047WriterReject(array $config, array $vars, int $code, string $name): void {
    try {
        Writer::preflight($config, $vars);
    } catch (SifException $e) {
        uc047WriterCheck($e->getCode() === $code
            && !str_contains($e->getMessage(), 'secret-reader')
            && !str_contains($e->getMessage(), 'secret-writer'), $name);
        return;
    }
    throw new RuntimeException('FAIL: accepted ' . $name);
}

$dsn = 'mysql:host=127.0.0.1;port=3306;dbname=web_dev;charset=utf8mb4';
$config = ['env'=>'development',
    'db'=>['password'=>'secret-fiscal'],
    'legacy_db'=>['dsn'=>$dsn,'user'=>'web_reader','password'=>'secret-reader']];
$vars = ['enabled'=>'1','dsn'=>$dsn,'user'=>'web_uc047_writer','password'=>'secret-writer'];
$ok = Writer::preflight($config, $vars);
uc047WriterCheck($ok['dsn']===$dsn && $ok['user']==='web_uc047_writer'
    && $ok['database']==='web_dev', 'Distinct opt-in writer for DEV WEB');

uc047WriterReject($config, array_replace($vars,['enabled'=>'0']), 403, 'Writer remains OFF by default');
uc047WriterReject($config, array_replace($vars,['user'=>'web_reader']), 403, 'Reader cannot become writer');
uc047WriterReject($config, array_replace($vars,['dsn'=>'mysql:host=other;dbname=web_dev']), 403, 'Writer cannot target different DSN');
uc047WriterReject($config, array_replace($vars,['password'=>'secret-fiscal']), 403, 'Fiscal DB credential cannot be reused');
uc047WriterReject(array_replace($config,['legacy_intranet_db'=>['password'=>'secret-intranet']]),
    array_replace($vars,['password'=>'secret-intranet']), 403,
    'INTRANET DB credential cannot be reused for WEB writing');
uc047WriterReject($config, array_replace($vars,['password'=>'']), 403, 'Writer secret must be provisioned');
foreach (['local','production','unknown'] as $env) {
    uc047WriterReject(array_replace($config,['env'=>$env]),$vars,403,'Environment '.$env.' cannot write');
}
foreach (['test'=>'sif_legacy_test','preproduction'=>'web_pre'] as $env=>$db) {
    $targetDsn='mysql:host=127.0.0.1;dbname='.$db.';charset=utf8mb4';
    $targetConfig=array_replace($config,['env'=>$env,'legacy_db'=>['dsn'=>$targetDsn,'user'=>'test_reader']]);
    $targetVars=array_replace($vars,['dsn'=>$targetDsn]);
    uc047WriterCheck(Writer::preflight($targetConfig,$targetVars)['database']===$db,
        'Isolated writer target for '.$env);
}
// Reject before any database/host operation when the reader is in a transaction.
final class Uc047WriterReaderDouble extends PDO {
    public bool $transaction = false;
    public int $queryCount = 0;
    public function __construct() {}
    public function inTransaction(): bool { return $this->transaction; }
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false {
        $this->queryCount++;
        throw new RuntimeException('No connection should be made in this test');
    }
}
$reader = new Uc047WriterReaderDouble();
$reader->transaction = true;
try {
    Writer::open($config, $reader);
    throw new LogicException('Allowed a writer while reader is transactional');
} catch (SifException $error) {
    uc047WriterCheck($error->getCode() === 409 && $reader->queryCount === 0,
        'Transactional read session blocks writer before network');
}
$reader->transaction = false;
$before = getenv('SIF_UC047_WEB_WRITE_ENABLED');
putenv('SIF_UC047_WEB_WRITE_ENABLED=0');
try {
    try {
        Writer::open($config, $reader);
        throw new LogicException('Accepted writer when disabled');
    } catch (SifException $error) {
        uc047WriterCheck($error->getCode() === 403 && $reader->queryCount === 0,
            'Disabled writer rejects before opening PDO or reading MySQL');
    }
} finally {
    if ($before === false) putenv('SIF_UC047_WEB_WRITE_ENABLED');
    else putenv('SIF_UC047_WEB_WRITE_ENABLED=' . $before);
}
echo "UC047 WEB writer credentials no-DB: {$passed} PASS / 0 FAIL\n";

