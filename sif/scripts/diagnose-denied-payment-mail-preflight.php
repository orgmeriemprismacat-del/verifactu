<?php

declare(strict_types=1);

/**
 * Read-only PAY-DEV diagnostic for denied-mail FAILED_PRE_SEND.
 *
 * CLI:
 *   php scripts/diagnose-denied-payment-mail-preflight.php
 *   php scripts/diagnose-denied-payment-mail-preflight.php 842212755186
 *
 * Opens SIF and WEB in read-only flow, makes no SMTP call and never changes
 * notification_outbox, payment intents, invoices or payments. Output uses
 * only fixed machine-readable error codes and known template identifiers:
 * no personal data, URLs, token, SMTP credentials or raw exceptions.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) < 1 || count($argv ?? []) > 2) {
    if (PHP_SAPI !== 'cli') http_response_code(404);
    exit(2);
}
$order = trim((string) ($argv[1] ?? ''));
if ($order !== '' && preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $order) !== 1) {
    fwrite(STDERR, "DENIED_DIAGNOSTIC_ORDER_INVALID\n");
    exit(2);
}
$root = dirname(__DIR__);
try {
    $config = require $root . '/config/sif.php';
    require_once $root . '/src/autoload.php';
    if (($config['env'] ?? null) !== 'development'
        || getenv('SIF_ENV') !== 'development') {
        throw new \RuntimeException('DENIED_DEV_ONLY');
    }
    $sif = \Prisma\Sif\Database\ConnectionFactory::make($config);
    $web = \Prisma\Sif\Database\ConnectionFactory::makeLegacy($config);
    $checkDb = static function (\PDO $db, string $expected): void {
        if ($db->inTransaction()) throw new \RuntimeException('TRANSACTION_ACTIVE');
        $stmt = $db->query('SELECT DATABASE()');
        if (!$stmt instanceof \PDOStatement || $stmt->fetchColumn() !== $expected) {
            throw new \RuntimeException('DATABASE_MISMATCH');
        }
    };
    $checkDb($sif, 'sif_dev');
    $checkDb($web, 'web_dev');
    $codes = implode(', ', array_map(
        static fn (string $code): string => "'" . $code . "'",
        \Prisma\Sif\Service\RedsysDeniedPaymentNoticePolicy::codes()
    ));
    $filter = $order !== '' ? ' AND o.CORRELATION_ID = ?' : '';
    $select = $sif->prepare(
        "SELECT o.* FROM notification_outbox o
         WHERE o.STATUS = 'FAILED'
           AND o.TEMPLATE_CODE IN ($codes)" . $filter . "
         ORDER BY o.ID DESC LIMIT 20"
    );
    $params = $order !== '' ? ['REDSYS|' . $order] : [];
    if (!$select instanceof \PDOStatement || !$select->execute($params)) {
        throw new \RuntimeException('OUTBOX_QUERY_FAILED');
    }
    $rows = $select->fetchAll(\PDO::FETCH_ASSOC);
    if (!is_array($rows)
        || !in_array($select->errorCode(), [null, '00000', '02000'], true)) {
        throw new \RuntimeException('OUTBOX_READ_FAILED');
    }
    $composer = new \Prisma\Sif\Service\NotificationMailComposer();
    $summary = ['ok' => true, 'status' => 'READ_ONLY_NO_SMTP',
        'checked' => 0, 'ready' => 0, 'blocked' => 0, 'templates' => []];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $code = (string) ($row['TEMPLATE_CODE'] ?? '');
        $copy = $row;
        $copy['STATUS'] = 'PENDING'; // In-memory only; never update the DB.
        ++$summary['checked'];
        try {
            $prepared = $composer->prepare($sif, $web, $copy, '');
            $result = ($prepared['ready'] ?? false) === true
                ? 'READY_NO_SMTP' : 'PREPARATION_NOT_READY';
        } catch (\Throwable $error) {
            $result = \Prisma\Sif\Service\RedsysDeniedPaymentPreSendRecovery::failureCode($error);
        }
        $summary['templates'][$code] ??= [];
        $summary['templates'][$code][$result] = 
            ($summary['templates'][$code][$result] ?? 0) + 1;
        if ($result === 'READY_NO_SMTP') ++$summary['ready'];
        else ++$summary['blocked'];
    }
    echo json_encode($summary,
        JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
} catch (\Throwable) {
    // No PDO error strings, credentials, private paths or bank/recipient data.
    echo '{"ok":false,"status":"DENIED_DIAGNOSTIC_ENV_OR_DB_REVIEW"}', PHP_EOL;
    exit(1);
}
