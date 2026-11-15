<?php
// Match CURS/PACK: keep headers mutable despite legacy includes/output.
ob_start(static function (string $body): string { return trim($body); });
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

/**
 * Alta de GRUP WEB (UC-015) — POST únicament, sense efectes en GET.
 *
 * El nom de la ruta és legacy, però el contracte ja NO accepta el mutador GET.
 * Requereix un objecte DescompteGrup conservat a la sessió del formulari.
 * DRAFT: desplegar només amb el JS POST revisat i dependències del WEB mateix entorn.
 */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Error: metode no permes';
    exit;
}
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/plain; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    http_response_code(503);
    echo 'Error: sessio no disponible';
    exit;
}
$providedCsrf = $_POST['csrf_token'] ?? null;
$expectedCsrf = $_SESSION['group_enrollment_csrf'] ?? null;
if (!is_string($providedCsrf) || !is_string($expectedCsrf) ||
    !preg_match('/^[a-f0-9]{64}$/D', $expectedCsrf) ||
    !hash_equals($expectedCsrf, $providedCsrf)) {
    http_response_code(403);
    echo 'Error: sol-licitud no autoritzada';
    exit;
}
if (!isset($_SESSION['descompteGrup']) || !is_string($_SESSION['descompteGrup'])) {
    http_response_code(409);
    echo 'Error: sessio de la compra caducada';
    exit;
}

require_once PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('Date.php');
require_once PrismaWebLayout::path('Text.php');
require_once PrismaWebLayout::path('Url.php');
require_once PrismaWebLayout::path('Numero.php');
require_once PrismaWebLayout::path('Mail.php');
require_once PrismaWebLayout::path('MailSMTP.php');
require_once PrismaWebLayout::path('MailSMTPComvive.php');
require_once PrismaWebLayout::path('DescompteGrup.php');
require_once PrismaWebLayout::path('inc/buscarPaginaStmt.php');
require_once PrismaWebLayout::path('inc/missatgesError.php');

// Closed, non-sensitive checkpoints for a 409 without exposing commercial or
// personal payloads. A rejection does not prove that the quoted euros changed.
$groupSubmitStage = 'GROUP_INPUT';
try {
    $comentaris = $_POST['comentaris'] ?? '';
    $mailing = $_POST['mailing'] ?? '';
    $tipusInsc = $_POST['tipusInsc'] ?? '';

    if (!is_string($comentaris) || !is_string($mailing) || !is_string($tipusInsc) ||
        !in_array($tipusInsc, array('grup', 'centre-escolar'), true)) {
        http_response_code(422);
        echo 'Error: dades de la inscripcio no valides';
        exit;
    }
    $descompteGrup = unserialize($_SESSION['descompteGrup'], array(
        'allowed_classes' => true
    ));
    if (!($descompteGrup instanceof DescompteGrup)) {
        http_response_code(409);
        echo 'Error: sessio de la compra no valida';
        exit;
    }

    // Explicit, READ-ONLY lookup after an uncertain response. A successful
    // historical enrollment can be recovered even if its original quote has
    // expired; no new IDPAG, email, enrollment or acceptance is allowed here.
    // CSRF and the server-owned serialized group were validated above.
    if (($_POST['recuperar_confirmada'] ?? null) === '1') {
        $completedToken = $descompteGrup->consultarInscripcioConfirmada(
            $comentaris, $mailing, $tipusInsc
        );
        if ($completedToken === null) {
            // Could be SMTP-before-INSERT or an in-flight COMMIT: do NOT
            // declare the operation absent or authorize a second POST.
            http_response_code(202);
            echo 'PENDENT_REVISIO';
            exit;
        }
        $_SESSION['descompteGrup'] = serialize($descompteGrup);
        echo $completedToken;
        exit;
    }

    // UC118 requires a fresh read-only academic edition check before
    // verifying the GET bearer. Only then can it detect unchanged-price edits.
    // UC091: read authoritative WEB pricing and verify the HMAC from a
    // PREVIOUS GET. This is pre-IDPAG / pre-SMTP; any changed quote is a 409.
    require_once PrismaWebLayout::path('inc/Uc118Uc091GroupHandoff.php');
    try {
        $groupSubmitStage = 'COMMERCIAL_CONTEXT';
        $commercialContext = $descompteGrup->obtenirContextComercialUc091();
        $quoteDb = new ConnexioBBDDSTMT();
        $quoteDb->connectarBD();
        try {
            $groupSubmitStage = 'UC091_CURRENT_QUOTE';
            $currentUc091Quote = Uc118Uc091GroupHandoff::readCurrentQuote(
                $quoteDb->connexio, $commercialContext
            );
            require_once PrismaWebLayout::path('inc/Uc118GroupEditionDetailsReader.php');
            require_once PrismaWebLayout::path('inc/Uc118GroupPresentedQuoteGate.php');
            $groupSubmitStage = 'UC118_ACADEMIC';
            $uc118Academic = Uc118GroupEditionDetailsReader::read(
                $quoteDb->connexio, $commercialContext['course'], $commercialContext['year'],
                $commercialContext['month'], $commercialContext['price_id']
            );
            // Any change to actual DATAI/DATAF/HORES/DATA_RESOL since the
            // previous GET requires a new summary, even with identical euros.
            $groupSubmitStage = 'UC118_CONSENT';
            Uc118GroupPresentedQuoteGate::verify(
                $_SESSION, $_POST['quote_token'] ?? null,
                $_POST['confirmacio_oferta'] ?? null,
                Uc118GroupPresentedQuoteGate::fingerprint(
                    $descompteGrup->obtenirEmpremtaOfertaGrup(), $tipusInsc, $uc118Academic
                ),
                session_id(), time()
            );
        } finally {
            $quoteDb->desconectarBD();
        }
        $groupSubmitStage = 'UC091_SIGNED_CONSENT';
        $uc091Handoff = Uc118Uc091GroupHandoff::verifyPost(
            $_SESSION, $commercialContext, $currentUc091Quote,
            $_POST['uc091_quote_token'] ?? null, session_id(), time()
        );
        // Freeze the accepted proof before legacy Text normalization. Its
        // digest and accepted_at are server-owned; the final RR stage checks
        // the actual academic row against this same GET, not a later read.
        $groupSubmitStage = 'UC118_ACCEPTED_PROOF';
        $uc091Handoff['uc118_consent'] = Uc118GroupPresentedQuoteGate::captureAccepted(
            $_SESSION, $commercialContext, $uc118Academic, $tipusInsc,
            $_POST['quote_token'] ?? null, $_POST['confirmacio_oferta'] ?? null,
            session_id(), $uc091Handoff['verified_at']
        );
    } catch (DomainException $quoteError) {
        // Only PRE-transaction/pre-mail mismatches may be safely reviewed.
        throw new DomainException('UC118_UC091_OFFER_STALE', 0, $quoteError);
    }

    // The existing enrollment transaction stages UC091 atomically, not here.
    // A COMMITTED replay continues returning the original enrollment token.
    $groupSubmitStage = 'ENROLLMENT';
    $token = $descompteGrup->enviarDades(
        $comentaris, $mailing, $tipusInsc, true, $uc091Handoff
    );
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('Token del grup no valid');
    }
    $_SESSION['descompteGrup'] = serialize($descompteGrup);
    echo $token;
} catch (Throwable $error) {
    // Nomes el llindar verificat ABANS d'obrir BD pot retornar 422 amb seguretat.
    // Altres excepcions poden ocorrer post-SMTP/post-COMMIT: no assumir rollback.
    if ($error instanceof InvalidArgumentException
        && $error->getMessage() === 'GRUP requereix almenys tres participants') {
        http_response_code(422);
        echo 'Error: el grup requereix almenys tres participants';
    } elseif ($error instanceof InvalidArgumentException
        && $error->getMessage() === 'UC118_GROUP_MEMBER_LIMIT_EXCEEDED') {
        http_response_code(422);
        echo 'Error: el grup no pot superar 500 participants';
    } elseif ($error instanceof InvalidArgumentException && $error->getCode() === 422
        && $error->getMessage() === 'UC087_LEGACY_STUDENT_ACCOUNT_OUT_OF_RANGE') {
        // UC087 rejects the unrepresentable historic USUARI before IDPAG / SMTP.
        http_response_code(422);
        echo 'Error: el document supera la capacitat numerica del sistema academic. Contacta amb Secretaria.';
    } elseif ($error instanceof RuntimeException
        && $error->getMessage() === 'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION') {
        // UC107 typed collision is detected while acquiring the pre-effect
        // student identity locks, never after the commercial commit.
        http_response_code(409);
        echo 'Error: les dades documentals d un participant entren en conflicte amb una matricula existent.';
    } elseif ($error instanceof RuntimeException
        && $error->getMessage() === 'UC118_GROUP_SMTP_DEV_CONFIG_UNAVAILABLE') {
        // Mode or test inbox invalid; no IDPAG, academic INSERT or SMTP was attempted.
        error_log('UC118_GROUP_SMTP_DEV_PREFLIGHT_REFUSED');
        http_response_code(503);
        echo 'Error: el correu de proves no esta configurat correctament. Contacta amb Secretaria.';
    } elseif ($error instanceof DomainException
        && in_array($error->getMessage(), array(
            'UC118_GROUP_OFFER_STALE',
            'UC118_GROUP_QUOTE_CHANGED',
            'UC118_GROUP_PRESENTATION_REQUIRED',
            'UC118_UC091_OFFER_STALE',
            'UC118_UC091_HANDOFF_INVALID'
        ), true)) {
        // The public reason is an allowlisted diagnosis, not the raw
        // exception. The preflight preserves the underlying DomainException
        // as previous so the 409 can distinguish PRICE from SESSION/CONSENT.
        $underlying = $error->getMessage() === 'UC118_UC091_OFFER_STALE'
            && $error->getPrevious() instanceof DomainException
            ? $error->getPrevious()->getMessage() : $error->getMessage();
        $publicCode = match ($underlying) {
            'UC118_GROUP_QUOTE_CHANGED',
            'UC118_GROUP_OFFER_STALE' => 'UC118_GROUP_OFFER_CHANGED',
            'UC118_UC091_COMMERCIAL_MISMATCH',
            'UC118_GROUP_TIER_SCOPE_MISMATCH' => 'UC118_GROUP_PRICE_CONFLICT',
            'UC118_GROUP_PRESENTATION_REQUIRED' =>
                'UC118_GROUP_SUMMARY_CONFIRMATION_INVALID',
            'UC118_UC091_PRESENTATION_REQUIRED',
            'UC091 offer was not previously displayed in this session',
            'UC091 quote acceptance mismatch or expired',
            'UC091 quote acceptance HMAC mismatch',
            'UC091 invalid quote acceptance token',
            'UC091 malformed quote acceptance' =>
                'UC118_GROUP_SIGNED_QUOTE_INVALID',
            'UC118_UC091_HANDOFF_INVALID' =>
                'UC118_GROUP_HANDOFF_INVALID',
            default => 'UC118_GROUP_REVIEW_REQUIRED',
        };
        $publicStages = [
            'GROUP_INPUT', 'COMMERCIAL_CONTEXT', 'UC091_CURRENT_QUOTE',
            'UC118_ACADEMIC', 'UC118_CONSENT', 'UC091_SIGNED_CONSENT',
            'UC118_ACCEPTED_PROOF', 'ENROLLMENT',
        ];
        $publicStage = in_array($groupSubmitStage, $publicStages, true)
            ? $groupSubmitStage : 'UNKNOWN';
        $trace = bin2hex(random_bytes(6));
        error_log('UC118_GROUP_POST_REJECTED trace=' . $trace .
            ' stage=' . $publicStage . ' code=' . $publicCode .
            ' exception=' . $error::class);
        header('X-Prisma-Group-Error: ' . $publicCode);
        header('X-Prisma-Group-Stage: ' . $publicStage);
        header('X-Prisma-Group-Trace: ' . $trace);
        http_response_code(409);
        // Keep the existing text/plain contract for old clients.
        echo 'Error: cal tornar a revisar el resum i confirmar expressament els imports del grup';
    } else {
        // No exposar detalls SMTP, dades personals ni SQL al navegador.
        error_log('UC-015 GRUP endpoint error; type=' . get_class($error));
        http_response_code(503);
        echo 'Error: no es pot confirmar la inscripcio; revisa el seu estat abans de repetir-la';
    }
}
