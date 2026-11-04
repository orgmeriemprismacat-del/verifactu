<?php

declare(strict_types=1);
require_once (is_file(__DIR__ . '/../app/PrismaWebLayout.php') ? __DIR__ . '/../app/PrismaWebLayout.php' : __DIR__ . '/PrismaWebLayout.php');


require_once PrismaWebLayout::path('WithdrawnDebtPaySession.php');
require_once PrismaWebLayout::path('SifWithdrawnDebtCheckoutClient.php');

header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Content-Type: text/html; charset=utf-8');

try {
    WithdrawnDebtPaySession::start();
    $candidate = $_GET['token'] ?? null;
    if (is_string($candidate) && $candidate !== '') {
        WithdrawnDebtPaySession::storeToken($candidate);
        header('Location: /deute-baixa', true, 303);
        return;
    }
    if ($_GET !== []) {
        header('Location: /deute-baixa', true, 303);
        return;
    }
    $token = WithdrawnDebtPaySession::token();
    $preview = (new SifWithdrawnDebtCheckoutClient())->preview($token);
    $billing = $preview['billing'] ?? null;
    $amount = $preview['amount'] ?? null;
    $hash = $preview['billing_fingerprint'] ?? null;
    if (($preview['read_only'] ?? null) !== true
        || ($preview['can_start_redsys'] ?? null) !== false
        || !is_array($billing) || !is_string($amount)
        || preg_match('/^(?:0|[1-9]\d{0,9})\.\d{2}$/D', $amount) !== 1
        || !is_string($hash) || preg_match('/^[0-9a-f]{64}$/D', $hash) !== 1
    ) {
        throw new RuntimeException('Withdrawn course fiscal preview is incomplete');
    }
    WithdrawnDebtPaySession::storeBillingHash($hash);
} catch (Throwable $e) {
    error_log('Withdrawn debt PAY preview unavailable: ' . get_class($e));
    http_response_code(409);
    echo 'Aquest enllaç no està disponible. Contacta amb secretaria.';
    return;
}
$esc = static fn(mixed $value): string =>
    htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Confirmar facturació · Deute del curs original</title>
<style>
body{font-family:system-ui,-apple-system,sans-serif;max-width:760px;margin:1.8rem auto;padding:1rem;color:#263443;line-height:1.5}
main{border:1px solid #ced4da;border-radius:10px;padding:1.5rem;background:#fff}
label{display:block;margin:1rem 0;font-weight:600}input[type=text]{display:block;padding:.7rem;width:96%;font:inherit;border:1px solid #929ba5;border-radius:5px}
p.important{padding:1rem;border-left:3px solid #556f94;background:#f5f7fa}
button{padding:.8rem 1.2rem;font:inherit;border:0;border-radius:6px;background:#254e91;color:#fff}
</style>
</head>
<body>
<main>
<h1>Confirmar les dades de facturació</h1>
<p>Estàs pagant el pendent associat al curs original del qual es va registrar la baixa. Aquesta acció no reactiva la inscripció.</p>
<p><strong>Factura:</strong> <?= $esc($preview['invoice_number'] ?? '') ?></p>
<p><strong>Import pendent a pagar:</strong> <?= $esc($amount) ?> €</p>
<h2>Destinatari fiscal de la factura ja emesa</h2>
<p><?= $esc($billing['name'] ?? '') ?> · <?= $esc($billing['nif'] ?? '') ?></p>
<p><?= $esc($billing['address'] ?? '') ?>,
<?= $esc($billing['cp'] ?? '') ?>
<?= $esc($billing['city'] ?? '') ?>
(<?= $esc($billing['province'] ?? '') ?>)
· <?= $esc($billing['country'] ?? '') ?></p>
<p class="important">Si les dades fiscals no són correctes, no continuïs. Contacta amb secretaria:
no es pot canviar una factura ja emesa des d'aquest formulari.</p>
<h2>Persona que efectua el pagament</h2>
<form action="/deute-baixa-confirmar" method="post" autocomplete="on">
<input type="hidden" name="csrf_token" value="<?= $esc(WithdrawnDebtPaySession::csrf()) ?>">
<label>Nom i cognoms o raó social del pagador
<input type="text" name="payer_name" maxlength="150" required autocomplete="name"></label>
<label>NIF/CIF del pagador
<input type="text" name="payer_document" maxlength="20" required></label>
<label>
<input type="checkbox" name="confirm_billing" value="1" required>
Confirmo que les dades de facturació mostrades corresponen a la factura existent i
que les dades del pagador que he declarat són correctes.
</label>
<button type="submit">Continuar a pagament segur</button>
</form>
<p>La confirmació no és un cobrament. Només Redsys pot confirmar la transacció.</p>
</main>
</body>
</html>
