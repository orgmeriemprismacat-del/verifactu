<?php

declare(strict_types=1);

require_once __DIR__ . '/../src/Service/CronLogFileNamer.php';
require_once __DIR__ . '/../src/Service/PostPaymentCronResultRecorder.php';
require_once __DIR__ . '/../src/Service/AeatComviveWorkerResultRecorder.php';
require_once __DIR__ . '/../src/Service/RedsysPreflightResultRecorder.php';
require_once __DIR__ . '/../src/Service/RedsysQueueCronRunRecorder.php';

use Prisma\Sif\Service\AeatComviveWorkerResultRecorder;
use Prisma\Sif\Service\CronLogFileNamer;
use Prisma\Sif\Service\PostPaymentCronResultRecorder;
use Prisma\Sif\Service\RedsysPreflightResultRecorder;
use Prisma\Sif\Service\RedsysQueueCronRunRecorder;

/**
 * Offline regression: each readable Comvive alias writes its own JSON;
 * running an original launcher still writes the untouched historical JSON.
 * This test performs no DB, SMTP, Redsys, PDF or AEAT operations.
 */
$root = sys_get_temp_dir() . '/prisma-cron-json-' . bin2hex(random_bytes(8));
$originalEntry = $_SERVER['SCRIPT_FILENAME'] ?? null;
$checks = 0;

function requireReport(string $path, string $status): void
{
    if (!is_file($path)) {
        throw new RuntimeException('MISSING_REPORT_' . basename($path));
    }
    $content = json_decode((string) file_get_contents($path), true);
    if (!is_array($content) || ($content['status'] ?? null) !== $status) {
        throw new RuntimeException('INVALID_REPORT_' . basename($path));
    }
}

try {
    if (!mkdir($root . '/scripts/cron', 0700, true)
        || !mkdir($root . '/private/logs', 0700, true)) {
        throw new RuntimeException('TEMP_DIRECTORY_UNAVAILABLE');
    }
    $aliases = [
        'AEAT_TEST' => ['factures-enviar-registres-aeat', 'postpayment-aeat-test-last.json'],
        'AEAT_BATCH20_DEV' => ['factures-enviar-registres-aeat-lot20', 'aeat-batch20-dev-last.json'],
        'PDF' => ['factures-generar-pdf', 'postpayment-pdf-last.json'],
        'COURSE_SMTP_QA' => ['correus-confirmacio-pagament-curs', 'postpayment-course-mail-last.json'],
        'RECEIPT_SMTP_QA' => ['correus-resguards-pack-grup', 'postpayment-receipt-mail-last.json'],
        'PAYMENT_DENIED_MAIL_QA' => ['correus-pagaments-denegats', 'postpayment-denied-mail-last.json'],
        'COURSE_LEGACY_PLAN' => ['avisos-interns-curs-preparar-cua', 'course-legacy-notice-plan-last.json'],
        'COURSE_LEGACY_SMTP_QA' => ['correus-avisos-interns-curs', 'course-legacy-notice-mail-last.json'],
        'USOC_SECRETARY_SMTP_QA' => ['correus-validacions-usoc', 'usoc-secretary-mail-last.json'],
        'DISCOUNT_EVIDENCE_SMTP_QA' => ['correus-descomptes-documentals', 'discount-evidence-mail-last.json'],
        'NOVICE_SECRETARY_SMTP_QA' => ['correus-docent-novell', 'novice-secretary-mail-last.json'],
        'AEAT_INCIDENT_MAIL' => ['correus-incidencies-aeat', 'aeat-incident-mail-last.json'],
    ];
    foreach ($aliases as $role => [$alias, $legacyName]) {
        $entry = $root . '/scripts/cron/' . $alias . '.php';
        file_put_contents($entry, "<?php\n");
        $_SERVER['SCRIPT_FILENAME'] = $entry;
        PostPaymentCronResultRecorder::blocked($root, $role, 'OFFLINE_TEST');
        requireReport($root . '/private/logs/' . $alias . '-last.json', 'BLOCKED');
        if (is_file($root . '/private/logs/' . $legacyName)) {
            throw new RuntimeException('LEGACY_OVERWRITTEN_' . $role);
        }
        $checks++;

        $_SERVER['SCRIPT_FILENAME'] = $root . '/scripts/comvive-original.php';
        PostPaymentCronResultRecorder::blocked($root, $role, 'OFFLINE_TEST');
        requireReport($root . '/private/logs/' . $legacyName, 'BLOCKED');
        $checks++;
    }
    // Manual mail remains flat; punctual QA jobs are now under proves/.
    $manual = [
        'MANUAL_INVOICE_SMTP_QA' => ['correus-factures-manuals', 'manual-invoice-mail-last.json', ''],
        'MANUAL_INVOICE_PREFLIGHT' => ['factures-manuals-preflight', 'manual-invoice-preflight-last.json', 'proves/'],
        'MANUAL_INVOICE_PURE_QA' => ['factures-manuals-qa-pura', 'manual-invoice-pure-qa-last.json', 'proves/'],
    ];
    mkdir($root . '/scripts/cron/proves', 0700);
    foreach ($manual as $role => [$alias, $legacy, $folder]) {
        $entry = $root . '/scripts/cron/' . $folder . $alias . '.php';
        file_put_contents($entry, "<?php\n");
        $_SERVER['SCRIPT_FILENAME'] = $entry;
        PostPaymentCronResultRecorder::blocked($root, $role, 'OFFLINE_TEST');
        requireReport($root . '/private/logs/' . $alias . '-last.json', 'BLOCKED');
        if (is_file($root . '/private/logs/' . $legacy)) {
            throw new RuntimeException('MANUAL_LEGACY_OVERWRITTEN_' . $role);
        }
        $checks++;
    }
    // A non-manual alias in proves/ is not an allowed report entrypoint.
    $unapproved = $root . '/scripts/cron/proves/factures-generar-pdf.php';
    file_put_contents($unapproved, "<?php\n");
    $_SERVER['SCRIPT_FILENAME'] = $unapproved;
    if (CronLogFileNamer::forAlias($root, 'factures-generar-pdf', 'postpayment-pdf-last.json')
        !== 'postpayment-pdf-last.json') {
        throw new RuntimeException('UNAPPROVED_PROVES_ALIAS_ACCEPTED');
    }
    $checks++;
    // Relocated aliases keep the same report name even without flat files.
    mkdir($root . '/scripts/cron/aeat', 0700);
    foreach (['AEAT_TEST', 'AEAT_BATCH20_DEV', 'AEAT_INCIDENT_MAIL'] as $role) {
        [$alias, $legacy] = $aliases[$role];
        unlink($root . '/scripts/cron/' . $alias . '.php');
        $entry = $root . '/scripts/cron/aeat/' . $alias . '.php';
        file_put_contents($entry, "<?php\n");
        unlink($root . '/private/logs/' . $alias . '-last.json');
        unlink($root . '/private/logs/' . $legacy);
        $_SERVER['SCRIPT_FILENAME'] = $entry;
        PostPaymentCronResultRecorder::blocked($root, $role, 'AEAT_SEND_DISABLED');
        requireReport($root . '/private/logs/' . $alias . '-last.json', 'BLOCKED');
        if (is_file($root . '/private/logs/' . $legacy)) {
            throw new RuntimeException('RELOCATED_AEAT_LEGACY_OVERWRITTEN_' . $role);
        }
        $checks++;
    }
    // A non-AEAT alias must never become eligible merely by using aeat/.
    $wrongAe = $root . '/scripts/cron/aeat/factures-generar-pdf.php';
    file_put_contents($wrongAe, "<?php\n");
    $_SERVER['SCRIPT_FILENAME'] = $wrongAe;
    if (CronLogFileNamer::forAlias($root, 'factures-generar-pdf', 'postpayment-pdf-last.json')
        !== 'postpayment-pdf-last.json') {
        throw new RuntimeException('UNAPPROVED_AEAT_ALIAS_ACCEPTED');
    }
    $checks++;
    // Symlinked aliases must not redirect reports even if the target is valid.
    $wrongEntry = $root . '/scripts/cron/aeat/correus-incidencies-aeat.php';
    $link = $root . '/scripts/cron/correus-incidencies-aeat.php';
    if (function_exists('symlink') && @symlink($wrongEntry, $link)) {
        $_SERVER['SCRIPT_FILENAME'] = $link;
        if (CronLogFileNamer::forAlias($root, 'correus-incidencies-aeat', 'aeat-incident-mail-last.json')
            !== 'aeat-incident-mail-last.json') {
            throw new RuntimeException('AEAT_SYMLINK_ENTRYPOINT_ACCEPTED');
        }
        unlink($link);
        $checks++;
    }
    // The same nested alias covers the non-DEV recorder, with identical naming.
    $_SERVER['SCRIPT_FILENAME'] = $root . '/scripts/cron/aeat/factures-enviar-registres-aeat.php';
    unlink($root . '/private/logs/factures-enviar-registres-aeat-last.json');
    if (!AeatComviveWorkerResultRecorder::blocked($root, 'preproduction', 'test', 'OFFLINE_TEST')) {
        throw new RuntimeException('AEAT_NAMED_REPORT_FAILED');
    }
    requireReport($root . '/private/logs/factures-enviar-registres-aeat-last.json', 'BLOCKED');
    $checks++;
    $_SERVER['SCRIPT_FILENAME'] = $root . '/scripts/comvive-original.php';
    if (!AeatComviveWorkerResultRecorder::blocked($root, 'preproduction', 'test', 'OFFLINE_TEST')) {
        throw new RuntimeException('AEAT_LEGACY_REPORT_FAILED');
    }
    requireReport($root . '/private/logs/postpayment-aeat-worker-last.json', 'BLOCKED');
    $checks++;

    $redsysAlias = 'pagaments-redsys-processar-cua';
    $redsysEntry = $root . '/scripts/cron/' . $redsysAlias . '.php';
    file_put_contents($redsysEntry, "<?php\n");
    $_SERVER['SCRIPT_FILENAME'] = $redsysEntry;
    if (!RedsysPreflightResultRecorder::save($root, '{"ok":true}')) {
        throw new RuntimeException('REDSYS_NAMED_PREFLIGHT_FAILED');
    }
    if (!is_file($root . '/private/logs/' . $redsysAlias . '-preflight-last.json')) {
        throw new RuntimeException('REDSYS_NAMED_PREFLIGHT_MISSING');
    }
    $checks++;
    if (!RedsysQueueCronRunRecorder::blocked($root)) {
        throw new RuntimeException('REDSYS_NAMED_RUN_FAILED');
    }
    requireReport($root . '/private/logs/' . $redsysAlias . '-run-last.json', 'BLOCKED');
    $checks++;
    $_SERVER['SCRIPT_FILENAME'] = $root . '/scripts/comvive-original.php';
    if (!RedsysPreflightResultRecorder::save($root, '{"ok":true}')
        || !RedsysQueueCronRunRecorder::blocked($root)) {
        throw new RuntimeException('REDSYS_LEGACY_REPORT_FAILED');
    }
    if (!is_file($root . '/private/logs/redsys-preflight-last.json')) {
        throw new RuntimeException('REDSYS_LEGACY_PREFLIGHT_MISSING');
    }
    requireReport($root . '/private/logs/redsys-worker-last.json', 'BLOCKED');
    $checks += 2;

    // New canonical folders share exactly the old report filenames.
    foreach (['pagaments','factures','correus','devolucions','supervisio'] as $folder) {
        mkdir($root . '/scripts/cron/' . $folder, 0700);
    }
    $aliases['GIFT_SMTP_QA'] = ['correus-confirmacio-pagament-regal','postpayment-gift-mail-last.json'];
    $aliases['MANUAL_INVOICE_SMTP_QA'] = ['correus-factures-manuals','manual-invoice-mail-last.json'];
    $folders = [
        'PDF' => 'factures',
        'COURSE_SMTP_QA' => 'correus',
        'RECEIPT_SMTP_QA' => 'correus',
        'PAYMENT_DENIED_MAIL_QA' => 'correus',
        'COURSE_LEGACY_PLAN' => 'correus',
        'COURSE_LEGACY_SMTP_QA' => 'correus',
        'USOC_SECRETARY_SMTP_QA' => 'correus',
        'DISCOUNT_EVIDENCE_SMTP_QA' => 'correus',
        'NOVICE_SECRETARY_SMTP_QA' => 'correus',
        'GIFT_SMTP_QA' => 'correus',
        'MANUAL_INVOICE_SMTP_QA' => 'factures',
    ];
    foreach ($folders as $role => $folder) {
        [$alias, $legacy] = $aliases[$role];
        $entry = $root . '/scripts/cron/' . $folder . '/' . $alias . '.php';
        file_put_contents($entry, "<?php\n");
        $_SERVER['SCRIPT_FILENAME'] = $entry;
        @unlink($root . '/private/logs/' . $alias . '-last.json');
        @unlink($root . '/private/logs/' . $legacy);
        PostPaymentCronResultRecorder::blocked($root, $role, 'OFFLINE_TEST');
        requireReport($root . '/private/logs/' . $alias . '-last.json', 'BLOCKED');
        if (is_file($root . '/private/logs/' . $legacy)) {
            throw new RuntimeException('NESTED_LEGACY_OVERWRITTEN_' . $role);
        }
        $checks++;
    }
    // REGAL scope is exact, both old and new; other paths never attain it.
    $gift = 'correus-confirmacio-pagament-regal';
    $giftNested = $root . '/scripts/cron/correus/' . $gift . '.php';
    $giftFlat = $root . '/scripts/cron/' . $gift . '.php';
    file_put_contents($giftFlat, "<?php\n");
    foreach ([$giftFlat,$giftNested] as $entry) {
        $_SERVER['SCRIPT_FILENAME'] = $entry;
        if (!CronLogFileNamer::matchesAlias($root,$gift)) throw new RuntimeException('GIFT_SCOPE_LOST');
        $checks++;
    }
    $giftWrong = $root . '/scripts/cron/factures/' . $gift . '.php';
    file_put_contents($giftWrong, "<?php\n");
    foreach ([$giftWrong,$root . '/scripts/cron/correus/correus-resguards-pack-grup.php'] as $entry) {
        $_SERVER['SCRIPT_FILENAME'] = $entry;
        if (CronLogFileNamer::matchesAlias($root,$gift)) throw new RuntimeException('GIFT_SCOPE_WIDENED');
        $checks++;
    }
    $nestedRedsys = $root . '/scripts/cron/pagaments/' . $redsysAlias . '.php';
    file_put_contents($nestedRedsys, "<?php\n");
    $_SERVER['SCRIPT_FILENAME'] = $nestedRedsys;
    @unlink($root . '/private/logs/' . $redsysAlias . '-preflight-last.json');
    @unlink($root . '/private/logs/' . $redsysAlias . '-run-last.json');
    if (!RedsysPreflightResultRecorder::save($root,'{"ok":true}') || !RedsysQueueCronRunRecorder::blocked($root)) {
        throw new RuntimeException('NESTED_REDSYS_FAILED');
    }
    if (!is_file($root . '/private/logs/' . $redsysAlias . '-preflight-last.json')) {
        throw new RuntimeException('NESTED_REDSYS_PREFLIGHT_MISSING');
    }
    requireReport($root . '/private/logs/' . $redsysAlias . '-run-last.json','BLOCKED');
    $checks += 2;

    // A hosting launcher may include a real private alias as a PHP file.
    $launcher = $root . '/scripts/cron/unrelated.php';
    file_put_contents($launcher, "<?php\n");
    $_SERVER['SCRIPT_FILENAME'] = $launcher;
    file_put_contents($nestedRedsys, '<?php return \\Prisma\\Sif\\Service\\CronLogFileNamer::matchesAlias('
        . var_export($root, true) . ', ' . var_export($redsysAlias, true) . ');');
    if ((require $nestedRedsys) !== true) throw new RuntimeException('INCLUDED_ALIAS_LOST');
    if (CronLogFileNamer::matchesAlias($root,$redsysAlias)) throw new RuntimeException('INACTIVE_ALIAS_ACCEPTED');
    $checks += 2;
    $_SERVER['SCRIPT_FILENAME'] = $nestedRedsys;
    if (!RedsysQueueCronRunRecorder::bootstrap($root, 'production', 'RUN', 'REDSYS_CRON_DATABASE_MISMATCH'))
        throw new RuntimeException('BOOTSTRAP_REPORT_MISSING');
    requireReport($root . '/private/logs/' . $redsysAlias . '-bootstrap-last.json', 'BLOCKED');
    requireReport($root . '/private/logs/' . $redsysAlias . '-run-last.json', 'BLOCKED');
    if (RedsysQueueCronRunRecorder::bootstrap($root, 'production', 'RUN', 'PRIVATE_ERROR'))
        throw new RuntimeException('UNSAFE_BOOTSTRAP_ERROR');
    $checks += 3;

    // A user-controlled or unrecognized entrypoint cannot redirect the log.
    $_SERVER['SCRIPT_FILENAME'] = $root . '/scripts/cron/unrelated.php';
    if (CronLogFileNamer::forAlias($root, 'factures-generar-pdf',
            'postpayment-pdf-last.json') !== 'postpayment-pdf-last.json') {
        throw new RuntimeException('ARBITRARY_ENTRYPOINT_ACCEPTED');
    }
    $checks++;
    echo json_encode(['ok' => true, 'checks' => $checks], JSON_THROW_ON_ERROR), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'CRON_JSON_NAME_TEST_FAILED ' . $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    if ($originalEntry === null) {
        unset($_SERVER['SCRIPT_FILENAME']);
    } else {
        $_SERVER['SCRIPT_FILENAME'] = $originalEntry;
    }
    foreach (glob($root . '/private/logs/*.json') ?: [] as $path) {
        @unlink($path);
    }
    foreach (['pagaments','factures','correus','devolucions','supervisio'] as $folder) {
        foreach (glob($root . '/scripts/cron/' . $folder . '/*.php') ?: [] as $path) @unlink($path);
        @rmdir($root . '/scripts/cron/' . $folder);
    }
    foreach (glob($root . '/scripts/cron/proves/*.php') ?: [] as $path) {
        @unlink($path);
    }
    @rmdir($root . '/scripts/cron/proves');
    foreach (glob($root . '/scripts/cron/aeat/*.php') ?: [] as $path) {
        @unlink($path);
    }
    @rmdir($root . '/scripts/cron/aeat');
    foreach (glob($root . '/scripts/cron/*.php') ?: [] as $path) {
        @unlink($path);
    }
    @rmdir($root . '/private/logs');
    @rmdir($root . '/private');
    @rmdir($root . '/scripts/cron');
    @rmdir($root . '/scripts');
    @rmdir($root);
}
