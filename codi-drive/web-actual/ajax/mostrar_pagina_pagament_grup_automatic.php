<?php

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Text.php");
include("../Numero.php");
include("../Edicio.php");
include("../PagamentGrupAutomatic.php");
require_once __DIR__ . '/../inc/GroupedPaymentAccessToken.php';

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

try {
    $connexio = new ConnexioBBDDSTMT();
    $connexio->connectarBD();

    $cnsParam = "SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                    AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP)";
    $stmt = $connexio->prepare($cnsParam);
    $stmt->bind_param("s", $tipusParam);
    $tipusParam = 'keyEncriptar';
    $stmt->execute();
    $stmt->bind_result($keyEncr);
    $stmt->fetch();
    $connexio->closeStmt();

    $secureToken = trim((string) ($_COOKIE['grouped_payment_access'] ?? ''));
    $originalIdPag = null;

    if ($secureToken !== '') {
        try {
            // SEC-015-02: gp2 autentica domini + IV + ciphertext abans de desxifrar.
            $originalIdPag = GroupedPaymentAccessToken::decode($secureToken, $keyEncr);
        }
        catch (Throwable $tokenException) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }
    }
    else {
        /*
         * Compatibilitat temporal per enllaços /pagaments/<legacy-token> ja enviats.
         * És opt-in i fail-closed per defecte perquè el format històric no autentica l'IV.
         * Retirar aquesta branca quan s'hagin migrat/expirat els enllaços antics compartits.
         */
        $legacyEnabled = filter_var(
            getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );
        $legacyUntilRaw = trim((string) (getenv('GROUPED_PAYMENT_LEGACY_TOKEN_COMPAT_UNTIL') ?: ''));
        $legacyUntilDate = preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $legacyUntilRaw) === 1
            ? DateTimeImmutable::createFromFormat(
                '!Y-m-d',
                $legacyUntilRaw,
                new DateTimeZone('UTC')
            )
            : false;
        $legacyCutoffValid = $legacyUntilDate instanceof DateTimeImmutable
            && $legacyUntilDate->format('Y-m-d') === $legacyUntilRaw;
        $legacyAllowed = $legacyEnabled
            && $legacyCutoffValid
            && gmdate('Y-m-d') <= $legacyUntilRaw;

        if (!$legacyAllowed) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $legacyToken = trim((string) ($_GET['keyEncr'] ?? ''));
        if ($legacyToken === '' || strlen($legacyToken) > 2048) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $raw = base64_decode($legacyToken, true);
        $cipher = 'AES-128-CBC';
        $ivLength = openssl_cipher_iv_length($cipher);
        $macLength = 32;

        if (!is_string($raw)
            || !is_int($ivLength)
            || $ivLength <= 0
            || strlen($raw) < $ivLength + $macLength + 1
        ) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $iv = substr($raw, 0, $ivLength);
        $mac = substr($raw, $ivLength, $macLength);
        $ciphertext = substr($raw, $ivLength + $macLength);
        $calculatedMac = hash_hmac('sha256', $ciphertext, $keyEncr, true);

        // Encara que el format legacy no cobreix l'IV, mai desxifrar abans de validar la MAC disponible.
        if (!hash_equals($mac, $calculatedMac)) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $legacyPlain = openssl_decrypt(
            $ciphertext,
            $cipher,
            $keyEncr,
            OPENSSL_RAW_DATA,
            $iv
        );
        if (!is_string($legacyPlain)
            || preg_match('/^[1-9][0-9]*$/D', $legacyPlain) !== 1
        ) {
            $connexio->desconectarBD();
            http_response_code(400);
            echo missatgeError('1501');
            return;
        }

        $originalIdPag = (int) $legacyPlain;
    }

    $pagament = new PagamentGrupAutomatic($originalIdPag);
    $mostrar = $pagament->mostrar();

    $connexio->desconectarBD();
    echo $mostrar;
}
catch(Exception $e) {
    if ($e->getCode() == 404) {
        echo mostrarPagina404();
    }
    else {
        echo missatgeError($e->getCode());
    }
}

?>
