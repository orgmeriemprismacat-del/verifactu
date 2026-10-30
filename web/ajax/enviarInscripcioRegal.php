<?php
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

// On WEB-DEV the AJAX source executes privately from htdocs/app/ajax;
// Dompdf lives outside DocumentRoot, directly under htdocs/vendor/dompdf.
 // Legacy WEB/PAY checkout remains compatible with its older library layout.
$dompdfAutoload = dirname(__DIR__, 2) . '/vendor/dompdf/autoload.inc.php';
if (!is_file($dompdfAutoload)) {
    $dompdfAutoload = dirname(__DIR__) . '/regal/dompdf/autoload.inc.php';
}
require_once $dompdfAutoload;
unset($dompdfAutoload);

use Dompdf\Dompdf;
use Dompdf\Options;

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include('../Text.php');
include("../Numero.php");
include('../Url.php');
include('../RegalCurs.php');
include("../Mail.php");
include("../MailSMTP.php");
include("../MailSMTPComvive.php");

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
    $dni = trim((string) ($_POST['dni'] ?? ''));
    $telf = trim((string) ($_POST['telf'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $adreca = trim((string) ($_POST['adreca'] ?? ''));
    $cp = trim((string) ($_POST['codiPostal'] ?? ''));
    $poblacio = trim((string) ($_POST['poblacio'] ?? ''));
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
    uc017GiftRequiredText($cp, 12, 'codi_postal');
    uc017GiftRequiredText($poblacio, 100, 'poblacio');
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
        $dedicatoria
    );

    unset($_SESSION['uc017_gift_preview']);
}
catch(Throwable $e) {
    http_response_code(400);
    error_log('UC-017 gift reservation rejected: ' . get_class($e));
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
