<?php
declare(strict_types=1);
// Exercise the production SELECT-only boundary with a recording transport, never a DB.
if (!class_exists('mysqli')) {
    class mysqli { public function prepare(string $query): mysqli_stmt|false { throw new LogicException('not used'); } }
    class mysqli_stmt {}
}
require_once dirname(__DIR__).'/app/ConnexioWeb.php';
require_once dirname(__DIR__).'/app/CourseStatusReader.php';
final class Cur010ProbeStatement extends mysqli_stmt { public function __construct() {} }
final class Cur010ProbeConnection extends mysqli {
    public array $queries = [];
    public function __construct() {}
    public function prepare(string $query): mysqli_stmt|false {
        $this->queries[] = $query;
        return new Cur010ProbeStatement();
    }
}
$web = new ConnexioWeb();
$probe = new Cur010ProbeConnection();
$web->connexio = $probe;
foreach ([true,false] as $hasUsoc) {
    $sql = CourseStatusReader::sql($hasUsoc);
    if (!$web->prepareIndependent($sql) instanceof mysqli_stmt) throw new RuntimeException('census did not reach read transport');
}
foreach (['WITH x AS (SELECT 1) SELECT * FROM x','UPDATE curs SET ESTAT=1'] as $mutatingOrUnsupported) {
    try {
        $web->prepareIndependent($mutatingOrUnsupported);
        throw new LogicException('boundary unexpectedly admitted statement');
    } catch (RuntimeException $error) {
        if ($error->getCode() !== 503) throw $error;
    }
}
if (count($probe->queries) !== 2) throw new RuntimeException('boundary leaked rejected statement');
echo "CUR010 actual SELECT-only read boundary PASS\n";
