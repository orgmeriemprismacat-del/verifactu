<?php

include ('../../ConnexioIntranet.php');
include ('../../ConnexioWeb.php');
include ('../../ConnexioMoodle.php');
include ('../../ConnexioMoodleAntic.php');
include ('../../Text.php');
include ('../../Usuari.php');
include ('../../Intranet.php');
include ('../../Date.php');
include ('../../Mail.php');
include ('../../inc/missatgesError.php');
include ('../../LegacyInvoiceMutationAuthorization.php');
session_start();

$usuariDeserialitzat = false;
$intranetDeserialitzada = false;

try {
    if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET') {
        header('Allow: GET');
        http_response_code(405);
        throw new RuntimeException('Error: mètode no permès.', 405);
    }

    if (!isset($_SESSION['usuari'], $_SESSION['intranet'])) {
        throw new RuntimeException('Error: sessió no vàlida.', 401);
    }

    $_SESSION['usuari'] = unserialize($_SESSION['usuari']);
    $usuariDeserialitzat = true;
    $_SESSION['intranet'] = unserialize($_SESSION['intranet']);
    $intranetDeserialitzada = true;

    if (!is_object($_SESSION['usuari']) || !is_object($_SESSION['intranet'])) {
        throw new RuntimeException('Error: sessió no vàlida.', 401);
    }

    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $_SESSION['usuari'],
        $_SESSION['intranet'],
        '/alumnes/mostrar-alumne/'
    );

    $idInscRaw = $_GET['idInsc'] ?? null;
    if (filter_var(
        $idInscRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    ) === false) {
        throw new RuntimeException('Error: inscripció no vàlida.', 422);
    }

    echo $_SESSION['intranet']->modalDonarBaixa_resultatCerca(
        (int) $idInscRaw
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);

    if ($status >= 500) {
        echo 'Error: no s’ha pogut carregar la baixa.';
    } else {
        echo $exception->getMessage() !== ''
            ? $exception->getMessage()
            : missatgeError($status);
    }
} finally {
    if ($usuariDeserialitzat && is_object($_SESSION['usuari'] ?? null)) {
        $_SESSION['usuari'] = serialize($_SESSION['usuari']);
    }
    if ($intranetDeserialitzada && is_object($_SESSION['intranet'] ?? null)) {
        $_SESSION['intranet'] = serialize($_SESSION['intranet']);
    }
}

?>
