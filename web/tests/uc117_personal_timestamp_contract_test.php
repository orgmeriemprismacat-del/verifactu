<?php
declare(strict_types=1);
/**
 * Cross-front reproduction for #957: DB timestamps in a UTC session must
 * not become Europe/Madrid wall times. No DB or real identity is used.
 * php web/tests/uc117_personal_timestamp_contract_test.php [checkout-root]
 */
$root = $argv[1] ?? dirname(__DIR__, 2);
if (!is_file($root . '/web/inc/PersonalPromotionPreview.php')) {
    fwrite(STDERR, "NO EXECUTAT: requires the personal-preview owning branch #957.\n");
    exit(2);
}
require $root . '/web/inc/PersonalPromotionPreview.php';
$row = ['DNI'=>'SYNTHETIC-A','MES'=>'10','CURS'=>'CURS','PERCENTATGE'=>20,'USED'=>0,
    'DATAI'=>'2026-10-16 11:30:00','DATAF'=>'2026-10-17 23:59:59',
    'TIPUS_CALC'=>0,'PREU'=>'0.00','PREU_FIX'=>'0.00','ACUM'=>0,
    'VALID_NOW'=>0];
// SQL UTC session: DATAI is 90 minutes in the future at this instant.
$now = new DateTimeImmutable('2026-10-16 10:00:00', new DateTimeZone('UTC'));
$result = PersonalPromotionPreview::render($row,'SYNTHETIC-A','CURS','30','10',$now);
if ($result !== '0') {
    fwrite(STDERR, "FAIL UTC-session future TIMESTAMP accepted by preview\n");
    exit(1);
}
echo "PASS UTC-session future TIMESTAMP denied\n";
