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
        if (($reply['_http_status']??null)!==200 || ($reply['ok']??null)!==true) {
            throw new RuntimeException('FAC044 sync rejected',($reply['_http_status']??null)===409?409:503);
        }
        return $reply;
    };
    $connection=new ConnexioIntranet();
    $connection->connectarBD();
    $db=$connection->connexio;
    if (!$db instanceof mysqli || $db->query('SELECT DATABASE()')->fetch_row()[0]!=='intra_dev') {
        throw new RuntimeException();
    }

    $processed=0;$received=0;$deferred=0;$review=0;
    $after=0;$through=null;
    do {
        $page=$call($through===null?['action'=>'notice_list']:
            ['action'=>'notice_list','after_id'=>$after,'through_id'=>$through]);
        $events=$page['events']??null;
        $cursor=$page['next_after']??null;
        $limit=$page['through_id']??null;
        if (!is_array($events) || !array_is_list($events) || count($events)>25
            || !is_int($limit) || $limit<0 || ($through!==null && $limit!==$through)
            || !is_int($page['review_count']??null) || $page['review_count']<0
            || count($events)+$page['review_count']>25 || !array_key_exists('next_after',$page)
            || ($cursor!==null && (!is_int($cursor) || $cursor<=$after || $cursor>=$limit))) {
            throw new RuntimeException('Invalid FAC044 sync page');
        }
        $through=$limit;
        $received+=count($events);
        $review+=$page['review_count'];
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
                    try {
                        $rbac->assertUsernameRoute($username,$rbac->pendingRefundRoute(),'READ');
                        $rbac->assertUsernameRoute($username,'/notificacions/','READ');
                    } catch (RuntimeException $e) {
                        // Revoked or unauthorized reader: skip that reader, not
                        // the entire queue. Never ignore an unavailable RBAC DB.
                        if ($e->getCode()===403) continue;
                        throw $e;
                    }
                } elseif (!in_array((int)$userId,$refundReaders,true)) continue;
                $recipients[]=(int)$userId;
            }
            if (!$recipients) { ++$deferred; continue; }
            $notice=['origin'=>'INTRANET','event_id'=>'FAC044:'.$event['uuid'],'category'=>'REFUND',
                'code'=>'REFUND_INCIDENT','severity'=>'HIGH','status'=>'OPEN','occurred_at'=>$event['occurred_at'],
                'title'=>'Incidència en una devolució','correlation_id'=>$event['case_id'],
                'message'=>'S’ha comunicat una incidència. Consulta l’estat actual a Gestió de devolucions.'];
            $kind=$event['kind']??'incident';
            if (in_array($kind,['PARTIAL','COMPLETED'],true)) {
                $notice['code']='REFUND_'.$kind;
                $notice['severity']='LOW';
                $notice['status']='RESOLVED';
                $notice['title']=$kind==='PARTIAL'?'Retorn parcial conciliat':'Retorn complet conciliat';
                $notice['message']=$kind==='PARTIAL'
                    ?'Justificant verificat i projecció WEB confirmada per a aquest retorn. Consulta la resta de l’expedient a Gestió de devolucions.'
                    :'Justificant verificat i totes les projeccions WEB confirmades. Consulta l’expedient a Gestió de devolucions.';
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
            } elseif (in_array($kind,['transfer_pending','transfer_confirmed'],true)) {
                $closed=$kind==='transfer_confirmed';
                $notice['code']=$closed?'REFUND_TRANSFER_CONFIRMED':'REFUND_TRANSFER_PENDING';
                $notice['severity']='LOW';
                $notice['status']=$closed?'RESOLVED':'OPEN';
                $notice['title']=$closed?'Tancament del traspàs registrat':'Traspàs registrat';
                $notice['message']=$closed
                    ?'S’ha verificat la projecció WEB i registrat el tancament. Consulta l’estat actual a Gestió de devolucions.'
                    :'S’ha registrat un traspàs de la reserva. Consulta la projecció WEB i el tancament a Gestió de devolucions. No és una devolució bancària.';
            } elseif ($kind!=='incident') {
                throw new DomainException('Unknown FAC044 notice kind');
            }
            NotificacionsService::normalize($notice);
            if ($apply) {
                $local=NotificacionsService::upsert($db,$notice,$recipients);
                try {
                    $call(['action'=>'notice_ack','uuid'=>$event['uuid'],'binding'=>$event['binding'],'local_id'=>$local]);
                } catch (RuntimeException $e) {
                    // The exact audience may have changed since discovery. The
                    // upsert is idempotent and only the canonical ACK may mark
                    // delivery. Keep this row for review; process later notices.
                    if ($e->getCode()!==409) throw $e;
                    ++$review;continue;
                }
            }
            ++$processed;
        }
        $after=$cursor;
    } while ($cursor!==null);
    echo json_encode(['apply'=>$apply,'eligible'=>$processed,'received'=>$received,
        'deferred_no_recipients'=>$deferred,'review_required'=>$review],JSON_THROW_ON_ERROR)."\n";
    if ($review>0) exit(1);
} catch (Throwable) {
    fwrite(STDERR,"FAC044_SYNC_REVIEW_REQUIRED\n");
    exit(1);
}
