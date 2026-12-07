<?php
declare(strict_types=1);

/** Private no-argument PAY-DEV diagnostic; reads metadata/profile, never SMTP or work claims. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit(1); }
if (count($argv ?? []) !== 1) { fwrite(STDERR,"DISCOUNT_PREFLIGHT_ARGUMENTS_NOT_ALLOWED\n"); exit(64); }
$root = dirname(__DIR__);
require_once $root.'/src/autoload.php';
use Prisma\Sif\Service\DiscountValidationOperationalPreflight;

try {
    $config = require $root.'/config/sif.php';
    $report = DiscountValidationOperationalPreflight::inspect($config,$root);
} catch (Throwable) {
    $report = [
        'diagnostic_version'=>'DISCOUNT_VALIDATION_PREFLIGHT_V1',
        'checked_at_utc'=>gmdate('Y-m-d\TH:i:s\Z'),
        'mode'=>'READ_ONLY','status'=>'CONFIG_OR_CODE_UNAVAILABLE',
        'checks_passed'=>false,'smtp_verified'=>false,'validation_performed'=>false,
    ];
}
if (!DiscountValidationOperationalPreflight::save($root,$report)) {
    fwrite(STDERR,"DISCOUNT_PREFLIGHT_PRIVATE_REPORT_UNAVAILABLE\n");exit(1);
}
echo json_encode(['diagnostic_version'=>$report['diagnostic_version'],
    'status'=>$report['status'],'checks_passed'=>$report['checks_passed'],
    'smtp_verified'=>false],JSON_THROW_ON_ERROR),PHP_EOL;
exit($report['checks_passed'] ? 0 : 1);
