<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


// Local administrative CLI, never an HTTP endpoint. JSON on stdin; no credentials in arguments.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once PrismaWebLayout::path('inc/UsocFinancingTariff.php');
require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');

try {
    $input = json_decode(stream_get_contents(STDIN), true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($input)) throw new RuntimeException('USOC_TARIFF_INPUT_INVALID');
    foreach (['price_id', 'year'] as $key) {
        if (!is_int($input[$key] ?? null) || $input[$key] <= 0) {
            throw new RuntimeException('USOC_TARIFF_INPUT_INVALID');
        }
    }
    if ($input['year'] < 2000 || $input['year'] > 9999) throw new RuntimeException('USOC_TARIFF_INPUT_INVALID');
    foreach (['course' => 7, 'month' => 4, 'contract_ref' => 180,
              'approval_ref' => 140, 'approved_by' => 120] as $key => $max) {
        if (!is_string($input[$key] ?? null) || trim($input[$key]) === ''
            || strlen($input[$key]) > $max || in_array(strtoupper($input[$key]), ['TOTS'], true)) {
            throw new RuntimeException('USOC_TARIFF_INPUT_INVALID');
        }
    }
    foreach (['valid_from', 'valid_until'] as $key) {
        if ($key === 'valid_until' && ($input[$key] ?? null) === null) continue;
        $raw = $input[$key] ?? '';
        $date = is_string($raw) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $raw, new DateTimeZone('UTC')) : false;
        if ($date === false || $date->format('Y-m-d H:i:s') !== $raw) {
            throw new RuntimeException('USOC_TARIFF_UTC_DATE_INVALID');
        }
    }
    $until = $input['valid_until'] ?? null;
    if ($until !== null && $until <= $input['valid_from']) {
        throw new RuntimeException('USOC_TARIFF_DATE_RANGE_INVALID');
    }
    // PREU is a final amount, never an amount to subtract.
    $net = UsocFinancingTariff::amount(UsocFinancingTariff::cents($input['net_price'] ?? null));
    if (UsocFinancingTariff::cents($net) <= 1000) throw new RuntimeException('USOC_TARIFF_INVALID_SPLIT');
    $config = WebDatabaseConfig::read();
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli($config['host'], $config['user'], $config['password'], $config['name'], $config['port']);
    $db->set_charset('utf8mb4');
    $db->query("SET time_zone = '+00:00'");
    $stmt = $db->prepare('SELECT p.IMPORT FROM curs c INNER JOIN preu p ON p.ID=c.ID_PREU
        WHERE c.ID_PREU=? AND c.ANY=? AND c.MES=? AND c.CURS=?');
    $stmt->bind_param('iiss', $input['price_id'], $input['year'], $input['month'], $input['course']);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 1) throw new RuntimeException('USOC_TARIFF_COURSE_NOT_UNIQUE');
    $stmt->bind_result($base);
    $stmt->fetch();
    $stmt->close();
    $amounts = UsocFinancingTariff::split($base, $net, '10.00');
    $stmt = $db->prepare("SELECT ID FROM descomptes WHERE TIPUS=0
        AND USOC_PAYMENT_MODEL='ENTITY_FINANCING' AND ID_PREU=?
        AND USOC_COURSE_YEAR=? AND MES=? AND CURS=?
        AND (DATAF IS NULL OR DATAF >= ?)
        AND (? IS NULL OR DATAI <= ?)");
    $stmt->bind_param('iisssss', $input['price_id'], $input['year'], $input['month'], $input['course'], $input['valid_from'], $until, $until);
    $stmt->execute();
    $stmt->store_result();
    if ($stmt->num_rows !== 0) throw new RuntimeException('USOC_TARIFF_OVERLAP_REQUIRES_REVIEW');
    $stmt->close();
    if (!in_array('--apply', $argv, true)) {
        echo json_encode(['dry_run' => true, 'amounts' => $amounts], JSON_THROW_ON_ERROR) . PHP_EOL;
        exit;
    }
    // Append only: no alteration of historical tariffs or frozen enrollment quotes.
    // Overlapping concurrent admin inserts are refused by the enrollment reader (LIMIT 2).
    $description = 'Conveni USOC financat';
    $stmt = $db->prepare("INSERT INTO descomptes
        (ID_PREU,TIPUS,DESCRIPCIO,MES,CURS,PERCENTATGE,PREU,ORDRE,DATAI,DATAF,
         USOC_PAYMENT_MODEL,USOC_COURSE_YEAR,USOC_CONTRACT_REF,USOC_APPROVAL_REF,USOC_APPROVED_BY)
        VALUES (?,0,?,?,?,0,?,0,?,?,'ENTITY_FINANCING',?,?,?,?)");
    $stmt->bind_param('issssssisss', $input['price_id'], $description, $input['month'], $input['course'],
        $net, $input['valid_from'], $until, $input['year'], $input['contract_ref'], $input['approval_ref'], $input['approved_by']);
    if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('USOC_TARIFF_WRITE_FAILED');
    echo json_encode(['created' => true, 'discount_id' => $db->insert_id, 'amounts' => $amounts], JSON_THROW_ON_ERROR) . PHP_EOL;
    $stmt->close();
    $db->close();
} catch (Throwable $error) {
    // No database errors/configuration/secrets to stdout or a public response.
    fwrite(STDERR, "No s'ha configurat la tarifa USOC; reviseu dades, esquema i permisos.\n");
    exit(1);
}
