<?php
declare(strict_types=1);

/**
 * Temporary DEV/PRE diagnostic, deliberately excluded from runtime release manifests.
 * See UC017-WEB-PAY-CUSTODY-PREFLIGHT.md before FTP installation.
 * No DB, payment, real gift, rendering, SMTP or fiscal mutation.
 */
ini_set('display_errors', '0');
$cli = PHP_SAPI === 'cli';
$base = dirname(__DIR__);
$stage = 'BOOTSTRAP';
$report = ['version'=>'UC017_WEB_PAY_CUSTODY_PROBE_V1','checked_at_utc'=>gmdate('c'),
    'ok'=>false,'role'=>null,'sapi'=>PHP_SAPI];
if (!$cli) {
    header('Cache-Control: no-store, private, max-age=0');
    header('Pragma: no-cache');
    header('Referrer-Policy: no-referrer');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Frame-Options: DENY');
    header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}
$emit = static function(array $result, int $status) use ($cli): void {
    if (!$cli) { http_response_code($status); header('Content-Type: application/json; charset=utf-8'); }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
};
try {
    // WEB HTTP executes using WEB PHP-FPM; PAY HTTP uses checkout PHP-FPM;
    // PAY CLI must execute under the same Comvive cron user/runtime as REGAL.
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    $webHosts = ['web-dev.prisma.cat'=>'development','web-pre.prisma.cat'=>'preproduction'];
    $payHosts = ['pay-dev.prisma.cat'=>'development','pay-pre.prisma.cat'=>'preproduction'];
    if (!$cli && (!in_array(strtolower((string)($_SERVER['HTTPS'] ?? '')),['on','1'],true)
        || (!isset($webHosts[$host]) && !isset($payHosts[$host]))
        || realpath(__DIR__) !== realpath($base . '/public'))) {
        $emit(['ok'=>false,'error'=>'NOT_FOUND'],404); return;
    }
    $web = !$cli && isset($webHosts[$host]);
    $report['role'] = $web ? 'WEB_HTTP' : ($cli ? 'PAY_CRON_CLI' : 'PAY_HTTP');
    if ($web) {
        require_once $base . '/app/PrismaWebLayout.php';
        require_once $base . '/app/WebGiftCardReservationCustody.php';
    } else {
        if ($cli && realpath(__DIR__) !== realpath($base . '/scripts')) {
            throw new RuntimeException('CLI_LOCATION');
        }
        require $base . '/config/load-runtime-secrets.php';
        require_once $base . '/src/Service/WebGiftCardReservationCustody.php';
    }
    $env = (string)getenv('SIF_ENV');
    if (!in_array($env,['development','preproduction'],true)
        || (!$cli && $env !== ($web ? $webHosts[$host] : $payHosts[$host]))
        || getenv('SIF_GIFT_WEB_CARD_QA_ENABLED') !== '1') {
        $emit(['ok'=>false,'error'=>'NOT_FOUND'],404);
        if ($cli) exit(1);
        return;
    }
    $report['environment'] = $env;
    if (!$cli) {
        $secret = getenv('SIF_GIFT_WEB_CARD_QA_TOKEN');
        if (!is_string($secret) || strlen($secret)<32 || strlen($secret)>256
            || hash_equals($secret,(string)getenv('SIF_INTERNAL_API_SECRET'))) {
            $emit(['ok'=>false,'error'=>'QA_TOKEN_UNAVAILABLE'],503); return;
        }
        $method = $_SERVER['REQUEST_METHOD'] ?? '';
        if ($method === 'GET') {
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>UC-017 · Preflight privat</title>'
                . '<h1>UC-017 · ' . ($web ? 'WEB: crear prova' : 'PAY: llegir prova') . '</h1>'
                . '<p>Només prova sintètica DEV/PRE. Cap regal, factura, cobrament o correu real.</p>'
                . '<form method="post" autocomplete="off"><label>Token temporal <input type="password" name="token" minlength="32" maxlength="256" required></label>';
            if (!$web) echo '<p><label>Nonce WEB <input name="nonce" pattern="[a-f0-9]{32}" required></label></p>'
                . '<p><label>SHA-256 WEB <input name="sha256" pattern="[a-f0-9]{64}" required></label></p>';
            echo '<p><button>Executar comprovació</button></p></form></html>'; return;
        }
        $provided = $_POST['token'] ?? null;
        if ($method !== 'POST' || !is_string($provided) || strlen($provided)>256
            || !hash_equals($secret,$provided)) {
            $emit(['ok'=>false,'error'=>'NOT_AUTHORIZED'],403); return;
        }
        unset($secret,$provided,$_POST['token']);
    }
    $stage = 'PRIVATE_ROOT';
    // QA-only keys. Never configure the operational root merely to run a probe.
    $root = rtrim((string)getenv('SIF_GIFT_WEB_CARD_QA_ROOT'),DIRECTORY_SEPARATOR);
    $webPublic = rtrim((string)getenv('SIF_GIFT_WEB_CARD_QA_WEB_PUBLIC_ROOT'),DIRECTORY_SEPARATOR);
    $localPublic = realpath($base . '/public');
    if ($root === '' || $webPublic === '' || $localPublic === false
        || realpath($root) !== $root || realpath($webPublic) !== $webPublic
        || !is_dir($root) || !is_dir($webPublic)
        || ($web && $localPublic !== $webPublic)) {
        throw new RuntimeException('QA_ROOT_INVALID');
    }
    $webPrivate = dirname($webPublic) . '/private';
    if (realpath($webPrivate) !== $webPrivate
        || !str_starts_with($root,$webPrivate . DIRECTORY_SEPARATOR)
        || ($web && !is_writable($root))) {
        throw new RuntimeException('QA_ROOT_NOT_WEB_PRIVATE');
    }
    // If already configured for operations, compare; do not silently test another root.
    $configured = rtrim((string)getenv('SIF_GIFT_WEB_CARD_ROOT'),DIRECTORY_SEPARATOR);
    $configuredPublic = rtrim((string)getenv('SIF_GIFT_WEB_PUBLIC_ROOT'),DIRECTORY_SEPARATOR);
    if (($configured !== '' && $configured !== $root)
        || ($configuredPublic !== '' && $configuredPublic !== $webPublic)) {
        throw new RuntimeException('QA_OPERATIONAL_ROOT_MISMATCH');
    }
    $savedRoot = getenv('SIF_GIFT_WEB_CARD_ROOT');
    $savedPublic = getenv('SIF_GIFT_WEB_PUBLIC_ROOT');
    try {
        // Process-local only. No persisted configuration or flag change.
        putenv('SIF_GIFT_WEB_CARD_ROOT=' . $root);
        putenv('SIF_GIFT_WEB_PUBLIC_ROOT=' . $webPublic);
        new \Prisma\Sif\Service\WebGiftCardReservationCustody($localPublic);
        $stage = 'ISOLATED_PROBE';
        if ($web) {
            $nonce = bin2hex(random_bytes(16));
        } else {
            $nonce = $cli ? getenv('SIF_GIFT_WEB_CARD_QA_NONCE') : ($_POST['nonce'] ?? null);
            $expected = $cli ? getenv('SIF_GIFT_WEB_CARD_QA_SHA256') : ($_POST['sha256'] ?? null);
            if (!is_string($nonce) || preg_match('/^[a-f0-9]{32}$/D',$nonce)!==1
                || !is_string($expected) || preg_match('/^[a-f0-9]{64}$/D',$expected)!==1) {
                throw new RuntimeException('QA_PROOF_INVALID');
            }
        }
        $isolated = $root . '/.uc017-probe-' . $nonce;
        if ($web && (!mkdir($isolated,0700) || !chmod($isolated,0700))) {
            throw new RuntimeException('QA_ISOLATION_FAILED');
        }
        if (is_link($isolated) || realpath($isolated)!==$isolated || !is_dir($isolated)
            || (fileperms($isolated)&0077)!==0) throw new RuntimeException('QA_ISOLATION_INVALID');
        putenv('SIF_GIFT_WEB_CARD_ROOT=' . $isolated);
        $store = new \Prisma\Sif\Service\WebGiftCardReservationCustody($localPublic);
        $card = \Prisma\Sif\Service\WebGiftCardReservationCustody::fields([
            'CCURS'=>'QA','NOM_CURS'=>'Synthetic custody probe','ESTIL'=>1,
            'DESTI'=>'QA','DEDICATORIA'=>'QA','ORIGEN'=>'QA','CODI'=>'QA-' . $nonce
        ]);
        if ($web) {
            $stage = 'WEB_WRITE';
            // Synthetic header/EOF only: exercises the real custody contract,
            // not Dompdf or PDF viewing. ID 1 is inside the isolated QA root.
            $bytes = "%PDF-1.4\n% synthetic UC017 custody probe " . $nonce . "\n%%EOF\n";
            $result = $store->prepare(1,$card,static fn(array $unused): string=>$bytes,true);
            $expected = hash('sha256',$bytes);
        } else {
            $stage = 'PAY_READ';
            $result = $store->read(1,$card);
        }
        if (!is_array($result) || !hash_equals($expected,(string)($result['hash']??''))
            || !is_string($result['bytes']??null)
            || !hash_equals($expected,hash('sha256',$result['bytes']))) {
            throw new RuntimeException('QA_HASH_MISMATCH');
        }
        $codeHash = hash_file('sha256',(new ReflectionClass($store))->getFileName());
        if (!is_string($codeHash) || preg_match('/^[a-f0-9]{64}$/D',$codeHash)!==1) {
            throw new RuntimeException('QA_CODE_HASH_UNAVAILABLE');
        }
        $report += ['nonce'=>$nonce,'pdf_sha256'=>$expected,'size'=>$result['size'],
            'custody_code_sha256'=>$codeHash,
            'production_flags_changed'=>false,'real_data_used'=>false];
        $report['ok'] = true;
        $report['status'] = 'SYNTHETIC_PROBE_OK';
    } finally {
        if ($savedRoot === false) putenv('SIF_GIFT_WEB_CARD_ROOT'); else putenv('SIF_GIFT_WEB_CARD_ROOT='.$savedRoot);
        if ($savedPublic === false) putenv('SIF_GIFT_WEB_PUBLIC_ROOT'); else putenv('SIF_GIFT_WEB_PUBLIC_ROOT='.$savedPublic);
    }
    $emit($report,200);
} catch (Throwable $e) {
    // No raw exception, absolute path, secret, file content or customer data.
    $report['status'] = 'BLOCKED';
    $report['stage'] = $stage;
    $emit($report,503);
    if ($cli) exit(1);
}
