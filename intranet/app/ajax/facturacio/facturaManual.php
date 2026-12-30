<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

$root=dirname(__DIR__,3);
$db=null;
$dispatchStarted=false;
$externalPayReference=null;
$linkedFiscalPayReference=null;
$closurePayReference=null;
$previewPayReference=null;
$previewBankConflict=false;
$stage='AJAX_DEPENDENCIES';
try {
    $diagnostic=$root.'/app/ManualInvoicePageDiagnostic.php';
    if(!is_file($diagnostic)||!is_readable($diagnostic)||is_link($diagnostic)) {
        throw new RuntimeException('Diagnòstic de factura manual no disponible',503);
    }
    require_once $diagnostic;
    ManualInvoicePageDiagnostic::assertDependencies($root,$stage,ManualInvoicePageDiagnostic::AJAX_FILES);
    $stage='AJAX_DEPENDENCIES';
    require_once $root.'/app/ManualInvoiceWorkspaceAccess.php';
    require_once $root.'/app/IntranetMutationCsrf.php';
    require_once $root.'/app/ManualInvoiceEntityReadModel.php';
    require_once $root.'/app/ManualInvoiceDraftPreview.php';
    require_once $root.'/app/ManualInvoiceIssueSessionJournal.php';
    require_once $root.'/app/ManualInvoiceEntitySessionJournal.php';
    $stage='REQUEST';
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {
        header('Allow: POST');
        throw new RuntimeException('Només POST és admès',405);
    }
    $identity=ManualInvoiceWorkspaceAccess::open(true,$stage);
    $stage='CSRF';
    ManualInvoiceWorkspaceAccess::assertSameOrigin($_SERVER);
    IntranetMutationCsrf::assertValid(ManualInvoiceWorkspaceAccess::CSRF_SCOPE,$_SERVER);
    $raw=file_get_contents('php://input',false,null,0,65537);
    if (!is_string($raw) || strlen($raw)>65536) {
        throw new InvalidArgumentException('Petició massa gran',413);
    }
    if (strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]))
        !=='application/json') {
        throw new InvalidArgumentException('Cal enviar JSON',415);
    }
    try { $input=json_decode($raw,true,64,JSON_THROW_ON_ERROR); }
    catch(JsonException $e){throw new InvalidArgumentException('JSON invàlid',400,$e);}
    if(!is_array($input) || array_is_list($input)) {
        throw new InvalidArgumentException('La petició ha de ser un objecte JSON',400);
    }
    $action=$input['action']??null;
    $stage=match($action){
        'SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS','SEARCH_TPV_HANDOFF','SELECT_ENROLLMENT_SCOPE'=>'AJAX_SEARCH_WEB',
        'LINKED_COLLECTION_RECENT','UC023_WORKSPACE_RECENT','UC004_WORKSPACE_RECENT','SHARED_WORKSPACE_FISCAL_RECENT','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT','HISTORICAL_FISCAL_RECENT','SPECIALIST_WORKSPACE_RECENT'=>'AJAX_SIF_HISTORY',
        'PREVIEW'=>'AJAX_DRAFT_PREVIEW','PREVIEW_SIF'=>'AJAX_SIF_PREVIEW','SEARCH_RECTIFICATION_ORIGINALS'=>'AJAX_RECTIFICATION_SEARCH','CHECK_BANK_REFERENCE','LOOKUP_RECEIPT'=>'AJAX_RECEIPT_LOOKUP',
        'INDEPENDENT_TRANSFER_PREVIEW','INDEPENDENT_TRANSFER_CONFIRM','INDEPENDENT_TRANSFER_RECOVER'=>'AJAX_INDEPENDENT_TRANSFER',
        'CLOSE_ISSUE'=>'AJAX_SIF_ISSUE_CLOSURE',default=>'AJAX_OPERATION'
    };
    if(getenv('SIF_ENV')!=='development') {
        if(in_array($action,['TPV_ISSUE_RETRY','TPV_COLLECTION_START','TPV_COLLECTION_STATUS','TPV_COLLECTION_LOOKUP','INDEPENDENT_TRANSFER_PREVIEW','INDEPENDENT_TRANSFER_CONFIRM','INDEPENDENT_TRANSFER_RECOVER','ISSUE','CURRENT_ISSUE','ISSUE_STATUS','CLOSE_ISSUE','SEND_OPTIONAL','PREVIEW_SIF','LOOKUP_RECEIPT','CHECK_BANK_REFERENCE','CREATE_ENTITY','UPDATE_ENTITY','ADD_ENTITY_CONTACT','CURRENT_ENTITY','PREVIEW'],true)) throw new RuntimeException('Només terminal vinculat',503);
        $scope=match($action){'EXECUTE_UC004_WORKSPACE'=>'UC004','EXECUTE_SHARED_WORKSPACE_FISCAL'=>'SHARED_FISCAL','EXECUTE_HISTORICAL_RECEIPT_ASSIGNMENT'=>'HISTORICAL_RECEIPT','EXECUTE_HISTORICAL_FISCAL'=>'HISTORICAL_FISCAL','TPV_WORKSPACE_ENQUEUE'=>'TPV','LINKED_INVOICE_MAIL_QUEUE'=>'MAIL','UC023_WORKSPACE_POSTCOMMIT_RECOVERY','SHARED_WORKSPACE_RECOVER_PROJECTION'=>'RECOVERY','RECTIFICATION_WORKSPACE_CONFIRM','RECTIFICATION_WORKSPACE_RECIPIENT','RECTIFICATION_WORKSPACE_GROUPED','RECTIFICATION_WORKSPACE_APPROVE'=>'RECTIFICATION',default=>null};
        if($scope!==null)ManualLinkedRuntime::assertWrite($scope);
    }
    // Read-only DEV viewer. Independent of issuance state/UC001 cutover.
    // No browser input can change the SIF transport or the authorized route.
    if(in_array($action,['VIEW_ISSUED_INVOICE','SEARCH_ISSUED_INVOICES','DOWNLOAD_ISSUED_PDF'],true)){
        $stage='AJAX_MANUAL_INVOICE_READ';
        if(getenv('SIF_ENV')!=='development')throw new RuntimeException('Consulta manual disponible només a DEV.',503);
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];
        $uuid=$input['uuid_factura']??null;
        if($action==='SEARCH_ISSUED_INVOICES'){
            $number=$input['number']??null;
            if(array_keys($input)!==['action','number']||!is_string($number)||trim($number)===''||strlen($number)>40)
                throw new InvalidArgumentException('Indica el número de factura.',422);
            require_once $root.'/app/SifInternalApiClient.php';
            $reply=SifInternalApiClient::forManualInvoiceWorkspace()->searchInvoices($actor,$roles,['num_visible'=>trim($number)],50);
            if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true||!is_array($reply['results']??null))
                throw new RuntimeException('No es pot consultar les factures.',503);
            echo json_encode(['ok'=>true,'results'=>$reply['results']],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
        }
        if(!is_string($uuid)||!preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D',$uuid))
            throw new InvalidArgumentException('Identificador de factura no vàlid.',422);
        if($action==='VIEW_ISSUED_INVOICE'){
            if(array_keys($input)!==['action','uuid_factura'])throw new InvalidArgumentException('Petició no vàlida.',422);
            require_once $root.'/app/SifInternalApiClient.php';
            $reply=SifInternalApiClient::forManualInvoiceWorkspace()->viewInvoice($actor,$roles,$uuid);
            if(($reply['_http_status']??null)!==200||($reply['ok']??null)!==true||($reply['invoice']['uuid_factura']??null)!==$uuid)
                throw new RuntimeException('No es pot consultar la factura.',in_array($reply['_http_status']??null,[403,404],true)?$reply['_http_status']:503);
            unset($reply['_http_status']);
            echo json_encode($reply,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
        }
        $stage='AJAX_MANUAL_INVOICE_PDF';
        $id=$input['document_id']??null;
        if(array_keys($input)!==['action','uuid_factura','document_id']||!is_int($id)||$id<1||$id>2147483647)
            throw new InvalidArgumentException('Document no vàlid.',422);
        require_once $root.'/app/SifInternalDocumentClient.php';
        $pdf=(new SifInternalDocumentClient('https://pay-dev.prisma.cat/api/documents/download.php','/api/documents/download.php'))->downloadManualInvoice($actor,$roles,$id,$uuid);
        $http=(int)($pdf['status']??0);$headers=$pdf['headers']??[];$bytes=$pdf['bytes']??'';
        if($http!==200)throw new RuntimeException('El PDF no està disponible.',in_array($http,[403,404,409],true)?$http:503);
        if(strtolower(trim(explode(';',(string)($headers['content-type']??''))[0]))!=='application/pdf'
            ||($headers['x-sif-document-type']??null)!=='PDF'||(string)($headers['x-sif-document-id']??'')!==(string)$id
            ||($headers['x-sif-invoice-uuid']??null)!==$uuid||!is_string($bytes)||strlen($bytes)>20971520
            ||!str_starts_with($bytes,'%PDF-')||preg_match('/%%EOF[ \t\r\n]*\z/',$bytes)!==1)
            throw new RuntimeException('No s’ha pogut verificar el PDF fiscal.',409);
        $filename='factura-document-'.$id.'.pdf';
        if(preg_match('/filename="([A-Za-z0-9._-]+\.pdf)"/i',(string)($headers['content-disposition']??''),$matches))$filename=$matches[1];
        header('Content-Type: application/pdf');header('Content-Length: '.strlen($bytes));
        header('Content-Disposition: attachment; filename="'.$filename.'"');
        echo $bytes;return;
    }
    require_once $root.'/app/ManualWorkspaceRectificationSession.php';
    $rectActor=(string)$identity['actor_id'];
    if(in_array($action,['TPV_ISSUE_RETRY','TPV_COLLECTION_START','INDEPENDENT_TRANSFER_CONFIRM','ISSUE','EXECUTE_LINKED_COLLECTION','EXECUTE_UC004_WORKSPACE','EXECUTE_UC023_WORKSPACE','EXECUTE_SHARED_WORKSPACE_FISCAL','EXECUTE_HISTORICAL_RECEIPT_ASSIGNMENT','EXECUTE_HISTORICAL_FISCAL','TPV_WORKSPACE_ENQUEUE'],true)
        &&ManualWorkspaceRectificationSession::pending($_SESSION,$rectActor)!==null)
        throw new RuntimeException('Recupera primer la rectificativa enviada.',409);
    require_once $root.'/app/ManualWorkspaceSpecialistSession.php';
    $specialistActions=['SPECIALIST_WORKSPACE_PREVIEW','SPECIALIST_WORKSPACE_ORDER','SPECIALIST_WORKSPACE_ORDER_ENQUEUE','SPECIALIST_WORKSPACE_STATUS','SPECIALIST_WORKSPACE_RECENT','SPECIALIST_WORKSPACE_RECOVER_PROJECTION','EXECUTE_SPECIALIST_WORKSPACE'];
    $moneyActions=['TPV_ISSUE_RETRY','TPV_COLLECTION_START','INDEPENDENT_TRANSFER_CONFIRM','ISSUE','EXECUTE_LINKED_COLLECTION','EXECUTE_UC004_WORKSPACE','EXECUTE_UC023_WORKSPACE','EXECUTE_SHARED_WORKSPACE_FISCAL','EXECUTE_HISTORICAL_RECEIPT_ASSIGNMENT','EXECUTE_HISTORICAL_FISCAL','TPV_WORKSPACE_ENQUEUE','RECTIFICATION_WORKSPACE_CONFIRM'];
    if(in_array($action,$moneyActions,true)&&ManualWorkspaceSpecialistSession::pending($_SESSION,$rectActor)!==null)
        throw new RuntimeException('Recupera primer la comanda especialista enviada.',409);
    require_once $root.'/app/ManualExternalTpvWorkspaceSession.php';
    $externalActions=['EXTERNAL_TPV_WORKSPACE_CURRENT','EXTERNAL_TPV_WORKSPACE_PREVIEW','EXTERNAL_TPV_WORKSPACE_APPLY','EXTERNAL_TPV_WORKSPACE_STATUS'];
    if(ManualExternalTpvWorkspaceSession::pending($_SESSION,$rectActor)!==null
        &&(in_array($action,$moneyActions,true)||in_array($action,['EXTERNAL_TPV_RECOVERY_LAUNCH','RECTIFICATION_WORKSPACE_APPROVE','RECTIFICATION_WORKSPACE_RECIPIENT','RECTIFICATION_WORKSPACE_GROUPED','EXECUTE_SPECIALIST_WORKSPACE','SPECIALIST_WORKSPACE_ORDER_ENQUEUE','LINKED_INVOICE_MAIL_QUEUE'],true)))
        throw new RuntimeException('Recupera primer el cobrament TPV extern enviat.',409);
    if(in_array($action,$externalActions,true)){
        $stage='AJAX_EXTERNAL_TPV_WORKSPACE';
        if(getenv('SIF_ENV')!=='development')throw new RuntimeException('Revisió privada només disponible a DEV.',503);
        if($action==='EXTERNAL_TPV_WORKSPACE_CURRENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Petició no vàlida.',422);
            $response=['ok'=>true,'pending'=>ManualExternalTpvWorkspaceSession::current($_SESSION,$rectActor)];
        }else{
            require_once $root.'/app/ManualLinkedCollectionSession.php';
            require_once $root.'/app/ManualWorkspaceUc023Session.php';
            require_once $root.'/app/SifInternalApiClient.php';
            require_once $root.'/app/SifPanelLaunchToken.php';
            $step=match($action){'EXTERNAL_TPV_WORKSPACE_PREVIEW'=>'PREVIEW','EXTERNAL_TPV_WORKSPACE_APPLY'=>'APPLY',default=>'STATUS'};
            if($step==='PREVIEW'){
                if(ManualExternalTpvWorkspaceSession::pending($_SESSION,$rectActor)!==null
                    ||ManualWorkspaceRectificationSession::pending($_SESSION,$rectActor)!==null||ManualWorkspaceSpecialistSession::pending($_SESSION,$rectActor)!==null
                    ||ManualLinkedCollectionSession::pending($_SESSION,$rectActor)!==null||ManualWorkspaceUc023Session::pending($_SESSION,$rectActor)!==null
                    ||(ManualInvoiceIssueSessionJournal::current($_SESSION,$rectActor)['state']??null)==='DISPATCHED')
                    throw new RuntimeException('Recupera primer l’operació enviada.',409);
                if(array_keys($input)!==['action','context','mode','proof']||!is_array($input['context'])||!is_array($input['proof'])
                    ||!in_array($input['mode'],['FIRST','LINKED','REPORT_LINKED','REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT','REPORT_INDEPENDENT_EXISTING','ASSIGN','REVIEW','CORRECT','INVOICE'],true))throw new InvalidArgumentException('Petició no vàlida.',422);
                $c=$input['context'];$mode=$input['mode'];$proof=$input['proof'];
                $reportModes=['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT','REPORT_INDEPENDENT_EXISTING'];
                $ordinaryReport=in_array($mode,$reportModes,true);
                if($ordinaryReport){
                    require_once $root.'/app/IntranetSectionAccess.php';
                    require_once $root.'/app/IntranetTpvManualHandoff.php';
                    IntranetSectionAccess::authorize(true,'/facturacio/analitzador-tpv/');
                    if(array_keys($proof)!==['ds_order','date','amount','confirmed','choice']||!is_array($proof['choice']))
                        throw new InvalidArgumentException('Confirma les dades i la destinació del cobrament.',422);
                    $choice=$proof['choice'];unset($proof['choice']);
                    $proof=IntranetTpvManualHandoff::evidence($_SESSION,$rectActor,$proof);
                }
                if(array_keys($c)===['search_id','scope_key']&&is_string($c['search_id'])&&is_string($c['scope_key'])){
                    require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
                    $scope=ManualInvoiceEnrollmentSelection::resolve($_SESSION,$rectActor,$c['search_id'],$c['scope_key']);
                    $group=explode(':',$scope['key'],2)[0];$anchor=$scope['root_id'];
                    $kind=match($group){'P','PACK'=>'PACK','G','GRUP'=>'GRUP',default=>'CURS'};
                    // The enrollment root is deliberately not exposed in
                    // the browser's search projection. The session owns it.
                    if($mode==='FIRST'){
                        if($kind==='CURS'||($proof['kind']??null)!==$kind||($proof['idpag']??null)!==(int)explode(':',$scope['key'],2)[1])
                            throw new InvalidArgumentException('La compra seleccionada no coincideix amb el rebut.',422);
                        $proof['anchor']=$anchor;
                    }
                    if($mode==='REPORT_LINKED'){
                        if($kind!=='CURS')throw new InvalidArgumentException('Selecciona una matrícula individual per al registre simplificat.',422);
                        require_once $root.'/app/IntranetSectionAccess.php';
                        require_once $root.'/app/IntranetTpvManualHandoff.php';
                        IntranetSectionAccess::authorize(true,'/facturacio/analitzador-tpv/');
                        $proof=IntranetTpvManualHandoff::evidence($_SESSION,$rectActor,$proof)+['anchor'=>$anchor];
                    }
                    if($ordinaryReport){
                        if(!in_array($mode,['REPORT_FIRST','REPORT_INVOICE'],true)||!in_array($kind,['PACK','GRUP'],true))
                            throw new InvalidArgumentException('Selecciona el PACK o GRUP corresponent.',422);
                        $proof['selection']=['kind'=>$kind,'anchor'=>$anchor,'choice'=>$choice];
                    }
                    if($mode==='LINKED'){
                        if($kind!=='CURS')throw new InvalidArgumentException('La matrícula seleccionada no coincideix amb el rebut.',422);
                        $proof['inscription_id']=$anchor;
                    }
                    if($mode==='INVOICE'){
                        if(!in_array($kind,['PACK','GRUP'],true))throw new InvalidArgumentException('Selecciona una compra PACK o GRUP.',422);
                        $proof['selection']=['kind'=>$kind,'anchor'=>$anchor];
                    }
                    if(in_array($mode,['ASSIGN','CORRECT'],true)){
                        if($mode==='CORRECT'&&$kind!=='CURS')throw new InvalidArgumentException('Aquesta regularització només correspon a matrícules ordinàries migrades.',422);
                        $proof['anchor']=$anchor;
                    }
                }elseif(array_keys($c)===['search_id','kind','id']&&is_string($c['search_id'])&&is_int($c['id'])&&in_array($c['kind'],['USOC','REGAL'],true)){
                    ManualWorkspaceSpecialistSession::resolve($_SESSION,$rectActor,$c['search_id'],$c['kind'],$c['id']);
                    if($ordinaryReport){
                        if(!in_array($mode,['REPORT_FIRST','REPORT_INVOICE'],true))throw new InvalidArgumentException('Modalitat no vàlida.',422);
                        $proof['selection']=['kind'=>$c['kind'],'anchor'=>$c['id'],'choice'=>$choice];
                    }elseif($mode==='INVOICE')$proof['selection']=['kind'=>$c['kind'],'anchor'=>$c['id']];
                    elseif($mode!=='REVIEW'&&($mode!=='FIRST'||($proof['anchor']??null)!==$c['id']
                        ||!in_array($proof['kind']??null,$c['kind']==='REGAL'?['REGAL']:['USOC_STUDENT','USOC_ENTITY'],true)))
                        throw new InvalidArgumentException('La modalitat seleccionada no coincideix.',422);
                }elseif($mode==='REPORT_INDEPENDENT'&&array_keys($c)===['entity_id']&&is_int($c['entity_id'])&&$c['entity_id']>0){
                    $proof['selection']=['entity_id'=>$c['entity_id'],'choice'=>$choice];
                }elseif($mode==='REPORT_INDEPENDENT_EXISTING'&&$c===[]){
                    $proof['selection']=['choice'=>$choice];
                }else throw new InvalidArgumentException('Torna a seleccionar l’operació.',422);
                $confirmation=null;
            }else{
                if(array_keys($input)!==['action','token']||!is_string($input['token']))throw new InvalidArgumentException('Petició no vàlida.',422);
                $saved=ManualExternalTpvWorkspaceSession::reserve($_SESSION,$rectActor,$input['token'],$step==='APPLY');
                $mode=$saved['mode'];$proof=$saved['proof'];$confirmation=$saved['confirmation'];
            }
            $roles=(array)$identity['roles'];
            $launch=str_starts_with($mode,'REPORT_')?[]:(new SifPanelLaunchToken('https://pay-dev.prisma.cat/sif/recuperacio-pagaments/','/sif/recuperacio-pagaments/'))->create($rectActor,$roles)['fields'];
            $request=['action'=>'EXTERNAL_TPV_WORKSPACE','launch'=>$launch,'mode'=>$mode,'step'=>$step,'proof'=>$proof,'confirmation'=>$confirmation];
            if($step==='APPLY'){
                if(!session_write_close())throw new RuntimeException('No es pot reservar el cobrament.',503);
                $dispatchStarted=true;
            }
            $r=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($rectActor,$roles,$request);
            if(($r['_http_status']??null)!==200||($r['ok']??null)!==true){
                $http=(int)($r['_http_status']??0);
                $externalPayReference=is_string($r['reference']??null)&&preg_match('/^[a-f0-9]{16}$/D',$r['reference'])?$r['reference']:null;
                $message=match($http){
                    401,403=>'No tens permís per registrar aquest cobrament.',
                    409=>'El cobrament ja consta, està reservat o no coincideix amb l’operació seleccionada. Revisa la compra i el resultat original.',
                    422=>'Revisa la referència, la data, l’import i la destinació fiscal del cobrament.',
                    default=>'El SIF no ha pogut acreditar aquesta operació TPV.'
                };
                throw new RuntimeException($message,in_array($http,[401,403,409,422],true)?$http:503);
            }
            if($step==='APPLY'&&session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('Sessió no recuperable.',503);
            if($step==='PREVIEW'){
                if(in_array($mode,['REPORT_FIRST','REPORT_INVOICE','REPORT_INDEPENDENT','REPORT_INDEPENDENT_EXISTING'],true)){
                    if(!is_array($r['_report_native']??null))throw new RuntimeException('Prova del cobrament no confirmada.',503);
                    $proof['native']=$r['_report_native'];
                }
                $r['token']=ManualExternalTpvWorkspaceSession::record($_SESSION,$rectActor,$mode,$proof,$r);
            }
            else ManualExternalTpvWorkspaceSession::complete($_SESSION,$rectActor,$input['token'],$r);
            unset($r['_http_status'],$r['candidate'],$r['fingerprint'],$r['proof'],$r['_report_native']);
            $response=$r;
            $response['pending']=ManualExternalTpvWorkspaceSession::current($_SESSION,$rectActor);
        }
    }elseif($action==='EXTERNAL_TPV_RECOVERY_LAUNCH'){
        // Signed panel handoff, not a financial authorization. Existing
        // manual-workspace ACL/CSRF above and PAY private owner gate both apply.
        if(getenv('SIF_ENV')!=='development')throw new RuntimeException('Revisió privada no disponible',503);
        if(ManualWorkspaceRectificationSession::pending($_SESSION,$rectActor)!==null||ManualWorkspaceSpecialistSession::pending($_SESSION,$rectActor)!==null)
            throw new RuntimeException('Recupera primer l’operació enviada.',409);
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        if(ManualLinkedCollectionSession::pending($_SESSION,$rectActor)!==null||ManualWorkspaceUc023Session::pending($_SESSION,$rectActor)!==null
            ||(ManualInvoiceIssueSessionJournal::current($_SESSION,$rectActor)['state']??null)==='DISPATCHED')
            throw new RuntimeException('Recupera primer l’operació econòmica enviada.',409);
        $order=$input['order']??null;
        if(!is_string($order)||preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$order)!==1)
            throw new InvalidArgumentException('Indica el DS_ORDER original.',422);
        if(array_keys($input)===['action','search_id','scope_key','order']){
            require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
            $scope=ManualInvoiceEnrollmentSelection::resolve($_SESSION,$rectActor,$input['search_id'],$input['scope_key']);
            $kind=explode(':',$scope['key'],2)[0];$anchor=$scope['root_id'];
            $hintKind=match($kind){'P','PACK'=>'PACK','G','GRUP'=>'GRUP',default=>'CURS'};
            $hintPag=$hintKind==='CURS'?0:(int)explode(':',$scope['key'],2)[1];
        }elseif(array_keys($input)===['action','search_id','kind','id','order']&&in_array($input['kind'],['USOC','REGAL'],true)&&is_int($input['id'])){
            ManualWorkspaceSpecialistSession::resolve($_SESSION,$rectActor,$input['search_id'],$input['kind'],$input['id']);
            $hintKind=$input['kind'];$anchor=$input['id'];$hintPag=0;
        }else throw new InvalidArgumentException('Selecció no vàlida.',422);
        require_once $root.'/app/SifPanelLaunchToken.php';
        $launch=(new SifPanelLaunchToken('https://pay-dev.prisma.cat/sif/recuperacio-pagaments/','/sif/recuperacio-pagaments/'))->create($rectActor,(array)$identity['roles']);
        $launch['fields']+=['hint_order'=>$order,'hint_kind'=>$hintKind,'hint_anchor'=>(string)$anchor,'hint_idpag'=>(string)$hintPag];
        $response=['ok'=>true,'status'=>'EXTERNAL_TPV_RECOVERY_LAUNCH']+$launch;
    }elseif(in_array($action,$specialistActions,true)){
        if(getenv('SIF_ENV')!=='development')throw new RuntimeException('Terminal especialista no disponible',503);
        require_once $root.'/app/SifInternalApiClient.php';
        $client=SifInternalApiClient::forManualInvoiceWorkspace();$roles=(array)$identity['roles'];
        $call=static function(array $request)use($client,$rectActor,$roles):array{
            $r=$client->manualInvoiceWorkspace($rectActor,$roles,$request);
            if(($r['_http_status']??null)!==200||($r['ok']??null)!==true) {
                $http=(int)($r['_http_status']??0);
                throw new RuntimeException('El SIF no pot verificar l’operació especialista.',in_array($http,[401,403,409,422],true)?$http:503);
            }
            unset($r['_http_status']);return $r;
        };
        if($action==='SPECIALIST_WORKSPACE_RECENT'&&array_keys($input)===['action']){
            $response=$call($input);$response['pending_command']=ManualWorkspaceSpecialistSession::pending($_SESSION,$rectActor);
            foreach($response['commands']??[] as $command)ManualWorkspaceSpecialistSession::reconcile($_SESSION,$rectActor,$command);
        }elseif($action==='SPECIALIST_WORKSPACE_STATUS'&&array_keys($input)===['action','command_id']&&is_string($input['command_id'])){
            $response=$call($input);ManualWorkspaceSpecialistSession::reconcile($_SESSION,$rectActor,$response);
        }elseif($action==='SPECIALIST_WORKSPACE_RECOVER_PROJECTION'&&array_keys($input)===['action','command_id']&&is_string($input['command_id'])){
            if(getenv('INTRA_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED')!=='1')throw new RuntimeException('Recuperació especialista desactivada',503);
            $response=$call($input);ManualWorkspaceSpecialistSession::reconcile($_SESSION,$rectActor,$response);
        }elseif($action==='EXECUTE_SPECIALIST_WORKSPACE'&&array_keys($input)===['action','command_id','delivery']&&is_string($input['command_id'])){
            require_once $root.'/app/ManualLinkedCollectionSession.php';
            require_once $root.'/app/ManualWorkspaceUc023Session.php';
            if(getenv('INTRA_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED')!=='1')throw new RuntimeException('Terminal especialista desactivat',503);
            if(ManualWorkspaceRectificationSession::pending($_SESSION,$rectActor)!==null||ManualLinkedCollectionSession::pending($_SESSION,$rectActor)!==null
                ||ManualWorkspaceUc023Session::pending($_SESSION,$rectActor)!==null||(ManualInvoiceIssueSessionJournal::current($_SESSION,$rectActor)['state']??null)==='DISPATCHED')
                throw new RuntimeException('Recupera primer l’operació econòmica enviada.',409);
            $request=ManualWorkspaceSpecialistSession::reserve($_SESSION,$rectActor,$input['command_id'],$input['delivery']);
            if(!session_write_close())throw new RuntimeException('No es pot reservar la comanda especialista',503);
            $dispatchStarted=true;$response=$call($request);
            if(session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('Sessió no recuperable',503);
            ManualWorkspaceSpecialistSession::reconcile($_SESSION,$rectActor,$response);
        }else{
            $keys=$action==='SPECIALIST_WORKSPACE_PREVIEW'?['action','search_id','kind','id','operation','billing','collection']:($action==='SPECIALIST_WORKSPACE_ORDER_ENQUEUE'?['action','search_id','kind','id','order','fingerprint']:['action','search_id','kind','id','order']);
            if(!in_array($action,['SPECIALIST_WORKSPACE_PREVIEW','SPECIALIST_WORKSPACE_ORDER','SPECIALIST_WORKSPACE_ORDER_ENQUEUE'],true)||array_keys($input)!==$keys
                ||!is_string($input['search_id'])||!is_string($input['kind'])||!is_int($input['id']))
                throw new InvalidArgumentException('Petició especialista no vàlida',422);
            ManualWorkspaceSpecialistSession::resolve($_SESSION,$rectActor,$input['search_id'],$input['kind'],$input['id']);
            if($action==='SPECIALIST_WORKSPACE_ORDER_ENQUEUE'&&(getenv('INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')!=='1'
                ||ManualWorkspaceSpecialistSession::pending($_SESSION,$rectActor)!==null))
                throw new RuntimeException('Recuperació de cua especialista desactivada o pendent.',503);
            $request=$input;unset($request['search_id']);$response=$call($request);
            if($action==='SPECIALIST_WORKSPACE_ORDER'&&getenv('INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')!=='1')$response['execution_available']=false;
            if($action==='SPECIALIST_WORKSPACE_PREVIEW'){
                if(getenv('INTRA_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED')!=='1')$response['execution_available']=false;
                $response['command_id']=ManualWorkspaceSpecialistSession::preview($_SESSION,$rectActor,$request,$response);
            }
        }
        if(getenv('INTRA_MANUAL_SPECIALIST_WORKSPACE_WRITE_ENABLED')!=='1'){
            if(isset($response['postcommit_recovery_available']))$response['postcommit_recovery_available']=false;
            if(isset($response['commands']))foreach($response['commands'] as &$command){
                if(isset($command['postcommit_recovery_available']))$command['postcommit_recovery_available']=false;
            }
            unset($command);
        }
    }else if(in_array($action,['LINKED_INVOICE_MAIL_PREVIEW','LINKED_INVOICE_MAIL_QUEUE'],true)){
        require_once $root.'/app/SifInternalApiClient.php';
        $queue=$action==='LINKED_INVOICE_MAIL_QUEUE';
        if(array_keys($input)!==($queue?['action','mode','command_id','uuid_factura','destination','fingerprint']:
            ['action','mode','command_id','uuid_factura','destination']))
            throw new InvalidArgumentException('Dades de lliurament de factura no vàlides',422);
        if($queue&&getenv('INTRA_MANUAL_LINKED_INVOICE_MAIL_ENABLED')!=='1')throw new RuntimeException('Lliurament de factura desactivat',503);
        $response=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($rectActor,(array)$identity['roles'],$input);
        if(($response['_http_status']??null)!==200||($response['status']??null)!=='LINKED_INVOICE_MAIL_PREVIEW')
            throw new RuntimeException('No es pot verificar el correu de la factura original',409);
        unset($response['_http_status']);
        if(getenv('INTRA_MANUAL_LINKED_INVOICE_MAIL_ENABLED')!=='1')$response['execution_available']=false;
    }else if(in_array($action,['RECTIFICATION_WORKSPACE_OPEN','RECTIFICATION_WORKSPACE_RECIPIENT','RECTIFICATION_WORKSPACE_GROUP_MEMBERS','RECTIFICATION_WORKSPACE_GROUPED','RECTIFICATION_WORKSPACE_APPROVE',
        'RECTIFICATION_WORKSPACE_CONFIRM','RECTIFICATION_WORKSPACE_RECOVER','RECTIFICATION_WORKSPACE_STATUS'],true)){
        require_once $root.'/app/SifInternalApiClient.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        $stage='AJAX_RECTIFICATION_WORKSPACE';
        $roles=(array)$identity['roles'];$client=SifInternalApiClient::forManualInvoiceWorkspace();
        $rectificationDiagnosticMessage=null;$rectificationPayRef=null;
        $call=static function(array $request)use($client,$rectActor,$roles,&$rectificationDiagnosticMessage,&$rectificationPayRef):array{
            $r=$client->manualWorkspaceRectification($rectActor,$roles,$request);
            if(($r['_http_status']??null)!==200||($r['ok']??null)!==true){
                $http=(int)($r['_http_status']??0);
                // Closed diagnostic vocabulary. Never print raw PAY responses,
                // SQL, credentials, recipient information or exception details.
                [$reason,$message]=match($r['error']??null){
                    'ORDINARY_SCOPE_REVIEW','UC074_ORDINARY_SCOPE_REVIEW'=>['ORDINARY_SCOPE_REVIEW','Cal revisar l’abast fiscal original o una rectificativa ja emesa.'],
                    'SOURCE_RECORD_REQUIRED','UC-074 requires an immutable fiscal record for the original invoice','Original invoice has no immutable AEAT snapshot for UC-074',
                    'Original fiscal record payload is malformed'=>['SOURCE_RECORD_REQUIRED','Falta el registre fiscal original immutable o no es pot verificar.'],
                    'AEAT_STATE_DIVERGENCE','AEAT state divergence must be reconciled before fiscal correction'=>['AEAT_STATE_DIVERGENCE','Cal conciliar l’estat AEAT de la factura i del registre fiscal.'],
                    'SOURCE_STATE_REVIEW','UC-005 requires the current original fiscal record to be an ALTA','Rejected AEAT invoice requires subsanation, not UC-005 rectification',
                    'Historical NO_VERIFACTU invoice is outside UC-005 rectification'=>['SOURCE_STATE_REVIEW','L’estat del document original requereix un altre tractament fiscal.'],
                    'FISCAL_GATE','UC-074 fiscal classification is disabled','UC-005 rectification is disabled','Manual rectification terminal disabled'
                        =>['FISCAL_GATE','El circuit fiscal encara no està disponible amb la configuració vigent.'],
                    'FISCAL_UC005_PERMISSION','Rectification write role is not authorized'=>['FISCAL_UC005_PERMISSION','L’usuari no té el rol vigent de rectificació (UC005).'],
                    'FISCAL_UC074_PERMISSION','UC-074 requires resolved fiscal correction approval scope','Fiscal correction classification role is not authorized'=>['FISCAL_UC074_PERMISSION','L’usuari no té el rol vigent de classificació fiscal (UC074).'],
                    'FISCAL_PERMISSION'=>['FISCAL_PERMISSION','El SIF no ha autoritzat el rol fiscal de l’usuari.'],
                    'FISCAL_POLICY','UC-074 policy version is not configured'=>['FISCAL_POLICY','La versió de política fiscal del SIF no està configurada.'],
                    'FISCAL_UC005_ROLES_CONFIG','Rectification write roles are not configured','Rectification internal write roles are not configured'=>['FISCAL_UC005_ROLES_CONFIG','PAY no té configurats els rols vigents de rectificació (SIF_RECTIFICATION_WRITE_ROLES).'],
                    'FISCAL_UC074_ROLES_CONFIG','Fiscal correction classification write roles are not configured'=>['FISCAL_UC074_ROLES_CONFIG','PAY no té configurats els rols de classificació fiscal per a aquesta operació (UC074). Cal revisar l’entorn i la versió desplegada.'],
                    'FISCAL_ROLES_CONFIG'=>['FISCAL_ROLES_CONFIG','PAY no distingeix quin rol fiscal falta. Cal consultar la referència de PAY o revisar la versió desplegada.'],
                    'FISCAL_ENVIRONMENT','UC-074 source environment is not configured','Manual rectification workspace requires DEV','Business target unknown'=>['FISCAL_ENVIRONMENT','El circuit de rectificació no ha pogut verificar l’entorn PAY.'],
                    'PAY_DATABASE_FAILURE'=>['PAY_DATABASE_FAILURE','Error de base de dades al SIF en comprovar la rectificació.'],
                    'PAY_RUNTIME_FAILURE'=>['PAY_RUNTIME_FAILURE','Error intern del SIF en comprovar la rectificació.'],
                    default=>['PAY_REVIEW','El SIF no pot validar la rectificació. Revisa la classificació fiscal i la factura original.']
                };
                $operation=in_array($request['action']??null,['grouped_members','proposal_status','approved_rectification_context','preview',
                    'propose_grouped_correction','propose_recipient_correction','approve_proposal','confirm'],true)?$request['action']:'unknown';
                $rectificationPayRef=is_string($r['reference']??null)&&preg_match('/^[a-f0-9]{16}$/D',$r['reference'])===1?$r['reference']:null;
                $rectificationDiagnosticMessage=$message.' ('.$reason.')';
                error_log('INTRA_MANUAL_RECTIFICATION_REJECTED action='.$operation.' http='.$http.' reason='.$reason.' pay_ref='.($rectificationPayRef??'-'));
                $status=match($http){403=>403,422=>422,409,404=>409,default=>503};
                throw new RuntimeException($message.' ('.$reason.')',$status);
            }
            unset($r['_http_status']);return $r;
        };
        $pending=ManualWorkspaceRectificationSession::pending($_SESSION,$rectActor);
        $getContext=static function(string $uuid,?string $decision=null)use($call):array{
            $req=['action'=>'approved_rectification_context','uuid_factura'=>$uuid];
            if($decision!==null)$req['classification_event_uuid']=$decision;
            return $call($req);
        };
        $present=static function(string $uuid,array $context)use($client,$rectActor,$roles,$call):array{
            if(($context['state']??null)==='NONE')return ['ok'=>true,'status'=>'RECTIFICATION_NEEDS_CLASSIFICATION','uuid_factura'=>$uuid];
            if(($context['state']??null)!=='APPROVED'||!ManualWorkspaceRectificationSession::uuid($context['decision_event_uuid']??null))
                throw new RuntimeException('Classificació fiscal no verificable',409);
            if(is_array($context['execution']??null)){
                $result=ManualWorkspaceRectificationSession::committedResult($context);
                ManualWorkspaceRectificationSession::rememberResult($_SESSION,$rectActor,$uuid,$result);
                ManualWorkspaceRectificationSession::reconcile($_SESSION,$rectActor,$context);
                return $result;
            }
            $preview=$call(['action'=>'preview','uuid_factura'=>$uuid,'correction'=>$context['correction'],
                'classification_event_uuid'=>$context['decision_event_uuid']]);
            $command=ManualWorkspaceRectificationSession::prepare($_SESSION,$rectActor,$uuid,$context,$preview);
            return ['ok'=>true,'status'=>'RECTIFICATION_FISCAL_PREVIEW','uuid_factura'=>$uuid,
                'billing'=>$preview['billing'],'totals'=>$preview['totals'],'lines'=>$preview['lines'],
                'draft_pdf_available'=>$preview['draft_pdf_available']??false,'draft_pdf_base64'=>$preview['draft_pdf_base64']??null,
                'fiscal_effect'=>$preview['fiscal_effect']??null,'execution_command'=>$command,'mail_previews'=>$preview['mail_previews']??null,
                'member_effect'=>$preview['grouped_uc004_correction']??null,'specialist_line_effect'=>$preview['specialist_line_correction']??null];
        };
        if($action==='RECTIFICATION_WORKSPACE_STATUS'){
            if(array_keys($input)!==['action','command_id'])throw new InvalidArgumentException('Consulta rectificativa no vàlida',422);
            $scope=ManualWorkspaceRectificationSession::resultScope($_SESSION,$rectActor,$input['command_id']);
            // Exact original + decision + emitted invoice, never reopen a
            // proposal, reserve issuance, reconcile or reserve notification.
            $context=$getContext($scope['original'],$scope['decision']);
            $response=ManualWorkspaceRectificationSession::committedResult($context,$scope['decision'],$scope['issued']);
        }elseif($action==='RECTIFICATION_WORKSPACE_RECOVER'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Recuperació rectificativa no vàlida',422);
            if($pending===null)$response=['ok'=>true,'status'=>'NONE'];
            else{
                $context=$getContext($pending['original'],$pending['decision']);
                $response=isset($context['execution'])?$present($pending['original'],$context):
                    ['ok'=>true,'status'=>'RECTIFICATION_OUTCOME_UNCERTAIN','uuid_factura'=>$pending['original']];
            }
        }elseif($action==='RECTIFICATION_WORKSPACE_CONFIRM'){
            if(array_keys($input)!==['action','command_id','delivery']||!ManualWorkspaceRectificationSession::uuid($input['command_id'])
                ||!in_array($input['delivery']??null,['GESTIO','CONTACT'],true))
                throw new InvalidArgumentException('Comanda rectificativa no vàlida',422);
            if(ManualLinkedCollectionSession::pending($_SESSION,$rectActor)!==null
                ||ManualWorkspaceUc023Session::pending($_SESSION,$rectActor)!==null
                ||(ManualInvoiceIssueSessionJournal::current($_SESSION,$rectActor)['state']??null)==='DISPATCHED')
                throw new RuntimeException('Recupera primer l’operació econòmica enviada.',409);
            $payload=ManualWorkspaceRectificationSession::reserve($_SESSION,$rectActor,$input['command_id'],$input['delivery']);
            if(!session_write_close())throw new RuntimeException('No es pot reservar la rectificativa',503);
            $dispatchStarted=true;
            try{$call($payload);}catch(Throwable){error_log('INTRA_MANUAL_RECTIFICATION_ACK_UNCERTAIN');}
            $context=$getContext($payload['uuid_factura'],$input['command_id']);
            if(session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('Sessió no recuperable',503);
            $response=isset($context['execution'])?$present($payload['uuid_factura'],$context):
                ['ok'=>true,'status'=>'RECTIFICATION_OUTCOME_UNCERTAIN','uuid_factura'=>$payload['uuid_factura']];
        }else{
            if($pending!==null)throw new RuntimeException('Recupera primer la rectificativa original.',409);
            $allowed=match($action){
                'RECTIFICATION_WORKSPACE_OPEN','RECTIFICATION_WORKSPACE_GROUP_MEMBERS'=>['action','uuid_factura'],
                'RECTIFICATION_WORKSPACE_GROUPED'=>['action','uuid_factura','members','mode','type','facts'],
                'RECTIFICATION_WORKSPACE_RECIPIENT'=>['action','uuid_factura','billing','facts'],
                default=>['action','uuid_factura','proposal_uuid']};
            if(array_keys($input)!==$allowed)throw new InvalidArgumentException('Dades rectificatives no vàlides',422);
            $uuid=ManualWorkspaceRectificationSession::selected($_SESSION,$rectActor,$input['uuid_factura']);
            if($action==='RECTIFICATION_WORKSPACE_OPEN'){
                // Prefer the actor's precise proposal over an unrelated or
                // already executed latest approval on the same original.
                $proposal=['state'=>'NONE'];
                try{$proposal=$call(['action'=>'proposal_status','uuid_factura'=>$uuid]);}
                catch(RuntimeException $e){if($e->getCode()!==403)throw $e;}
                $state=$proposal['state']??null;
                if($state==='PROPOSED'){
                    if(isset($proposal['cancellation_binding'])&&($proposal['cancellation_binding']['original']??null)!==$uuid)
                        throw new RuntimeException('Àmbit de rectificació no verificable',409);
                    $response=ManualWorkspaceRectificationSession::proposalPreview($uuid,$proposal,true);
                }elseif($state==='APPROVED'&&ManualWorkspaceRectificationSession::uuid($proposal['decision_event_uuid']??null)){
                    $response=$present($uuid,$getContext($uuid,$proposal['decision_event_uuid']));
                }elseif(in_array($state,['STALE','EXPIRED'],true)){
                    $response=['ok'=>true,'status'=>'RECTIFICATION_NEEDS_CLASSIFICATION','uuid_factura'=>$uuid,'proposal_state'=>$state];
                }elseif($state==='NONE'){
                    $response=$present($uuid,$getContext($uuid));
                }else throw new RuntimeException('Estat de la proposta no verificable',409);
            }
            elseif($action==='RECTIFICATION_WORKSPACE_GROUP_MEMBERS'){
                $response=$call(['action'=>'grouped_members','uuid_factura'=>$uuid]);
            }elseif($action==='RECTIFICATION_WORKSPACE_GROUPED'){
                if(!is_array($input['members'])||!is_string($input['mode'])||!is_string($input['type'])||!is_string($input['facts']))
                    throw new InvalidArgumentException('Dades de rectificació agrupada no vàlides',422);
                $r=$call(['action'=>'propose_grouped_correction','uuid_factura'=>$uuid,'members'=>$input['members'],
                    'mode'=>$input['mode'],'type'=>$input['type'],'facts'=>$input['facts']]);
                $response=ManualWorkspaceRectificationSession::proposalPreview($uuid,$r);
            }elseif($action==='RECTIFICATION_WORKSPACE_RECIPIENT'){
                if(!is_array($input['billing'])||!is_string($input['facts']))throw new InvalidArgumentException('Dades fiscals no vàlides',422);
                foreach(['name','nif','address','cp','city','province','country'] as $field)
                    if(!is_string($input['billing'][$field]??null)||trim($input['billing'][$field])==='')throw new InvalidArgumentException('Completa les dades fiscals correctes',422);
                $r=$call(['action'=>'propose_recipient_correction','uuid_factura'=>$uuid,'billing'=>$input['billing'],'facts'=>$input['facts']]);
                $response=ManualWorkspaceRectificationSession::proposalPreview($uuid,$r);
            }else{
                if(getenv('INTRA_MANUAL_RECTIFICATION_WORKSPACE_WRITE_ENABLED')!=='1')throw new RuntimeException('Rectificació desactivada',503);
                $p=$call(['action'=>'proposal_status','uuid_factura'=>$uuid]);
                if(!in_array($p['state']??null,['PROPOSED','APPROVED'],true)
                    ||($p['proposal_uuid']??null)!==$input['proposal_uuid']||!ManualWorkspaceRectificationSession::uuid($input['proposal_uuid']))
                    throw new RuntimeException('La proposta de correcció ha canviat',409);
                $a=$call(['action'=>'approve_proposal','uuid_factura'=>$uuid,'proposal_uuid'=>$p['proposal_uuid'],'confirmed'=>true]);
                if(!ManualWorkspaceRectificationSession::uuid($a['decision_event_uuid']??null))throw new RuntimeException('Aprovació fiscal no verificada',409);
                $response=$present($uuid,$getContext($uuid,$a['decision_event_uuid']));
            }
        }
    } elseif(in_array($action,['EXECUTE_HISTORICAL_RECEIPT_ASSIGNMENT','HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','HISTORICAL_RECEIPT_ASSIGNMENT_RECENT'],true)){
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];$client=SifInternalApiClient::forManualInvoiceWorkspace();
        $present=static function(array $entry):array{
            // The invoice links in the proposal are UC007-filtered. Do not
            // expose unfiltered allocations from a recovered command.
            $entry['allocation_count']=count($entry['allocations']??[]);
            unset($entry['allocations'],$entry['_http_status'],$entry['uuid_payment']);
            return $entry;
        };
        if($action==='HISTORICAL_RECEIPT_ASSIGNMENT_RECENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Consulta de conciliació no vàlida',422);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||!is_array($result['commands']??null))
                throw new RuntimeException('No es poden recuperar les conciliacions',503);
            foreach($result['commands'] as $entry)ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$entry);
            $response=['ok'=>true,'commands'=>array_map($present,$result['commands']),
                'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'HISTORICAL_RECEIPT')];
        }else{
            if(array_keys($input)!==['action','command_id']||!ManualLinkedCollectionSession::uuid($input['command_id']??null))
                throw new InvalidArgumentException('Comanda de conciliació no vàlida',422);
            $id=$input['command_id'];
            if($action==='EXECUTE_HISTORICAL_RECEIPT_ASSIGNMENT'){
                if((ManualInvoiceIssueSessionJournal::current($_SESSION,$actor)['state']??null)==='DISPATCHED')
                    throw new RuntimeException('Recupera primer la factura manual enviada.',409);
                $payload=ManualWorkspaceUc023Session::reserve($_SESSION,$actor,$id,'HISTORICAL_RECEIPT');
                if(!session_write_close())throw new RuntimeException('No es pot reservar la conciliació',503);
                $dispatchStarted=true;
                try{$client->manualInvoiceWorkspace($actor,$roles,$payload);}
                catch(Throwable $error){error_log('INTRA_HISTORICAL_RECEIPT_ACK_UNCERTAIN');}
            }
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>'HISTORICAL_RECEIPT_ASSIGNMENT_STATUS','command_id'=>$id]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||($result['command_id']??null)!==$id
                ||($result['can_repeat']??null)!==false||!in_array($result['status']??null,['HISTORICAL_RECEIPT_COMMITTED','HISTORICAL_RECEIPT_OUTCOME_UNCERTAIN'],true))
                throw new RuntimeException('Resultat de conciliació no verificat. Recupera la comanda original.',503);
            if(session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('No es pot recuperar la sessió original',503);
            ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$result);
            $response=$present($result);
        }
    } elseif(in_array($action,['EXECUTE_SHARED_WORKSPACE_FISCAL','SHARED_WORKSPACE_FISCAL_STATUS','SHARED_WORKSPACE_FISCAL_RECENT'],true)){
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];$client=SifInternalApiClient::forManualInvoiceWorkspace();
        if($action==='SHARED_WORKSPACE_FISCAL_RECENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Consulta PACK/GRUP no vàlida',422);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||!is_array($result['commands']??null))
                throw new RuntimeException('No es poden recuperar les factures PACK/GRUP',503);
            foreach($result['commands'] as $entry)ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$entry);
            $response=['ok'=>true,'commands'=>$result['commands'],'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'SHARED_FISCAL')];
        }else{
            $execution=$action==='EXECUTE_SHARED_WORKSPACE_FISCAL';
            if(array_keys($input)!==($execution?['action','command_id','delivery']:['action','command_id'])
                ||!ManualLinkedCollectionSession::uuid($input['command_id']??null)
                ||($execution&&!in_array($input['delivery']??null,['GESTIO','CONTACT'],true)))
                throw new InvalidArgumentException('Comanda PACK/GRUP no vàlida',422);
            $id=$input['command_id'];
            if($execution){
                if((ManualInvoiceIssueSessionJournal::current($_SESSION,$actor)['state']??null)==='DISPATCHED')
                    throw new RuntimeException('Recupera primer la factura manual enviada.',409);
                $payload=ManualWorkspaceUc023Session::reserve($_SESSION,$actor,$id,'SHARED_FISCAL',$input['delivery']);
                if(!session_write_close())throw new RuntimeException('No es pot reservar la factura PACK/GRUP',503);
                $dispatchStarted=true;
                try{$client->manualInvoiceWorkspace($actor,$roles,$payload);}
                catch(Throwable $error){error_log('INTRA_SHARED_FISCAL_ACK_UNCERTAIN');}
            }
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>'SHARED_WORKSPACE_FISCAL_STATUS','command_id'=>$id]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||($result['command_id']??null)!==$id
                ||($result['can_repeat']??null)!==false||!in_array($result['status']??null,['SHARED_FISCAL_COMMITTED','SHARED_FISCAL_OUTCOME_UNCERTAIN'],true))
                throw new RuntimeException('Resultat PACK/GRUP no verificat. Recupera la comanda original.',503);
            if(session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('No es pot recuperar la sessió original',503);
            ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$result);
            unset($result['_http_status']);$response=$result;
        }
    } elseif(in_array($action,['EXECUTE_HISTORICAL_FISCAL','HISTORICAL_FISCAL_STATUS','HISTORICAL_FISCAL_RECENT'],true)){
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];$client=SifInternalApiClient::forManualInvoiceWorkspace();
        if($action==='HISTORICAL_FISCAL_RECENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Consulta històrica no vàlida',422);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||!is_array($result['commands']??null))
                throw new RuntimeException('No es poden recuperar les factures històrica',503);
            foreach($result['commands'] as $entry)ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$entry);
            $response=['ok'=>true,'commands'=>$result['commands'],'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'HISTORICAL_FISCAL')];
        }else{
            $execution=$action==='EXECUTE_HISTORICAL_FISCAL';
            if(array_keys($input)!==($execution?['action','command_id','delivery']:['action','command_id'])
                ||!ManualLinkedCollectionSession::uuid($input['command_id']??null)
                ||($execution&&!in_array($input['delivery']??null,['GESTIO','CONTACT'],true)))
                throw new InvalidArgumentException('Comanda històrica no vàlida',422);
            $id=$input['command_id'];
            if($execution){
                if((ManualInvoiceIssueSessionJournal::current($_SESSION,$actor)['state']??null)==='DISPATCHED')
                    throw new RuntimeException('Recupera primer la factura manual enviada.',409);
                $payload=ManualWorkspaceUc023Session::reserve($_SESSION,$actor,$id,'HISTORICAL_FISCAL',$input['delivery']);
                if(!session_write_close())throw new RuntimeException('No es pot reservar la factura històrica',503);
                $dispatchStarted=true;
                try{$client->manualInvoiceWorkspace($actor,$roles,$payload);}
                catch(Throwable $error){error_log('INTRA_HISTORICAL_FISCAL_ACK_UNCERTAIN');}
            }
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>'HISTORICAL_FISCAL_STATUS','command_id'=>$id]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||($result['command_id']??null)!==$id
                ||($result['can_repeat']??null)!==false||!in_array($result['status']??null,['HISTORICAL_FISCAL_COMMITTED','HISTORICAL_FISCAL_OUTCOME_UNCERTAIN'],true))
                throw new RuntimeException('Resultat històrica no verificat. Recupera la comanda original.',503);
            if(session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('No es pot recuperar la sessió original',503);
            ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$result);
            unset($result['_http_status']);$response=$result;
        }
    } elseif(in_array($action,['EXECUTE_UC004_WORKSPACE','UC004_WORKSPACE_STATUS','UC004_WORKSPACE_RECENT'],true)){
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];$client=SifInternalApiClient::forManualInvoiceWorkspace();
        if($action==='UC004_WORKSPACE_RECENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Consulta UC004 no vàlida',422);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||!is_array($result['commands']??null))
                throw new RuntimeException('No es poden recuperar les factures pendents de cobrament',503);
            foreach($result['commands'] as $entry)ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$entry);
            $response=['ok'=>true,'commands'=>$result['commands'],'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'UC004')];
        }else{
            $execution=$action==='EXECUTE_UC004_WORKSPACE';
            if(array_keys($input)!==($execution?['action','command_id','delivery']:['action','command_id'])
                ||!ManualLinkedCollectionSession::uuid($input['command_id']??null)
                ||($execution&&!in_array($input['delivery']??null,['GESTIO','CONTACT'],true)))
                throw new InvalidArgumentException('Comanda UC004 no vàlida',422);
            $id=$input['command_id'];
            if($action==='EXECUTE_UC004_WORKSPACE'){
                $payload=ManualWorkspaceUc023Session::reserve($_SESSION,$actor,$id,'UC004',$input['delivery']);
                if(!session_write_close())throw new RuntimeException('No es pot reservar la factura',503);
                $dispatchStarted=true;
                try{$client->settleWorkspaceUc004($actor,$roles,$payload);}
                catch(Throwable $error){error_log('INTRA_UC004_ACK_UNCERTAIN');}
            }
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>'UC004_WORKSPACE_STATUS','command_id'=>$id]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true
                ||($result['command_id']??null)!==$id||($result['can_repeat']??null)!==false
                ||!in_array($result['status']??null,['UC004_COMMITTED','UC004_OUTCOME_UNCERTAIN'],true))
                throw new RuntimeException('Resultat UC004 no verificat. Recupera la comanda original.',503);
            if(session_status()===PHP_SESSION_NONE&&!session_start())throw new RuntimeException('No es pot recuperar la sessió original',503);
            ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$result);
            unset($result['_http_status']);$response=$result;
        }
    } elseif(in_array($action,['EXECUTE_UC023_WORKSPACE','UC023_WORKSPACE_STATUS','UC023_WORKSPACE_RECENT','UC023_WORKSPACE_POSTCOMMIT_RECOVERY'],true)){
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];$client=SifInternalApiClient::forManualInvoiceWorkspace();
        if($action==='UC023_WORKSPACE_RECENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Consulta UC023 no vàlida',422);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||!is_array($result['commands']??null))
                throw new RuntimeException('No es poden recuperar les factures vinculades UC023',503);
            foreach($result['commands'] as &$entry){
                if((getenv('SIF_ENV')==='development'?getenv('INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED')!=='1':!ManualLinkedRuntime::writeEnabled('RECOVERY')))$entry['postcommit_recovery_available']=false;
                ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$entry);
            }
            unset($entry);
            $response=['ok'=>true,'commands'=>$result['commands'],'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'UC023')];
        }else{
            $execution=$action==='EXECUTE_UC023_WORKSPACE';
            if(array_keys($input)!==($execution?['action','command_id','delivery']:['action','command_id'])
                ||!ManualLinkedCollectionSession::uuid($input['command_id']??null)
                ||($execution&&!in_array($input['delivery']??null,['GESTIO','CONTACT'],true)))
                throw new InvalidArgumentException('Comanda UC023 no vàlida',422);
            $id=$input['command_id'];$ack=null;
            if($action==='EXECUTE_UC023_WORKSPACE'){
                try{$payload=ManualWorkspaceUc023Session::reserve($_SESSION,$actor,$id,'UC023',$input['delivery']);}
                catch(ManualWorkspaceUc023AdmissionBlocked $blocked){
                    error_log('INTRA_UC023_ADMISSION_BLOCKED codes='.implode(',',$blocked->blockers));
                    // Exact PREPARED command verified by reserve(); no dispatch was begun.
                    echo json_encode(['ok'=>true,'status'=>'UC023_NOT_DISPATCHED','command_id'=>$id,
                        'dispatch_started'=>false,'creates_invoice'=>false,'creates_payment'=>false,
                        'execution_blockers'=>$blocked->blockers],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);return;
                }
                if(!session_write_close())throw new RuntimeException('No es pot reservar la factura',503);
                $dispatchStarted=true;
                try{$ack=$client->settleWorkspaceUc023($actor,$roles,$payload);}
                catch(Throwable $error){error_log('INTRA_UC023_ACK_UNCERTAIN');}
            }
            $postcommit=$action==='UC023_WORKSPACE_POSTCOMMIT_RECOVERY';
            if($postcommit&&(getenv('SIF_ENV')==='development'?getenv('INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED')!=='1':!ManualLinkedRuntime::writeEnabled('RECOVERY')))
                throw new RuntimeException('Recuperació posterior a l’emissió desactivada.',503);
            if($postcommit&&!session_write_close())throw new RuntimeException('No es pot iniciar la recuperació.',503);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$postcommit?'UC023_WORKSPACE_POSTCOMMIT_RECOVERY':'UC023_WORKSPACE_STATUS','command_id'=>$id]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true
                ||($result['command_id']??null)!==$id||($result['can_repeat']??null)!==false
                ||!in_array($result['status']??null,['UC023_COMMITTED','UC023_OUTCOME_UNCERTAIN'],true))
                throw new RuntimeException('Resultat de factura no verificat. Recupera la comanda original.',503);
            if(session_status()===PHP_SESSION_NONE&&!session_start())
                throw new RuntimeException('No es pot recuperar la sessió original',503);
            ManualWorkspaceUc023Session::reconcile($_SESSION,$actor,$result);
            unset($result['_http_status']);
            if((getenv('SIF_ENV')==='development'?getenv('INTRA_MANUAL_UC023_POSTCOMMIT_RECOVERY_DEV_ENABLED')!=='1':!ManualLinkedRuntime::writeEnabled('RECOVERY')))$result['postcommit_recovery_available']=false;
            if(($result['status']??null)==='UC023_COMMITTED'&&($ack['status']??null)==='UC023_COMMITTED'
                &&($ack['uuid_factura']??null)===$result['uuid_factura']&&($ack['uuid_payment']??null)===$result['uuid_payment']){
                foreach(['web_projection_status','web_summary_status','notification_status','notification_queued'] as $key)
                    $result[$key]=$ack[$key]??null;
            }
            $response=$result;
        }
    } elseif(in_array($action,['EXECUTE_LINKED_COLLECTION','LINKED_COLLECTION_STATUS','LINKED_COLLECTION_RECENT','SHARED_WORKSPACE_RECOVER_PROJECTION'],true)){
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $actor=(string)$identity['actor_id'];$roles=(array)$identity['roles'];
        $client=SifInternalApiClient::forManualInvoiceWorkspace();
        if($action==='LINKED_COLLECTION_RECENT'){
            if(array_keys($input)!==['action'])throw new InvalidArgumentException('Consulta de comandes no vàlida',422);
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true||!is_array($result['commands']??null))
                throw new RuntimeException('No es poden recuperar cobraments',503);
            foreach($result['commands'] as $entry)ManualLinkedCollectionSession::reconcile($_SESSION,$actor,$entry);
            $response=['ok'=>true,'status'=>'LINKED_COLLECTION_RECENT','commands'=>$result['commands'],
                'pending_command'=>ManualLinkedCollectionSession::pending($_SESSION,$actor)];
        }else{
            if(array_keys($input)!==['action','command_id']||!ManualLinkedCollectionSession::uuid($input['command_id']))
                throw new InvalidArgumentException('Comanda de cobrament no vàlida',422);
            $id=$input['command_id'];$ack=null;
            if($action==='EXECUTE_LINKED_COLLECTION'){
                require_once $root.'/app/ManualWorkspaceUc023Session.php';
                if(ManualWorkspaceUc023Session::pending($_SESSION,$actor)!==null)
                    throw new RuntimeException('Recupera primer la factura vinculada anterior.',409);
                $payload=ManualLinkedCollectionSession::reserve($_SESSION,$actor,$id);
                // Persist DISPATCHED before any HTTP request. This command
                // is never sent twice, including after an ambiguous ACK.
                if(!session_write_close())throw new RuntimeException('No es pot reservar el cobrament',503);
                $dispatchStarted=true;
                try{$ack=$client->registerManualLinkedCollection($actor,$roles,$payload);}
                catch(Throwable $error){error_log('INTRA_LINKED_COLLECTION_ACK_UNCERTAIN');}
            }
            $result=$client->manualInvoiceWorkspace($actor,$roles,['action'=>$action==='SHARED_WORKSPACE_RECOVER_PROJECTION'?$action:'LINKED_COLLECTION_STATUS','command_id'=>$id]);
            if(($result['_http_status']??null)!==200||($result['ok']??null)!==true
                ||($result['command_id']??null)!==$id||($result['can_repeat']??null)!==false
                ||!in_array($result['status']??null,['COLLECTION_COMMITTED','OUTCOME_UNCERTAIN','REJECTED_REVIEW_REQUIRED'],true))
                throw new RuntimeException('Resultat del cobrament no verificat. Recupera la comanda original.',503);
            if(session_status()===PHP_SESSION_NONE&&!session_start())
                throw new RuntimeException('No es pot recuperar la sessió original',503);
            ManualLinkedCollectionSession::reconcile($_SESSION,$actor,$result);
            unset($result['_http_status']);
            // Only verified durable status establishes that CHARGE committed.
            if(($result['status']??null)==='COLLECTION_COMMITTED'&&($ack['ok']??null)===true
                &&($ack['uuid_payment']??null)===($result['uuid_payment']??null)){
                $result['web_projection_status']=$ack['web_projection']['status']??$result['web_projection_status']??'PENDING';
                $result['notification_status']=$ack['manual_receipt_notice']['status']??'PENDING';
            }
            $response=$result;
        }
    } elseif ($action==='CURRENT_ISSUE') {
        if(array_keys($input)!==['action']) {
            throw new InvalidArgumentException('Consulta de comanda no vàlida',422);
        }
        $current=ManualInvoiceIssueSessionJournal::current(
            $_SESSION,(string)$identity['actor_id']
        );
        $response=$current===null
            ? ['ok'=>true,'status'=>'NONE']
            : ['ok'=>true,'status'=>'CURRENT_ISSUE']+$current;
    } elseif ($action==='CURRENT_ENTITY') {
        if(array_keys($input)!==['action']) {
            throw new InvalidArgumentException('Consulta de comanda d’entitat no vàlida',422);
        }
        $actorId=(string)$identity['actor_id'];
        $current=ManualInvoiceEntitySessionJournal::current($_SESSION,$actorId);
        if($current===null) {
            $response=['ok'=>true,'status'=>'NONE'];
        } elseif($current['state']==='COMPLETED') {
            // Preserve lost-ACK recovery without opening the disabled writer.
            // Session completion already follows the durable actor-bound audit.
            $db=new ConnexioIntranet();$db->connectarBD();
            $saved=(new ManualInvoiceEntityReadModel())->detail($db,$current['entity_id']);
            if(!is_string($current['revision'])||!hash_equals($current['revision'],$saved['revision']))
                throw new RuntimeException('La fitxa ha canviat després de la comanda; cal revisió humana.',409);
            if(isset($current['contact_hash'])){
                $matches=0;
                foreach($saved['contacts']??[] as $c){
                    if(($c['primary']??true)!==false)continue;
                    unset($c['primary']);
                    if(hash_equals($current['contact_hash'],ManualInvoiceEntitySnapshot::contactHash($c)))$matches++;
                }
                if($matches!==1)throw new RuntimeException('El responsable desat no consta a la fitxa actual.',409);
            }
            $response=['ok'=>true,'status'=>'ENTITY_RECOVERED','command_id'=>$current['command_id'],
                'entity_id'=>$saved['entity_id'],'revision'=>$saved['revision'],'can_create_duplicate'=>false];
        } else {
            // Read the actor-bound durable audit; never infer non-commit from
            // an absent record, an HTTP timeout or a browser reload.
            require_once $root.'/app/ManualInvoiceEntityWriterConnection.php';
            require_once $root.'/app/ManualInvoiceEntityWriter.php';
            $writerDb=ManualInvoiceEntityWriterConnection::open();
            $saved=(new ManualInvoiceEntityWriter())->confirmedCommand(
                $writerDb,(string)$current['command_id'],$actorId
            );
            if ($saved===null) {
                $response=['ok'=>true,'status'=>'ENTITY_OUTCOME_UNCERTAIN',
                    'command_id'=>$current['command_id'],
                    'can_repeat_without_original_payload'=>false];
            } else {
                ManualInvoiceEntitySessionJournal::reconcile(
                    $_SESSION,$actorId,(string)$current['command_id'],$saved
                );
                $response=['ok'=>true,'status'=>'ENTITY_RECOVERED',
                    'command_id'=>$current['command_id'],
                    'entity_id'=>$saved['entity_id'],
                    'revision'=>$saved['revision'],
                    'can_create_duplicate'=>false];
            }
        }
    } elseif ($action==='SEARCH_RECTIFICATION_ORIGINALS') {
        if(array_keys($input)!==['action','criterion','term'])
            throw new InvalidArgumentException('Cerca de factura original no vàlida',422);
        require_once $root.'/app/ManualInvoiceRectificationSearch.php';
        require_once $root.'/app/SifInternalApiClient.php';
        $criteria=ManualInvoiceRectificationSearch::criteria($input['criterion'],$input['term']);
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->searchInvoices(
            (string)$identity['actor_id'],(array)$identity['roles'],$criteria,50
        );
        $response=['ok'=>true,'status'=>'RECTIFICATION_ORIGINALS_READ_ONLY']
            +ManualInvoiceRectificationSearch::project($result);
        ManualWorkspaceRectificationSession::search($_SESSION,$rectActor,$response['items']);
    } elseif (in_array($action,['SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS','SEARCH_TPV_HANDOFF'],true) || $action==='SELECT_ENROLLMENT_SCOPE' || $action==='PREVIEW_LINKED_SETTLEMENT' || $action==='COURSE_PAYMENT_INVITATION' || $action==='TPV_WORKSPACE_ENQUEUE' || in_array($action,['UC023_WORKSPACE_PREVIEW','UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW','SHARED_WORKSPACE_FISCAL_PREVIEW','HISTORICAL_FISCAL_PREVIEW'],true)) {
        require_once $root.'/app/ManualInvoiceEnrollmentReadModel.php';
        require_once $root.'/app/ManualInvoiceSpecialistSearch.php';
        require_once $root.'/app/ManualInvoiceRectificationSearch.php';
        require_once $root.'/app/ManualInvoiceEnrollmentSelection.php';
        require_once $root.'/app/ConnexioWeb.php';
        require_once $root.'/app/SifInternalApiClient.php';
        require_once $root.'/app/IntranetAcademicIdentityProjection.php';
        $actor=(string)$identity['actor_id'];
        $handoff=null;
        if($action==='SEARCH_TPV_HANDOFF'){
            if(getenv('SIF_ENV')!=='development'||array_keys($input)!==['action','handoff'])
                throw new InvalidArgumentException('Referència TPV no vàlida',422);
            require_once $root.'/app/IntranetSectionAccess.php';
            require_once $root.'/app/IntranetTpvManualHandoff.php';
            IntranetSectionAccess::authorize(true,'/facturacio/analitzador-tpv/');
            $handoff=IntranetTpvManualHandoff::resolve($_SESSION,$actor,$input['handoff']);
        }
        if(in_array($action,['SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS','SEARCH_TPV_HANDOFF'],true)) {
            ManualInvoiceEnrollmentSelection::clear($_SESSION);
            $filter=$handoff===null?ManualInvoiceEnrollmentReadModel::filterForRequest($input):'ALL';
            ManualInvoiceEnrollmentReadModel::validateSearch($handoff!==null?'DNI':$input['criterion'],$handoff['holder']??$input['term']);
        } else {
            if(array_keys($input)!==match($action){
                'TPV_WORKSPACE_ENQUEUE'=>['action','search_id','scope_key','collection','fingerprint'],
                'PREVIEW_LINKED_SETTLEMENT'=>array_key_exists('payer_document',$input)?['action','search_id','scope_key','collection','payer_document']:['action','search_id','scope_key','collection'],
                'SHARED_WORKSPACE_FISCAL_PREVIEW'=>array_key_exists('payer_document',$input)?['action','search_id','scope_key','collection','billing','payer_document']:['action','search_id','scope_key','collection','billing'],
                'UC023_WORKSPACE_PREVIEW','UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW','HISTORICAL_FISCAL_PREVIEW'=>['action','search_id','scope_key','collection','billing'],
                default=>['action','search_id','scope_key']
            })
                throw new InvalidArgumentException('Selecció d’inscripció no vàlida',422);
            $selection=ManualInvoiceEnrollmentSelection::resolve(
                $_SESSION,$actor,$input['search_id'],$input['scope_key']
            );
            if(isset($selection['invoice_lookup_uuid'])&&$action!=='SELECT_ENROLLMENT_SCOPE'
                &&($action!=='PREVIEW_LINKED_SETTLEMENT'||($input['collection']['mode']??null)!=='TRANSFER'))
                throw new RuntimeException('La cerca per número només admet cobrar la factura original',409);
            if(($selection['historical_search']??false)===true&&$action!=='SELECT_ENROLLMENT_SCOPE'
                &&($input['collection']['mode']??null)!=='EXISTING'
                &&!(in_array($action,['PREVIEW_LINKED_SETTLEMENT','TPV_WORKSPACE_ENQUEUE'],true)
                    &&($input['collection']['mode']??null)==='TPV'))
                throw new RuntimeException('La cerca històrica només permet cobraments existents.',409);
        }
        $stage='AJAX_SEARCH_WEB_CONFIG';
        $web=new ConnexioWeb();
        $stage='AJAX_SEARCH_WEB';$web->connectarBD();
        try {
            $reader=new ManualInvoiceEnrollmentReadModel(
                static fn(string $sql,string $types,array $params):array =>
                    ManualInvoiceEnrollmentReadModel::rows($web,$sql,$types,$params),
                static function(string $sql,string $types,array $params) use (&$db):array {
                    if($db===null){$db=new ConnexioIntranet();$db->connectarBD();}
                    return ManualInvoiceEnrollmentReadModel::rows($db,$sql,$types,$params);
                },
                static fn(int $id):array => SifInternalApiClient::forManualInvoiceWorkspace()->readEnrollmentFamilyHistory(
                    $actor,(array)$identity['roles'],$id
                ),
                static function(array $ids) use ($actor,$identity,&$stage):void {
                    $stage='AJAX_SIF_DISCOVERY';
                    SifInternalApiClient::forManualInvoiceWorkspace()->authorizeManualInvoiceDiscovery(
                        $actor,(array)$identity['roles']
                    );
                    $stage='AJAX_SEARCH_WEB';
                },
                static fn(string $term):array => IntranetAcademicIdentityProjection::searchAliases('dni',$term)
            );
            if(in_array($action,['SEARCH_ENROLLMENTS','SEARCH_HISTORICAL_ENROLLMENTS','SEARCH_TPV_HANDOFF'],true)) {
                $criterion=$handoff!==null?'DNI':$input['criterion'];$term=$handoff['holder']??$input['term'];
                $stage='AJAX_SIF_DISCOVERY';
                $client=SifInternalApiClient::forManualInvoiceWorkspace();$roles=(array)$identity['roles'];
                $invoice=['invoices'=>[],'ids'=>[],'gifts'=>[],'uuid'=>null];
                if($criterion==='INVOICE'){
                    $stage='AJAX_SIF_INVOICE_SEARCH';
                    $invoice=ManualInvoiceSpecialistSearch::exactInvoice($term,
                        static fn(array $criteria):array=>$client->searchInvoices($actor,$roles,$criteria,50),
                        static fn(string $uuid):array=>$client->viewInvoice($actor,$roles,$uuid));
                }
                $stage='AJAX_SEARCH_WEB';
                // The exact receipt handoff keeps its existing two-read
                // merge/ambiguity contract. All other searches use one explicit
                // bounded filter (with the original full-scope recheck).
                $read=$handoff!==null
                    ?IntranetTpvManualHandoff::mergeSearches($reader->search('DNI',$term),$reader->search('DNI',$term,true))
                    :$reader->searchFiltered($criterion,$term,$filter,
                        $invoice['uuid']===null?[]:$invoice['ids']);
                if($criterion==='INVOICE'){
                    foreach($read['scopes'] as &$candidate)$candidate['invoice_lookup_uuid']=$invoice['uuid'];
                    unset($candidate);
                }
                $specialists=[];$specialistUnavailable=false;
                try {
                    $candidates=ManualInvoiceSpecialistSearch::candidates($criterion,$term,
                        static fn(string $sql,string $types,array $params):array=>ManualInvoiceEnrollmentReadModel::rows($web,$sql,$types,$params),$invoice);
                    if($candidates!==[]){
                        $list=$client->readManualInvoiceSpecialists($actor,$roles,$candidates);
                        foreach($list as $item){
                            if(($item['can_issue_invoice']??null)!==false||($item['can_register_payment']??null)!==false
                                ||!in_array(['kind'=>$item['kind']??null,'id'=>$item['id']??null],$candidates,true))
                                throw new RuntimeException('Resposta especialista no confirmada',409);
                            // Apply the same explicit filter to specialists.
                            // Unknown amounts are reported for review, not
                            // classified as a confirmed payment/balance.
                            if($handoff===null&&$criterion!=='INVOICE'&&$criterion!=='REGALA'){
                                $matches=ManualInvoiceEnrollmentReadModel::matchesSpecialistFilter($item,$filter);
                                if($matches===null){$read['requires_review']++;continue;}
                                if(!$matches)continue;
                            }
                            $source=$item['kind']==='REGAL'?'REGAL':'INSCRIPCIO';
                            $visible=$client->searchInvoices($actor,$roles,['source_type'=>$source,'source_ids'=>[$item['id']]],50);
                            $item['invoices']=ManualInvoiceRectificationSearch::project($visible)['items'];
                            $specialists[]=$item;
                        }
                    }
                } catch (Throwable $error) {
                    $specialists=[];$specialistUnavailable=true;
                }
                $searchId=ManualInvoiceEnrollmentSelection::remember($_SESSION,$actor,$read['scopes']);
                ManualWorkspaceSpecialistSession::remember($_SESSION,$actor,$searchId,$specialists);
                // Only list summaries; member detail requires a second exact,
                // session-bound selection and complete scope revalidation.
                $summaries=array_map(static function(array $scope):array {
                    $scope['courses']=array_values(array_unique(array_column($scope['members'],'title')));
                    $scope['member_count']=count($scope['members']);
                    unset($scope['members'],$scope['fingerprint'],$scope['root_id']);
                    return $scope;
                },$read['scopes']);
                $response=['ok'=>true,'status'=>'ENROLLMENT_CANDIDATES_READ_ONLY',
                    'search_id'=>$searchId,'scopes'=>$summaries,'requires_review'=>$read['requires_review'],
                    'historical_search_limited'=>false,
                    'invoices'=>$invoice['invoices'],'specialists'=>$specialists,'specialist_unavailable'=>$specialistUnavailable];
                if($handoff!==null){
                    $response['tpv_handoff']=$handoff;
                    $response['suggested_scope_key']=IntranetTpvManualHandoff::suggest($handoff,$read,$specialistUnavailable||$specialists!==[]);
                }
            } elseif(in_array($action,['UC023_WORKSPACE_PREVIEW','UC004_WORKSPACE_PREVIEW','UC023_LATER_WORKSPACE_PREVIEW','SHARED_WORKSPACE_FISCAL_PREVIEW','HISTORICAL_FISCAL_PREVIEW'],true)) {
                require_once $root.'/app/ManualLinkedCollectionSession.php';
                require_once $root.'/app/ManualWorkspaceUc023Session.php';
                if(!is_array($input['collection']??null)||!is_array($input['billing']??null))
                    throw new InvalidArgumentException('Dades UC023 no vàlides',422);
                $scope=$reader->select($selection);
                $assertFiscalReply=static function(array $reply)use(&$linkedFiscalPayReference):void{
                    $ref=$reply['reference']??null;
                    $linkedFiscalPayReference=is_string($ref)&&preg_match('/^[a-f0-9]{16}$/D',$ref)?$ref:null;
                    $status=$reply['_http_status']??null;
                    if($status===200)return;
                    $message=match($reply['error']??null){
                        'UC023 original price qualification missing','UC023 original base/discount evidence missing',
                        'UC023 frozen promotion was not recovered','UC023 conflicting frozen promotion origin',
                        'UC023 discount components incomplete','UC023 frozen discount does not reconcile',
                        'UC023 discount decision not verified'=>'No s’ha pogut acreditar el preu o el descompte original de la inscripció. Cal revisar les condicions comercials abans d’emetre.',
                        'UC023 documentary discount requires its specialist route','UC023 special discount requires its own commercial owner'=>'La inscripció té un descompte que requereix el seu circuit específic de validació.',
                        'UC023 prior fiscal/payment/TPV identity requires reconciliation','UC023 commercial operation has an existing payment/TPV attempt','UC023 competing commercial history'=>'Hi ha una operació fiscal o TPV anterior. Torna a Operació i cobrament i comprova-la: si està cobrada, recupera el cobrament; si no, cal conciliar l’intent original. No emetis una segona factura.',
                        'UC023 partial receipt is not authorized by the enrollment'=>'La inscripció no admet aquest cobrament parcial.',
                        'UC023 ES fiscal receiver requires canonical NIF'=>'Comprova el NIF del destinatari fiscal.',
                        'UC023 alternative fiscal party must be complete'=>'Completa les dades fiscals del destinatari.',
                        default=>'El SIF no ha pogut validar la proposta de factura. Cal revisar el motiu amb la referència PAY.'
                    };
                    if(!in_array($status,[400,403,404,409,422],true))$status=503;
                    throw new RuntimeException($message,$status);
                };
                if(($scope['historical_search']??false)===true&&($input['collection']['mode']??null)!=='EXISTING')throw new RuntimeException('La cerca històrica només permet un cobrament existent.',409);
                if(in_array($action,['SHARED_WORKSPACE_FISCAL_PREVIEW','HISTORICAL_FISCAL_PREVIEW'],true)){
                    $historicalFiscal=$action==='HISTORICAL_FISCAL_PREVIEW';
                    if($historicalFiscal?($input['collection']['mode']??null)!=='EXISTING':(!in_array($scope['kind'],['PACK','GRUP'],true)||!in_array($input['collection']['mode']??null,['NONE','TRANSFER'],true)))
                        throw new RuntimeException('La situació no correspon a una compra PACK/GRUP verificable.',409);
                    $request=['action'=>$action,'anchor'=>$scope['root_id'],'collection'=>$input['collection'],'billing'=>$input['billing']];
                    if(array_key_exists('payer_document',$input)){
                        if(!is_string($input['payer_document'])||strlen($input['payer_document'])>40||($input['collection']['mode']??null)!=='TRANSFER')
                            throw new InvalidArgumentException('Document de pagador no vàlid',422);
                        $request['payer_document']=$input['payer_document'];
                    }
                    $stage='AJAX_LINKED_FISCAL_PREVIEW';
                    $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],$request);
                    $assertFiscalReply($result);
                    $ids=array_column($scope['members'],'enrollment_id');sort($ids,SORT_NUMERIC);$observed=$result['scope']??[];
                    if(($result['_http_status']??null)!==200||($result['status']??null)!==$action
                        ||($result['simulation']??null)!==true||($result['creates_invoice']??null)!==false
                        ||($result['creates_payment']??null)!==false||!is_bool($result['execution_available']??null)
                        ||($observed['member_ids']??null)!==$ids||($observed['kind']??null)!==$scope['kind']
                        ||($observed['idpag']??null)!==$scope['idpag']||($observed['net']??null)!==$scope['net']
                        ||($observed['paid']??null)!==$scope['paid'])
                        throw new RuntimeException('No es pot preparar la factura amb la cobertura i els preus originals verificats.',409);
                    $reader->select($selection);
                    $command=ManualLinkedCollectionSession::pending($_SESSION,$actor)===null
                        ?ManualWorkspaceUc023Session::remember($_SESSION,$actor,$input['search_id'],$input['scope_key'],$result):null;
                    $response=['ok'=>true,'status'=>$action,'billing'=>$result['billing'],'lines'=>$result['lines'],'total'=>$result['total'],
                        'totals'=>$result['totals']??null,'draft_pdf_available'=>$result['draft_pdf_available']??false,'draft_pdf_base64'=>$result['draft_pdf_base64']??null,
                        'tpv_handoff'=>$historicalFiscal&&($result['tpv_handoff']??false)===true,'mail_previews'=>$result['mail_previews']??null,'historical_routing'=>$historicalFiscal?($result['historical_routing']??null):null,'execution_command'=>$command,
                        'recipient_compatible'=>$historicalFiscal?true:($result['recipient_compatible']??false),
                        'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,$historicalFiscal?'HISTORICAL_FISCAL':'SHARED_FISCAL'),'simulation'=>true,'creates_invoice'=>false,'creates_payment'=>false];
                }else{
                $expectedStatus=match($action){
                    'UC004_WORKSPACE_PREVIEW'=>'UC004_FISCAL_PREVIEW',
                    'UC023_LATER_WORKSPACE_PREVIEW'=>'UC023_LATER_FISCAL_PREVIEW',
                    default=>'UC023_FISCAL_PREVIEW'
                };
                $later=$action==='UC023_LATER_WORKSPACE_PREVIEW';
                $noPayment=$action==='UC004_WORKSPACE_PREVIEW';
                if($scope['kind']!=='CURS'||count($scope['members'])!==1
                    ||($later?($scope['paid']==='0.00'):($scope['paid']!=='0.00'))
                    ||($input['collection']['mode']??null)!==($noPayment?'NONE':'TRANSFER'))
                    throw new RuntimeException('La situació de cobrament no correspon a la inscripció seleccionada.',409);
                $stage='AJAX_LINKED_FISCAL_PREVIEW';
                $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],[
                    'action'=>$action,'anchor'=>$scope['root_id'],'collection'=>$input['collection'],'billing'=>$input['billing']]);
                $assertFiscalReply($result);
                $observed=$result['scope']??[];
                if(($result['_http_status']??null)!==200||($result['ok']??null)!==true
                    ||($result['status']??null)!==$expectedStatus||($result['simulation']??null)!==true
                    ||($result['creates_invoice']??null)!==false||($result['creates_payment']??null)!==false
                    ||($observed['member_ids']??null)!==[$scope['root_id']]||($observed['idpag']??null)!==$scope['idpag']
                    ||($observed['net']??null)!==$scope['net']||($observed['paid']??null)!==$scope['paid'])
                    throw new RuntimeException('La proposta fiscal del SIF no coincideix amb la compra seleccionada. Torna a comprovar el cobrament.',409);
                $reader->select($selection);
                $command=ManualLinkedCollectionSession::pending($_SESSION,$actor)===null
                    ?ManualWorkspaceUc023Session::remember($_SESSION,$actor,$input['search_id'],$input['scope_key'],$result):null;
                $blockers=!$noPayment&&$command===null
                    ?ManualWorkspaceUc023Session::executionBlockers($_SESSION,$actor,$result):[];
                if(!$noPayment&&$command===null){
                    if(!$blockers)$blockers=['INTRA_UC023_EXECUTION_UNAVAILABLE'];
                    error_log('INTRA_UC023_ADMISSION_BLOCKED codes='.implode(',',$blockers));
                }
                // Return only fiscal preview, not the command body/fingerprint.
                $response=['ok'=>true,'status'=>$expectedStatus,'billing'=>$result['billing'],
                    'product'=>$result['product'],'lines'=>$result['lines'],'total'=>$result['total'],
                    'totals'=>$result['totals']??null,'draft_pdf_available'=>$result['draft_pdf_available']??false,'draft_pdf_base64'=>$result['draft_pdf_base64']??null,'mail_previews'=>$result['mail_previews']??null,
                    'execution_command'=>$command,'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,$noPayment?'UC004':'UC023'),
                    'simulation'=>true,'creates_invoice'=>false,'creates_payment'=>false]+(!$noPayment?['execution_blockers'=>$blockers]:[]);
                }
            } elseif($action==='TPV_WORKSPACE_ENQUEUE'){
                require_once $root.'/app/ManualWorkspaceUc023Session.php';
                require_once $root.'/app/ManualLinkedCollectionSession.php';
                if(ManualWorkspaceUc023Session::pending($_SESSION,$actor)!==null
                    ||ManualLinkedCollectionSession::pending($_SESSION,$actor)!==null
                    ||(ManualInvoiceIssueSessionJournal::current($_SESSION,$actor)['state']??null)==='DISPATCHED')
                    throw new RuntimeException('Recupera primer l’operació econòmica enviada.',409);

                if(getenv('INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')!=='1'
                    ||!is_array($input['collection']??null)||($input['collection']['mode']??null)!=='TPV'
                    ||!is_string($input['fingerprint']??null)||!preg_match('/^[a-f0-9]{64}$/D',$input['fingerprint']))
                    throw new RuntimeException('Recuperació TPV desactivada o proposta no vàlida.',503);
                $scope=$reader->select($selection);
                if(($scope['historical_search']??false)===true){
                    $status=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],[
                        'action'=>'TPV_WORKSPACE_INSPECT','anchor'=>$scope['root_id'],'collection'=>$input['collection']]);
                    if(($status['_http_status']??null)!==200||($status['status']??null)!=='TPV_WORKSPACE_STATUS'
                        ||($status['state']??null)!=='RECEIPT_WITH_FISCAL_RESULT'
                        ||($status['recovery_action']??null)!=='ACK_EXISTING_FISCAL_RESULT'
                        ||($status['execution_available']??null)!==true||($status['fingerprint']??null)!==$input['fingerprint'])
                        throw new RuntimeException('La cerca històrica només pot recuperar la confirmació d’un cobrament ja facturat.',409);
                }
                $response=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],[
                    'action'=>'TPV_WORKSPACE_ENQUEUE','anchor'=>$scope['root_id'],'collection'=>$input['collection'],'fingerprint'=>$input['fingerprint']]);
                if(($response['_http_status']??null)!==200||($response['status']??null)!=='TPV_WORKSPACE_STATUS')
                    throw new RuntimeException('Resultat de cua incert. Consulta de nou el mateix DS_ORDER.',503);
                unset($response['_http_status']);
            } elseif($action==='COURSE_PAYMENT_INVITATION') {
                $scope=$reader->select($selection);
                if(($scope['kind']??null)!=='CURS'||count($scope['members']??[])!==1
                    ||($scope['has_legacy_invoice_reference']??false)||($scope['historical_search']??false)
                    ||!is_int($scope['root_id']??null)||!is_int($scope['idpag']??null))
                    throw new RuntimeException('Consulta la factura o el pagador original.',409);
                $stage='AJAX_COURSE_INVITATION';
                $invitation=SifInternalApiClient::forManualInvoiceWorkspace()->manualCoursePaymentInvitation(
                    $actor,(array)$identity['roles'],$scope['root_id'],$scope['idpag']);
                $response=['ok'=>true,'status'=>'COURSE_PAYMENT_INVITATION']+$invitation;
            } elseif($action==='PREVIEW_LINKED_SETTLEMENT') {
                require_once $root.'/app/ManualLinkedCollectionSession.php';
                if(!is_array($input['collection']??null))throw new InvalidArgumentException('Dades de cobrament no vàlides',422);
                // A server-side preview only; a candidate is reserved separately.
                $scope=$reader->select($selection);
                $stage='AJAX_LINKED_SETTLEMENT';
                $result=SifInternalApiClient::forManualInvoiceWorkspace()->previewManualLinkedSettlement(
                    $actor,(array)$identity['roles'],$scope['root_id'],$input['collection']);
                if(isset($selection['invoice_lookup_uuid']))
                    ManualInvoiceSpecialistSearch::assertExistingInvoicePlan($selection['invoice_lookup_uuid'],$result['plan']??[]);
                // A shared transfer needs the actual declared payer only if
                // all receipt money can cover existing invoices. Do not infer
                // payer ownership from the fiscal recipient.
                if(($result['plan']['owner']??null)==='SHARED_RECEIPT'
                    &&($result['plan']['action']??null)==='REGISTER_COLLECTION_ON_ISSUED_INVOICES'
                    &&in_array($scope['kind'],['PACK','GRUP'],true)&&($input['collection']['mode']??null)==='TRANSFER'
                    &&is_string($input['payer_document']??null)&&trim($input['payer_document'])!==''){
                    $prepared=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],[
                        'action'=>'SHARED_WORKSPACE_PREVIEW','anchor'=>$scope['root_id'],'collection'=>$input['collection'],
                        'payer_document'=>$input['payer_document']]);
                    if(($prepared['_http_status']??null)!==200||($prepared['status']??null)!=='SHARED_WORKSPACE_PREVIEW'
                        ||($prepared['scope']??null)!==($result['scope']??null)||($prepared['plan']??null)!==($result['plan']??null))
                        throw new RuntimeException('La proposta de cobrament del pack o grup ha canviat.',409);
                    $result['execution_candidate']=$prepared['execution_candidate']??null;
                }
                $ids=array_column($scope['members'],'enrollment_id');sort($ids,SORT_NUMERIC);
                $observed=$result['scope']??[];
                if(($observed['member_ids']??null)!==$ids||($observed['idpag']??null)!==$scope['idpag']
                    ||($observed['kind']??null)!==$scope['kind']||($observed['net']??null)!==$scope['net']
                    ||($observed['paid']??null)!==$scope['paid'])
                    throw new RuntimeException('La compra ha canviat durant la consulta',409);
                $stage='AJAX_SEARCH_WEB';
                $reader->select($selection);
                $stage='AJAX_LINKED_SETTLEMENT';
                // Strip fiscal UUIDs from this projection. UC007 remains
                // responsible for document visibility and links.
                $plan=$result['plan'];
                if(!is_array($plan['invoice_allocations']??null)||!array_is_list($plan['invoice_allocations'])
                    ||count($plan['invoice_allocations'])>200)
                    throw new RuntimeException('Proposta de cobrament incompleta',503);
                $allocationAmounts=[];
                foreach($plan['invoice_allocations'] as $allocation){
                    if(!is_array($allocation)||!is_string($allocation['amount']??null)
                        ||!preg_match('/^(0|[1-9][0-9]{0,8})\.[0-9]{2}$/D',$allocation['amount']))
                        throw new RuntimeException('Proposta de cobrament incompleta',503);
                    $allocationAmounts[]=['amount'=>$allocation['amount']];
                }
                $plan['invoice_allocations']=$allocationAmounts;
                if(array_key_exists('commercial_review',$plan)){
                    $review=$plan['commercial_review'];
                    if(!is_array($review)||!in_array($review['reason']??null,['COMPETING_OPERATIONS','PRIOR_INVOICE','PRIOR_PAYMENT','PRIOR_TPV_INTENT'],true))
                        throw new RuntimeException('Proposta comercial incompleta',503);
                    $safeReview=['reason'=>$review['reason']];
                    if($review['reason']==='PRIOR_TPV_INTENT'&&is_string($review['order']??null)
                        &&preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D',$review['order'])){
                        $safeReview['order']=$review['order'];
                        if(in_array($review['status']??null,['PENDING','PROCESSING','CONFIRMED','FAILED','CANCELLED','EXPIRED','PAID','REVIEW'],true))
                            $safeReview['status']=$review['status'];
                    }
                    $plan['commercial_review']=$safeReview;
                }
                $tpv=null;
                // Read canonical TPV state even when the original receipt is
                // already found: a payment without F1 and a queue ACK are distinct.
                // The terminal still independently requires receipt absence.
                if(($plan['mode']??null)==='TPV'){
                    try{
                        $tpv=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],[
                            'action'=>'TPV_WORKSPACE_INSPECT','anchor'=>$scope['root_id'],'collection'=>$input['collection']]);
                        if(($tpv['_http_status']??null)!==200||($tpv['status']??null)!=='TPV_WORKSPACE_STATUS')$tpv=null;
                        else{
                            unset($tpv['_http_status']);
                            $ackOnly=($tpv['state']??null)==='RECEIPT_WITH_FISCAL_RESULT'
                                &&($tpv['recovery_action']??null)==='ACK_EXISTING_FISCAL_RESULT'
                                &&($plan['action']??null)==='ALREADY_INVOICED'
                                &&($plan['receipt']['method']??null)==='REDSYS'
                                &&($plan['receipt']['attribution_state']??null)==='RECONCILED_ORIGINAL_LOTS'
                                &&($plan['receipt']['total']??null)===($tpv['amount']??null)
                                &&($plan['receipt']['unreconciled']??null)==='0.00';
                            if(getenv('INTRA_MANUAL_TPV_QUEUE_RECOVERY_ENABLED')!=='1'
                                ||((($plan['receipt']??null)!==null||($scope['historical_search']??false)===true)&&!$ackOnly)){
                                $tpv['execution_available']=false;$tpv['fingerprint']=null;
                            }
                        }
                    }catch(Throwable){$tpv=null;}
                }
                // A verified, originally materialized Redsys receipt can
                // enter the historical owner directly, with the SAME order.
                // This is a read/preview handoff, never a new collection.
                $existingTpv=($input['collection']['mode']??null)==='TPV'
                    &&in_array($tpv['state']??null,['RECEIPT_WITHOUT_FISCAL_RESULT','RECEIPT_PARTIALLY_INVOICED'],true)
                    &&($plan['receipt']['method']??null)==='REDSYS'
                    &&in_array($plan['receipt']['attribution_state']??null,['LOT_ASSIGNMENT_REVIEW','UNLINKED_ORIGINAL_LOTS'],true)
                    &&($plan['receipt']['total']??null)===($tpv['amount']??null);
                $historicalCollection=$existingTpv?['mode'=>'EXISTING','reference'=>$input['collection']['reference']]:null;
                $historical=null;
                if(is_array($plan['receipt']??null)){
                    require_once $root.'/app/ManualInvoiceRelatedInvoiceReadModel.php';
                    $visible=ManualInvoiceRelatedInvoiceReadModel::read($ids,
                        static fn(array $criteria):array=>SifInternalApiClient::forManualInvoiceWorkspace()->searchInvoices(
                            $actor,(array)$identity['roles'],$criteria,100));
                    $plan['receipt']=ManualInvoiceRelatedInvoiceReadModel::receipt($plan['receipt'],$visible);
                    if(in_array($plan['receipt']['attribution_state']??null,['LOT_ASSIGNMENT_REVIEW','UNLINKED_ORIGINAL_LOTS'],true)
                        &&(($input['collection']['mode']??null)==='EXISTING'||$existingTpv)){
                        try{
                            $h=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace($actor,(array)$identity['roles'],[
                                'action'=>'HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW','anchor'=>$scope['root_id'],
                                'reference'=>$input['collection']['reference']]);
                            if(($h['_http_status']??null)===200&&($h['status']??null)==='HISTORICAL_RECEIPT_ROUTING_REVIEW'
                                &&($h['scope']??null)===$observed&&($h['amount']??null)===$plan['receipt']['total']
                                &&($h['execution_available']??null)===false
                                &&in_array($h['reason']??null,['FISCAL_SLICE_REQUIRED','ALLOCATION_EXTENSION_REQUIRED','UNCOVERED_FISCAL_AMOUNT','PRIOR_FISCAL_PENDING'],true)
                                &&is_string($h['existing_amount']??null)&&preg_match('/^[0-9]+\.[0-9]{2}$/D',$h['existing_amount'])
                                &&is_string($h['uncovered_amount']??null)&&preg_match('/^[0-9]+\.[0-9]{2}$/D',$h['uncovered_amount'])){
                                $historical=['routing_review'=>['reason'=>$h['reason'],'existing_amount'=>$h['existing_amount'],
                                    'uncovered_amount'=>$h['uncovered_amount']],'execution_available'=>false];
                            }elseif(($h['_http_status']??null)===200&&($h['scope']['kind']??null)==='MIXED_ORDINARY'){
                                $whole=ManualInvoiceRelatedInvoiceReadModel::mixedHistorical($h,$observed,$plan['receipt'],
                                    static fn(array $criteria):array=>SifInternalApiClient::forManualInvoiceWorkspace()->searchInvoices(
                                        $actor,(array)$identity['roles'],$criteria,100));
                                if($whole!==null){
                                    require_once $root.'/app/ManualWorkspaceUc023Session.php';
                                    $candidate=ManualLinkedCollectionSession::pending($_SESSION,$actor)===null
                                        ?ManualWorkspaceUc023Session::remember($_SESSION,$actor,$input['search_id'],$input['scope_key'],$h):null;
                                    $historical=$whole+['tpv_handoff'=>false,'execution_available'=>$candidate!==null,
                                        'execution_command'=>$candidate,'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'HISTORICAL_RECEIPT')];
                                }
                            }elseif(($h['_http_status']??null)===200&&($h['status']??null)==='HISTORICAL_RECEIPT_ASSIGNMENT_PREVIEW'
                                &&($h['scope']??null)===$observed&&($h['amount']??null)===$plan['receipt']['total']
                                &&($h['creates_payment']??null)===false&&($h['creates_invoice']??null)===false){
                                $items=[];$visibleItems=array_column($visible['items']??[],null,'uuid_factura');$sum=0;
                                foreach($h['allocations']??[] as $a){
                                    $v=$visibleItems[$a['uuid_factura']??'']??null;
                                    if(!is_array($v)||!is_int($a['amount_cents']??null)||$a['amount_cents']<=0){$items=[];break;}
                                    $n=$a['amount_cents'];$sum+=$n;
                                    $items[]=$v+['amount'=>intdiv($n,100).'.'.str_pad((string)($n%100),2,'0',STR_PAD_LEFT)];
                                }
                                if($items!==[]&&$sum===(int)str_replace('.','',$plan['receipt']['unreconciled'])){
                                    require_once $root.'/app/ManualWorkspaceUc023Session.php';
                                    $candidate=ManualLinkedCollectionSession::pending($_SESSION,$actor)===null
                                        ?ManualWorkspaceUc023Session::remember($_SESSION,$actor,$input['search_id'],$input['scope_key'],$h):null;
                                    $historical=['assignments'=>$items,'tpv_handoff'=>($h['tpv_handoff']??false)===true,'execution_available'=>$candidate!==null,
                                        'execution_command'=>$candidate,'pending_command'=>ManualWorkspaceUc023Session::pending($_SESSION,$actor,'HISTORICAL_RECEIPT')];
                                }
                            }
                        }catch(Throwable){/* Keep original review state. */}
                    }
                }
                $command=ManualLinkedCollectionSession::remember($_SESSION,$actor,$input['search_id'],$input['scope_key'],
                    $result['execution_candidate']??null);
                $response=['ok'=>true,'status'=>'LINKED_SETTLEMENT_SIMULATION','plan'=>$plan,
                    'coverage_state'=>$result['coverage_state'],'execution_command'=>$command,'tpv'=>$tpv,'historical'=>$historical,'historical_collection'=>$historicalCollection,
                    'pending_command'=>ManualLinkedCollectionSession::pending($_SESSION,$actor)];
            } else {
                $scope=$reader->select($selection);
                require_once $root.'/app/ManualInvoiceRelatedInvoiceReadModel.php';
                $scope['related_invoices']=ManualInvoiceRelatedInvoiceReadModel::read(
                    array_column($scope['members'],'enrollment_id'),
                    static fn(array $criteria):array=>SifInternalApiClient::forManualInvoiceWorkspace()->searchInvoices(
                        $actor,(array)$identity['roles'],$criteria,100
                    )
                );
                require_once $root.'/app/ManualInvoiceOriginalPricingProjection.php';
                try {
                    $original=SifInternalApiClient::forManualInvoiceWorkspace()->readManualInvoiceOriginalPricing(
                        $actor,(array)$identity['roles'],$scope['root_id']
                    );
                } catch (RuntimeException $error) {
                    $original=['state'=>'REVIEW'];
                }
                $scope=ManualInvoiceOriginalPricingProjection::apply($scope,$original);
                try{$scope['original_billing']=$reader->originalBilling($selection);}
                catch(Throwable $error){$scope['original_billing']=null;error_log('INTRA_MANUAL_ORIGINAL_BILLING_READ '.get_class($error));}
                // Recheck the selection after external fiscal reads. This is
                // still a read projection, not a transactional fiscal snapshot.
                $reader->select($selection);
                if(isset($selection['invoice_lookup_uuid']))$scope['invoice_lookup_uuid']=$selection['invoice_lookup_uuid'];
                unset($scope['fingerprint'],$scope['root_id']);
                $response=['ok'=>true,'status'=>'ENROLLMENT_SCOPE_READ_ONLY','scope'=>$scope];
            }
        } finally {
            if($web->connexio instanceof mysqli)$web->desconectarBD();
        }
    } elseif ($action==='SEARCH_ENTITY') {
        if(array_keys($input)!==['action','term'])
            throw new InvalidArgumentException('Cerca d’entitat no vàlida',422);
        $db=new ConnexioIntranet();$db->connectarBD();
        $response=['ok'=>true,'status'=>'READ_ONLY',
            'entities'=>(new ManualInvoiceEntityReadModel())->search($db,$input['term'])];
    } elseif ($action==='DETAIL_ENTITY') {
        if(array_keys($input)!==['action','entity_id'])
            throw new InvalidArgumentException('Consulta d’entitat no vàlida',422);
        $db=new ConnexioIntranet();$db->connectarBD();
        $response=['ok'=>true,'status'=>'READ_ONLY',
            'proposal'=>(new ManualInvoiceEntityReadModel())->detail($db,$input['entity_id'])];
    } elseif ($action==='PREVIEW') {
        $draft=ManualInvoiceDraftPreview::build($input);
        if($draft['entity_id']!==null) {
            $db=new ConnexioIntranet();$db->connectarBD();
            $saved=(new ManualInvoiceEntityReadModel())->detail($db,$draft['entity_id']);
            foreach (['name','nif','address','cp','city','province','country'] as $field) {
                if (($saved['billing'][$field]??'')!==($draft['billing'][$field]??'')) {
                    $draft['warnings'][]='La proposta fiscal no coincideix amb la fitxa; '
                        .'desa la modificació abans de tramitar-la al SIF.';
                    break;
                }
            }
        }
        $response=['ok'=>true,'status'=>'DRAFT_PREVIEW_ONLY','preview'=>$draft,
            'issued'=>false,'payment_registered'=>false,'pdf_generated'=>false];
    } elseif (in_array($action,['CREATE_ENTITY','UPDATE_ENTITY','ADD_ENTITY_CONTACT'],true)) {
        require_once $root.'/app/ManualInvoiceEntityWriterConnection.php';
        require_once $root.'/app/ManualInvoiceEntityWriter.php';
        $adding=$action==='ADD_ENTITY_CONTACT';
        $writerDb=ManualInvoiceEntityWriterConnection::open($adding);
        if($adding){
            if(!is_array($input['contact']??null)||($input['billing']??null)!==[]
                ||!is_int($input['entity_id']??null)||!is_string($input['expected_revision']??null))
                throw new InvalidArgumentException('Dades del responsable incompletes',422);
            ManualInvoiceEntitySnapshot::contact($input['contact']);
        }
        $actorId=(string)$identity['actor_id'];
        ManualInvoiceEntitySessionJournal::reserve($_SESSION,$actorId,$input);
        $saved=(new ManualInvoiceEntityWriter())->save($writerDb,$input,$actorId);
        ManualInvoiceEntitySessionJournal::complete($_SESSION,$actorId,$input,$saved);
        $response=['ok'=>true]+$saved;
    } elseif ($action==='CHECK_BANK_REFERENCE') {
        if(array_keys($input)!==['action','term']||!is_string($input['term'])
            ||trim($input['term'])!==$input['term']||$input['term']===''||strlen($input['term'])>120
            ||preg_match('//u',$input['term'])!==1||preg_match('/[\x00-\x1f\x7f]/',$input['term'])!==0)
            throw new InvalidArgumentException('Referència bancària no vàlida',422);
        require_once $root.'/app/SifInternalApiClient.php';
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace(
            (string)$identity['actor_id'],(array)$identity['roles'],$input);
        if(($result['_http_status']??null)!==200||($result['ok']??null)!==true
            ||($result['status']??null)!=='BANK_REFERENCE_CHECK'||($result['no_fiscal_write']??null)!==true
            ||!in_array($result['position']??null,['FOUND','NOT_FOUND','REVIEW_REQUIRED'],true))
            {
                error_log('INTRA_MANUAL_SIF_REPLY action=CHECK_BANK_REFERENCE http='.(int)($result['_http_status']??0));
                throw new RuntimeException('No es pot comprovar la referència bancària al SIF',503);
            }
        $response=['ok'=>true,'status'=>'BANK_REFERENCE_CHECK','position'=>$result['position'],'no_fiscal_write'=>true];
    } elseif ($action==='LOOKUP_RECEIPT') {
        if (array_keys($input)!==['action','command_id','entity_id','term']
            || !is_string($input['command_id']) || !is_int($input['entity_id'])
            || !is_string($input['term'])) {
            throw new InvalidArgumentException('Cerca de cobrament no vàlida',422);
        }
        require_once $root.'/app/SifInternalApiClient.php';
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace(
            (string)$identity['actor_id'],(array)$identity['roles'],$input
        );
        if (($result['_http_status']??null)!==200 || ($result['ok']??null)!==true
            || ($result['status']??null)!=='RECEIPT_LOOKUP'
            || ($result['no_fiscal_write']??null)!==true
            || !is_array($result['receipt']??null)
            || ($result['receipt']['eligible']??null)!==false
            || ($result['receipt']['available']??null)!=='0.00') {
            throw new RuntimeException('No s’ha pogut consultar el cobrament de manera segura',409);
        }
        $response=['ok'=>true,'status'=>'RECEIPT_LOOKUP','receipt'=>$result['receipt']];
    } elseif (in_array($action,['INDEPENDENT_TRANSFER_PREVIEW','INDEPENDENT_TRANSFER_CONFIRM','INDEPENDENT_TRANSFER_RECOVER'],true)) {
        $keys=match($action){
            'INDEPENDENT_TRANSFER_PREVIEW'=>['action','invoice_uuid','command_id','transfer'],
            'INDEPENDENT_TRANSFER_CONFIRM'=>['action','invoice_uuid','command_id','transfer','fingerprint','bank_reviewed'],
            default=>['action','invoice_uuid','command_id'],
        };
        if(array_keys($input)!==$keys)throw new InvalidArgumentException('Comanda de transferència no vàlida',422);
        require_once $root.'/app/SifInternalApiClient.php';
        if($action==='INDEPENDENT_TRANSFER_CONFIRM')$dispatchStarted=true;
        $r=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace((string)$identity['actor_id'],(array)$identity['roles'],$input);
        if(($r['_http_status']??null)!==200||($r['ok']??null)!==true){
            $http=(int)($r['_http_status']??0);
            $message=$action==='INDEPENDENT_TRANSFER_PREVIEW'&&$http===409
                ?'El saldo, la referència bancària o una reserva existent requereixen revisió. No s’ha registrat cap cobrament.'
                :'No es pot autoritzar o recuperar la transferència al SIF.';
            throw new RuntimeException($message,in_array($http,[401,403,404,409,422],true)?$http:503);
        }
        unset($r['_http_status']);$response=$r;
    } elseif (in_array($action,['TPV_COLLECTION_START','TPV_COLLECTION_STATUS','TPV_COLLECTION_LOOKUP'],true)) {
        $keys=match($action){'TPV_COLLECTION_START'=>['action','invoice_uuid','command_id','amount','confirmed'],'TPV_COLLECTION_LOOKUP'=>['action','invoice_number'],default=>['action','invoice_uuid','command_id']};
        if(array_keys($input)!==$keys)throw new InvalidArgumentException('Comanda TPV no vàlida',422);
        require_once $root.'/app/SifInternalApiClient.php';
        if($action==='TPV_COLLECTION_START')$dispatchStarted=true;
        $r=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace((string)$identity['actor_id'],(array)$identity['roles'],$input);
        if(($r['_http_status']??null)!==200||($r['ok']??null)!==true){
            $http=(int)($r['_http_status']??0);
            $message=$action==='TPV_COLLECTION_LOOKUP'&&in_array($http,[404,409],true)
                ?'No s’ha localitzat una factura independent original apta per a aquest cobrament.'
                :'No es pot autoritzar o recuperar el cobrament TPV al SIF';
            throw new RuntimeException($message,in_array($http,[401,403,404,409,422],true)?$http:503);
        }
        unset($r['_http_status']);$response=$r;
    } elseif ($action==='PREVIEW_SIF') {
        if(array_keys($input)!==['action','command_id','draft']
            || !is_string($input['command_id'])
            || !is_array($input['draft'])) {
            throw new InvalidArgumentException('Petició fiscal incompleta',422);
        }
        $local=ManualInvoiceDraftPreview::build(['action'=>'PREVIEW','draft'=>$input['draft']]);
        if($local['operation']['kind']!=='INDEPENDENT') {
            throw new RuntimeException(
                'CURS, PACK i GRUP han de verificar cobertura i cobrament amb el circuit especialitzat SIF',409
            );
        }
        if (!in_array($local['receipt']['mode'],['BANK_DECLARED','NONE','TPV_INTENT','TPV_HISTORICAL'],true)) {
            throw new RuntimeException('Cal conciliar primer el cobrament SIF existent',409);
        }
        require_once $root.'/app/SifInternalApiClient.php';
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace(
            (string)$identity['actor_id'],(array)$identity['roles'],
            ['action'=>'PREVIEW','command_id'=>$input['command_id'],'draft'=>$input['draft']]
        );
        $payRef=$result['reference']??null;
        $previewPayReference=is_string($payRef)&&preg_match('/^[a-f0-9]{16}$/D',$payRef)===1?$payRef:null;
        if(($result['_http_status']??null)===200&&($result['status']??null)==='BANK_RECEIPT_ALREADY_RECORDED'){
            $previewBankConflict=true;
            throw new RuntimeException('Aquest cobrament ja consta al SIF. Consulta l’operació original; no registris una segona factura ni un segon cobrament.',409);
        }
        if(($result['_http_status']??null)!==200
            || ($result['ok']??null)!==true
            || ($result['status']??null)!=='SIF_PREVIEW_VALID'
            || ($result['no_fiscal_write']??null)!==true
            || ($result['total']??null)!==$local['totals']['total']
            || !is_string($result['fingerprint']??null)
            || preg_match('/^[a-f0-9]{64}$/D',$result['fingerprint'])!==1) {
            error_log('INTRA_MANUAL_SIF_REPLY action=PREVIEW http='.(int)($result['_http_status']??0));
            $previewBankConflict=($local['receipt']['mode']??null)==='BANK_DECLARED'
                &&(int)($result['_http_status']??0)===409&&in_array($result['error']??null,[
                'Bank reference belongs to a different manual invoice command','Bank review identity is ambiguous',
                'External receipt aliases point to different payment transactions','External receipt matches multiple existing payments',
                'Receipt claim conflicts with stored payment reference','External receipt identifiers point to different payments',
                'External receipt identifier conflicts with existing payment metadata'
            ],true);
            $reason=match($result['error']??null){
                'Bank reference belongs to a different manual invoice command'=>'La referència bancària ja té una acreditació anterior al SIF. Consulta l’operació original o concilia la referència; no la tornis a registrar.',
                'Bank review identity is ambiguous','External receipt aliases point to different payment transactions',
                'External receipt matches multiple existing payments','Receipt claim conflicts with stored payment reference',
                'External receipt identifiers point to different payments','External receipt identifier conflicts with existing payment metadata'=>'La referència del cobrament té registres contradictoris al SIF. Cal conciliar el cobrament original abans de continuar.',
                'Save the entity in Intranet before issuing its invoice'=>'Cal seleccionar i desar l’entitat fiscal abans de validar amb el SIF.',
                'Invoice fiscal identity differs from confirmed saved entity'=>'Les dades fiscals no coincideixen amb la fitxa desada. Revisa la raó social, NIF, adreça, CP, població i província desada.',
                'UC069 fiscal province is not valid'=>'Revisa i confirma la província fiscal de la fitxa.',
                'Unpaid independent F1 requires completed service date and no payment declaration'=>'L’esborrany és vàlid, però el circuit fiscal independent pendent requereix confirmar la data real del servei abans d’emetre.',
                'Invoice contact changed since confirmed preview','Invoice contact not saved for selected entity'=>'Selecciona un responsable desat d’aquesta entitat i torna a previsualitzar.',
                'Additional saved contact is unavailable'=>'No es pot llegir el responsable complementari al SIF; comprova migració i permís SELECT.',
                'Mixed tax regimes require separate fiscal qualification'=>'Règims fiscals mixtos no qualificats: SIF_MANUAL_INVOICE_MIXED_TAX_DEV_ENABLED està desactivat.',
                'Non-educational tax requires separate fiscal qualification'=>'IVA no educatiu no qualificat: SIF_MANUAL_INVOICE_NONEDUCATIONAL_TAX_DEV_ENABLED està desactivat.',
                'Historical receipt not authorized in private SIF panel'=>'Autoritza primer aquest DS_ORDER al panell SIF de recuperació de pagaments.',
                'Fiscal proposal differs from authorized historical receipt'=>'La proposta no coincideix amb el destinatari, l’import, la referència o la data de servei autoritzats.',
                'Historical receipt already invoiced'=>'Aquest rebut ja té factura. Consulta l’operació original; no en generis una altra.',
                'Original historical invoice exists in GESTIO'=>'Aquest cobrament ja té un registre de factura a GESTIÓ. Cal recuperar la factura original.',
                'Transfer receipt differs from invoice total; installments require their dedicated SIF coverage'=>'L’import del cobrament difereix del total. Cal el circuit de conciliació/fraccionament.',
                default=>match((int)($result['_http_status']??0)){401=>'El SIF no ha reconegut l’autenticació interna.',403=>'El SIF no autoritza la previsualització amb els permisos actuals.',404=>'La ruta de previsualització no està desplegada al PAY.',500,503=>'El servei fiscal no ha pogut validar la proposta.',default=>'Previsualització del SIF no autoritzada o pendent de conciliació'}
            };
            $upstream=(int)($result['_http_status']??0);
            throw new RuntimeException($reason, in_array($upstream,[401,403,404,409,422,503],true)?$upstream:($upstream>=500||$upstream===0?503:409));
        }
        if(($result['eligible_for_issue']??null)===true){
            ManualInvoiceIssueSessionJournal::preview(
                $_SESSION,(string)$identity['actor_id'],
                strtolower($input['command_id']),
                ManualInvoiceIssueSessionJournal::fingerprint($input['draft']),
                $result['fingerprint'],
                ($local['send_preference']??null)==='ASK_AFTER_READY'
            );
        }
        $response=['ok'=>true,'status'=>'SIF_PREVIEW_VALID',
            'fingerprint'=>$result['fingerprint'],'total'=>$result['total'],
            'eligible_for_issue'=>$result['eligible_for_issue']===true,
            'blocking_flags'=>array_values(array_intersect(
                is_array($result['blocking_flags']??null)?$result['blocking_flags']:[],
                ['SIF_MANUAL_INVOICE_INDEPENDENT_DEV_ENABLED','SIF_MANUAL_INVOICE_UNPAID_DEV_ENABLED',
                 'SIF_MANUAL_INVOICE_OPTIONAL_MAIL_DEV_ENABLED']
            )),
            'already_issued'=>$result['already_issued']??false,
            'receipt_mode'=>$result['receipt_mode']??null,
            'requires_human_bank_check'=>$result['requires_human_bank_check']??null,
            'command_id'=>strtolower($input['command_id']),
            'draft_pdf_base64'=>is_string($result['draft_pdf_base64']??null)&&strlen($result['draft_pdf_base64'])<=6000000?$result['draft_pdf_base64']:null,
            'draft_pdf_available'=>($result['draft_pdf_available']??false)===true,
            'mail_previews'=>is_array($result['mail_previews']??null)?$result['mail_previews']:[],
            'aeat_transmission_enabled'=>is_bool($result['aeat_transmission_enabled']??null)?$result['aeat_transmission_enabled']:null,
            'fiscal_write_performed'=>false];
    } elseif ($action==='ISSUE') {
        require_once $root.'/app/ManualLinkedCollectionSession.php';
        require_once $root.'/app/ManualWorkspaceUc023Session.php';
        if(ManualWorkspaceUc023Session::pending($_SESSION,(string)$identity['actor_id'])!==null
            ||ManualLinkedCollectionSession::pending($_SESSION,(string)$identity['actor_id'])!==null)
            throw new RuntimeException('Recupera primer la comanda vinculada enviada.',409);
        if(array_keys($input)!==['action','command_id','draft',
                'confirmed_fiscal_snapshot','bank_reviewed']
            || !is_string($input['command_id']) || !is_array($input['draft'])
            || ($input['confirmed_fiscal_snapshot']??null)!==true
            || !is_bool($input['bank_reviewed']??null)) {
            throw new InvalidArgumentException('Cal confirmar les dades fiscals i, si escau, el banc',422);
        }
        $local=ManualInvoiceDraftPreview::build(['action'=>'PREVIEW','draft'=>$input['draft']]);
        if($local['operation']['kind']!=='INDEPENDENT'
            || !in_array($local['receipt']['mode'],['BANK_DECLARED','NONE','TPV_INTENT','TPV_HISTORICAL'],true)
            || !in_array($local['send_preference'],['CONTACT','GESTIO'],true)
            || $input['bank_reviewed']!==($local['receipt']['mode']==='BANK_DECLARED')) {
            throw new RuntimeException('Modalitat de cobrament inconsistent amb la revisió',409);
        }
        $commandId=strtolower($input['command_id']);
        $draftHash=ManualInvoiceIssueSessionJournal::fingerprint($input['draft']);
        $fingerprint=ManualInvoiceIssueSessionJournal::reserve(
            $_SESSION,(string)$identity['actor_id'],$commandId,$draftHash
        );
        // Durable one-command reservation BEFORE the remote HMAC dispatch.
        if(session_status()===PHP_SESSION_ACTIVE && !session_write_close())
            throw new RuntimeException('No es pot custodiar la comanda fiscal',503);
        $dispatchStarted=true;
        require_once $root.'/app/SifInternalApiClient.php';
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace(
            (string)$identity['actor_id'],(array)$identity['roles'],
            ['action'=>'ISSUE','command_id'=>$commandId,'draft'=>$input['draft'],
             'expected_fingerprint'=>$fingerprint,
             'confirmed_fiscal_snapshot'=>true,
             'bank_reviewed'=>$input['bank_reviewed']]
        );
        if($local['receipt']['mode']==='TPV_INTENT' && ($result['_http_status']??null)===200 && ($result['ok']??null)===true
            && in_array($result['status']??null,['TPV_PENDING','TPV_REVIEW','TPV_RETIRED','TPV_SETTLED'],true)){
            unset($result['_http_status']);$response=$result;
        }else{
        if(($result['_http_status']??null)!==200
            || ($result['ok']??null)!==true
            || ($result['status']??null)!=='SIF_INDEPENDENT_MANUAL_INVOICE_ISSUED'
            || !is_string($result['uuid_factura']??null)
            || !is_string($result['num_visible']??null)
            || ((in_array($local['receipt']['mode'],['BANK_DECLARED','TPV_HISTORICAL'],true)
                    && !is_string($result['uuid_payment']??null))
                || ($local['receipt']['mode']==='NONE'
                    && ($result['uuid_payment']??null)!==null))
            || ($result['receipt_mode']??null)!==$local['receipt']['mode']) {
            throw new RuntimeException('ACK fiscal incert: consultar el SIF amb la mateixa comanda',503);
        }
        // The session was explicitly released before HMAC dispatch.
        // Reopen only AFTER a confirmed SIF ACK. A failure here must not
        // convert an already issued F1+CHARGE into an error/retry.
        try {
            if(session_status()===PHP_SESSION_NONE && session_start()) {
                ManualInvoiceIssueSessionJournal::markCompleted(
                    $_SESSION,(string)$identity['actor_id'],$commandId
                );
                session_write_close();
            }
        } catch(Throwable $ignored) {
            error_log('INTRA_MANUAL_INVOICE_POSTISSUE_SESSION_COMPLETION_UNAVAILABLE');
        }
        $response=[
            'ok'=>true,'status'=>'SIF_MANUAL_INVOICE_ISSUED',
            'uuid_factura'=>$result['uuid_factura'],
            'uuid_payment'=>$result['uuid_payment']??null,
            'receipt_mode'=>$result['receipt_mode'],
            'payment_status'=>$result['payment_status']??null,
            'economic_position'=>$result['economic_position']??null,
            'payment_url'=>is_string($result['payment_url']??null)?$result['payment_url']:null,
            'num_visible'=>$result['num_visible'],
            'document_status'=>$result['document_status']??'PENDING',
            'pdf_document_id'=>$result['pdf_document_id']??null,
            'aeat_status'=>$result['aeat_status']??'PENDING',
            'aeat_transmission_enabled'=>is_bool($result['aeat_transmission_enabled']??null)?$result['aeat_transmission_enabled']:null,
            'idempotency_reused'=>$result['idempotency_reused']??false,
            'resguard_status'=>$result['resguard_status']??null,
            'mail_worker_configured'=>is_bool($result['mail_worker_configured']??null)?$result['mail_worker_configured']:null,
            'primary_mail'=>$result['primary_mail']??null,
            'mail_sent'=>false,'pdf_attached_to_mail'=>false,
            'command_id'=>$commandId
        ];
        }
    } elseif (in_array($action,['ISSUE_STATUS','TPV_ISSUE_RETRY','CLOSE_ISSUE'],true)) {
        if(array_keys($input)!==['action','command_id']
            || !is_string($input['command_id'])) {
            throw new InvalidArgumentException('Comanda de consulta invàlida',422);
        }
        $commandId=strtolower($input['command_id']);
        ManualInvoiceIssueSessionJournal::statusAllowed(
            $_SESSION,(string)$identity['actor_id'],$commandId
        );
        if($action==='CLOSE_ISSUE')ManualInvoiceIssueSessionJournal::assertClosable($_SESSION,(string)$identity['actor_id'],$commandId);
        require_once $root.'/app/SifInternalApiClient.php';
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace(
            (string)$identity['actor_id'],(array)$identity['roles'],
            ['action'=>match($action){'CLOSE_ISSUE'=>'CLOSE_ISSUE','TPV_ISSUE_RETRY'=>'TPV_ISSUE_RETRY',default=>'STATUS'},'command_id'=>$commandId]
        );
        if($action==='CLOSE_ISSUE'){
            $payRef=$result['reference']??null;
            $closurePayReference=is_string($payRef)&&preg_match('/^[a-f0-9]{16}$/D',$payRef)?$payRef:null;
        }
        if(($result['_http_status']??null)!==200
            || ($result['ok']??null)!==true
            || !in_array($result['status']??null,['ISSUED','NOT_ISSUED','TPV_PENDING','TPV_REVIEW','TPV_RETIRED','ISSUE_CLOSED'],true)) {
            if($action==='CLOSE_ISSUE'){
                $upstream=(int)($result['_http_status']??0);
                $reason=match($upstream){
                    401,403=>'El SIF no autoritza el descart amb la sessió i els permisos actuals.',
                    409=>'El SIF no acredita que l’operació es pugui descartar. Recupera el resultat original.',
                    422=>'El SIF ha rebutjat la validació del descart. Cal revisar l’operació original.',
                    404=>'El servei de descart no està disponible al SIF.',
                    default=>'No es pot confirmar el descart al SIF.',
                };
                throw new RuntimeException($reason,in_array($upstream,[401,403,404,409,422],true)?$upstream:503);
            }
            throw new RuntimeException('No es pot conciliar la comanda SIF',503);
        }
        if($action==='CLOSE_ISSUE' && $result['status']!=='ISSUE_CLOSED')
            throw new RuntimeException('El SIF no acredita el tancament de la comanda',409);
        if($result['status']==='ISSUE_CLOSED'){
            if(($result['command_id']??null)!==$commandId || ($result['can_repeat_issue']??null)!==false
                || ($result['no_fiscal_write']??null)!==true || ($result['no_money_write']??null)!==true)
                throw new RuntimeException('Tancament de comanda no acreditat',409);
            ManualInvoiceIssueSessionJournal::markClosed($_SESSION,(string)$identity['actor_id'],$commandId);
            $response=['ok'=>true,'status'=>'ISSUE_CLOSED','command_id'=>$commandId,
                'can_repeat_issue'=>false,'no_fiscal_write'=>true,'no_money_write'=>true];
        } else {
        if($result['status']==='ISSUED') {
            ManualInvoiceIssueSessionJournal::markCompleted(
                $_SESSION,(string)$identity['actor_id'],$commandId
            );
        }
        if(in_array($result['status'],['TPV_PENDING','TPV_REVIEW','TPV_RETIRED'],true)){unset($result['_http_status']);$response=$result;}else
        $response=['ok'=>true,'status'=>$result['status'],
            'can_repeat_issue'=>false,'command_id'=>$commandId,
            'num_visible'=>$result['num_visible']??null,
            'uuid_factura'=>$result['uuid_factura']??null,
            'document_status'=>$result['document_status']??null,
            'pdf_document_id'=>$result['pdf_document_id']??null,
            'resguard_status'=>$result['resguard_status']??null,
            'mail_worker_configured'=>is_bool($result['mail_worker_configured']??null)?$result['mail_worker_configured']:null,
            'primary_mail'=>$result['primary_mail']??null,
            'receipt_mode'=>$result['receipt_mode']??null,
            'payment_status'=>$result['payment_status']??null,
            'economic_position'=>$result['economic_position']??null,
            'payment_url'=>is_string($result['payment_url']??null)?$result['payment_url']:null,
            'aeat_status'=>$result['fiscal_status']??null,
            'aeat_transmission_enabled'=>is_bool($result['aeat_transmission_enabled']??null)?$result['aeat_transmission_enabled']:null];
        }
    } elseif ($action==='SEND_OPTIONAL') {
        if (array_keys($input)!==['action','command_id','destination']
            || !is_string($input['command_id'])
            || !is_string($input['destination'])
            || !in_array($input['destination'],['CONTACT','GESTIO'],true)) {
            throw new InvalidArgumentException('Destinatari opcional no autoritzat',422);
        }
        $commandId=strtolower($input['command_id']);
        ManualInvoiceIssueSessionJournal::statusAllowed(
            $_SESSION,(string)$identity['actor_id'],$commandId
        );
        require_once $root.'/app/SifInternalApiClient.php';
        $result=SifInternalApiClient::forManualInvoiceWorkspace()->manualInvoiceWorkspace(
            (string)$identity['actor_id'],(array)$identity['roles'],
            ['action'=>'SEND_OPTIONAL','command_id'=>$commandId,
             'destination'=>$input['destination']]
        );
        if (($result['_http_status']??null)!==200
            || ($result['ok']??null)!==true
            || !in_array($result['status']??null,[
                'QUEUED_OR_REUSED','WAIT_DOCUMENT','DELIVERY_UNCERTAIN',
                'ACCEPTED_BY_SMTP','DELIVERY_REQUIRES_REVIEW'
            ],true)) {
            throw new RuntimeException('La notificació fiscal requereix revisar el document o el permís',503);
        }
        $response=[
            'ok'=>true,'status'=>$result['status'],
            'mail_sent'=>false,
            'mail_queued'=>($result['status']==='QUEUED_OR_REUSED'),
            'destination'=>$input['destination'],
            'delivery_status'=>$result['delivery_status']??null,
        ];
    } else {
        throw new InvalidArgumentException('Acció de factura manual no admesa',422);
    }
    http_response_code(200);
    echo json_encode($response,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} catch (Throwable $error) {
    $code=(int)$error->getCode();
    if(!in_array($code,[400,401,403,404,405,409,413,415,422,503],true)) $code=503;
    http_response_code($code);
    $reference=null;
    if(class_exists(ManualInvoicePageDiagnostic::class,false)) {
        $reference=ManualInvoicePageDiagnostic::report($stage,$code,$error);
    } else {
        error_log('INTRA_MANUAL_INVOICE_WORKSPACE '.get_class($error).' '.$code);
    }
    $unavailable=match($stage){
        'AJAX_SEARCH_WEB_CONFIG'=>'No es pot establir la connexió centralitzada de lectura WEB per a aquest entorn.',
        'AJAX_RECEIPT_LOOKUP'=>'No es pot consultar el cobrament al SIF.',
        'AJAX_RECTIFICATION_SEARCH','AJAX_SIF_INVOICE_SEARCH'=>'No es pot consultar la factura original al SIF.',
        'AJAX_RECTIFICATION_WORKSPACE'=>'No es pot validar el circuit de rectificació al SIF.',
        'AJAX_MANUAL_INVOICE_READ'=>'No es pot consultar la factura al SIF.',
        'AJAX_MANUAL_INVOICE_PDF'=>'No es pot obtenir el PDF fiscal del SIF.',
        'AJAX_SIF_PREVIEW'=>'No es pot validar la previsualització fiscal al SIF.',
        'AJAX_LINKED_FISCAL_PREVIEW'=>'No es pot preparar la proposta fiscal vinculada al SIF.',
        'AJAX_SEARCH_WEB'=>'No es pot completar la consulta d’inscripcions WEB.',
        'AJAX_LINKED_SETTLEMENT'=>'No es pot completar la comprovació del cobrament al SIF.',
        'AJAX_COURSE_INVITATION'=>'No es pot obtenir l’enllaç segur de pagament.',
        'AJAX_SIF_DISCOVERY'=>'No es pot comprovar el permís econòmic amb el SIF.',
        'AJAX_SIF_HISTORY'=>'No es poden recuperar les operacions del SIF.',
        'AJAX_DRAFT_PREVIEW'=>'No es pot preparar la previsualització.',
        'AJAX_INDEPENDENT_TRANSFER'=>'No es pot consultar o recuperar la transferència independent al SIF.',
        'AJAX_EXTERNAL_TPV_WORKSPACE'=>'No es pot acreditar o recuperar el TPV extern al SIF.',
        default=>'El servei de factura manual no està disponible.'
    };
    if(in_array($stage,['AJAX_LINKED_SETTLEMENT','AJAX_COURSE_INVITATION'],true)&&$error instanceof ManualLinkedSettlementUnavailable){
        $unavailable.=' Referència PAY: '.$error->payReference.' ('.$error->phase.').';
    }
    $linkedFiscalDiagnostic=$stage==='AJAX_LINKED_FISCAL_PREVIEW'
        ?($linkedFiscalPayReference!==null?' Referència PAY: '.$linkedFiscalPayReference.'.':'').($reference!==null?' Referència: '.$reference:'')
        :'';
    $externalDiagnostic=$stage==='AJAX_EXTERNAL_TPV_WORKSPACE'
        ?($externalPayReference!==null?' Referència PAY: '.$externalPayReference.'.':'').($reference!==null?' Referència: '.$reference:'')
        :'';
    // A failed closure cannot establish that the previously dispatched
    // invoice/payment did not commit. Keep its result unknown and preserve
    // the original journal; expose only validated opaque diagnostic refs.
    $closureUncertain=$stage==='AJAX_SIF_ISSUE_CLOSURE';
    $outcomeUncertain=$dispatchStarted||$closureUncertain;
    $closureDiagnostic=($closurePayReference!==null?' Referència PAY: '.$closurePayReference.'.':'').($reference!==null?' Referència: '.$reference:'');
    if($closureUncertain) {
        $message=($code>=500?'No es pot confirmar el descart al SIF. Comprova el resultat original.':$error->getMessage()).$closureDiagnostic;
    } elseif($stage==='AJAX_EXTERNAL_TPV_WORKSPACE') {
        $message=($dispatchStarted?'Comprova el resultat original al SIF; no tornis a emetre ni registrar el cobrament.':($code>=500?$unavailable:$error->getMessage())).$externalDiagnostic;
    } elseif($stage==='AJAX_RECTIFICATION_WORKSPACE') {
        $message=($dispatchStarted?'Comprova el resultat original al SIF; no tornis a emetre ni registrar el cobrament.':($rectificationDiagnosticMessage??$unavailable))
            .(isset($rectificationPayRef)?' Referència PAY: '.$rectificationPayRef.'.':'').($reference!==null?' Referència: '.$reference:'');
    } elseif($stage==='AJAX_LINKED_FISCAL_PREVIEW') {
        $message=($code>=500?$unavailable:$error->getMessage()).$linkedFiscalDiagnostic;
    } elseif($stage==='AJAX_SIF_PREVIEW') {
        $message=($code>=500?$unavailable:$error->getMessage())
            .($previewPayReference!==null?' Referència PAY: '.$previewPayReference.'.':'')
            .($reference!==null?' Referència: '.$reference:'');
    } elseif($dispatchStarted) {
        $message='Comprova el resultat original al SIF; no tornis a emetre ni registrar el cobrament.';
    } else {
        $message=$code>=500?$unavailable.($reference!==null?' Referència: '.$reference:''):$error->getMessage().(in_array(($action??null),['PREVIEW_SIF','PREVIEW_LINKED_SETTLEMENT','INDEPENDENT_TRANSFER_PREVIEW','INDEPENDENT_TRANSFER_RECOVER'],true)&&$reference!==null?' Referència: '.$reference:'');
    }
    echo json_encode([
        'ok'=>false,
        'status'=>$outcomeUncertain?'ISSUE_OUTCOME_UNCERTAIN':'REQUEST_REJECTED',
        'invoice_issued'=>$outcomeUncertain?null:false,
        'payment_registered'=>$outcomeUncertain?null:false,
        'reconciliation_required'=>$outcomeUncertain,
        'can_repeat_issue'=>false,
        'message'=>$message
    ]+($stage==='AJAX_SIF_PREVIEW'&&$previewBankConflict?['reason_code'=>'BANK_REFERENCE_REVIEW_REQUIRED']:[]),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
} finally {
    if($db instanceof ConnexioIntranet){
        try{$db->closeStmt();}catch(Throwable){}
        $db->desconectarBD();
    }
}



