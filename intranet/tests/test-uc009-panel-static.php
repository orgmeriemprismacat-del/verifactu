<?php

declare(strict_types=1);

/**
 * UC-009 static contract only; no HTTP/SQL/email/AEAT calls.
 * Run from repository root: php intranet/tests/test-uc009-panel-static.php
 */
$root = dirname(__DIR__);
$sources = [
    'page' => $root . '/sif-registres-aeat.php',
    'script' => $root . '/public/js/sif-registres-aeat.js',
    'css' => $root . '/public/css/sif-registres-aeat.css',
    'bridge' => $root . '/app/ajax/sif/sifAeat.php',
    'client' => $root . '/SifInternalAeatClient.php',
    'actor' => $root . '/SifAuthenticatedActor.php',
];

$tested = 0;
$require = static function (bool $condition, string $message) use (&$tested): void {
    $tested++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

try {
    $content = [];
    foreach ($sources as $name => $path) {
        $data = is_file($path) ? file_get_contents($path) : false;
        $require(is_string($data), "UC-009 missing component: {$name}");
        $content[$name] = $data;
    }

    foreach ([
        'page' => [
            'inc/comprovarSessio.php', 'SIF_AEAT_READ_ROLES',
            'sif_aeat_csrf', '/js/sif-registres-aeat.js',
            'Entorn AEAT', 'Release',
        ],
        'script' => [
            "credentials: 'same-origin'", "action: 'summary'",
            "action: 'list'", "action: 'detail'",
            "action: 'preflight'", "action: 'reconcile'",
            "action: 'reconcile_evidence'", 'csrf_token: csrf',
            'requiredChecks.has(key)', 'ENVIRONMENT', 'RELEASE_ID',
        ],
        'bridge' => [
            "'POST'", 'inc/comprovarSessio.php',
            'SifAuthenticatedActor::fromUser($usuariObject)',
            "['reconcile', 'reconcile_evidence']",
            "['summary', 'list', 'detail', 'preflight', 'reconcile', 'reconcile_evidence']",
            "'Unknown AEAT action'",
            'hash_equals($stored, $csrf)',
            'SifInternalAeatClient',
        ],
        'client' => [
            "hash_hmac('sha256'", 'CURLOPT_FOLLOWLOCATION => false',
            'CURLOPT_SSL_VERIFYPEER => true',
            'CURLOPT_SSL_VERIFYHOST => 2',
            'CURLOPT_PROTOCOLS =>',
            'SIF_INTERNAL_AEAT_URL', 'SIF_INTERNAL_API_SECRET',
            'SIF AEAT internal API requires HTTPS',
        ],
    ] as $name => $tokens) {
        foreach ($tokens as $token) {
            $require(
                str_contains($content[$name], $token),
                "UC-009 {$name} is missing expected contract: {$token}"
            );
        }
    }

    // SENT és un estat de cua remot, no ACCEPTED: provar els dos usos visibles.
    $require(
        str_contains($content['script'], "SENT: 'text-bg-secondary'"),
        'UC-009 SENT must not display as a confirmed AEAT acceptance'
    );
    $require(
        str_contains($content['script'], "ACCEPTED: 'text-bg-success'"),
        'UC-009 confirmed AEAT acceptance must retain its distinct status'
    );
    $require(
        str_contains($content['script'], 'Tramesa processada; no implica acceptació AEAT.'),
        'UC-009 SENT status explanation must be visible to operators'
    );
    $require(
        str_contains($content['script'], 'queueBadge(row.STATUS)')
            && str_contains($content['script'], 'queueBadge(queue.STATUS)'),
        'UC-009 status explanation must cover queue list and detail'
    );

    // The UI must mirror the server's fail-closed rule for tied maximum
    // attempt numbers: never offer two reconciliation actions that will fail.
    $require(
        str_contains($content['script'], 'latestMatches.length === 1')
            && str_contains($content['script'], 'uniqueLatest &&'),
        'UC-009 tied latest attempts must not offer reconciliation actions'
    );
    $require(
        str_contains($content['script'], "data.queue_alerts")
            && str_contains($content['script'], "data.queue_head"),
        'UC-009 preflight must show operational queue alerts and the redacted chain head'
    );
    $require(
        str_contains($content['script'], 'queueAlerts.map(code =>')
            && str_contains($content['script'], "esc(code)")
            && str_contains($content['script'], "esc(head.queue_id)"),
        'UC-009 operational metadata must be HTML-escaped'
    );
    $require(
        str_contains($content['script'], 'no implica acceptació AEAT')
            && str_contains($content['script'], 'No es pot forçar cap enviament.'),
        'UC-009 no preflight status is authority to resend or claim acceptance'
    );

    $require(
        !str_contains($content['bridge'], '$_GET['),
        'UC-009 bridge cannot mutate through GET'
    );
    $require(
        !str_contains($content['client'], 'CURLOPT_SSL_VERIFYPEER => false'),
        'UC-009 client cannot disable certificate verification'
    );

    echo "UC-009 STATIC: {$tested} assertions passed; no runtime calls executed.\n";
} catch (Throwable $failure) {
    fwrite(STDERR, '[FAIL] ' . $failure->getMessage() . "\n");
    exit(1);
}
