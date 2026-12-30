<?php
declare(strict_types=1);
// Only the existing DEV token-gated POST dispatcher may run the SMTP probe.
// Never send DATA, create an enrollment, change a credential or write to WEB.
if (!defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED') || PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED !== true
    || strtolower(trim((string) getenv('SIF_ENV'))) !== 'development'
    || strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE'))) !== 'redirect') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../PrismaWebLayout.php';
require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
require_once PrismaWebLayout::path('MailSMTPComvive.php');
$connection = null;
$output = ['build' => 'WEB-SMTP-20261230-02', 'messages_sent' => 0, 'profiles' => []];
try {
    $config = WebDatabaseConfig::read();
    if ($config['name'] !== 'web_dev' || str_starts_with($config['host'], 'p:')) {
        throw new RuntimeException('WRONG_DATABASE');
    }
    $connection = new mysqli($config['host'], $config['user'], $config['password'],
        $config['name'], (int) $config['port']);
    unset($config);
    if ($connection->connect_errno || !$connection->set_charset('utf8mb4')
        || !$connection->begin_transaction(MYSQLI_TRANS_START_READ_ONLY)) {
        throw new RuntimeException('WEB_SMTP_PROBE_DATABASE_UNAVAILABLE');
    }
    $profiles = [
        'COPY' => ['autentificacioInscripcioCopiaInscripcionsFormacio', 'inscripcions@formacio.prisma.cat'],
        'SECRETARIA' => ['autentificacioInscripcio', 'secretaria@prisma.cat'],
        'PAYMENT' => ['autentificacioPagament', null],
    ];
    $credentials = [];
    foreach ($profiles as $label => [$key, $from]) {
        $stmt = $connection->prepare("SELECT VALOR FROM params WHERE TIPUS=? AND DATAI<=CURRENT_TIMESTAMP
            AND (DATAF IS NULL OR DATAF>=CURRENT_TIMESTAMP) LIMIT 2");
        if (!$stmt) throw new RuntimeException('WEB_SMTP_PROBE_READ_FAILED');
        try {
            if (!$stmt->bind_param('s', $key) || !$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('WEB_SMTP_PROBE_READ_FAILED');
            }
            if ($stmt->num_rows !== 1 || !$stmt->bind_result($value) || $stmt->fetch() !== true) {
                $output['profiles'][$label] = ['auth' => 'PROFILE_MISSING_OR_DUPLICATED'];
                continue;
            }
            $parts = \Prisma\Mail\MailConfig::parameterProfile((string)$value, $key);
            if ($parts === null) {
                $output['profiles'][$label] = ['auth' => 'PROFILE_INVALID'];
                continue;
            }
            $credentials[$label] = [$parts[0], $parts[1], $from ?? $parts[0]];
        } finally {
            unset($value, $parts);
            $stmt->close();
        }
    }
    $connection->rollback();
    $connection->close();
    $connection = null;
    // Do not keep a DB snapshot/connection open while waiting on remote SMTP.
    foreach ($credentials as $label => [$user, $password, $from]) {
        $output['profiles'][$label] = MailSMTPComvive::probeDevTransport($user, $password, $from);
        unset($user, $password);
    }
    unset($credentials);
} catch (Throwable $failure) {
    // Never print exception details, database credentials, SMTP addresses or replies.
    $output['error'] = 'SMTP_PROBE_UNAVAILABLE';
    http_response_code(503);
} finally {
    if ($connection !== null) {
        try { $connection->rollback(); $connection->close(); } catch (Throwable $ignored) {}
    }
}
echo json_encode($output, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
