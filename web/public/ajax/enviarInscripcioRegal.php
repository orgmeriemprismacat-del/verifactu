<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');


session_set_cookie_params([
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// RegalCurs loads its PDF library from the private vendor tree when rendering.
// This public endpoint does not depend on the process working directory.

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('Url.php');
include PrismaWebLayout::path('RegalCurs.php');
require_once PrismaWebLayout::path('inc/Uc087EnrollmentDocumentInput.php');
include PrismaWebLayout::path('Mail.php');
include PrismaWebLayout::path('MailSMTP.php');
include PrismaWebLayout::path('MailSMTPComvive.php');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo '<p>Error: mètode no permès.</p>';
    return;
}

$giftStage = 'FORM_INPUT';
try {
    $preview = $_SESSION['uc017_gift_preview'] ?? null;
    $previewToken = trim((string) ($_POST['previewToken'] ?? ''));
    $codiCurs = strtoupper(trim((string) ($_POST['codiCurs'] ?? '')));

    if (!is_array($preview)
        || !isset($preview['csrf'], $preview['code'], $preview['course'], $preview['issued_at'])
        || $previewToken === ''
        || !hash_equals((string) $preview['csrf'], $previewToken)
        || !hash_equals((string) $preview['course'], $codiCurs)
        || (time() - (int) $preview['issued_at']) > 3600
    ) {
        throw new RuntimeException('INVALID_OR_EXPIRED_GIFT_PREVIEW');
    }

    $nom = trim((string) ($_POST['nom'] ?? ''));
    $cog = trim((string) ($_POST['cog'] ?? ''));
    // Both missing keys can only reach the locked legacy reservation replay.
    try {
        $giftDocument = Uc087EnrollmentDocumentInput::fromRequest($_POST);
    } catch (InvalidArgumentException $exception) {
        http_response_code(422);
        header('X-Prisma-Gift-Reservation-Error: INPUT_VALIDATION');
        echo '<p>Error: revisa el tipus, número i país emissor del document.</p>';
        return;
    }
    $dni = $giftDocument['number'] ?? trim((string) ($_POST['dni'] ?? ''));
    $telf = trim((string) ($_POST['telf'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $adreca = trim((string) ($_POST['adreca'] ?? ''));
    require_once PrismaWebLayout::path('inc/PostalAddressValidation.php');
    $postalAddress = array_key_exists('paisDomicili', $_POST)
        ? PostalAddressValidation::validate($_POST['paisDomicili'], $_POST['codiPostal'] ?? null, $_POST['poblacio'] ?? null)
        : PostalAddressValidation::legacyReplay($_POST['codiPostal'] ?? null, $_POST['poblacio'] ?? null, 5, 100);
    $cp = $postalAddress['postal'];
    $poblacio = $postalAddress['city'];
    $comentaris = trim((string) ($_POST['comentaris'] ?? ''));
    $codiRegal = (string) $preview['code'];
    $estilRegal = trim((string) ($_POST['estilRegal'] ?? ''));
    $desti = trim((string) ($_POST['desti'] ?? ''));
    $origen = trim((string) ($_POST['origen'] ?? ''));
    $dedicatoria = trim((string) ($_POST['dedicatoria'] ?? ''));

    uc017GiftRequiredText($nom, 80, 'nom');
    uc017GiftRequiredText($cog, 120, 'cognoms');
    uc017GiftRequiredText($dni, 30, 'documentacio');
    uc017GiftRequiredText($telf, 30, 'telefon');
    uc017GiftRequiredText($adreca, 150, 'adreca');
    uc017GiftOptionalText($comentaris, 2000, 'comentaris');
    uc017GiftRequiredText($desti, 120, 'destinatari');
    uc017GiftOptionalText($origen, 120, 'origen');
    uc017GiftOptionalText($dedicatoria, 2000, 'dedicatoria');

    if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('INVALID_GIFT_EMAIL');
    }
    if (preg_match('/^estil-[1-9][0-9]?$/D', $estilRegal) !== 1) {
        throw new RuntimeException('INVALID_GIFT_STYLE');
    }

    $giftStage = 'PAYMENT_ROUTE_PREFLIGHT';
    require_once PrismaWebLayout::path('inc/TransitionalCourseLegacyGuard.php');
    $giftCutover = filter_var(getenv('SIF_REDSYS_GIFT_CUTOVER_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
    $giftDrained = filter_var(getenv('SIF_REDSYS_GIFT_LEGACY_DRAIN_CONFIRMED') ?: '0', FILTER_VALIDATE_BOOLEAN);
    if (!TransitionalCourseLegacyGuard::permitsCheckout($giftCutover, $giftDrained)) {
        // Report only effective booleans, never environment values or buyer data.
        // They are configuration evidence, not proof that legacy payments are drained.
        $giftPaymentRouteState = ' fence=' . (int) TransitionalCourseLegacyGuard::required()
            . ' cutover=' . (int) $giftCutover . ' drain_confirmed=' . (int) $giftDrained;
        throw new RuntimeException('SIF_GIFT_LEGACY_DRAIN_INCOMPLETE', 503);
    }
    $giftStage = 'RESERVATION';
    $regal = new RegalCurs('ordinador');

    // Els quatre camps econòmics/descriptor ja no provenen del navegador.
    // RegalCurs els recalcula de manera autoritativa a partir de $codiCurs.
    $regal->enviarInscripcioRegal(
        $nom,
        $cog,
        $dni,
        $telf,
        $email,
        $adreca,
        $cp,
        $poblacio,
        $comentaris,
        $codiCurs,
        null,
        null,
        null,
        null,
        $codiRegal,
        $estilRegal,
        $origen,
        $desti,
        $dedicatoria,
        $postalAddress['country'],
        $giftDocument,
        $_POST['provincia_comprador'] ?? null
    );

    unset($_SESSION['uc017_gift_preview']);
}
catch(Throwable $e) {
    // Stable private correlation even for an ambiguous post-reservation outcome.
    // Do not log identifiers, raw SQL, preview tokens, exception text or secrets.
    $incident = bin2hex(random_bytes(8));
    $reason = match ($e->getMessage()) {
        'Dedicated WEB writer unavailable or privileges not verified' => 'DEDICATED_WEB_WRITER_REFUSED',
        'WEB_DEV_ENROLLMENT_SCOPE_REFUSED','WEB_DATABASE_CONFIGURATION_INVALID',
        'GIFT_WEB_CARD_PREPARATION_UNAVAILABLE','GIFT_RESERVATION_LOCK_TIMEOUT',
        'GIFT_LINK_SECRET_NOT_CONFIGURED','GIFT_RESERVATION_INSERT_FAILED',
        'GIFT_RESERVATION_NOTIFICATIONS_REQUIRE_RECONCILIATION',
        'GIFT_RESERVATION_NOTIFICATION_CLIENT_NOT_READY','GIFT_RESERVATION_NOTICE_SNAPSHOT_MISSING',
        'INVALID_OR_EXPIRED_GIFT_PREVIEW','UC017_GIFT_LINK_SECRET_INVALID',
        'UC017_GIFT_LINK_CIPHER_UNAVAILABLE','UC017_GIFT_LINK_ENCRYPTION_FAILED',
        'UC017_GIFT_LINK_VALUE_INVALID','UC017_GIFT_LINK_PURPOSE_INVALID',
        'GIFT_SMTP_CREDENTIALS_UNAVAILABLE','GIFT_SMTP_DEV_CONFIG_UNAVAILABLE',
        'SIF_GIFT_LEGACY_DRAIN_INCOMPLETE','INVALID_AUTHORITATIVE_GIFT_PRICING',
        'GIFT_CODE_ALREADY_BOUND_TO_DIFFERENT_RESERVATION',
        'GIFT_RESERVATION_NOTIFICATION_VERSION_MISMATCH',
        'INCOMPLETE_GIFT_RESERVATION_NOTIFICATION_BUNDLE',
        'GIFT_TRANSFER_CONCEPT_TEMPLATE_INVALID' => $e->getMessage(),
        default => 'UNCLASSIFIED',
    };
    $errno = 0;
    $sqlstate = 'NONE';
    $source = 'UNKNOWN';
    $safeFiles = ['enviarInscripcioRegal.php','RegalCurs.php','GiftLegacyLinkToken.php',
        'GiftCourseCatalog.php','GiftBillingScopeReader.php','GiftCardPdfGenerator.php',
        'MailConfig.php','MailSMTPComvive.php','ConnexioBBDD_PreparedStatment.php',
        'WebDatabaseConfig.php','WebDevEnrollmentWriter.php','TransitionalDedicatedWebWriter.php',
        'Cur010ScopedLegacyStatement.php','SifGiftReservationNotificationClient.php',
        'WebGiftCardReservationCustody.php','PostalAddressValidation.php','Uc087StudentDocument.php'];
    for ($cause = $e, $i = 0; $cause !== null && $i < 6; $cause = $cause->getPrevious(), $i++) {
        $file = basename(str_replace('\\', '/', $cause->getFile()));
        if (in_array($file, $safeFiles, true)) $source = $file . ':' . (int) $cause->getLine();
        if ($cause instanceof mysqli_sql_exception) {
            $errno = (int) $cause->getCode();
            $candidate = method_exists($cause, 'getSqlState') ? $cause->getSqlState() : '';
            $sqlstate = preg_match('/^[A-Z0-9]{5}$/D', $candidate) === 1 ? $candidate : 'UNKNOWN';
            break;
        }
    }
    header('X-Prisma-Gift-Reservation-Incident: ' . $incident);
    error_log('UC017_GIFT_RESERVATION_FAILURE ref='.$incident.' stage='.$giftStage
        .' reason='.$reason.' exception='.get_class($e).' mysql_errno='.$errno
        .' sqlstate='.$sqlstate.' source='.$source.' build=UC017-RESERVATION-20261230-05'
        .($giftPaymentRouteState ?? ''));
    if ($giftStage === 'PAYMENT_ROUTE_PREFLIGHT' && $reason === 'SIF_GIFT_LEGACY_DRAIN_INCOMPLETE') {
        http_response_code(503);
        header('X-Prisma-Gift-Reservation-Error: PAYMENT_ROUTE_NOT_READY');
        echo '<p>La compra del regal no està disponible temporalment. No s’ha creat cap comanda en aquest intent ni s’ha iniciat cap cobrament. Contacta amb Secretaria. Referència: ' . $incident . '.</p>';
        return;
    }
    if ($e instanceof RuntimeException && $e->getMessage() === 'GIFT_WEB_CARD_PREPARATION_UNAVAILABLE') {
        http_response_code(503);
        header('X-Prisma-Gift-Reservation-Error: CARD_PREPARATION');
        error_log('UC-017 gift card preparation unavailable');
        echo '<p>No hem pogut preparar la targeta regal. No iniciïs una altra comanda ni facis el pagament. Torna a confirmar aquesta mateixa comanda; si el problema persisteix, contacta amb Secretaria.</p>';
        return;
    }
    if ($e instanceof InvalidArgumentException && str_starts_with($e->getMessage(), 'GIFT_CARD_TEXT_OVERFLOW_')) {
        http_response_code(422);
        header('X-Prisma-Gift-Reservation-Error: CARD_OVERFLOW');
        echo '<p>' . GiftCardPdfGenerator::textOverflowMessage() . '</p>';
        return;
    }
    if ($e instanceof InvalidArgumentException && str_starts_with($e->getMessage(), 'GIFT_BUYER_ADDRESS_')) {
        http_response_code(422);
        header('X-Prisma-Gift-Reservation-Error: INPUT_VALIDATION');
        echo '<p>Error: revisa la província o regió del domicili del comprador.</p>';
        return;
    }
    $isPostal = $e instanceof InvalidArgumentException && str_starts_with($e->getMessage(), 'ADDRESS_');
    http_response_code($isPostal ? 422 : ((int)$e->getCode() === 503 ? 503 : 400));
    if ($isPostal && $giftStage === 'FORM_INPUT') {
        header('X-Prisma-Gift-Reservation-Error: INPUT_VALIDATION');
        echo '<p>Error: revisa el país de domicili, el codi postal i la població.</p>'; return;
    }
    echo '<p>No s’ha pogut confirmar el resultat de la comanda del regal. No iniciïs una altra comanda ni facis el pagament. Contacta amb Secretaria. Referència: ' . $incident . '.</p>';
}


function uc017GiftRequiredText(string $value, int $maxLength, string $field): void
{
    if ($value === '' || mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new RuntimeException('INVALID_GIFT_FIELD_' . strtoupper($field));
    }
}

function uc017GiftOptionalText(string $value, int $maxLength, string $field): void
{
    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        throw new RuntimeException('INVALID_GIFT_FIELD_' . strtoupper($field));
    }
}

