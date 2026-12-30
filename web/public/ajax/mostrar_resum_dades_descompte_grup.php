<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

/**
 * UC-118: resum de GRUP d'un sol curs. GET sense efectes econòmics.
 * Preus i curs/edició es revaliden server-side abans de mostrar totals.
 */
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=utf-8');
if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    http_response_code(503);
    echo 'No es pot carregar el resum del grup';
    exit;
}
// Buffer any legacy output until status/diagnostic headers are committed.
// A 409 must not be preceded by stray HTML from included PHP templates.
$summaryOutputLevel = ob_get_level();
ob_start();
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

$summaryStage = 'REQUEST_FIELDS';
try {
    $keys = array('codi','tipusInsc','numAlumnes','dates','conegut','any','edicio');
    foreach ($keys as $key) {
        if (!array_key_exists($key, $_GET) || !is_string($_GET[$key])) {
            throw new DomainException('UC118_GROUP_EDITION_SELECTION_INVALID');
        }
    }
    // GET uses exactly the same case as the POST-created academic session.
    require_once PrismaWebLayout::path('inc/Uc118GroupFormTransport.php');
    try {
        $canonicalCourse = Uc118GroupFormTransport::canonicalCourseCode($_GET['codi']);
    } catch (InvalidArgumentException) {
        throw new DomainException('UC118_GROUP_EDITION_SELECTION_INVALID');
    }
    $summaryStage = 'GROUP_SESSION';
    $descompteGrup = unserialize(Uc118GroupFormTransport::readDraft($_SESSION) ?? 'N;', array('allowed_classes' => true));
    if (!($descompteGrup instanceof DescompteGrup)) {
        throw new DomainException('UC118_GROUP_EDITION_SELECTION_INVALID');
    }

    // Enrollment type is commercially relevant and must not be switched in POST.
    if (!in_array($_GET['tipusInsc'], ['grup', 'centre-escolar'], true)) {
        throw new DomainException('UC118_GROUP_EDITION_SELECTION_INVALID');
    }
    // Invalidate any earlier presentation even if the new quote cannot be read.
    require_once PrismaWebLayout::path('inc/Uc118GroupPresentedQuoteGate.php');
    require_once PrismaWebLayout::path('inc/Uc118Uc091GroupHandoff.php');
    Uc118GroupPresentedQuoteGate::invalidate($_SESSION);
    Uc118Uc091GroupHandoff::invalidate($_SESSION);

    // Refuse to show a different roster than the user reviewed.
    if (!ctype_digit($_GET['numAlumnes'])
        || (string) $descompteGrup->groupParticipantCount() !== $_GET['numAlumnes']) {
        throw new DomainException('UC118_GROUP_SESSION_COUNT_MISMATCH');
    }
    $summaryStage = 'UC118_PRICE_AND_CONTACT';
    $mostrar = $descompteGrup->mostraResumDades(
        $canonicalCourse, $_GET['numAlumnes'], $_GET['tipusInsc'], $_GET['dates'],
        $_GET['any'], $_GET['edicio'], $_GET['conegut']
    );
    $summaryStage = 'COMMERCIAL_CONTEXT';
    $quoteContext = $descompteGrup->obtenirContextComercialUc091();
    $quoteDb = new ConnexioBBDDSTMT('READ_ONLY');
    $quoteDb->connectarBD();
    try {
        $summaryStage = 'UC091_AUTHORITATIVE_QUOTE';
        $uc091ServerQuote = Uc118Uc091GroupHandoff::readCurrentQuote(
            $quoteDb->connexio, $quoteContext
        );
        // Freeze WEB academic dates/hours/resolution from the same edition
        // when the user actually sees this commercial summary.
        require_once PrismaWebLayout::path('inc/Uc118GroupEditionDetailsReader.php');
        $summaryStage = 'ACADEMIC_EDITION';
        $uc118Academic = Uc118GroupEditionDetailsReader::read(
            $quoteDb->connexio, $quoteContext['course'], $quoteContext['year'],
            $quoteContext['month'], $quoteContext['price_id']
        );
    } finally {
        $quoteDb->desconectarBD();
    }
    // The legacy renderer displays $_GET['dates'], which can be outdated
    // even if the verified academic edition has changed. Replace that exact
    // visible dates line BEFORE issuing the GET bearer so users accept what
    // WEB actually read from curs, not arbitrary browser-provided text.
    require_once PrismaWebLayout::path('inc/Uc118GroupSummaryHtml.php');
    $summaryStage = 'ACADEMIC_SUMMARY_HTML';
    $mostrar = Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(
        $mostrar, $_GET['dates'], $uc118Academic
    );
    // UC091 HMAC bound to the real GET; the final enrollment hash does not exist yet.
    $summaryStage = 'GET_QUOTE_TOKENS';
    $uc091Token = Uc118Uc091GroupHandoff::present(
        $_SESSION, $quoteContext, $uc091ServerQuote, session_id(), time()
    );
    // The summary must be served on a distinct GET before the accepting POST.
    // A random bearer is shown to the session, but only its digest is retained server-side.
    require_once PrismaWebLayout::path('inc/Uc118GroupPresentedQuoteGate.php');
    $quoteToken = Uc118GroupPresentedQuoteGate::present(
        $_SESSION,
        Uc118GroupPresentedQuoteGate::fingerprint(
            $descompteGrup->obtenirEmpremtaOfertaGrup(), $_GET['tipusInsc'], $uc118Academic
        ),
        session_id(), time()
    );
    Uc118GroupFormTransport::persistDraft(serialize($descompteGrup));
    echo $mostrar . "<input type='hidden' id='uc118_quote_token' value='" .
        htmlspecialchars($quoteToken, ENT_QUOTES, 'UTF-8') . "'>" .
        "<input type='hidden' id='uc091_quote_token' value='" .
        htmlspecialchars($uc091Token, ENT_QUOTES, 'UTF-8') . "'>";
    while (ob_get_level() > $summaryOutputLevel) {
        ob_end_flush();
    }
} catch (DomainException $error) {
    while (ob_get_level() > $summaryOutputLevel) {
        ob_end_clean();
    }
    // A 409 is NOT proof of a changed price: edition, contact identity,
    // academic HTML and UC091 context use the same exception class.
    // Report a bounded reason and an opaque trace, never exception text
    // (which could contain sensitive data) or a SQL statement.
    $publicCode = match ($error->getMessage()) {
        'UC118_GROUP_SESSION_COUNT_MISMATCH' => 'UC118_GROUP_SESSION_COUNT_MISMATCH',
        'UC118_GROUP_EDITION_SELECTION_INVALID' =>
            'UC118_GROUP_EDITION_SELECTION_INVALID',
        'UC118_CONTACT_DOCUMENT_REQUIRED',
        'UC118_CONTACT_DOCUMENT_CHANGED' =>
            'UC118_GROUP_CONTACT_IDENTITY_INVALID',
        'UC118_UC091_CONTEXT_INVALID',
        'UC118_GROUP_PRESENTATION_REQUIRED' =>
            'UC118_GROUP_SESSION_CONTEXT_INVALID',
        'UC-091 course edition does not have one authoritative base price' =>
            'UC118_UC091_EDITION_BASE_AMBIGUOUS',
        'UC-091 invalid authoritative base price row' =>
            'UC118_UC091_BASE_ROW_INVALID',
        'UC118_GROUP_TIER_SCOPE_INVALID' =>
            'UC118_UC091_TIER_SCOPE_INVALID',
        'UC-091 tier catalog unexpectedly large' =>
            'UC118_UC091_TIER_CATALOG_LIMIT',
        'UC118_UC091_COMMERCIAL_MISMATCH' =>
            'UC118_UC091_COMMERCIAL_MISMATCH',
        'UC118_GROUP_OFFER_STALE',
        'UC118_GROUP_QUOTE_CHANGED',
        'UC118_GROUP_TIER_SCOPE_MISMATCH',
        'Missing or ambiguous effective group tier' =>
            'UC118_UC091_TIER_AMBIGUOUS',
        'Group base tariff is not effective' =>
            'UC118_UC091_BASE_NOT_EFFECTIVE',
        'Group base tariff must be positive' =>
            'UC118_UC091_BASE_NOT_POSITIVE',
        'Invalid group discounted tariff' =>
            'UC118_UC091_DISCOUNT_INVALID',
        'UC118_GROUP_SUMMARY_ACADEMIC_INVALID',
        'UC118_GROUP_SUMMARY_ACADEMIC_MARKUP_CHANGED' =>
            'UC118_GROUP_ACADEMIC_CONFLICT',
        default => 'UC118_GROUP_SUMMARY_CONFLICT',
    };
    $trace = bin2hex(random_bytes(6));
    error_log('UC118_GROUP_SUMMARY_REJECTED trace=' . $trace .
        ' stage=' . $summaryStage . ' code=' . $publicCode .
        ' exception=' . $error::class);
    http_response_code(409);
    header('X-Prisma-Group-Error: ' . $publicCode);
    header('X-Prisma-Group-Trace: ' . $trace);
    // Safe, allowlisted checkpoint: no exception text, PII, SQL or secrets.
    $publicStages = [
        'REQUEST_FIELDS', 'GROUP_SESSION', 'UC118_PRICE_AND_CONTACT',
        'COMMERCIAL_CONTEXT', 'UC091_AUTHORITATIVE_QUOTE',
        'ACADEMIC_EDITION', 'ACADEMIC_SUMMARY_HTML', 'GET_QUOTE_TOKENS',
    ];
    header('X-Prisma-Group-Stage: ' .
        (in_array($summaryStage, $publicStages, true) ? $summaryStage : 'UNKNOWN'));
    echo '<p>No s\'ha pogut confirmar el resum del grup. Els alumnes no han estat inscrits ni s\'ha creat cap cobrament. Revisa la selecció i torna a confirmar.</p>';
} catch (InvalidArgumentException $error) {
    while (ob_get_level() > $summaryOutputLevel) {
        ob_end_clean();
    }
    if ($error->getMessage() === 'GRUP requereix almenys tres participants') {
        // A browser reporting three staged members must not be told to add
        // them again if the server draft was replaced or lost.
        if (isset($_GET['numAlumnes']) && is_string($_GET['numAlumnes'])
            && ctype_digit($_GET['numAlumnes']) && (int) $_GET['numAlumnes'] >= 3) {
            $trace = bin2hex(random_bytes(6));
            error_log('UC118_GROUP_SUMMARY_REJECTED trace=' . $trace .
                ' stage=' . $summaryStage . ' code=UC118_GROUP_SESSION_COUNT_MISMATCH');
            header('X-Prisma-Group-Error: UC118_GROUP_SESSION_COUNT_MISMATCH');
            header('X-Prisma-Group-Trace: ' . $trace);
            http_response_code(409);
            echo '<p>No es pot verificar el recompte del grup. Conserva les dades dels participants.</p>';
        } else {
            http_response_code(422);
            echo '<p>El grup requereix almenys tres participants.</p>';
        }
    } elseif ($error->getMessage() === 'UC118_GROUP_MEMBER_LIMIT_EXCEEDED') {
        http_response_code(422);
        echo '<p>El grup no pot superar 500 participants.</p>';
    } else {
        http_response_code(503);
        echo '<p>No es pot carregar el resum del grup.</p>';
    }
} catch (RuntimeException $error) {
    while (ob_get_level() > $summaryOutputLevel) {
        ob_end_clean();
    }
    if ($error->getMessage() === 'UC118_GROUP_COURSE_NOT_AVAILABLE') {
        // Resum GET: cap SMTP, IDPAG ni alta. Permet tornar a triar edició.
        http_response_code(409);
        echo '<p>El curs o l\'edició ja no està disponible. Torna a seleccionar el curs.</p>';
    } else {
        // Log/return only fixed diagnostic identifiers; never return the
        // exception text, SQL, contact details, session IDs or signing keys.
        $runtimeCode = match ($error->getMessage()) {
            'UC091_GROUP_HMAC_CONFIG_UNAVAILABLE' => 'UC118_UC091_HMAC_CONFIG_MISSING',
            'UC-091 authoritative database clock unavailable',
            'UC-091 database clock read failed',
            'UC-091 database clock binding failed',
            'UC-091 database clock missing',
            'UC-091 database clock result incomplete' => 'UC118_UC091_DB_CLOCK_FAILED',
            'UC-091 course price query unavailable',
            'UC-091 course price read failed',
            'UC-091 course price binding failed',
            'UC-091 course price result incomplete' => 'UC118_UC091_BASE_QUERY_FAILED',
            'UC-091 group tier query unavailable',
            'UC-091 group tier read failed',
            'UC-091 group tier binding failed',
            'UC-091 group tier result incomplete' => 'UC118_UC091_TIER_QUERY_FAILED',
            'UC118_GROUP_EDITION_DETAILS_INVALID' => 'UC118_GROUP_EDITION_DETAILS_INVALID',
            'UC118_GROUP_SESSION_SAVE_FAILED' => 'UC118_GROUP_SESSION_SAVE_FAILED',
            default => 'UC118_GROUP_RUNTIME_FAILURE',
        };
        $trace = bin2hex(random_bytes(6));
        $publicStages = [
            'REQUEST_FIELDS', 'GROUP_SESSION', 'UC118_PRICE_AND_CONTACT',
            'COMMERCIAL_CONTEXT', 'UC091_AUTHORITATIVE_QUOTE',
            'ACADEMIC_EDITION', 'ACADEMIC_SUMMARY_HTML', 'GET_QUOTE_TOKENS',
        ];
        $publicStage = in_array($summaryStage, $publicStages, true)
            ? $summaryStage : 'UNKNOWN';
        error_log('UC118_GROUP_SUMMARY_RUNTIME trace=' . $trace .
            ' stage=' . $publicStage . ' code=' . $runtimeCode .
            ' exception=' . $error::class);
        header('X-Prisma-Group-Error: ' . $runtimeCode);
        header('X-Prisma-Group-Stage: ' . $publicStage);
        header('X-Prisma-Group-Trace: ' . $trace);
        http_response_code(503);
        echo '<p>No es pot carregar el resum del grup. Contacta amb Secretaria si el problema continua.</p>';
    }
} catch (Throwable $error) {
    while (ob_get_level() > $summaryOutputLevel) {
        ob_end_clean();
    }
    $trace = bin2hex(random_bytes(6));
    $publicStage = in_array($summaryStage, [
        'REQUEST_FIELDS', 'GROUP_SESSION', 'UC118_PRICE_AND_CONTACT',
        'COMMERCIAL_CONTEXT', 'UC091_AUTHORITATIVE_QUOTE',
        'ACADEMIC_EDITION', 'ACADEMIC_SUMMARY_HTML', 'GET_QUOTE_TOKENS',
    ], true) ? $summaryStage : 'UNKNOWN';
    error_log('UC118_GROUP_SUMMARY_FAILURE trace=' . $trace .
        ' stage=' . $publicStage . ' exception=' . get_class($error));
    header('X-Prisma-Group-Error: UC118_GROUP_SUMMARY_FAILURE');
    header('X-Prisma-Group-Stage: ' . $publicStage);
    header('X-Prisma-Group-Trace: ' . $trace);
    http_response_code(503);
    echo '<p>No es pot carregar el resum del grup. Contacta amb Secretaria si el problema continua.</p>';
}
