<?php
declare(strict_types=1);
require_once (is_file(__DIR__.'/../app/PrismaWebLayout.php')
    ? __DIR__.'/../app/PrismaWebLayout.php' : __DIR__.'/PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/Uc020bPendingConfirmationSession.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; img-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}
$receipt = null;
try {
    $receipt = Uc020bPendingConfirmationSession::read();
} catch (Throwable) {
    $receipt = null;
}
if ($receipt === null) {
    http_response_code(403);
}
$confirmed = $receipt !== null;
$reference = $confirmed ? (string)$receipt['id_insc'] : '';
$notice = $confirmed ? $receipt['notice'] : 'PENDING';
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow,noarchive">
<title><?= $confirmed ? 'Matrícula pendent de verificació' : 'Confirmació no disponible' ?> · PrisMa</title>
<style>
:root { color-scheme: light; }
* { box-sizing: border-box; }
body { margin: 0; background: #f6f8fc; font: 16px/1.6 system-ui,-apple-system,"Segoe UI",Arial,sans-serif; color: #263547; }
header { background: #fff; border-bottom: 1px solid #e4e9f1; padding: 20px max(24px,calc((100% - 980px)/2)); }
.brand { color: #496baa; font-size: 24px; font-weight: 700; letter-spacing: -.03em; text-decoration: none; }
main { max-width: 760px; margin: 54px auto; padding: 0 20px; }
article { background: #fff; border: 1px solid #e5ebf3; border-radius: 14px; padding: clamp(24px,5vw,48px); box-shadow: 0 10px 30px rgb(42 68 108 / 6%); }
.kicker { color: #496baa; font-size: 13px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
h1 { font-size: clamp(26px,5vw,34px); line-height: 1.2; letter-spacing: -.025em; margin: 12px 0 20px; }
p { margin: 0 0 16px; }
.note { border-left: 3px solid #496baa; padding: 12px 16px; margin: 25px 0; background: #f5f8fd; }
.meta { font-size: 14px; color: #52627a; }
a { color: #315b9b; }
button,a { outline-offset: 3px; }
footer { max-width: 760px; margin: 20px auto; padding: 0 20px 34px; font-size: 13px; color: #63738c; }
</style>
</head>
<body>
<header><span class="brand">PrisMa</span></header>
<main>
<article>
<?php if ($confirmed): ?>
<p class="kicker">Sol·licitud rebuda</p>
<h1>Matrícula pendent de verificació</h1>
<p>Hem registrat la teva sol·licitud d'inscripció i <strong>hem rebut el document acreditatiu</strong>. L'hem desat en custòdia privada perquè Secretaria pugui revisar-lo.</p>
<p>Quan Secretaria hagi comprovat la documentació i resolt el descompte, t'informarem dels passos següents per completar la matrícula.</p>
<div class="note"><strong>Encara no has de fer cap pagament.</strong> No hi ha plaça reservada, cobrament ni factura. Rebràs les indicacions de pagament només quan pertoqui.</div>
<p class="meta">Referència de la sol·licitud: <?= htmlspecialchars($reference, ENT_QUOTES, 'UTF-8') ?></p>
<?php if ($notice === 'DEV_REDIRECTED'): ?>
<p class="meta">En aquest entorn de proves, els correus s'han enviat exclusivament a la bústia de prova configurada, no a l'adreça real de l'alumne.</p>
<?php elseif ($notice === 'MOCKED'): ?>
<p class="meta">El correu està simulat en aquest entorn de desenvolupament i no s'ha enviat a cap destinatari.</p>
<?php elseif ($notice !== 'ACCEPTED'): ?>
<p class="meta">La notificació per correu encara no està confirmada. La matrícula i el document continuen registrats; no tornis a iniciar la inscripció.</p>
<?php endif; ?>
<?php else: ?>
<p class="kicker">Accés restringit</p>
<h1>No podem recuperar aquesta confirmació</h1>
<p>Aquesta pàgina només es mostra després de registrar i custodiar el document d'una matrícula pendent. Si ja has completat la sol·licitud, no tornis a enviar-la: contacta amb Secretaria perquè en comprovi l'estat.</p>
<?php endif; ?>
<p>Per a qualsevol consulta, contacta amb <a href="mailto:secretaria@prisma.cat">Secretaria PrisMa</a>.</p>
</article>
</main>
<footer>Associació per al Desenvolupament Infantil i Familiar PrisMa</footer>
</body>
</html>
