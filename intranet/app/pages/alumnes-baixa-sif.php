<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceReadContext.php';
require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceMutationAuthorization.php';
require_once dirname(__DIR__, 2) . '/app/EnrollmentCancellationRuntime.php';
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
$user = $intranet = null;
try {
    if (getenv('SIF_ENROLLMENT_CANCELLATION_UI_ENABLED') !== '1') { throw new RuntimeException('El circuit de baixa no està habilitat', 503); }
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
    LegacyInvoiceMutationAuthorization::assertCanEdit($user, $intranet, '/alumnes/mostrar-alumne/');
    if (EnrollmentCancellationRuntime::transitionalEnabled()) {
        http_response_code(409);
        header('Content-Type: text/html; charset=utf-8');
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8"><title>Baixa de curs · PrisMa</title></head>'
            . '<body><main><h1>Baixa de curs</h1><p>El circuit de baixa transitori es gestiona des de la matrícula de l’alumne. '
            . 'Si hi ha una baixa iniciada, recupera la mateixa preparació.</p>'
            . '<p><a href="/alumnes/mostrar-alumne/">Obrir Consulta alumne</a></p></main></body></html>';
        return;
    }
    $_SESSION['csrf_alumnes_lifecycle'] ??= bin2hex(random_bytes(32));
    $token = $_SESSION['csrf_alumnes_lifecycle'];
    $id = filter_var($_GET['id_insc'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 0;
} catch (Throwable $error) {
    $status = (int) $error->getCode(); http_response_code($status >= 400 && $status <= 599 ? $status : 500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'No es pot obrir la gestió de baixes amb aquesta sessió o configuració.';
    return;
} finally { LegacyInvoiceReadContext::persist($user, $intranet); }
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="csrf-token-alumnes-lifecycle" content="<?= htmlspecialchars($token, ENT_QUOTES, 'UTF-8') ?>">
<title>Gestionar una baixa · PrisMa</title>
<style>
body{font:16px/1.5 system-ui,sans-serif;color:#173043;background:#f4f7f9;margin:0}main{max-width:850px;margin:3rem auto;padding:2rem;background:white;border-radius:12px}h1{margin-top:0}label{display:block;margin-top:.75rem}input,select,textarea,button{font:inherit;box-sizing:border-box;padding:.6rem;border:1px solid #9eafba;border-radius:5px}input:not([type=checkbox]),select,textarea{width:100%}button{cursor:pointer;background:#165d76;color:white;margin-top:1rem}.disabled{opacity:.5;pointer-events:none}.border,.alert{padding:1rem;margin:1rem 0;border:1px solid #c8d3da;border-radius:6px}.alert-danger{background:#fff1f0}.alert-warning{background:#fff7df}.alert-success{background:#edf8ee}.small{font-size:.9rem}.row{display:flex;flex-wrap:wrap;gap:1rem}.row>div{flex:1;min-width:200px}a{color:#165d76}input[type=checkbox]{margin-right:.5rem}
</style><script defer src="/js/alumnes-baixa-sif.js?ver=uc006-20261027"></script></head>
<body><main><a href="/alumnes/mostrar-alumne/">Tornar a la consulta d’alumnes</a>
<h1>Gestionar una baixa</h1>
<p>Revisa la destinació dels imports cobrats i la situació de les factures abans d’aplicar la baixa. El deute pendent no s’anul·la automàticament.</p>
<form method="get"><label for="enrollment-search">Número d’inscripció</label><input id="enrollment-search" name="id_insc" type="number" min="1" required value="<?= $id ?: '' ?>"><button type="submit">Consultar inscripció</button></form>
<?php if ($id): ?>
<section id="modalDonarBaixa" aria-label="Decisió de baixa"><div class="modal-body">
<div id="dades-baixa-inscripcio"><p>Inscripció <strong id="id-baixa"><?= $id ?></strong></p></div>
<div id="dades-baixa-motiu"><label for="motiu-baixa">Motiu de baixa</label><textarea id="motiu-baixa" maxlength="80" required></textarea></div>
<label><input id="no-enviar-correu-alumne-baixa" type="checkbox">No enviar la notificació a l’alumne</label>
</div><button type="button" class="confirma-baixa disabled" aria-disabled="true">Confirmar la baixa</button></section>
<?php endif; ?></main></body></html>
