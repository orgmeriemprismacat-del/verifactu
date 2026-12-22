<?php
declare(strict_types=1);
require_once __DIR__.'/LegacyInvoiceReadContext.php';
require_once __DIR__.'/ClaimLegacyMutationGuard.php';
require_once __DIR__.'/EnrollmentCancellationRuntime.php';
require_once __DIR__.'/FinalDebtClaimReview.php';
require_once __DIR__.'/FinalDebtClaimMailPreview.php';
require_once __DIR__.'/SifAuthenticatedActor.php';
require_once __DIR__.'/SifInternalApiClient.php';

final class FinalDebtClaimEndpoint
{
    public const PAGE='/facturacio/reclamacio-final/';

    public static function assertRuntime(): void
    {
        if(getenv('SIF_ENV')!=='development'||getenv('SIF_CLAIM_PAYMENT_UI_ENABLED')!=='1') throw new RuntimeException('Disponible només en DEV',503);
    }

    private static function recipientMatches(FinalDebtClaimReader $reader,array $row,array $proof): bool
    {
        if(($proof['payer_type']??null)==='INDIVIDUAL') return $row['TIPUS_INSC']==='I'&&$row['ENTITAT']===null;
        if(($proof['payer_type']??null)==='PACK') return $row['TIPUS_INSC']==='P'&&$row['ENTITAT']===null;
        $type=$proof['payer_type']??null;
        if(!is_string($proof['recipient_hash']??null)
            ||($type==='GROUP'?($row['TIPUS_INSC']!=='G'||$row['ENTITAT']!==null):($type!=='ENTITY'||$row['TIPUS_INSC']!=='I'||$row['ENTITAT']===null))) return false;
        $responsible=$reader->responsible($row);
        $email=strtolower(trim((string)($responsible['contact']['CORREU']??'')));
        return ($responsible['status']??null)==='LEGACY_CONTACT_ONLY'&&filter_var($email,FILTER_VALIDATE_EMAIL)!==false
            &&hash_equals($proof['recipient_hash'],hash('sha256',$email));
    }

    public static function run(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        $user=$intranet=null;
        try {
            self::assertRuntime();
            [$user,$intranet]=LegacyInvoiceReadContext::open(self::PAGE);
            $method=$_SERVER['REQUEST_METHOD']??'';
            if($method==='GET') {
                // Read-only, no client-supplied SQL or actor.
                if(array_diff(array_keys($_GET),['search','type','sort','direction','page','scope'])!==[]) throw new RuntimeException('Filtres no vàlids',422);
                $reader=new FinalDebtClaimReader(EnrollmentCancellationRuntime::webForCancellation());
                $result=$reader->list($_GET);
            } elseif($method==='POST') {
                ClaimLegacyMutationGuard::assertAllowed($user,$intranet,'FINAL');
                // No legacy mutation fallback, even if an old browser posts idInsc.
                $action=$_POST['action']??null;
                $keys=match($action){
                    'review'=>['action','id_insc','fingerprint'],
                    'execute','prepare_cancellation'=>['action','id_insc','fingerprint','ticket'],
                    'check_delivery','reconcile_delivery'=>['action','id_insc','fingerprint','uuid_notification'],
                    default=>[],
                };
                if($keys===[]||count($keys)!==count($_POST)||array_diff($keys,array_keys($_POST))!==[]
                    || (in_array('ticket',$keys,true)&&(!is_string($_POST['ticket'])||preg_match('/^[a-f0-9]{64}$/D',$_POST['ticket'])!==1))
                    || (in_array('uuid_notification',$keys,true)&&(!is_string($_POST['uuid_notification'])
                        ||preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D',$_POST['uuid_notification'])!==1))
                    ||!is_string($_POST['fingerprint']??null)
                    ||preg_match('/^[a-f0-9]{64}$/D',$_POST['fingerprint'])!==1) throw new RuntimeException('Acció no autoritzada',422);
                $id=ClaimLegacyMutationGuard::positiveInscriptionId($_POST['id_insc']??null);
                [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
                $web=EnrollmentCancellationRuntime::webForCancellation();
                $reader=new FinalDebtClaimReader($web);
                $row=$reader->source($id);
                // Browser may not use this route to enumerate unrelated records.
                $p=FinalDebtClaimReader::project($row);
                if(!FinalDebtClaimReader::reviewable($row)) throw new RuntimeException('La inscripció ja no pertany al llistat. Actualitza i concilia.',409);
                if(!hash_equals($p['fingerprint'],$_POST['fingerprint'])) throw new RuntimeException('La inscripció ha canviat. Actualitza el llistat.',409);
                $client=null;
                $getClient=static function()use(&$client): SifInternalApiClient { return $client??=new SifInternalApiClient(); };
                if(in_array($action,['check_delivery','reconcile_delivery'],true)){
                    // Never accept a delivery UUID merely because it has the
                    // right shape; prove it belongs to this inscription now.
                    $history=$getClient()->viewFinalDebtClaimHistory($actor,$roles,$id);
                    if(($history['_http_status']??null)!==200||($history['ok']??null)!==true
                        ||($history['source_id']??null)!==(string)$id||!is_array($history['history']??null))
                        throw new RuntimeException('Històric FINAL no verificable',409);
                    $allowed=array_values(array_filter(FinalDebtClaimReview::deliveryActions($history['history']),
                        static fn(array $a):bool=>$a['action']===$action&&hash_equals($a['uuid_notification'],$_POST['uuid_notification'])));
                    if(count($allowed)!==1||!hash_equals($p['fingerprint'],FinalDebtClaimReader::project($reader->source($id))['fingerprint']))
                        throw new RuntimeException('El registre de comunicació ha canviat',409);
                    // The client has exactly two non-SMTP modes. No accepted
                    // flag, provider receipt, actor, address or URL is posted.
                    $reply=$getClient()->inspectFinalDebtClaimDelivery($actor,$roles,$id,$_POST['uuid_notification'],$action==='reconcile_delivery');
                    if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true
                        ||($reply['uuid_notification']??null)!==$_POST['uuid_notification']
                        ||($reply['destination']??null)!==$allowed[0]['destination']
                        ||!in_array($reply['status']??null,$action==='check_delivery'?['READY_DRY_RUN','PENDING','SENDING','SENT','FAILED','CANCELLED']:['APPLIED','COMMUNICATION_PENDING'],true))
                        throw new RuntimeException('Resultat de comunicació no verificable',409);
                    $result=['id'=>(string)$id,'status'=>$reply['status'],'uuid_notification'=>$_POST['uuid_notification'],
                        'destination'=>$reply['destination'],'mutation_attempted'=>$action==='reconcile_delivery'];
                } elseif($action==='prepare_cancellation') {
                    // Same two URL permissions as the ordinary UC006 modal.
                    LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/mostrar-alumne/');
                    LegacyInvoiceMutationAuthorization::assertCanEdit($user,$intranet,'/alumnes/mostrar-alumne/');
                    if($p['legacy_plan']['target']!=='X'||$p['state']!=='1'||($p['pending']??0)<=0||FinalDebtClaimReader::hasFinalMarker($row)||$p['type']!=='I'||$row['ENTITAT']!==null
                        ||(int)$row['MEMBERS']!==1||$p['paid']===null)
                        throw new RuntimeException('Cal revisar aquesta baixa pel circuit específic',409);
                    $gate=$getClient()->finalDebtClaimCommand($actor,$roles,$id,'preview_final_cancellation');
                    if(($gate['_http_status']??null)!==200||($gate['ok']??null)!==true
                        ||($gate['status']??null)!=='UC006_REQUIRED'||($gate['source_id']??null)!==(string)$id
                        ||!is_string($gate['ticket']??null)||!hash_equals($gate['ticket'],$_POST['ticket'])
                        ||!hash_equals($p['fingerprint'],FinalDebtClaimReader::project($reader->source($id))['fingerprint']))
                        throw new RuntimeException('La preparació FINAL ha canviat',409);
                    require_once __DIR__.'/IntranetCancellationCommand.php';
                    // No automatic reservation or reimbursement. The partial
                    // amount stays under the existing UC006 finance decision.
                    $draft=IntranetCancellationCommand::run($user,$id,(string)$row['DNI'],'prepare',[
                        'expectedPaid'=>$p['paid'],'reason'=>'Baixa no aprovat i no pagat',
                        'notes'=>'Reclamació final de pagament (UC012).','choice'=>$p['paid']===0?'NO_PAYMENT':'REVIEW',
                        'partial'=>'','skip'=>false],$gate['ticket']);
                    if(($draft['ok']??null)!==true||!in_array($draft['phase']??null,['READY','REVIEW'],true))
                        throw new RuntimeException('La preparació UC006 requereix revisió',409);
                    $result=['id'=>(string)$id,'status'=>'UC006_PREPARED','phase'=>$draft['phase'],
                        'mutation_attempted'=>true,'cancellation_review_url'=>'/alumnes/mostrar-alumne/'];
                } elseif($action==='execute') {
                    // The client ticket is only a comparison key. SIF reads
                    // the source, locks the fiscal obligation and journals
                    // before applying M. No legacy fallback on uncertainty.
                    $ticket=$_POST['ticket'];
                    $pre=$getClient()->finalDebtClaimCommand($actor,$roles,$id,'preview_final');
                    if(($pre['_http_status']??null)!==200||($pre['ok']??null)!==true
                        ||($pre['source_id']??null)!==(string)$id||($pre['ticket']??null)!==$ticket
                        ||!self::recipientMatches($reader,$row,$pre))
                        throw new RuntimeException('FINAL recipient no longer verified',409);
                    $reply=$getClient()->finalDebtClaimCommand($actor,$roles,$id,'execute_final',$ticket);
                    if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true
                        ||($reply['source_id']??null)!==(string)$id||($reply['status']??null)!=='ACADEMIC_WEB_APPLIED'
                        ||($reply['ticket']??null)!==$ticket||($reply['payer_type']??null)!==$pre['payer_type']
                        ||($reply['recipient_hash']??null)!==$pre['recipient_hash']||!is_string($reply['uuid_event']??null)
                        ||preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$reply['uuid_event'])!==1)
                        throw new RuntimeException('FINAL execution requires reconciliation',409);
                    // Lock the academic identity while using the existing
                    // two-campus idempotent withdrawal primitive.
                    $web->beginTransaction();
                    try {
                        $q=$web->prepare('SELECT ID,IDPAG,TIPUS_INSC,ENTITAT,`ANY`,MES,CURS,Grup,usuari,QUI_BAIXA,OBSERVACIONS,`INSC CURS` AS state FROM inscripcions WHERE ID=? FOR UPDATE');
                        $q->execute([$id]); $fresh=$q->fetchAll(PDO::FETCH_ASSOC);
                        if(count($fresh)!==1||$fresh[0]['state']!=='M'||$fresh[0]['QUI_BAIXA']!==$actor
                            ||substr_count((string)$fresh[0]['OBSERVACIONS'],'[SIF_UC012_FINAL:'.$reply['uuid_event'].']')!==1)
                            throw new RuntimeException('FINAL academic identity changed',409);
                        $f=$fresh[0];
                        if(!is_string($reply['academic_identity']??null)||!hash_equals($reply['academic_identity'],
                            hash('sha256',json_encode([$f['ANY'],$f['CURS'],$f['MES'],$f['Grup'],$f['usuari']],JSON_THROW_ON_ERROR))))
                            throw new RuntimeException('FINAL campus identity changed',409);
                        if($f['TIPUS_INSC']!==$row['TIPUS_INSC']||($f['ENTITAT']!==null)!==($pre['payer_type']==='ENTITY')||($f['TIPUS_INSC']==='G')!==($pre['payer_type']==='GROUP')||($f['TIPUS_INSC']==='P')!==($pre['payer_type']==='PACK'))
                            throw new RuntimeException('FINAL payer scope changed',409);
                        $moodle=in_array($pre['payer_type'],['ENTITY','GROUP'],true)?['applicable'=>false]:EnrollmentCancellationRuntime::finalCampusWithdrawal($web,
                            (string)$f['ANY'].$f['CURS'].$f['MES'].$f['Grup'],(string)$f['usuari']);
                        $web->commit();
                    } finally { if($web->inTransaction()) $web->rollBack(); }
                    $queue=$getClient()->finalDebtClaimCommand($actor,$roles,$id,'queue_final',$ticket,$moodle);
                    if(($queue['_http_status']??null)!==200||($queue['ok']??null)!==true
                        ||($queue['source_id']??null)!==(string)$id||($queue['uuid_event']??null)!==$reply['uuid_event']
                        ||!in_array($queue['status']??null,['COMMUNICATION_PENDING','APPLIED'],true))
                        throw new RuntimeException('FINAL committed; reconcile communication',409);
                    $result=['id'=>(string)$id,'status'=>$queue['status'],'uuid_event'=>$reply['uuid_event'],
                        'notification_status'=>$queue['notification_status']??null,'mutation_attempted'=>true];
                } else {
                $result=FinalDebtClaimReview::inspect($row,$_POST['fingerprint'],
                    static fn(int $id)=>$getClient()->viewFinalDebtClaimHistory($actor,$roles,$id),
                    static fn(int $id)=>$getClient()->viewStudentEconomics($actor,$roles,$id));
                // A concurrent WEB change is not a valid preview, even if the SIF read succeeded.
                if(!hash_equals($p['fingerprint'],FinalDebtClaimReader::project($reader->source($id))['fingerprint'])) throw new RuntimeException('La inscripció ha canviat durant la consulta.',409);
                try { $result['responsible']=$reader->responsible($row); }
                catch(Throwable $ignored) { $result['responsible']=['status'=>'UNAVAILABLE']; }
                try { $result['mail_preview']=FinalDebtClaimMailPreview::render($p,$result['responsible']); }
                catch(Throwable $ignored) { $result['mail_preview']=[]; }
                $result['final_ticket']=null;
                if($p['legacy_plan']['target']==='M'&&($p['pending']??0)>0&&(($p['type']==='I'&&(int)$row['MEMBERS']===1)||in_array($p['type'],['G','P'],true))) {
                    try {
                        $preview=$getClient()->finalDebtClaimCommand($actor,$roles,$id,'preview_final');
                        if(($preview['_http_status']??null)===200&&($preview['ok']??null)===true
                            &&($preview['source_id']??null)===(string)$id&&in_array($preview['status']??null,['READY','RESUME'],true)
                            &&($preview['target']??null)==='M'&&self::recipientMatches($reader,$row,$preview)&&is_string($preview['ticket']??null)
                            &&preg_match('/^[a-f0-9]{64}$/D',$preview['ticket'])===1
                            &&hash_equals($p['fingerprint'],FinalDebtClaimReader::project($reader->source($id))['fingerprint'])) {
                            $result['can_execute']=true;
                            $result['final_ticket']=$preview['ticket'];
                            $result['final_action']=$preview['status'];
                            if($preview['status']==='RESUME') $result['reasons']=array_values(array_diff($result['reasons'],['FINAL_JOURNAL_EXISTS']));
                            $result['status']=$preview['status'];
                            $result['reasons']=array_values(array_diff($result['reasons'],['DEBT_RECONCILIATION_REQUIRED','EXTENSION_UNVERIFIED','PARTIAL_PAYMENT','PAYER_ATTRIBUTION','FINAL_DELIVERY_ACADEMIC_CUTOVER_PENDING']));
                        }
                    } catch(Throwable $ignored) {}
                }
                // No automatic UC006 command; that workflow requires its own access and
                // economic/fiscal decision. Offer navigation only for an individual X plan.
                $result['cancellation_review_url']=null;
                if($p['legacy_plan']['target']==='X'&&$p['state']==='1'&&($p['pending']??0)>0&&!FinalDebtClaimReader::hasFinalMarker($row)&&$p['type']==='I'&&$row['ENTITAT']===null&&(int)$row['MEMBERS']===1) {
                    try {
                        LegacyInvoiceReadAuthorization::assertCanView($user,'/alumnes/mostrar-alumne/');
                        LegacyInvoiceMutationAuthorization::assertCanEdit($user,$intranet,'/alumnes/mostrar-alumne/');
                        $result['cancellation_review_url']='/alumnes/mostrar-alumne/';
                        if(EnrollmentCancellationRuntime::transitionalEnabled()) {
                            $gate=$getClient()->finalDebtClaimCommand($actor,$roles,$id,'preview_final_cancellation');
                            if(($gate['_http_status']??null)===200&&($gate['ok']??null)===true
                                &&($gate['status']??null)==='UC006_REQUIRED'&&($gate['source_id']??null)===(string)$id
                                &&is_string($gate['ticket']??null)&&preg_match('/^[a-f0-9]{64}$/D',$gate['ticket'])===1
                                &&hash_equals($p['fingerprint'],FinalDebtClaimReader::project($reader->source($id))['fingerprint']))
                                $result['cancellation_ticket']=$gate['ticket'];
                        }
                    } catch(Throwable $ignored) {}
                }
                }
            } else { header('Allow: GET, POST'); throw new RuntimeException('Mètode no permès',405); }
            echo json_encode(['ok'=>true]+$result,JSON_THROW_ON_ERROR|JSON_INVALID_UTF8_SUBSTITUTE);
        } catch(Throwable $error) {
            $status=(int)$error->getCode(); if(!in_array($status,[401,403,405,409,422,503],true)) $status=503;
            http_response_code($status);
            // No SQL, credentials, recipient, internal API or exception text in JSON.
            error_log('INTRA_FAC027_FAILURE class='.get_class($error).' status='.$status);
            echo json_encode(['ok'=>false,'status'=>$status===409?'REVIEW_REQUIRED':'UNAVAILABLE','message'=>match($status){
                401,403=>'Sessió o permís no vàlid.',409=>'Les dades han canviat, o hi ha una operació pendent de conciliar. Revisa Candidats i Històric abans de repetir.',422=>'Petició no vàlida.',default=>'No es pot confirmar l’operació. Revisa l’històric abans de repetir.'}]);
        } finally { LegacyInvoiceReadContext::persist($user,$intranet); }
    }
}
