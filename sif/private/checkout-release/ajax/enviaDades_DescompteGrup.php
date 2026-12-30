<?php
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
require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
$groupState = Uc118GroupFormTransport::readDraft($_SESSION);
if ($groupState === null) {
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
    $descompteGrup = unserialize($groupState, array(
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
        Uc118GroupFormTransport::writeDraft($_SESSION, serialize($descompteGrup));
        echo $completedToken;
        exit;
    }

    // UC118 requires a fresh read-only academic edition check before
    // verifying the GET bearer. Only then can it detect unchanged-price edits.
    // UC091: read authoritative WEB pricing and verify the HMAC from a
    // PREVIOUS GET. This is pre-IDPAG / pre-SMTP; any changed quote is a 409.
    require_once PrismaWebLayout::path('inc/Uc118Uc091GroupHandoff.php');
    try {
        $commercialContext = $descompteGrup->obtenirContextComercialUc091();
        $quoteDb = new ConnexioBBDDSTMT('READ_ONLY');
        $quoteDb->connectarBD();
        try {
            $currentUc091Quote = Uc118Uc091GroupHandoff::readCurrentQuote(
                $quoteDb->connexio, $commercialContext
            );
            require_once PrismaWebLayout::path('inc/Uc118GroupEditionDetailsReader.php');
            require_once PrismaWebLayout::path('inc/Uc118GroupPresentedQuoteGate.php');
            $uc118Academic = Uc118GroupEditionDetailsReader::read(
                $quoteDb->connexio, $commercialContext['course'], $commercialContext['year'],
                $commercialContext['month'], $commercialContext['price_id']
            );
            // Any change to actual DATAI/DATAF/HORES/DATA_RESOL since the
            // previous GET requires a new summary, even with identical euros.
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
        $uc091Handoff = Uc118Uc091GroupHandoff::verifyPost(
            $_SESSION, $commercialContext, $currentUc091Quote,
            $_POST['uc091_quote_token'] ?? null, session_id(), time()
        );
        // Freeze the accepted proof before legacy Text normalization. Its
        // digest and accepted_at are server-owned; the final RR stage checks
        // the actual academic row against this same GET, not a later read.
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
    $token = $descompteGrup->enviarDades(
        $comentaris, $mailing, $tipusInsc, true, $uc091Handoff
    );
    if (!is_string($token) || $token === '') {
        throw new RuntimeException('Token del grup no valid');
    }
    Uc118GroupFormTransport::writeDraft($_SESSION, serialize($descompteGrup));
    // Never mint a new confirmation session for a committed replay.
    $fresh = $descompteGrup->freshGroupEnrollment();
    if (is_array($fresh)) {
        try {
            require_once PrismaWebLayout::path('inc/FreshConfirmationTicket.php');
            $handoff = FreshConfirmationTicket::issue('GRUP',
                (int)$fresh['idpag'], (int)$fresh['id_insc'], $token);
            if (is_string($handoff)) {
                header('X-Prisma-Fresh-Confirmation-Ticket: ' . $handoff);
            }
        } catch (Throwable $ignored) {
            // Existing academic confirmation remains valid without this option.
            error_log('FRESH_CONFIRMATION_GROUP_ISSUE_UNAVAILABLE');
        }
    }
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
    } elseif ($error instanceof RuntimeException && $error->getMessage() === 'UC118_GROUP_PAYMENT_LINK_UNAVAILABLE') {
        http_response_code(503);
        echo 'Error: no s’ha pogut preparar l’enllaç de pagament del grup. No s’ha creat cap matrícula.';
    } elseif ($error instanceof DomainException
        && in_array($error->getMessage(), array(
            'UC118_GROUP_OFFER_STALE',
            'UC118_GROUP_QUOTE_CHANGED',
            'UC118_GROUP_PRESENTATION_REQUIRED',
            'UC118_UC091_OFFER_STALE',
            'UC118_UC091_HANDOFF_INVALID'
        ), true)) {
        // Canvi verificat abans d'IDPAG/SMTP/INSERT: nova acceptacio necessaria.
        http_response_code(409);
        echo 'Error: cal tornar a revisar el resum i confirmar expressament els imports del grup';
    } else {
        // No exposar detalls SMTP, dades personals ni SQL al navegador.
        error_log('UC-015 GRUP endpoint error; type=' . get_class($error));
        http_response_code(503);
        echo 'Error: no es pot confirmar la inscripcio; revisa el seu estat abans de repetir-la';
    }
}
