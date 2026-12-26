<?php
declare(strict_types=1);
// Private CLI-only DEV probe: checks permissions, schema and SQL grammar,
// never returns student values or uses a writer, SIF or production connection.
if (PHP_SAPI!=='cli') {http_response_code(404);exit(2);}
require_once dirname(__DIR__).'/app/IntranetStudentSearchReader.php';
$stage='RUNTIME';$web=null;
try {
    IntranetRuntimeEnvironment::load();
    if (getenv('SIF_ENV')!=='development') throw new RuntimeException('DEV required',503);
    $stage='WEB_READ_CONNECT';
    $web=new ConnexioWeb();$web->connectarBD();
    foreach (['dni','email','nom','cog','tel','any','mes','curs','inscrit','cert','poblacio','perfil','titol',
        'obs-pag','reclamat','obs','comentaris','data-baixa','perenne'] as $field) {
        $stage='PREDICATE_'.$field;
        $stmt=$web->prepareIndependent(IntranetStudentSearchReader::predicate($field).' LIMIT 0');
        try {
            $value='%'; // LIMIT 0: no identity values read or logged.
            if (!$stmt->bind_param('s',$value)||!$stmt->execute()||!$stmt->store_result()||$stmt->num_rows!==0)
                throw new RuntimeException('Predicate check unavailable',503);
        } finally {$stmt->close();}
        echo 'PASS '.$stage.PHP_EOL;
    }
    echo 'PASS WEB_READ_SEARCH (no student data)'.PHP_EOL;
} catch (Throwable $e) {
    echo 'FAIL '.$stage.' class='.get_class($e)
        .($e instanceof mysqli_sql_exception?' mysql_errno='.(int)$e->getCode().' sqlstate='.$e->getSqlState():'').PHP_EOL;
    exit(1);
} finally {if ($web!==null) $web->desconectarBD();}
