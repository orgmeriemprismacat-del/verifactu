<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
if (($_SERVER['REQUEST_METHOD']??'')!=='GET') {http_response_code(405);echo 'Mètode no permès.';return;}
if (getenv('SIF_UC082_ENABLED')!=='1') {http_response_code(503);echo 'La consulta de lots no està disponible.';return;}

use Prisma\Sif\Domain\UuidGenerator;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\LegacyReconciliationReadController;

try {
    if(!is_file(dirname(__DIR__,3).'/src/autoload.php') || !is_file(dirname(__DIR__,3).'/config/sif.php')) {
        throw new RuntimeException('Incomplete bootstrap');
    }
    require dirname(__DIR__,3).'/src/autoload.php';
    $config=require dirname(__DIR__,3).'/config/sif.php';
    $session=new IncidentPanelSession((string)($config['panel']['session_name']??'SIFPANELSESSID'));
    $session->start();
    LegacyReconciliationReadController::actor($session->actor(),
        explode(',',(string)getenv('SIF_UC082_READ_ROLES')),(string)($config['env']??''),
        'SIF_PANEL',(new UuidGenerator())->generate());
    $csrf=$session->csrfToken();
    session_write_close();
}catch(Throwable $e){
    http_response_code((int)$e->getCode()===401?401:($e instanceof DomainException||(int)$e->getCode()===403?403:503));
    echo 'Cal obrir el panell SIF des de la intranet i disposar de permís de consulta de lots.';return;
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Comprovacions SIF–WEB | PrisMa</title><link rel="stylesheet" href="./style.css"></head>
<body><header><a href="../incidencies/">SIF PrisMa</a><span>Comprovacions SIF–WEB</span></header>
<main id="reconciliation-app" data-csrf="<?=htmlspecialchars($csrf,ENT_QUOTES,'UTF-8')?>">
<section class="heading"><div><h1>Lots de comprovació</h1><p>Consulta les captures, les diferències registrades i els reintents de cada lot.</p></div>
<button id="refresh" type="button">Actualitzar</button></section>
<p class="notice">Un inventari registrat no confirma que els imports estiguin conciliats. Les incidències es revisen al seu expedient.</p>
<p id="message" role="status" aria-live="polite"></p>
<section class="card"><h2>Lots registrats</h2><div class="table-wrap"><table>
<thead><tr><th>Lot</th><th>Inici</th><th>Estat de l’inventari</th><th>Elements previstos</th><th></th></tr></thead>
<tbody id="runs"></tbody></table></div><button id="more" type="button" hidden>Carregar més lots</button></section>
<section id="detail" class="card" hidden><h2>Detall del lot</h2><p id="run-id" class="identifier"></p>
<p id="capture-info"></p><p id="review-info"></p><a href="../incidencies/">Obrir el panell d’incidències</a>
<div class="table-wrap"><table><thead><tr><th>Inscripció</th><th>Document observat</th><th>Resultat de la comprovació</th><th>Revisió</th></tr></thead><tbody id="items"></tbody></table></div>
<h3>Comprovacions posteriors</h3><ul id="rechecks"></ul></section>
</main><script src="./app.js" defer></script></body></html>
