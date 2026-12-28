<?php
declare(strict_types=1);
$root = dirname(__DIR__, 2);
require_once $root.'/IntranetSectionAccess.php';
require_once $root.'/IntranetMutationCsrf.php';
require_once $root.'/IntranetTpvCsvReader.php';
require_once $root.'/IntranetTpvInspection.php';
require_once $root.'/IntranetTpvManualHandoff.php';
require_once $root.'/IntranetTpvIncident.php';
require_once $root.'/inc/comprovarSessio.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
try {
    IntranetMutationCsrf::assertValid('analitzador_tpv', $_SERVER);
    $route='/facturacio/analitzador-tpv/';
    $user=IntranetSectionAccess::authorize((bool)($configOk??false),$route);
    [$actor,$roles]=SifAuthenticatedActor::fromUser($user);
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') throw new InvalidArgumentException('Acció no vàlida.',422);
    if (($_POST['action']??'')==='REPORT_INCIDENT') {
        if (array_diff(array_keys($_POST),['action','incident_token','observations'])||$_FILES)
            throw new InvalidArgumentException('Petició no vàlida.',422);
        $report=IntranetTpvIncident::report($_SESSION,$actor,$_POST['incident_token']??null,
            $_POST['observations']??'', [IntranetTpvIncident::class,'deliver']);
        echo json_encode(['ok'=>true,'report'=>$report],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        return;
    }
    // Reject unknown actions without discarding the active analysis.
    if (($_POST['action']??'')!=='ANALYZE')
        throw new InvalidArgumentException('Acció no vàlida.',422);
    // Only a new analysis invalidates previous references.
    unset($_SESSION['tpv_analysis']);
    IntranetTpvManualHandoff::clear($_SESSION);
    IntranetTpvIncident::clear($_SESSION);
    $file=$_FILES['csv']??null;
    if (!is_array($file)||($file['error']??null)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name']))
        throw new InvalidArgumentException('Fitxer CSV no vàlid.',422);
    $parsed=IntranetTpvCsvReader::read($file['tmp_name']);
    if (count($parsed['rows'])>5000) throw new InvalidArgumentException('Màxim 5.000 registres per consulta.',422);

    require_once $root.'/ConnexioGestio.php';
    require_once $root.'/IntranetTpvLegacyReader.php';
    $historyAvailable=false;
    try {
        $historyReader = new ConnexioGestio();
        try {
            $historyReader->connectarBD();
            $historical=(new IntranetTpvLegacyReader($historyReader))->findMany($parsed['rows']);
            foreach ($parsed['rows'] as $i=>&$row) $row=array_replace($row,$historical[$i]);
            unset($row);
            $historyAvailable=true;
        } finally {
            $historyReader->desconectarBD();
        }
    } catch (Throwable $error) {
        error_log('INTRA_TPV_HISTORY_INSPECTION_UNAVAILABLE class='.get_class($error));
        foreach ($parsed['rows'] as &$row) {
            $row['legacy_status']='NOT_CHECKED';
            $row['invoice_issuance_allowed']=false;
        }
        unset($row);
        $historyAvailable=false;
    }
    $payload=IntranetTpvInspection::payload($parsed['rows']);
    $reply=null;
    if ($payload['rows']) {
        try {
            require_once $root.'/SifInternalApiClient.php';
            $reply=SifInternalApiClient::inspectTpvFileFromRuntime($actor,$roles,$payload);
        } catch (Throwable $error) {
            error_log('INTRA_TPV_SIF_CLIENT_INIT_FAIL class='.get_class($error));
            $reply=['ok'=>false,'_tpv_failure'=>'CLIENT_CONFIG'];
        }
    }
    $result=IntranetTpvInspection::project($parsed['rows'],$reply,$historyAvailable);
    $reportHash=hash_file('sha256',$file['tmp_name']);
    IntranetTpvManualHandoff::remember($_SESSION,$actor,$result,is_string($reportHash)?$reportHash:null);
    IntranetTpvIncident::remember($_SESSION,$actor,$result);
    // Keep the accepted, analyzed original in private storage only. Storage
    // failure does not invalidate the read-only result or allow mutations.
    $csvArchived=false;
    try {
        require_once $root.'/IntranetTpvCsvArchive.php';
        if (!is_string($reportHash)) throw new RuntimeException('TPV_ARCHIVE_HASH');
        IntranetTpvCsvArchive::save($file['tmp_name'],is_string($file['name']??null)?$file['name']:'redsys.csv',$reportHash);
        $csvArchived=true;
    } catch (Throwable $error) {
        $code=preg_match('/^TPV_ARCHIVE_[A-Z_]+$/D',$error->getMessage())===1?$error->getMessage():'TPV_ARCHIVE_FAILED';
        error_log('INTRA_TPV_CSV_ARCHIVE_FAILED code='.$code);
    }
    echo json_encode(['ok'=>true,'result'=>$result,'csv_archived'=>$csvArchived],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    $status=(int)$e->getCode();
    if ($e instanceof InvalidArgumentException && $status===0) $status=422;
    if ($status<400||$status>599) $status=503;
    http_response_code($status);
    echo json_encode(['ok'=>false,'error'=>$status>=500?'Operació temporalment no disponible':$e->getMessage()],JSON_UNESCAPED_UNICODE);
}
