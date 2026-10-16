<?php
declare(strict_types=1);

/**
 * UC-020d - read-only, anonymized reconciliation of WEB promo claims.
 * Requires CLI, explicit --read-only, nonproduction environment and WEB
 * credentials. NEVER prints holder identifiers, coupons, enrollment IDs.
 * Does not reconcile SIF ledger or determine refunds / coupon releases.
 */
if (PHP_SAPI !== 'cli' || ($argv[1] ?? '') !== '--read-only') {
    fwrite(STDERR, "REFUSED: CLI --read-only required.\n");
    exit(2);
}
$environment = trim((string) getenv('SIF_ENV'));
$databaseName = trim((string) getenv('WEB_DB_NAME'));
$allowed = ($environment === 'development' && $databaseName === 'web_dev')
    || ($environment === 'preproduction' && $databaseName === 'web_pre')
    || ($environment === 'test'
        && preg_match('/^sif_legacy_test(?:_[a-z0-9_]+)?$/D', $databaseName) === 1);
if (!$allowed) {
    fwrite(STDERR, "REFUSED: approved nonproduction WEB database required.\n");
    exit(2);
}

require_once dirname(__DIR__) . '/inc/WebDatabaseConfig.php';
require_once dirname(__DIR__) . '/inc/CoursePromotionClaimAudit.php';

try {
    $config = WebDatabaseConfig::read();
    $db = new PDO(
        sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config['host'], $config['port'], $config['name']),
        $config['user'], $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES => false]
    );
    $required = ['promocions', 'inscripcions', 'course_enrollment_pricing_snapshot'];
    $stmt = $db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
                       ('promocions', 'inscripcions', 'course_enrollment_pricing_snapshot')");
    $engines = [];
    foreach ($stmt as $row) {
        $engines[$row['TABLE_NAME']] = strtoupper((string) $row['ENGINE']);
    }
    foreach ($required as $table) {
        if (($engines[$table] ?? '') !== 'INNODB') {
            throw new RuntimeException('WEB_PROMOTION_AUDIT_SCHEMA_OR_ENGINE_NOT_READY');
        }
    }

    // Even if credentials happen to be able to write, this transaction cannot.
    $db->exec('START TRANSACTION READ ONLY');
    try {
        // 1 row per promotion; no personal columns selected or emitted.
        $sql = <<<'SQL'
SELECT p.USED AS USED,
       COUNT(s.ID_INSC) AS snapshot_count,
       COALESCE(SUM(CASE WHEN s.ID_INSC IS NOT NULL AND i.ID IS NULL THEN 1 ELSE 0 END),0) AS missing_enrollment_count,
       COALESCE(SUM(CASE WHEN i.ID IS NOT NULL AND (i.IDPAG IS NULL OR i.IDPAG <> s.IDPAG) THEN 1 ELSE 0 END),0) AS idpag_mismatch_count,
       COALESCE(SUM(CASE WHEN i.ID IS NOT NULL AND (i.A_PAGAR IS NULL OR i.A_PAGAR <> s.NET_AMOUNT) THEN 1 ELSE 0 END),0) AS net_mismatch_count,
       COALESCE(SUM(CASE WHEN s.ID_INSC IS NOT NULL AND (s.DISCOUNT_CODE IS NULL OR p.CODI_DESCOMPTE IS NULL OR s.DISCOUNT_CODE <> p.CODI_DESCOMPTE) THEN 1 ELSE 0 END),0) AS code_mismatch_count,
       COALESCE(SUM(CASE WHEN i.ID IS NOT NULL AND i.PAGAMENT = 0 THEN 1 ELSE 0 END),0) AS legacy_unpaid_count,
       COALESCE(SUM(CASE WHEN i.ID IS NOT NULL AND i.PAGAMENT > 0 THEN 1 ELSE 0 END),0) AS legacy_positive_payment_count,
       COALESCE(SUM(CASE WHEN i.ID IS NOT NULL AND (i.PAGAMENT IS NULL OR i.PAGAMENT < 0) THEN 1 ELSE 0 END),0) AS legacy_invalid_payment_count
FROM promocions AS p
LEFT JOIN course_enrollment_pricing_snapshot AS s
  ON s.PROMOTION_REF_ID = p.ID AND s.DISCOUNT_KIND = 'UNIQUE'
LEFT JOIN inscripcions AS i ON i.ID = s.ID_INSC
GROUP BY p.ID, p.USED
SQL;
        $data = $db->query($sql);
        $summary = CoursePromotionClaimAudit::summarize($data);
        // Two integrity views not reachable via a promocions-first LEFT JOIN.
        // UNIQUE snapshots with a null or missing promotion reference still
        // require review; MEETING snapshots must not be counted as orphans.
        $orphanSql = <<<'SQL'
SELECT COUNT(*) AS orphan_unique_snapshot_count
FROM course_enrollment_pricing_snapshot AS s
LEFT JOIN promocions AS p ON p.ID = s.PROMOTION_REF_ID
WHERE s.DISCOUNT_KIND = 'UNIQUE'
  AND (s.PROMOTION_REF_ID IS NULL OR p.ID IS NULL)
SQL;
        $duplicateSql = <<<'SQL'
SELECT COUNT(*) AS duplicate_promotion_code_groups
FROM (
    SELECT CODI_DESCOMPTE FROM promocions
    WHERE CODI_DESCOMPTE IS NOT NULL
    GROUP BY CODI_DESCOMPTE HAVING COUNT(*) > 1
) AS duplicate_codes
SQL;
        $integrity = CoursePromotionClaimAudit::summarizeIntegrity([
            'orphan_unique_snapshot_count' => $db->query($orphanSql)->fetchColumn(),
            'duplicate_promotion_code_groups' => $db->query($duplicateSql)->fetchColumn(),
        ]);
        $db->exec('ROLLBACK');
    } catch (Throwable $error) {
        // Explicit SQL transaction: do not rely on PDO::inTransaction() state.
        $db->exec('ROLLBACK');
        throw $error;
    }
    echo json_encode([
        'uc' => 'UC-020d', 'mode' => 'READ_ONLY',
        'scope' => $environment, 'payment_authority' => 'NOT_VERIFIED',
        'automatic_release' => false, 'result' => $summary,
        'global_integrity' => $integrity,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
} catch (Throwable $error) {
    // No connection details, coupon code, DNI or SQL values may be logged.
    fwrite(STDERR, "BLOCKED: promotion audit needs validated schema and read-only connection.\n");
    exit(2);
}
