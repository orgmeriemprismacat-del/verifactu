<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Service/TransitionalCronEnvironment.php';

use Prisma\Sif\Service\TransitionalCronEnvironment as Policy;

function check(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}
function rejects(callable $operation): void
{
    try {
        $operation();
    } catch (RuntimeException) {
        return;
    }
    throw new RuntimeException('Expected fail-closed rejection');
}

foreach (['development', 'preproduction', 'production'] as $env) {
    putenv('SIF_ENV=' . $env);
    check(Policy::environment(['env' => $env]) === $env, 'Environment parity');
    rejects(static fn () => Policy::environment(['env' => 'test']));
}
putenv('SIF_ENV=preproduction');
rejects(static fn () => Policy::environment(['env' => 'production']));
putenv('SIF_ENV');
rejects(static fn () => Policy::environment(['env' => 'preproduction']));

$config = ['aeat' => ['send_enabled' => false], 'documents' => ['fiscal_qr_enabled' => false]];
foreach ([['0','0'], ['1','0'], ['0','1'], ['','0'], ['0','']] as [$aeat,$qr]) {
    putenv('SIF_AEAT_ENABLED=' . $aeat);
    putenv('SIF_FISCAL_QR_ENABLED=' . $qr);
    if ($aeat === '0' && $qr === '0') Policy::assertTransitional($config);
    else rejects(static fn () => Policy::assertTransitional($config));
}
putenv('SIF_AEAT_ENABLED=0');
putenv('SIF_FISCAL_QR_ENABLED=0');
rejects(static fn () => Policy::assertTransitional(['aeat' => ['send_enabled' => true], 'documents' => ['fiscal_qr_enabled' => false]]));
rejects(static fn () => Policy::assertTransitional(['aeat' => ['send_enabled' => false], 'documents' => ['fiscal_qr_enabled' => true]]));
rejects(static fn () => Policy::assertTransitional([]));
putenv('SIF_AEAT_ENABLED');
rejects(static fn () => Policy::assertTransitional($config));

// The no-DB test deliberately never calls assertDatabases or includes workers.
echo "TRANSITIONAL_CRON_ENVIRONMENT_OK\n";
