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
    $encr = trim(PayBrowserAccess::token('mostrar_confirmacio_regal_pagament_automatic.php'));
    if ($encr === '' || strlen($encr) > 2048) {
        throw new RuntimeException('INVALID_GIFT_CONFIRMATION_LINK');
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

    $giftIdRaw = GiftLegacyLinkToken::verify(
        $encr,
        (string) $keyEncr,
        'confirmation', (string)$giftDatabase
    );
    if (!ctype_digit($giftIdRaw) || (int) $giftIdRaw <= 0) {
        throw new RuntimeException('INVALID_GIFT_CONFIRMATION_ID');
    }
    $giftId = (int) $giftIdRaw;

    $cnsInsc = "SELECT ID FROM regal WHERE ID=? LIMIT 2";
    $stmt = $connexio->prepare($cnsInsc);
    $stmt->bind_param("i", $giftId);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 1) {
        $connexio->closeStmt();
        throw new RuntimeException('GIFT_CONFIRMATION_TARGET_NOT_UNIQUE');
    }

    $stmt->bind_result($idRegal);
    $stmt->fetch();
    $connexio->closeStmt();

    $GLOBALS['prisma_fresh_confirmation_proof'] =
        class_exists(\Prisma\Sif\Service\FreshConfirmationSession::class)
            ? \Prisma\Sif\Service\FreshConfirmationSession::confirmationProof(
                'REGAL', (int)$idRegal, (int)$idRegal, $encr
            ) : null;
    $pagamentRegal = new PagamentRegal((int) $idRegal);
    echo $pagamentRegal->mostrarPaginaConfirmacio();
} catch (Throwable $e) {
    error_log('UC-017 gift confirmation link rejected: ' . get_class($e));
    echo missatgeError('1701');
} finally {
    if ($connexio instanceof ConnexioBBDDSTMT) {
        try {
            $connexio->desconectarBD();
        } catch (Throwable) {
        }
    }
}
