<?php

declare(strict_types=1);

$endpoint = __DIR__ . '/../public/ajax/enviarImatgeCarnetInscripcio.php';
$denyFile = __DIR__ . '/../public/ajax/carnets/.htaccess';
$source = file_get_contents($endpoint);
$deny = file_get_contents($denyFile);
$checks = 0;

function uc116Assert(bool $condition, string $label): void
{
    global $checks;
    ++$checks;
    if (!$condition) {
        fwrite(STDERR, "FAIL UC-116: {$label}\n");
        exit(1);
    }
}

uc116Assert(is_string($source), 'endpoint readable');
uc116Assert(!str_contains($source, 'move_uploaded_file'), 'no public upload write');
uc116Assert(!str_contains($source, 'MailSMTP'), 'no SMTP or legacy includes');
uc116Assert(!str_contains($source, 'carnets/'), 'no public path in upload response');
uc116Assert(is_string($deny) && str_contains($deny, 'Require all denied'), 'Apache 2.4 direct reads denied');
uc116Assert(str_contains($deny, 'Deny from all'), 'Apache 2.2 fallback denied');

foreach (['GET', 'POST'] as $method) {
    $_SERVER['REQUEST_METHOD'] = $method;
    $_POST = [
        'documentacio' => 'private-identity-sentinel',
        'codiCurs' => '../path-escape-sentinel',
        'edicio' => 'test',
    ];
    $_FILES = ['file' => ['name' => 'a.php', 'tmp_name' => '/tmp/sentinel']];
    http_response_code(200);
    ob_start();
    require $endpoint;
    $body = ob_get_clean();
    $response = json_decode((string) $body, true);
    uc116Assert(http_response_code() === 503, "{$method} returns 503");
    uc116Assert(is_array($response) && ($response['ok'] ?? null) === false, "{$method} fails closed");
    uc116Assert(($response['status'] ?? '') === 'DISCOUNT_EVIDENCE_UPLOAD_UNAVAILABLE', "{$method} machine status");
    uc116Assert(!str_contains($body, 'private-identity-sentinel'), "{$method} does not expose identity");
    uc116Assert(!str_contains($body, '../path-escape-sentinel'), "{$method} does not reflect path");
}

echo "UC-116 legacy upload barrier: {$checks}/{$checks} PASS (CLI; no HTTP/storage/E2E)\n";
