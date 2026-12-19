<?php
declare(strict_types=1);

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__).'/app';
require_once $root.'/IntranetRuntimeEnvironment.php';

try {
    IntranetRuntimeEnvironment::load();
    $apply=($argv===[$argv[0],'--apply']);
    if ((!$apply && $argc!==1) || getenv('SIF_ENV')!=='development'
        || getenv('INTRA_PENDING_REFUNDS_NOTICE_SYNC_DEV')!=='1'
        || getenv('INTRA_NOTIFICACIONS_ENABLED')!=='1' || getenv('INTRA_NOTIFICACIONS_SYNC_ENABLED')!=='1'
        || getenv('INTRA_NOTIFICACIONS_EXPECTED_DB')!=='intra_dev'
        || getenv('INTRA_NOTIFICACIONS_EXPECTED_SIF_ENV')!=='development'
        || getenv('INTRA_NOTIFICACIONS_ALLOWED_SIF_HOST')!=='pay-dev.prisma.cat') {
        throw new RuntimeException();
    }
    foreach (['NotificacionsService','NotificationAudienceResolver','RefundRegistrationClient',
        'ConnexioIntranet','IntranetRbacAuthorization'] as $dependency) require_once $root.'/'.$dependency.'.php';
    $actor=trim((string)getenv('SIF_INTERNAL_SYNC_ACTOR'));
    $client=new RefundRegistrationClient();
    $call=static function(array $cmd) use ($client,$actor): array {
        $reply=$client->pendingCases($actor,['FAC044_SYNC'],$cmd);
        if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true) throw new RuntimeException();
        return $reply;
    };
    $connection=new ConnexioIntranet();
    $connection->connectarBD();
    $db=$connection->connexio;
    if (!$db instanceof mysqli || $db->query('SELECT DATABASE()')->fetch_row()[0]!=='intra_dev') {
        throw new RuntimeException();
    }

    $events=$call(['action'=>'notice_list'])['events'];
    if (!is_array($events) || count($events)>25) throw new RuntimeException();
    $processed=0;
    foreach ($events as $event) {
        $recipients=[];
        $readers=NotificationAudienceResolver::usersAllowedByApartat($db);
        $refundReaders=getenv('INTRA_RBAC_NORMALIZED_READ_WRITE_ENABLED')
            ? null : NotificationAudienceResolver::pendingRefundReaders($db);
        foreach ($event['accounts'] as $username) {
            $stmt=$db->prepare('SELECT ID FROM usuaris WHERE BINARY USUARI=BINARY ? LIMIT 2');
            $stmt->bind_param('s',$username);
            $stmt->execute();
            $stmt->store_result();
            $stmt->bind_result($userId);
            $valid=$stmt->num_rows===1 && $stmt->fetch();
            $stmt->close();
            if (!$valid || !in_array((int)$userId,$readers,true)) continue;
            if ($refundReaders===null) {
                IntranetRbacAuthorization::assertLabMode();
                $rbac=new IntranetRbacAuthorization($db);
                $rbac->assertUsernameRoute($username,'/gestio/devolucions/','READ');
                $rbac->assertUsernameRoute($username,'/notificacions/','READ');
            } elseif (!in_array((int)$userId,$refundReaders,true)) continue;
            $recipients[]=(int)$userId;
        }
        if (!$recipients) continue;
        $notice=['origin'=>'INTRANET','event_id'=>'FAC044:'.$event['uuid'],'category'=>'REFUND',
            'code'=>'REFUND_INCIDENT','severity'=>'HIGH','status'=>'OPEN','occurred_at'=>$event['occurred_at'],
            'title'=>'Incidència en una devolució','correlation_id'=>$event['case_id'],
            'message'=>'S’ha comunicat una incidència. Consulta l’estat actual a Gestió de devolucions.'];
        $kind=$event['kind']??'incident';
        if (in_array($kind,['PARTIAL','COMPLETED'],true)) {
            $notice['code']='REFUND_'.$kind;
            $notice['severity']='LOW';
            $notice['status']='RESOLVED';
            $notice['title']=$kind==='PARTIAL'?'Retorn parcial registrat':'Retorn complet registrat';
            $notice['message']='Justificant verificat. Consulta la confirmació WEB i el tancament de l’expedient a Gestió de devolucions.';
        } elseif (in_array($kind,['decision','authorized','fiscal_review'],true)) {
            $notice['code']='REFUND_CASE';
            $notice['severity']='LOW';
            $notice['title']='Nou expedient de devolució';
            $notice['message']='Consulta l’expedient i els permisos vigents. No implica que s’hagi fet cap devolució.';
        } elseif ($kind==='resolve') {
            $notice['code']='REFUND_RESOLUTION';
            $notice['severity']='LOW';
            $notice['status']='RESOLVED';
            $notice['title']='Resolució d’una incidència';
            $notice['message']='S’ha registrat la resolució. Consulta l’estat actual a Gestió de devolucions.';
        } elseif ($kind!=='incident') {
            throw new DomainException('Unknown FAC044 notice kind');
        }
        NotificacionsService::normalize($notice);
        if ($apply) {
            $local=NotificacionsService::upsert($db,$notice,$recipients);
            $call(['action'=>'notice_ack','uuid'=>$event['uuid'],'binding'=>$event['binding'],'local_id'=>$local]);
        }
        ++$processed;
    }
    echo json_encode(['apply'=>$apply,'eligible'=>$processed,'received'=>count($events)],JSON_THROW_ON_ERROR)."\n";
} catch (Throwable) {
    fwrite(STDERR,"FAC044_SYNC_REVIEW_REQUIRED\n");
    exit(1);
}
