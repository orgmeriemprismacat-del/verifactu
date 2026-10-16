<?php
declare(strict_types=1);

// UC-020d: a read-only, private coupon preview. GET used to expose DNI and
// coupon data in URLs/browser logs; only POST is supported now.
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    echo '0';
    exit;
}

$input = [];
foreach (['promo', 'codi', 'hores', 'edicio', 'dni'] as $key) {
    if (!isset($_POST[$key]) || !is_string($_POST[$key]) || strlen($_POST[$key]) > 80) {
        http_response_code(400);
        echo '0';
        exit;
    }
    $input[$key] = trim($_POST[$key]);
}

require_once __DIR__ . '/../ConnexioBBDD_PreparedStatment.php';
require_once __DIR__ . '/../inc/CoursePromotionPreviewPolicy.php';

$connection = null;
try {
    $connection = new ConnexioBBDDSTMT();
    $connection->connectarBD();
    $statement = $connection->prepare(
        'SELECT CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED,
                DATAI, DATAF, TIPUS_CALC, PREU, PREU_FIX, ACUM
           FROM promocions WHERE CODI_DESCOMPTE = ?'
    );
    if (!$statement) {
        throw new RuntimeException('PROMOTION_PREVIEW_PREPARE_FAILED');
    }
    try {
        $statement->bind_param('s', $input['promo']);
        $statement->execute();
        $statement->store_result();
        if ($statement->num_rows !== 1) {
            echo '0';
        } else {
            $statement->bind_result($code, $holder, $month, $course, $percent, $used,
                $from, $until, $mode, $amount, $fixed, $accumulative);
            if (!$statement->fetch()) {
                throw new RuntimeException('PROMOTION_PREVIEW_FETCH_FAILED');
            }
            echo CoursePromotionPreviewPolicy::response(
                [
                    'CODI_DESCOMPTE' => $code, 'DNI' => $holder,
                    'MES' => $month, 'CURS' => $course,
                    'PERCENTATGE' => $percent, 'USED' => $used,
                    'DATAI' => $from, 'DATAF' => $until,
                    'TIPUS_CALC' => $mode, 'PREU' => $amount,
                    'PREU_FIX' => $fixed, 'ACUM' => $accumulative,
                ],
                $input['promo'], $input['codi'], $input['hores'],
                $input['edicio'], $input['dni']
            );
        }
    } finally {
        $statement->close();
    }
} catch (Throwable $error) {
    http_response_code(503);
    error_log('UC020D PROMOTION_PREVIEW_FAILED ' . get_class($error));
    echo '0';
} finally {
    if ($connection instanceof ConnexioBBDDSTMT
        && isset($connection->connexio) && $connection->connexio instanceof mysqli) {
        $connection->desconectarBD();
    }
}
