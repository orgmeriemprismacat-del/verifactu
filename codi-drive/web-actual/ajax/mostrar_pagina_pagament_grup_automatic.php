<?php

include("../ConnexioBBDD_PreparedStatment.php");
include("../inc/buscarPaginaStmt.php");
include("../inc/missatgesError.php");
include("../Text.php");
include("../Numero.php");
include("../Edicio.php");
include("../PagamentGrupAutomatic.php");
require_once __DIR__ . '/../inc/GroupedPaymentAccessToken.php';
require_once __DIR__ . '/../inc/GroupedPaymentTokenPolicy.php';
require_once __DIR__ . '/../inc/GroupedPaymentLegacyCompatibility.php';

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
         * Compatibilitat temporal només per enllaços legacy ja emesos.
         * El bearer ja no viatja a la query: la pàgina /pagaments/<token>
         * el converteix abans en cookie HttpOnly de path restringit i URL neta.
         */
        $legacyToken = trim((string) (
            $_COOKIE['grouped_payment_legacy_access'] ?? ''
        ));
        if ($legacyToken === ''
            || strlen($legacyToken) > 2048
            || !GroupedPaymentLegacyCompatibility::isTokenAllowed($legacyToken)
        ) {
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

        // El format legacy no cobreix l'IV, però mai es desxifra abans
        // d'autenticar la MAC que aquest format sí que proporciona.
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

        // Upgrade one-way: un token legacy exactament allowlisted només es
        // consumeix una vegada. A partir d'aquí el navegador usa gp2.
        $upgradedToken = (GroupedPaymentTokenPolicy::cutoverEnabled()
            ? GroupedPaymentAccessToken::encode(
                $originalIdPag, $keyEncr,
                GroupedPaymentTokenPolicy::expiryFromEnvironment()
            )
            : throw new RuntimeException('GROUPED_TOKEN_CUTOVER_DISABLED'));
        setcookie('grouped_payment_access', $upgradedToken, [
            'expires' => time() + 86400,
            'path' => '/ajax/mostrar_pagina_pagament_grup_automatic.php',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        setcookie('grouped_payment_legacy_access', '', [
            'expires' => time() - 3600,
            'path' => '/ajax/mostrar_pagina_pagament_grup_automatic.php',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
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
