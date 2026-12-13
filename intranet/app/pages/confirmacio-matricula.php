<?php
declare(strict_types=1);
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET','POST'], true)) {
        header('Allow: GET, POST');
        throw new RuntimeException('UC107_RECOVERY_METHOD_NOT_ALLOWED', 405);
    }
    require_once dirname(__DIR__, 2) . '/app/LegacyInvoiceReadContext.php';
    require_once dirname(__DIR__, 2) . '/app/SifAuthenticatedActor.php';
    require_once dirname(__DIR__, 2) . '/app/IntranetMutationCsrf.php';
    [$user] = LegacyInvoiceReadContext::open('/alumnes/mostrar-alumne/');
    [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
    // Do not render an actionable form until the approved cutover is enabled.
    if (getenv('UC107_CONFIRMATION_RECOVERY_ENABLED') !== '1') {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
    }
    // Staff authorization is checked when the form is rendered AND on POST;
    // the signed WEB endpoint independently repeats the role check.
    $root = getenv('PRISMA_COURSE_ACCESS_CODE_ROOT');
    $codeRoot = is_string($root) ? realpath($root) : false;
    if ($codeRoot === false || !str_starts_with($codeRoot, '/')) {
        throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
    }
    foreach (['inc/PrismaPayUrls.php','inc/Uc107RecoverySignedProtocol.php',
        'inc/Uc107RecoveryPrivateClient.php'] as $file) {
        if (!is_file($codeRoot . '/' . $file) || !is_readable($codeRoot . '/' . $file)) {
            throw new RuntimeException('UC107_RECOVERY_UNAVAILABLE', 503);
        }
    }
    require_once $codeRoot . '/inc/Uc107RecoveryPrivateClient.php';
    if (!Uc107RecoveryPrivateClient::staffAuthorized($roles)) {
        throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
    }

    if ($post) {
        // A CSRF-protected POST, NOT a GET that issues sensitive credentials.
        $fetchSite = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? null;
        if ($fetchSite !== null && $fetchSite !== 'same-origin') {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
        }
        $host = $_SERVER['HTTP_HOST'] ?? '';
        $origin = $_SERVER['HTTP_ORIGIN'] ?? null;
        if (!is_string($host) || !preg_match('/^[a-z0-9.-]+$/Di', $host)
            || !is_string($origin) || !hash_equals('https://' . $host, $origin)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 403);
        }
        IntranetMutationCsrf::assertValid('uc107confirmation', $_SERVER);
        $reference = $_POST['verificationRef'] ?? null;
        if (!is_string($reference)) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AUTHORIZED', 422);
        }
        $rawId = $_POST['idInsc'] ?? null;
        if (!is_string($rawId) || preg_match('/^[1-9][0-9]*$/D', $rawId) !== 1) {
            throw new RuntimeException('UC107_RECOVERY_NOT_AVAILABLE', 409);
        }
        $url = Uc107RecoveryPrivateClient::secretary(
            $actor, $roles, $rawId, $reference,
            ($_POST['verified'] ?? null) === '1'
        );
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>true,'url'=>$url], JSON_THROW_ON_ERROR);
        return;
    }
    $csrf = IntranetMutationCsrf::token('uc107confirmation');
} catch (Throwable $error) {
    $status = (int)$error->getCode();
    http_response_code(in_array($status, [401,403,405,409,422], true) ? $status : 503);
    header('Content-Type: ' . ($post ? 'application/json' : 'text/plain') . '; charset=utf-8');
    if ($post) {
        echo '{"ok":false,"message":"No es pot generar la confirmació. Revisa el cas amb secretaria."}';
    } else {
        echo 'No es pot accedir al servei de confirmacions.';
    }
    return;
}

$html = static fn(mixed $value): string =>
    htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Recuperar confirmació de matrícula · Secretaria</title>
<script defer src="/js/uc107-confirmation-secretary.js"></script>
<?php if (class_exists('IntranetDevPresence', false)) echo IntranetDevPresence::pageTag(); ?>
</head>
<body>
<main>
<h1>Recuperar una confirmació de matrícula</h1>
<p>Comprova la identitat de l'alumne amb el procediment de secretaria i localitza la matrícula original. Aquesta operació no crea ni modifica matrícules ni cobraments.</p>
<form id="uc107-secretary-form" method="post" data-csrf="<?= $html($csrf) ?>">
<label>Identificador intern de matrícula <input name="idInsc" required inputmode="numeric" pattern="[1-9][0-9]*"></label>
<label>Referència de verificació de secretaria (sense DNI ni dades personals) <input name="verificationRef" required minlength="3" maxlength="100" pattern="[A-Za-z0-9._:-]{3,100}"></label>
<label><input type="checkbox" name="verified" value="1" required> He comprovat la identitat del sol·licitant i que correspon a aquesta matrícula.</label>
<button type="submit">Generar confirmació V2</button>
</form>
<p id="uc107-secretary-message" role="status" aria-live="polite"></p>
<div id="uc107-secretary-result" hidden>
<p>Facilita l'enllaç únicament al titular verificat. No l'enviïs a una altra persona.</p>
<input id="uc107-secretary-link" type="text" readonly aria-label="Nou enllaç de confirmació" size="85">
<button type="button" id="uc107-secretary-copy">Copiar enllaç</button>
</div>
</main>
</body>
</html>
