<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Http/PayBrowserPrivacy.php';

use Prisma\Sif\Http\PayBrowserPrivacy;

$originalFlag = getenv('SIF_REDSYS_DIAGNOSTIC_LIVE');
$testUrl = 'https://sis-t.redsys.es:25443/sis/realizarPago';
$liveUrl = 'https://sis.redsys.es/sis/realizarPago';

$assert = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE');
    $developmentDefault = PayBrowserPrivacy::policy('development');
    $assert(str_contains($developmentDefault, $testUrl), 'DEV must permit TEST by default');
    $assert(!str_contains($developmentDefault, $liveUrl), 'DEV must deny LIVE by default');

    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE=1');
    $developmentDiagnostic = PayBrowserPrivacy::policy('development');
    $assert(str_contains($developmentDiagnostic, $testUrl), 'DEV diagnosis must retain TEST');
    $assert(str_contains($developmentDiagnostic, $liveUrl), 'DEV diagnosis must permit LIVE');

    foreach (['test', 'preproduction'] as $environment) {
        $policy = PayBrowserPrivacy::policy($environment);
        $assert(str_contains($policy, $testUrl), "$environment must permit TEST");
        $assert(!str_contains($policy, $liveUrl), "$environment must deny LIVE even with diagnostic flag");
    }

    $production = PayBrowserPrivacy::policy('production');
    $assert(str_contains($production, $liveUrl), 'PROD must permit LIVE');
    $assert(!str_contains($production, $testUrl), 'PROD must deny TEST');

    putenv('SIF_REDSYS_DIAGNOSTIC_LIVE=0');
    $assert(!str_contains(PayBrowserPrivacy::policy('development'), $liveUrl), 'DEV flag off must deny LIVE');

    echo "OK: isolated DEV CSP diagnostic toggle\n";
} finally {
    putenv($originalFlag === false
        ? 'SIF_REDSYS_DIAGNOSTIC_LIVE'
        : 'SIF_REDSYS_DIAGNOSTIC_LIVE=' . $originalFlag);
}
