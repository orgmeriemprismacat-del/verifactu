<?php
declare(strict_types=1);

require_once dirname(__DIR__).'/FinalDebtClaimEndpoint.php';
require_once dirname(__DIR__).'/IntranetDevHome.php';
require_once dirname(__DIR__).'/IntranetDevAccess.php';

$buffer=ob_get_level();
try {
    if (($_SERVER['REQUEST_METHOD']??'')!=='GET') throw new RuntimeException('Mètode no permès',405);
    FinalDebtClaimEndpoint::assertRuntime();
    [$user,$editable]=Uc012DefaulterAccess::openFinal();
    $_SESSION['dev_seen_at']=time();
    $token=$editable?IntranetMutationCsrf::token(ClaimLegacyMutationGuard::CSRF_SCOPE):'';
    $logout=$_SESSION['dev_csrf']??null;
    if (!is_string($logout)||$logout==='') throw new RuntimeException('Sessió DEV incompleta',401);
    $canReconcile=Uc012DefaulterAccess::canViewDefaulters($user);
    $escape=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    ob_start();
    require dirname(__DIR__,2).'/templates/facturacio/reclamacio-final.php';
    $content=(string)ob_get_clean();
    $db=new ConnexioIntranet();
    try {
        $db->connectarBD();
        $shell=IntranetDevHome::render($db,$user,'','<input type="hidden" name="csrf" value="'.$escape($logout).'">',null,
            ['route'=>FinalDebtClaimEndpoint::PAGE,'content'=>$content]);
    } finally { $db->desconectarBD(); }
    IntranetDevAccess::renderFinalClaimPortal($shell);
} catch(Throwable $e) {
    while (ob_get_level()>$buffer) ob_end_clean();
    $code=(int)$e->getCode(); http_response_code(in_array($code,[401,403,405,503],true)?$code:503);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot obrir la reclamació final amb aquesta sessió o configuració.';
}
