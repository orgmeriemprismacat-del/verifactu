<?php
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

require_once PrismaWebLayout::path('inc/PayBrowserAccess.php');

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
include PrismaWebLayout::path('inc/buscarPaginaStmt.php');
include PrismaWebLayout::path('inc/missatgesError.php');
include PrismaWebLayout::path('Text.php');
include PrismaWebLayout::path('Numero.php');
include PrismaWebLayout::path('PagamentRegalAutomatic.php');
require_once PrismaWebLayout::path('GiftLegacyLinkToken.php');

$connexio = null;

try {
    $encr = trim(PayBrowserAccess::token('mostrar_pagina_pagament_regal_automatic.php'));
    if (getenv('SIF_HISTORICAL_PAYMENT_ACCESS_RECOVERY_ENABLED') === '1'
        && !str_starts_with($encr, 'v2.')) {
        http_response_code(403);
        exit('Cal recuperar l’accés des de l’enllaç original de pagament.');
    }
    if ($encr === '' || strlen($encr) > 2048) {
        throw new RuntimeException('INVALID_GIFT_PAYMENT_LINK');
    }

    $connexio = new ConnexioBBDDSTMT('READ_ONLY');
    $connexio->connectarBD();

    $cnsParam = "SELECT VALOR, DATABASE() FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
                    AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2";
    $stmt = $connexio->prepare($cnsParam);
    $tipusParam = 'keyEncriptar';
    $stmt->bind_param("s", $tipusParam);
    if (!$stmt->execute() || !$stmt->store_result() || (int)$stmt->num_rows !== 1
        || !$stmt->bind_result($keyEncr, $giftDatabase) || $stmt->fetch() !== true
        || trim((string) $keyEncr) === '') {
        $connexio->closeStmt();
        throw new RuntimeException('GIFT_LINK_SECRET_NOT_CONFIGURED');
    }
    $connexio->closeStmt();

    $giftCode = GiftLegacyLinkToken::verify(
        $encr,
        (string) $keyEncr,
        'payment', (string)$giftDatabase
    );

    $cnsInsc = "SELECT ID FROM regal WHERE CODI=? LIMIT 2";
    $stmt = $connexio->prepare($cnsInsc);
    $stmt->bind_param("s", $giftCode);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 1) {
        $connexio->closeStmt();
        throw new RuntimeException('GIFT_LINK_TARGET_NOT_UNIQUE');
    }

    $stmt->bind_result($idRegal);
    $stmt->fetch();
    $connexio->closeStmt();

    $pagamentRegal = new PagamentRegal((int) $idRegal);
    $mostrar = $pagamentRegal->mostrar();
    require_once PrismaWebLayout::path('inc/PayReturnNavigation.php');
    PayReturnNavigation::capture('gift',(int)$idRegal,$encr);
    echo $mostrar;
} catch (Throwable $e) {
    error_log('UC-017 gift payment link rejected: ' . get_class($e));
    echo missatgeError('1801');
} finally {
    if ($connexio instanceof ConnexioBBDDSTMT) {
        try {
            $connexio->desconectarBD();
        } catch (Throwable) {
        }
    }
}
