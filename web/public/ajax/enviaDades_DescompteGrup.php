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
    $groupSubmitStage = 'GROUP_SESSION';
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
        $groupSubmitStage = 'READ_ONLY_RECOVERY';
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
        $groupSubmitStage = 'COMMERCIAL_CONTEXT';
        $commercialContext = $descompteGrup->obtenirContextComercialUc091();
        $quoteDb = new ConnexioBBDDSTMT('READ_ONLY');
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
    $groupSubmitStage = 'SESSION_SAVE';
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
        // Diagnostic only: the response remains fail-closed and the HTTP status
        // remains as before. Trace is random and never contains request/PII data.
        $groupTrace = bin2hex(random_bytes(6));
        $groupKnownReasons = array_fill_keys(array(
            'UC118_GROUP_SMTP_CONFIG_UNAVAILABLE',
            'UC118_GROUP_SMTP_DEV_CONFIG_UNAVAILABLE',
            'UC118_GROUP_TABLE_ENGINE_INVALID',
            'UC118_GROUP_ENGINE_PREFLIGHT_UNAVAILABLE',
            'UC118_CONTACT_SCHEMA_MIGRATION_REQUIRED',
            'UC118_CONTACT_SCHEMA_PREFLIGHT_UNAVAILABLE',
            'UC087_WEB_SCHEMA_MIGRATION_REQUIRED',
            'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE',
            'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_INCOMPATIBLE',
            'UC087_LEGACY_STUDENT_ACCOUNT_STORAGE_UNAVAILABLE',
            'UC118_GROUP_CONFIRMATION_KEY_UNAVAILABLE',
            'UC091_GROUP_HMAC_CONFIG_UNAVAILABLE',
            'UC091_GROUP_TRANSACTION_CONTEXT_INVALID',
            'UC091_GROUP_TRANSACTION_ISOLATION_UNAVAILABLE',
            'UC091_GROUP_TRANSACTION_ISOLATION_MISMATCH',
            'UC-091 transaction preflight unavailable',
            'UC-091 transaction preflight failed',
            'UC-091 transaction preflight binding failed',
            'UC-091 transaction preflight incomplete',
            'UC-091 requires an active REPEATABLE READ WEB enrollment transaction',
            'UC-091 locking preflight unavailable',
            'UC-091 locking preflight failed',
            'UC-091 locking preflight binding failed',
            'UC-091 locking preflight incomplete',
            'UC-091 requires an active REPEATABLE READ enrollment transaction',
            'UC091_GROUP_STAGE_REVIEW_REQUIRED',
            'UC091_GROUP_MEMBER_ID_INVALID',
            'UC091_GROUP_MEMBER_COURSE_MISMATCH',
            'UC091_GROUP_MEMBER_YEAR_MISMATCH',
            'UC091_GROUP_MEMBER_EDITION_MISMATCH',
            'UC091_GROUP_MEMBER_TYPE_MISMATCH',
            'UC091_GROUP_MEMBER_STATUS_MISMATCH',
            'UC091_GROUP_MEMBER_AMOUNT_FORMAT_INVALID',
            'UC091_GROUP_MEMBER_AMOUNT_MISMATCH',
            'UC091_GROUP_MEMBER_DUPLICATE',
            'UC091_GROUP_MEMBER_LIMIT_EXCEEDED',
            'UC091_GROUP_MEMBER_SET_MISMATCH',
            'UC118_GROUP_LOCKED_RECHECK_REVIEW_REQUIRED',
            'UC118_UC091_OFFER_STALE',
            'UC118_UC091_HANDOFF_INVALID',
            'UC118_GROUP_ACADEMIC_CONSENT_INVALID',
            'UC118_GROUP_EDITION_DETAILS_UNAVAILABLE',
            'UC118_GROUP_EDITION_DETAILS_INVALID',
            'UC118_GROUP_RECOVERY_CONTEXT_INVALID',
            'UC087_GROUP_REPLAY_LOOKUP_UNAVAILABLE',
            'UC107_BATCH_REVIEW_REQUIRED',
            'UC107_WRITE_CONNECTION_PROOF_REQUIRED',
            'UC107_LOCK_UNAVAILABLE',
            'UC107_DUPLICATE_BATCH_COMPONENT',
            'UC107_EXISTING_ACTIVE_ENROLLMENT',
            'UC107_LOCK_OWNER_PREPARE_FAILED',
            'UC107_LOCK_OWNER_QUERY_FAILED',
            'UC107_LOCK_OWNER_UNCERTAIN',
            'UC107_LOCK_PREPARE_FAILED',
            'UC107_LOCK_EXECUTION_FAILED',
            'UC107_LOCK_RESULT_FAILED',
            'UC107_LOCK_DB_ERROR',
            'UC107_JOURNAL_SCHEMA_REQUIRED',
            'UC107_IDPAG_SEQUENCE_NOT_INITIALIZED',
            'UC107_JOURNAL_REQUIRES_AUTOCOMMIT',
            'UC107_JOURNAL_QUERY_FAILED',
            'UC107_JOURNAL_PREPARE_FAILED',
            'UC107_JOURNAL_WRITE_FAILED',
            'UC107_ATTEMPT_REVIEW_REQUIRED',
            'UC107_BATCH_REVIEW_REQUIRED',
            'UC107_INVALID_BATCH_RECEIPT',
            'UC107_DATABASE_SCOPE_CHANGED',
            'UC107_DB_SCOPE_QUERY_FAILED',
            'UC087_COLLISION_LOOKUP_PREPARE_FAILED',
            'UC087_COLLISION_LOOKUP_FAILED',
            'UC087_COLLISION_LOOKUP_RESULT_FAILED',
            'UC087_ACADEMIC_DOCUMENT_IDENTITY_COLLISION',
        ), true);
        $groupRootError = $error;
        $groupReason = 'UNCLASSIFIED';
        for ($groupDepth = 0, $groupCause = $error;
             $groupDepth < 6 && $groupCause instanceof Throwable;
             ++$groupDepth, $groupCause = $groupCause->getPrevious()) {
            $groupRootError = $groupCause;
            if (isset($groupKnownReasons[$groupCause->getMessage()])) {
                $groupReason = $groupCause->getMessage();
            }
        }
        $groupSqlState = 'NONE';
        if ($groupRootError instanceof mysqli_sql_exception
            && method_exists($groupRootError, 'getSqlState')) {
            $groupSqlStateCandidate = (string) $groupRootError->getSqlState();
            if (preg_match('/^[A-Z0-9]{5}$/D', $groupSqlStateCandidate) === 1) {
                $groupSqlState = $groupSqlStateCandidate;
            }
        }
        // A prior UC107 academic receipt is pending reconciliation. This
        // new POST has not reserved its own IDPAG or sent mail. Keep HTTP 503
        // so legacy clients cannot treat this as a safe-to-reconfirm 409.
        // Existing receipts, payment IDs and academic locks remain untouched.
        $groupRequiresReconciliation = $groupSubmitStage === 'ENROLLMENT'
            && $groupReason === 'UC107_ATTEMPT_REVIEW_REQUIRED';
        error_log('UC118_GROUP_SUBMIT_REJECTED trace=' . $groupTrace
            . ' stage=' . $groupSubmitStage
            . ' reason=' . $groupReason
            . ' class=' . get_class($error)
            . ' root_class=' . get_class($groupRootError)
            . ' root_code=' . (int) $groupRootError->getCode()
            . ' source=' . basename(str_replace('\\', '/', $groupRootError->getFile()))
            . ':' . (int) $groupRootError->getLine()
            . ' sqlstate=' . $groupSqlState
            . ' public_error=' . ($groupRequiresReconciliation
                ? 'UC107_GROUP_PENDING_RECONCILIATION' : 'GROUP_UNAVAILABLE'));
        if ($groupRequiresReconciliation) {
            // No academic identifiers, tokens or payment references in HTTP.
            header('X-Prisma-Group-Error: UC107_GROUP_PENDING_RECONCILIATION');
        }
        header('X-Prisma-Group-Trace: ' . $groupTrace);
        if (getenv('SIF_ENV') === 'development') {
            // Bounded server-authored checkpoint and allowlisted reason only.
            header('X-Prisma-Group-Stage: ' . $groupSubmitStage);
            header('X-Prisma-Group-Reason: ' . $groupReason);
        }
        error_log('UC-015 GRUP endpoint error; type=' . get_class($error));
        http_response_code(503);
        echo $groupRequiresReconciliation
            ? 'Error: hi ha un intent anterior de grup pendent de conciliacio. No repeteixis la inscripcio; contacta amb Secretaria.'
            : 'Error: no es pot confirmar la inscripcio; revisa el seu estat abans de repetir-la';
    }
}
