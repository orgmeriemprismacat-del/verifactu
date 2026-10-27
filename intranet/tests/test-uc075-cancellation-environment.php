<?php
declare(strict_types=1);

/** Existing source/pin/target guards, synthetic configuration; no DB or HTTP. */
require dirname(__DIR__) . '/Uc075CancellationConfig.php';
require dirname(__DIR__) . '/IntranetIdentityEnvironment.php';
$checks = 0;
function check(bool $ok, string $label): void { global $checks; if (!$ok) throw new RuntimeException('FAIL ' . $label); ++$checks; echo '[PASS] ' . $label . "\n"; }
function deny(callable $run, string $label): void { try { $run(); } catch (RuntimeException $e) { check($e->getCode() === 503, $label); return; } throw new RuntimeException('FAIL accepted ' . $label); }
$config = ['enabled' => true, 'approval_roles' => ['APPROVER'], 'execution_roles' => ['EXECUTOR'], 'reason_codes' => ['TEST']];
$saved = [];
$apply = static function (string $name, ?string $value) use (&$saved): void {
    if (!array_key_exists($name, $saved)) $saved[$name] = getenv($name);
    $value === null ? putenv($name) : putenv($name . '=' . $value);
};
try {
    foreach (['preproduction', 'production'] as $environment) {
        $pre = $environment === 'preproduction';
        $host = $pre ? 'pay-pre.prisma.cat' : 'pay.prisma.cat';
        $apply('SIF_ENV', $environment); $apply('SIF_UC075_INTRANET_ENABLED', '1');
        $apply('SIF_INTRANET_PREPARED_IDENTITY_ENABLED', null);
        deny(fn () => Uc075CancellationConfig::assertReady($config), $environment . ' UC075 flag cannot bypass identity preparation');
        $apply('SIF_INTRANET_PREPARED_IDENTITY_ENABLED', '1');
        $apply('SIF_INTRANET_APPROVED_IDENTITY_CONNECTIONS_SHA256', IntranetIdentityEnvironment::sourceDigest());
        foreach (['inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB', 'LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB', 'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB'] as $file => $name) {
            $bytes = file_get_contents(dirname(__DIR__) . '/' . $file);
            $apply($name, sha1('blob ' . strlen($bytes) . "\0" . $bytes));
        }
        $apply('SIF_LEGACY_DB_DSN', 'mysql:host=identity.synthetic.invalid;dbname=' . ($pre ? 'web_pre' : 'gestio') . ';charset=utf8mb4');
        $apply('SIF_LEGACY_DB_USER', 'synthetic_web_reader'); $apply('SIF_LEGACY_DB_PASSWORD', 'synthetic_web_secret');
        $apply('SIF_LEGACY_INTRANET_DB_DSN', 'mysql:host=identity.synthetic.invalid;dbname=' . ($pre ? 'intra_pre' : 'intranet_prisma') . ';charset=utf8mb4');
        $apply('SIF_LEGACY_INTRANET_DB_USER', 'synthetic_intra_reader'); $apply('SIF_LEGACY_INTRANET_DB_PASSWORD', 'synthetic_intra_secret');
        $apply('SIF_INTERNAL_API_KEY_ID', 'synthetic'); $apply('SIF_INTERNAL_API_SECRET', str_repeat('S', 48));
        $apply('SIF_INTERNAL_API_SIGNED_PATH', '/api/factures/query.php');
        $apply('SIF_INTERNAL_API_URL', 'https://' . $host . '/api/factures/query.php');
        Uc075CancellationConfig::assertReady($config); check(true, $environment . ' UC075 reuses the existing prepared same-environment boundary');
        foreach (['https://pay-dev.prisma.cat/api/factures/query.php', 'https://other.synthetic.invalid/api/factures/query.php', 'http://' . $host . '/api/factures/query.php', 'https://' . $host . ':8443/api/factures/query.php', 'https://' . $host . '/api/factures/query.php?foreign=1'] as $url) {
            $apply('SIF_INTERNAL_API_URL', $url);
            deny(fn () => Uc075CancellationConfig::assertReady($config), $environment . ' foreign target rejected ' . $url);
        }
    }
} finally {
    foreach ($saved as $name => $value) $value === false ? putenv($name) : putenv($name . '=' . $value);
}
echo "UC-075 environment contract: {$checks} PASS / 0 FAIL (synthetic config, no connection)\n";
