<?php
declare(strict_types=1);
require_once __DIR__.'/../app/IntranetCourseChangeUnpaidNoticeRuntime.php';
use IntranetCourseChangeUnpaidNoticeRuntime as Runtime;

if (Runtime::dsn('localhost')!=='mysql:host=localhost;dbname=web_dev;charset=utf8mb4'
    ||Runtime::dsn('db.example:3307')!=='mysql:host=db.example;port=3307;dbname=web_dev;charset=utf8mb4')
    throw new RuntimeException('Unexpected WEB DEV DSN');
foreach (['','p:localhost','host;dbname=web','localhost:/tmp/mysql.sock','localhost:0','localhost:65536','localhost:999999','db/host','host\n'] as $host) {
    try { Runtime::dsn($host); } catch (DomainException) { continue; }
    throw new RuntimeException('Unsafe WEB DEV host accepted');
}
if (Runtime::dsn('db.example',3307)!=='mysql:host=db.example;port=3307;dbname=web_dev;charset=utf8mb4')
    throw new RuntimeException('Configured WEB port lost');
foreach ([['db.example:3307',3306],['db.example',0],['db.example',65536]] as [$host,$port]) {
    try { Runtime::dsn($host,$port); } catch (DomainException) { continue; }
    throw new RuntimeException('Conflicting WEB port accepted');
}
echo "PASS UC071 independent legacy WEB DEV notice DSN\n";
