<?php
declare(strict_types=1);
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php') ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');

include PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php');
require_once PrismaWebLayout::path('inc/PersonalPromotionPreview.php');

header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/plain; charset=utf-8');

$promo = $_POST['promo'] ?? null;
$course = $_POST['codi'] ?? null;
$hours = $_POST['hores'] ?? null;
$edition = $_POST['edicio'] ?? null;
$document = $_POST['document'] ?? null;
if ($_SERVER['REQUEST_METHOD'] !== 'POST'
    || !is_string($promo) || !preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $promo)
    || !is_string($course) || !preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $course)
    || !is_string($hours) || !preg_match('/^[0-9]{1,4}$/D', $hours)
    || !is_string($edition) || !preg_match('/^[A-Za-z0-9_-]{1,25}$/D', $edition)
    || !is_string($document) || strlen($document) > 32
) {
    http_response_code(400);
    echo '0';
    return;
}
try {
    $connection = new ConnexioBBDDSTMT('READ_ONLY');
    $connection->connectarBD();
    $sql = 'SELECT DNI, MES, CURS, PERCENTATGE, USED, DATAI, DATAF,
                   TIPUS_CALC, PREU, PREU_FIX, ACUM,
                   CASE WHEN DATAI <= CURRENT_TIMESTAMP AND DATAF >= CURRENT_TIMESTAMP
                        THEN 1 ELSE 0 END AS VALID_NOW
              FROM promocions WHERE CODI_DESCOMPTE = ?';
    $stmt = $connection->prepare($sql);
    if (!$stmt) throw new RuntimeException('PROMO_READ_FAILED');
    $stmt->bind_param('s', $promo);
    $stmt->execute();
    $stmt->store_result();
    $result = '0';
    if ($stmt->num_rows === 1) {
        $stmt->bind_result($dni, $mes, $curs, $pct, $used, $from, $to, $mode, $amount, $fixed, $accum, $validNow);
        if ($stmt->fetch()) {
            $result = PersonalPromotionPreview::render([
                'DNI' => $dni, 'MES' => $mes, 'CURS' => $curs,
                'PERCENTATGE' => $pct, 'USED' => $used,
                'DATAI' => $from, 'DATAF' => $to,
                'TIPUS_CALC' => $mode, 'PREU' => $amount,
                'PREU_FIX' => $fixed, 'ACUM' => $accum, 'VALID_NOW' => $validNow,
            ], $document, $course, $hours, $edition);
        }
    }
    $stmt->close();
    $connection->desconectarBD();
    echo $result;
} catch (Throwable $error) {
    error_log('UC117 PERSONAL_PROMOTION_PREVIEW_FAILED ' . get_class($error));
    http_response_code(500);
    echo '0';
}
