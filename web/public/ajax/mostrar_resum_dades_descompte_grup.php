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
include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Edicio.php');
include PrismaWebLayout::path('DescompteGrup.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');

try {
    $keys = array('codi','tipusInsc','numAlumnes','dates','conegut','any','edicio');
    foreach ($keys as $key) {
        if (!array_key_exists($key, $_GET) || !is_string($_GET[$key])) {
            throw new DomainException('UC118_GROUP_EDITION_SELECTION_INVALID');
        }
    }
    $descompteGrup = unserialize($_SESSION['descompteGrup'] ?? 'N;', array('allowed_classes' => true));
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

    $mostrar = $descompteGrup->mostraResumDades(
        $_GET['codi'], $_GET['numAlumnes'], $_GET['tipusInsc'], $_GET['dates'],
        $_GET['any'], $_GET['edicio'], $_GET['conegut']
    );
    $quoteContext = $descompteGrup->obtenirContextComercialUc091();
    $quoteDb = new ConnexioBBDDSTMT();
    $quoteDb->connectarBD();
    try {
        $uc091ServerQuote = Uc118Uc091GroupHandoff::readCurrentQuote(
            $quoteDb->connexio, $quoteContext
        );
        // Freeze WEB academic dates/hours/resolution from the same edition
        // when the user actually sees this commercial summary.
        require_once PrismaWebLayout::path('inc/Uc118GroupEditionDetailsReader.php');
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
    $mostrar = Uc118GroupSummaryHtml::withAuthoritativeAcademicDates(
        $mostrar, $_GET['dates'], $uc118Academic
    );
    // UC091 HMAC bound to the real GET; the final enrollment hash does not exist yet.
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
    $_SESSION['descompteGrup'] = serialize($descompteGrup);
    echo $mostrar . "<input type='hidden' id='uc118_quote_token' value='" .
        htmlspecialchars($quoteToken, ENT_QUOTES, 'UTF-8') . "'>" .
        "<input type='hidden' id='uc091_quote_token' value='" .
        htmlspecialchars($uc091Token, ENT_QUOTES, 'UTF-8') . "'>";
} catch (DomainException $error) {
    // GET està completament abans d'IDPAG, SMTP i INSERT. Nova selecció necessària.
    http_response_code(409);
    echo '<p>El curs, l\'edició o el preu del grup ha canviat. Torna a seleccionar el curs i revisa el resum.</p>';
} catch (InvalidArgumentException $error) {
    if ($error->getMessage() === 'GRUP requereix almenys tres participants') {
        http_response_code(422);
        echo '<p>El grup requereix almenys tres participants.</p>';
    } elseif ($error->getMessage() === 'UC118_GROUP_MEMBER_LIMIT_EXCEEDED') {
        http_response_code(422);
        echo '<p>El grup no pot superar 500 participants.</p>';
    } else {
        http_response_code(503);
        echo '<p>No es pot carregar el resum del grup.</p>';
    }
} catch (RuntimeException $error) {
    if ($error->getMessage() === 'UC118_GROUP_COURSE_NOT_AVAILABLE') {
        // Resum GET: cap SMTP, IDPAG ni alta. Permet tornar a triar edició.
        http_response_code(409);
        echo '<p>El curs o l\'edició ja no està disponible. Torna a seleccionar el curs.</p>';
    } else {
        error_log('UC118 group preview failed; type=' . get_class($error));
        http_response_code(503);
        echo '<p>No es pot carregar el resum del grup. Contacta amb Secretaria si el problema continua.</p>';
    }
} catch (Throwable $error) {
    error_log('UC118 group preview failed; type=' . get_class($error));
    http_response_code(503);
    echo '<p>No es pot carregar el resum del grup. Contacta amb Secretaria si el problema continua.</p>';
}
