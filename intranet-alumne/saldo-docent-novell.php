<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
if(($_SERVER['REQUEST_METHOD']??null)!=='GET'){
    header('Allow: GET');http_response_code(405);exit('No disponible.');
}
if(getenv('UC111_PORTAL_BALANCE_ENABLED')!=='1'){
    http_response_code(404);exit('No disponible.');
}
try{
    require_once __DIR__.'/inc/CampusPaymentSession.php';
    $root=getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot=is_string($root)?realpath($root):false;
    if($codeRoot===false||!str_starts_with($codeRoot,'/'))throw new RuntimeException('UNAVAILABLE');
    foreach(['inc/Uc106VerifiedCampusAccess.php','inc/ExistingCoursePaymentAccess.php',
             'inc/PrismaPayUrls.php','inc/WebDatabaseConfig.php','CourseCheckoutToken.php'] as $file){
        if(!is_file($codeRoot.'/'.$file)||!is_readable($codeRoot.'/'.$file)){
            throw new RuntimeException('UNAVAILABLE');
        }
    }
    require_once $codeRoot.'/inc/Uc106VerifiedCampusAccess.php';
    $principal=CampusPaymentSession::principal();
    if(!function_exists('sesskey') || ($csrf=(string)sesskey())===''){
        throw new RuntimeException('UNAVAILABLE');
    }
    $db=ExistingCoursePaymentAccess::connect();
    try {$courses=Uc106VerifiedCampusAccess::courses($db,$principal);}
    finally {$db->close();}
    $courses=array_values(array_filter($courses,static fn(array $course):bool=>
        ($course['CURS']??null)==='JASOM'
        && in_array((string)($course['INSC CURS']??''),['0','1'],true)
        && in_array((string)($course['IDPAG_UNIQUE']??''),['1'],true)
    ));
}catch(Throwable $ignored){http_response_code(503);exit('No es pot consultar el saldo. Contacta amb secretaria.');}
$h=static fn(mixed $v):string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html><html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Saldo promocional JASOM · PrisMa</title><script defer src="js/uc111-novice-balance.js"></script></head>
<body data-uc111-balance-sesskey="<?= $h($csrf) ?>">
<main><h1>Saldo promocional de docent novell</h1>
<p>La validació no genera saldo automàticament. Només apareix després del cobrament íntegre i conciliat del curs JASOM.</p>
<p id="uc111-balance-status" role="status" aria-live="polite"></p>
<?php if($courses===[]): ?><p>No hi ha cap matrícula JASOM vinculada i verificable per a aquesta consulta. Contacta amb secretaria si falta una vinculació.</p>
<?php else: ?>
<?php foreach($courses as $c): ?><section>
<h2>JASOM · <?= $h($c['MES']) ?>/<?= $h($c['ANY']) ?></h2>
<button type="button" data-uc111-balance-id="<?= $h($c['ID']) ?>">Consultar el saldo</button>
</section><?php endforeach; ?>
<?php endif; ?>
<div id="uc111-balance-result" aria-live="polite"></div>
</main></body></html>
