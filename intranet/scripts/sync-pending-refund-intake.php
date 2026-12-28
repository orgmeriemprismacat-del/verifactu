<?php
declare(strict_types=1);

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__).'/app';
require_once $root.'/IntranetRuntimeEnvironment.php';

try {
    IntranetRuntimeEnvironment::load();
    // Only the private scheduler may select its dedicated, pre-provisioned
    // service account. No default, impersonated browser identity or new flag.
    $apply=($argc===3 && $argv[2]==='--apply');
    if ((!$apply && $argc!==2) || !preg_match('/^--actor=(svc-fac044-intake)$/D',$argv[1]??'',$match)
        || getenv('SIF_ENV')!=='development'
        || getenv('INTRA_PENDING_REFUNDS_DEV')!=='1'
        || getenv('INTRA_PENDING_REFUNDS_WRITE_DEV')!=='1'
        || getenv('INTRA_PENDING_REFUNDS_DIRECT_INTAKE_DEV')!=='1')
        throw new RuntimeException('Unavailable');
    $actor=$match[1];
    foreach (['ConnexioIntranet','PendingRefundInbox','PendingRefundAutomaticIntake'] as $dependency)
        require_once $root.'/'.$dependency.'.php';

    $call=static function(array $cmd) use ($actor):array {
        $connection=new ConnexioIntranet();
        try {
            $connection->connectarBD();
            $db=$connection->connexio;
            if (!$db instanceof mysqli || $db->query('SELECT DATABASE()')->fetch_row()[0]!=='intra_dev')
                throw new RuntimeException('Unavailable');
            $stmt=$db->prepare('SELECT ROLS FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
            $stmt->bind_param('s',$actor);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($raw);
            $valid=$stmt->num_rows===1 && $stmt->fetch();
            $stmt->close();
            if (!$valid || !is_string($raw)) throw new RuntimeException('Unavailable');
            $roles=explode('|',$raw);
            if (!PendingRefundInbox::writable($actor,$roles)) throw new RuntimeException('Unavailable');
        } finally { $connection->desconectarBD(); }
        if ($cmd['action']!=='list_direct_requests') $cmd['name']='FAC044 automàtic · '.$actor;
        return PendingRefundInbox::dispatch($actor,array_merge($roles,['FAC044_READ','FAC044_WRITE']),$cmd);
    };
    $result=PendingRefundAutomaticIntake::run($call,$apply);
    if (($fac044IntraReport??null) instanceof Closure)
        $fac044IntraReport($result['eligible']===0&&$result['existing']===0?'EMPTY':'COMPLETED','incorporation_result',$result);
    echo json_encode($result,JSON_THROW_ON_ERROR)."\n";
} catch (Throwable) {
    // No names, payment identifiers, proof payloads or credentials in cron logs.
    fwrite(STDERR,"FAC044_AUTOMATIC_INTAKE_REVIEW_REQUIRED\n");
    exit(1);
}
