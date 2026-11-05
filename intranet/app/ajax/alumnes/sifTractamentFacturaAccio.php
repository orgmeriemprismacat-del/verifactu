<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
require_once dirname((dirname(__DIR__, 3) . '/ajax/alumnes'),2).'/InvoiceTreatmentWorkflowRuntime.php';
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='POST') {header('Allow: POST');throw new RuntimeException('POST required',405);}
    if (strtolower(trim(explode(';',(string)($_SERVER['CONTENT_TYPE']??''))[0]))!=='application/json') throw new RuntimeException('JSON required',415);
    $body=file_get_contents('php://input',false,null,0,32769);
    if (!is_string($body)||strlen($body)>32768) throw new RuntimeException('Body too large',413);
    try {$input=json_decode($body,true,16,JSON_THROW_ON_ERROR);} catch(JsonException){throw new RuntimeException('Invalid JSON',422);}
    if(!is_array($input)||array_is_list($input)) throw new RuntimeException('Object required',422);
    $actor=InvoiceTreatmentWorkflowRuntime::authorize();
    $uuid=InvoiceTreatmentReview::uuid($input['uuid_factura']??null);
    if(($input['action']??null)!=='context') SifRectificationAccess::assertCsrf($_SERVER);
    // Session is held until the action completes, preventing local double-click races.
    $actorId=$actor['actor_id']; $roles=$actor['roles'];
    if(!isset($_SESSION['invoice_treatment_workflow'][$actorId][$uuid])) {
        if(count($_SESSION['invoice_treatment_workflow'][$actorId]??[])>=20) throw new RuntimeException('Too many active reviews',409);
        $_SESSION['invoice_treatment_workflow'][$actorId][$uuid]=[];
    }
    $state=&$_SESSION['invoice_treatment_workflow'][$actorId][$uuid];
    $result=InvoiceTreatmentWorkflow::dispatch($uuid,$input,$state,
        static fn(string $id):array=>InvoiceTreatmentReviewRuntime::view($actorId,$roles,$id),
        static fn(array $request):array=>InvoiceTreatmentWorkflowRuntime::gateway($actorId,$roles,$request),
        getenv('SIF_UC005_RECTIFICATION_UI_ENABLED')==='1');
    if(($input['action']??'')==='context') $result['csrf']=SifRectificationAccess::csrfToken();
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
} catch(Throwable $error) {
    $code=(int)$error->getCode();$status=in_array($code,[401,403,404,405,409,413,415,422,502,503],true)?$code:503;
    http_response_code($status);
    $specific = match ($error->getMessage()) {
        'UC074_SOURCE_TYPE_NOT_SUPPORTED'=>'Aquest tipus o estat de factura requereix un altre tractament fiscal.',
        'UC074_ORIGINAL_LINES_UNAVAILABLE'=>'Falten línies fiscals originals verificables. Cal revisió; no es reconstrueixen des d’un total.',
        'UC074_CONTACT_ONLY'=>'El canvi només afecta el contacte. No es proposa una rectificativa automàtica; cal revisar el tractament.',
        default=>null,
    };
    echo json_encode(['ok'=>false,'error'=>$specific ?? match($status){
        409=>'La proposta, la font o el resultat han canviat. Consulta l’estat abans de continuar.',
        422=>'Revisa les dades i els fets. Aquest cas pot requerir revisió fiscal.',
        401,403=>'No tens autorització vigent per a aquesta acció.',
        default=>'El tractament no està disponible o el resultat és incert. Consulta l’estat; no es reenvia automàticament.',
    }],JSON_UNESCAPED_UNICODE);
}
