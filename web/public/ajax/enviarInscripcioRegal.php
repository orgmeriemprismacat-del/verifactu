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
        array_key_exists('provincia_comprador', $_POST) || array_key_exists('tipus_fiscal_comprador', $_POST)
            ? ['province' => $_POST['provincia_comprador'] ?? null, 'type' => $_POST['tipus_fiscal_comprador'] ?? null]
            : null
    );

    unset($_SESSION['uc017_gift_preview']);
}
catch(Throwable $e) {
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
    if ($e instanceof InvalidArgumentException && str_starts_with($e->getMessage(), 'GIFT_BUYER_FISCAL_')) {
        http_response_code(422);
        echo '<p>Error: revisa les dades fiscals del comprador (nom, document, adreça, codi postal, població, província, país i correu).</p>';
        return;
    }
    $isPostal = $e instanceof InvalidArgumentException && str_starts_with($e->getMessage(), 'ADDRESS_');
    http_response_code($isPostal ? 422 : ((int)$e->getCode() === 503 ? 503 : 400));
    error_log('UC-017 gift reservation rejected: ' . get_class($e));
    if ($isPostal) { echo '<p>Error: revisa el país de domicili, el codi postal i la població.</p>'; return; }
    echo '<p>Error en preparar la comanda del regal. Torna a iniciar el procés.</p>';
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
