<?php
declare(strict_types=1);
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
        header('Allow: GET'); throw new RuntimeException('METHOD',405);
    }
    require dirname(__DIR__).'/inc/comprovarSessio.php';
    require_once dirname(__DIR__).'/CourseClosingRead.php';
    $user=CourseClosingRead::authorize((bool)($configOk??false));
    $csrf=$_SESSION['dev_csrf']??null;
    if (!is_string($csrf)||!preg_match('/^[a-f0-9]{64}$/D',$csrf)) throw new RuntimeException('SESSION_REQUIRED',401);
    $_SESSION['dev_seen_at']=time();
    $options=CourseClosingRead::options();
    $e=static fn(string $s):string=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $content='<section id="com007" class="card card-blau"><header class="card-header"><h1 class="title">Tancament de curs - Comunicat</h1></header><div class="card-body"><p class="alert alert-info">Mode de consulta: Moodle i publicació pendents de verificació. No s’envia cap comunicat.</p><form id="com007-search" class="com007-filters">';
    foreach (['any'=>'Any','mes'=>'Mes','hores'=>'Hores'] as $key=>$label) {
        $content.='<label>'.$label.'<select class="form-select" name="'.$key.'" required><option value="">Selecciona</option>';
        if ($key==='hores') $content.='<option value="Tots">Tots</option>';
        foreach($options[$key] as $v) $content.='<option value="'.$e($v).'">'.$e($v).'</option>';
        $content.='</select></label>';
    }
    $content.='<button class="btn btn-primary" type="submit">Cerca</button></form><p id="com007-status" role="status" aria-live="polite"></p><div id="com007-results"></div><dialog id="com007-preview"><h2>Previsualització parcial</h2><p>El nom i l’enllaç de l’aula oberta i les imatges no estan verificats.</p><div id="com007-message"></div><form method="dialog"><button class="btn btn-secondary">Tanca</button></form></dialog></div></section>';
    require_once dirname(__DIR__).'/IntranetDevHome.php';
    require_once dirname(__DIR__).'/IntranetDevAccess.php';
    $db=new ConnexioIntranet();
    try {
        $db->connectarBD();
        $shell=IntranetDevHome::render($db,$user,'','<input type="hidden" name="csrf" value="'.$e($csrf).'">',null,['route'=>CourseClosingRead::ROUTE,'content'=>$content]);
    } finally { $db->desconectarBD(); }
    IntranetDevAccess::renderCourseClosingPortal($shell);
} catch(Throwable $error) {
    $status=in_array((int)$error->getCode(),[401,403,405],true)?(int)$error->getCode():503;
    error_log('COM007_PAGE_FAILED class='.get_class($error).' code='.$error->getCode());
    require_once dirname(__DIR__).'/IntranetErrorPage.php';
    IntranetErrorPage::render($status);
}
