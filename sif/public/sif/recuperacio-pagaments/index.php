<?php
declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\IncidentPanelSession;
use Prisma\Sif\Http\PrivatePaymentRecoveryAccess;
use Prisma\Sif\Service\PrivatePaymentRecoveryService;
use Prisma\Sif\Service\CourseIntentDiagnosticReason;

header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; script-src 'none'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
$e = static fn(mixed $v): string => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
try {
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $session = new IncidentPanelSession((string) ($config['panel']['session_name'] ?? 'SIFPANELSESSID'));
    $session->start();
    $actor = $session->actor();
    PrivatePaymentRecoveryAccess::assertAllowed($actor);
    $csrf = $session->csrfToken();
} catch (Throwable) {
    http_response_code(403);
    echo 'Accés no autoritzat. Obre el panell SIF des de la intranet.';
    return;
}

$rows = []; $message = ''; $preview = null;
$kind = 'idpag'; $value = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $session->assertCsrf(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : '');
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        $service = new PrivatePaymentRecoveryService(ConnectionFactory::make($config), $actor);
        if ($action === 'search') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $kind = is_string($_POST['kind'] ?? null) ? $_POST['kind'] : '';
            $value = is_string($_POST['value'] ?? null) ? trim($_POST['value']) : '';
            $rows = $service->search($kind, $value);
            if ($rows === []) $message = 'No s’han trobat intents.';
        } elseif ($action === 'preview') {
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $order = is_string($_POST['order'] ?? null) ? $_POST['order'] : '';
            if (!$service->recover($order, true)) throw SifException::conflict('Selected refused bank order changed');
            $rows = $service->search('order', $order);
            $preview = ['order' => $order, 'token' => bin2hex(random_bytes(32)), 'expires' => time()+300,
                'actor' => $actor['actor_id']];
            $_SESSION['sif_private_payment_recovery_preview'] = $preview;
            $message = 'Prova bancària i comercial correcta. No s’ha modificat cap registre.';
        } elseif ($action === 'apply') {
            $saved = $_SESSION['sif_private_payment_recovery_preview'] ?? null;
            unset($_SESSION['sif_private_payment_recovery_preview']);
            $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
            $order = is_string($_POST['order'] ?? null) ? $_POST['order'] : '';
            if (!is_array($saved) || ($saved['expires'] ?? 0) < time()
                || ($saved['actor'] ?? null) !== $actor['actor_id']
                || ($saved['order'] ?? null) !== $order
                || !hash_equals((string) $saved['token'], $token)
                || ($_POST['confirm'] ?? null) !== '1') {
                throw SifException::forbidden('Recovery confirmation expired');
            }
            if (!$service->recover($order, false)) throw SifException::conflict('Selected refused bank order changed');
            $message = 'Intent retirat. Es conserva el KO bancari. L’alumne pot iniciar el checkout habitual, subjecte a les seves validacions.';
            $rows = $service->search('order', $order);
        } else {
            throw SifException::validation('Unknown recovery action');
        }
    } catch (Throwable $error) {
        $reference = bin2hex(random_bytes(8));
        $reason = $error instanceof SifException
            ? CourseIntentDiagnosticReason::fromMessage($error->getMessage()) : 'RUNTIME_FAILURE';
        error_log('SIF_PRIVATE_PAYMENT_RECOVERY_FAILED trace='.$reference.' reason='.$reason);
        $message = 'No s’ha pogut acreditar el resultat de l’acció. Consulta de nou l’ordre abans de reintentar. Motiu: '.$reason.'. Referència: '.$reference;
        $preview = null;
        unset($_SESSION['sif_private_payment_recovery_preview']);
    }
}
?>
<!doctype html>
<html lang="ca"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Recuperació de pagaments | SIF PrisMa</title><link rel="stylesheet" href="../incidencies/style.css"></head>
<body><header class="topbar"><strong>SIF PrisMa / Recuperació de pagaments</strong><a href="../incidencies/">Tornar al panell SIF</a></header>
<main class="shell">
<section class="panel"><h1>Recuperació de pagaments</h1>
<p>Accés privat · DEV. Consulta per IDPAG o DS_ORDER. La retirada només està habilitada per a denegacions CURS que superin la prova bancària i comercial canònica. La resta de canals són de consulta.</p>
<form method="post" class="action-card">
<input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="search">
<label>Cercar per <select name="kind"><option value="idpag" <?= $kind==='idpag'?'selected':'' ?>>IDPAG</option><option value="order" <?= $kind==='order'?'selected':'' ?>>DS_ORDER</option></select></label>
<label>Identificador <input name="value" required maxlength="12" value="<?= $e($value) ?>"></label>
<button class="button primary" type="submit">Cercar</button></form>
<p role="status"><?= $e($message) ?></p></section>
<?php if ($rows !== []): ?>
<section class="panel"><h2>Intents trobats</h2><div class="table-wrap"><table>
<thead><tr><th>DS_ORDER</th><th>IDPAG</th><th>Origen</th><th>Import</th><th>Intent</th><th>Banc</th><th>Signatura</th><th>Cobraments / cua / claims</th><th>Retirada</th><th>Acció</th></tr></thead><tbody>
<?php foreach ($rows as $row): ?>
<tr><td><?= $e($row['DS_ORDER']) ?></td><td><?= $e($row['IDPAG']) ?></td><td><?= $e($row['SOURCE_TYPE']) ?></td>
<td><?= $e($row['EXPECTED_AMOUNT'].' '.$row['CURRENCY']) ?></td><td><?= $e($row['INTENT_STATUS']) ?></td>
<td><?= $e(($row['BANK_STATUS'] ?? 'Sense resposta').' '.($row['RESPONSE_CODE'] ?? '')) ?></td>
<td><?= (int) $row['SIGNATURE_VALID']===1?'Vàlida':'No acreditada' ?></td>
<td><?= $e($row['PAYMENT_ROWS'].' / '.$row['QUEUE_ROWS'].' / '.$row['CLAIM_ROWS']) ?></td><td><?= $e($row['RETIREMENT_ROWS']) ?></td>
<td><?php if (PrivatePaymentRecoveryService::candidate($row)): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="preview"><input type="hidden" name="order" value="<?= $e($row['DS_ORDER']) ?>"><button type="submit" class="button">Verificar recuperació</button></form>
<?php else: ?>Consulta / revisió<?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div></section><?php endif; ?>
<?php if ($preview !== null): ?>
<section class="panel"><h2>Confirmar retirada de l’intent <?= $e($preview['order']) ?></h2>
<p>Es revalidarà tot sota els bloquejos del SIF. No es crearà cap cobrament, factura ni DS_ORDER nou. La notificació bancària es conserva.</p>
<form method="post" class="action-card"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="apply"><input type="hidden" name="order" value="<?= $e($preview['order']) ?>"><input type="hidden" name="token" value="<?= $e($preview['token']) ?>">
<label><input type="checkbox" name="confirm" value="1" required> Confirmo la retirada d’aquest intent, no un nou cobrament.</label>
<button type="submit" class="button primary">Desbloquejar pagament</button></form></section><?php endif; ?>
</main></body></html>
