<?php
declare(strict_types=1);

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__).'/app';
$stage='dependencies';$counts=[];
$cronReport=$fac044IntraReport??null;
$report=static function(string $next,array $current=[])use(&$stage,&$counts,$cronReport):void {
    $stage=$next;
    if ($current!==[]) $counts=$current;
    if ($cronReport instanceof Closure) $cronReport('RUNNING',$stage,$counts);
};
try {
    $report('dependencies');
    require_once $root.'/IntranetRuntimeEnvironment.php';
    $report('runtime_secrets');
    IntranetRuntimeEnvironment::load();
    // Only the private scheduler may select its dedicated, pre-provisioned
    // service account. No default, impersonated browser identity or new flag.
    $report('existing_gates');
    $apply=($argc===3 && $argv[2]==='--apply');
    if ((!$apply && $argc!==2) || !preg_match('/^--actor=(svc-fac044-intake)$/D',$argv[1]??'',$match)
        || getenv('SIF_ENV')!=='development'
        || getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
        || getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')!=='1'
        || getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1')
        throw new RuntimeException('Unavailable');
    $actor=$match[1];
    $report('intake_dependencies');
    foreach (['ConnexioIntranet','PendingRefundInbox','PendingRefundAutomaticIntake'] as $dependency)
        require_once $root.'/'.$dependency.'.php';

    $call=static function(array $cmd) use ($actor,$report):array {
        $report('intra_connection');
        $connection=new ConnexioIntranet();
        try {
            $connection->connectarBD();
            $db=$connection->connexio;
            if (!$db instanceof mysqli || $db->query('SELECT DATABASE()')->fetch_row()[0]!=='intra_dev')
                throw new RuntimeException('Unavailable');
            $report('dedicated_actor');
            $stmt=$db->prepare('SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
            $stmt->bind_param('s',$actor);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($raw);
            $valid=$stmt->num_rows===1 && $stmt->fetch();
            $stmt->close();
            if (!$valid || !is_string($raw)) throw new RuntimeException('Unavailable');
            $roles=explode('|',$raw);
            $report('route_acl');
            if (!PendingRefundInbox::writable($actor,$roles)) throw new RuntimeException('Unavailable');
        } finally { $connection->desconectarBD(); }
        if ($cmd['action']!=='list_direct_requests') $cmd['name']='FAC044 automàtic · '.$actor;
        $report('sif_'.$cmd['action']);
        return PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
    };
    $result=PendingRefundAutomaticIntake::run($call,$apply,$report);
    if (($fac044IntraReport??null) instanceof Closure)
        $fac044IntraReport($result['review']>0?'REVIEW_REQUIRED':($result['eligible']===0&&$result['existing']===0?'EMPTY':'COMPLETED'),'incorporation_result',$result);
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
    exit($result['review']>0?1:0);
} catch (Throwable $e) {
    // No names, payment identifiers, proof payloads or credentials in cron logs.
    if ($cronReport instanceof Closure) {
        $state['error_code']='INCORPORATION_EXECUTION_FAILED';
        if (preg_match('/^FAC044_SIF_HTTP_([1-5][0-9]{2})$/D',$e->getMessage(),$m)===1)
            $counts['sif_http_status']=(int)$m[1];
        $counts['php_error']=$e instanceof Error;
        try {$cronReport('ERROR',$stage,$counts);} catch (Throwable) {}
    }
    fwrite(STDERR,"FAC044_AUTOMATIC_INTAKE_REVIEW_REQUIRED\n");
    exit(1);
}
