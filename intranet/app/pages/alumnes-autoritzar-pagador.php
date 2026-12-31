<?php
declare(strict_types=1);

/**
 * UC-1764: payers are maintained inside the existing authorized Intranet.
 * This route never changes an invoice, debtor, bank intent or enrollment email.
 */
header('Cache-Control: private, no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'; script-src \'self\'; style-src \'self\'; connect-src \'self\'; form-action \'self\'; base-uri \'none\'; frame-ancestors \'none\'');

$root = dirname(__DIR__, 2);
$user = null;
$reference = '';
try {
    if (getenv('SIF_PAYMENT_ACCESS_OTP_ENABLED') !== '1'
        || !in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)) {
        throw new RuntimeException('Gestió de pagadors desactivada', 503);
    }
    require_once $root . '/app/IntranetPaymentLinkAuthorization.php';
    require_once $root . '/app/IntranetMutationCsrf.php';
    require_once $root . '/app/SifInternalApiClient.php';
    require_once $root . '/app/SifAuthenticatedActor.php';

    $user = IntranetPaymentLinkAuthorization::open();
    $_SESSION['dev_seen_at'] = time();
    $method = (string) ($_SERVER['REQUEST_METHOD'] ?? '');
    if ($method === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        IntranetPaymentLinkAuthorization::assertSameOrigin();
        IntranetMutationCsrf::assertValid('uc1764_payer', $_SERVER);
        $raw = file_get_contents('php://input');
        if (!is_string($raw) || $raw === '' || strlen($raw) > 4096) {
            throw new RuntimeException('Petició invàlida', 422);
        }
        $input = json_decode($raw, true, 12, JSON_THROW_ON_ERROR);
        if (!is_array($input) || !is_int($input['id_insc'] ?? null)
            || $input['id_insc'] < 1
            || !in_array($input['action'] ?? null, ['READ', 'SET', 'REVOKE'], true)) {
            throw new RuntimeException('Identificador o acció no vàlids', 422);
        }
        $request = [
            'action' => $input['action'],
            'id_insc' => $input['id_insc'],
        ];
        if ($request['action'] !== 'READ') {
            $reason = $input['reason'] ?? null;
            if (!is_string($reason) || trim($reason) === '' || strlen($reason) > 255) {
                throw new RuntimeException('Cal indicar el motiu del canvi', 422);
            }
            $request['reason'] = trim($reason);
            if ($request['action'] === 'SET') {
                if (!is_string($input['payer_name'] ?? null)
                    || !is_string($input['payer_email'] ?? null)) {
                    throw new RuntimeException('Cal indicar nom i correu del pagador', 422);
                }
                $request['payer_name'] = trim($input['payer_name']);
                $request['payer_email'] = trim($input['payer_email']);
            }
        }
        [$actorId] = SifAuthenticatedActor::fromUser($user);
        $roles = IntranetPaymentLinkAuthorization::signedRolesFor($user);
        // The historical OTP screen uses the same canonical PAYER owner
        // as V2 in DEV; PRE keeps its existing configured client contract.
        require_once $root . '/app/IntranetPayerContactResponse.php';
        $reference=bin2hex(random_bytes(8));
        try {
            $result = SifInternalApiClient::forStudentConsultation('PAYER')->managePaymentAccessContact(
                $actorId, $roles, $request
            );
        } catch (Throwable $error) {
            error_log('INTRA_PAYER_CONTACT_FAIL reference='.$reference.' stage=TRANSPORT class='.get_class($error));
            throw new RuntimeException('Transport de pagador no disponible',503,$error);
        }
        $checked=IntranetPayerContactResponse::inspect($result,$request['id_insc'],$request['action']);
        if ($checked['status']!==200) {
            error_log('INTRA_PAYER_CONTACT_FAIL reference='.$reference.' stage='.$checked['stage'].' upstream='.$checked['http']);
            throw new RuntimeException('El SIF no ha confirmat la gestió del pagador',$checked['status']);
        }
        echo json_encode(['ok' => true, 'data' => $checked['data']],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return;
    }
    if ($method !== 'GET') {
        header('Allow: GET, POST');
        throw new RuntimeException('Mètode no permès', 405);
    }
    $csrf = IntranetMutationCsrf::token('uc1764_payer');
    $idPrefill = filter_input(INPUT_GET, 'id_insc', FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    $status = in_array($code, [401, 403, 404, 405, 409, 422], true) ? $code : 503;
    http_response_code($status);
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        header('Content-Type: application/json; charset=utf-8');
        $message=match($status) {
            401 => 'No s’ha pogut acreditar la sessió per consultar el pagador.',
            403 => 'No hi ha permís per a aquesta operació.',
            404,409 => 'No s’ha pogut acreditar la matrícula o l’ordre de pagament. Revisa la selecció.',
            422 => 'Revisa els camps introduïts.',
            default => 'La gestió del pagador no està disponible. Si has tramès un canvi, consulta l’historial abans de repetir-lo.',
        };
        echo json_encode(['ok' => false,
            'message' => $message.($reference!==''?' Referència: '.$reference:'')], JSON_THROW_ON_ERROR);
    } else {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Gestió de pagadors no disponible o sense permisos.';
    }
    return;
} finally {
    if ($user !== null && session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION['usuari'] = serialize($user);
    }
}
header('Content-Type: text/html; charset=utf-8');
$esc = static fn (mixed $s): string => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<!doctype html>
<html lang="ca">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="uc1764-csrf" content="<?= $esc($csrf) ?>">
<title>Canviar la persona que paga · PrisMa</title>
<link rel="stylesheet" href="/css/general.min.css">
<link rel="stylesheet" href="/assets/css/general_v5.min.css">
<script defer src="/js/uc1764-payer-contact.js?v=20261231-1"></script>
</head>
<body>
<main class="container" style="max-width:820px;margin:3rem auto;padding:1rem">
  <h1>Canviar la persona que paga</h1>
  <p>Indica qui pot rebre el codi temporal d'accés al pagament de la matrícula.
     No es modifica el correu acadèmic, la factura, el cobrament ni l’assumpció del deute.</p>
  <form id="uc1764-payer-form" autocomplete="off">
    <p><label for="uc1764-id">ID de la inscripció del curs</label>
      <input class="form-control" id="uc1764-id" type="number" step="1" min="1"
        required value="<?= $idPrefill ? $esc($idPrefill) : '' ?>"></p>
    <p><label for="uc1764-name">Nom de la persona o centre pagador</label>
      <input class="form-control" id="uc1764-name" maxlength="150" required></p>
    <p><label for="uc1764-email">Correu electrònic del pagador</label>
      <input class="form-control" id="uc1764-email" type="email" maxlength="254" required></p>

    <p>El contacte anterior es conservarà a l'historial, però deixarà de poder
      verificar un nou pagament amb l'autorització antiga.</p>
    <div style="display:flex;flex-wrap:wrap;gap:.7rem">
      <button class="boto-blau" type="submit">Guardar persona pagadora</button>
      <button class="boto-blau" id="uc1764-history" type="button">Consultar historial</button>
      <button class="boto-blau" id="uc1764-revoke" type="button">Retirar accés alternatiu</button>
    </div>
  </form>
  <p id="uc1764-status" role="status" aria-live="polite"></p>
  <h2>Historial de contactes</h2>
  <div id="uc1764-result" aria-live="polite"></div>
  <h2>Historial de codis i destinataris</h2>
  <p>«SENT» indica acceptació del servidor SMTP; no garanteix que el missatge
     hagi arribat a la bústia. «VERIFIED» acredita que s'ha introduït el codi.</p>
  <div id="uc1764-deliveries" aria-live="polite"></div>
  <p><a href="/alumnes/mostrar-alumne/">Tornar a la fitxa de l'alumne</a></p>
</main>
</body>
</html>
