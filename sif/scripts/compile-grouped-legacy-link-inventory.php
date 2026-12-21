<?php
declare(strict_types=1);

/*
 * Offline inventory compiler, not a token validator or payment endpoint.
 * Only use URLs independently verified against original issued-mail records.
 * Never use user-submitted URLs or HTTP access logs as the trusted inventory.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require dirname(__DIR__) . '/src/autoload.php';

function groupedLegacyInventoryHash(string $url, \Prisma\Sif\Http\PayWebRouter $router): string
{
    if ($url === '' || strlen($url) > 8192 || preg_match('/[\x00-\x20\x7f]/', $url)) {
        throw new RuntimeException('INVALID_URL');
    }
    $parts = parse_url($url);
    if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
        || !in_array(strtolower($parts['host'] ?? ''), ['www.prisma.cat', 'prisma.cat', 'pay.prisma.cat'], true)
        || array_intersect(['user', 'pass', 'port', 'query', 'fragment'], array_keys($parts))) {
        throw new RuntimeException('INVALID_ORIGIN_OR_COMPONENTS');
    }
    $path = $parts['path'] ?? '';
    if (!str_starts_with($path, '/pagaments/')) {
        throw new RuntimeException('NOT_HISTORICAL_GROUPED_ROUTE');
    }
    $route = $router->resolve($path, 'GET');
    $token = $route['key'] ?? null;
    if (($route['status'] ?? 0) !== 200 || ($route['file'] ?? '') !== 'pagina_pagament_grup_automatic.php'
        || !is_string($token) || $token === '' || strlen($token) > 2048
        || !preg_match('#^[A-Za-z0-9+/]+={0,2}$#D', $token)) {
        throw new RuntimeException('INVALID_LEGACY_TOKEN_SHAPE');
    }
    $raw = base64_decode($token, true);
    // Historical CBC envelope: 16 byte IV, 32 byte MAC, at least one 16 byte block.
    // Shape is not cryptographic or issuance evidence. Runtime still decodes with the key.
    if ($raw === false || strlen($raw) < 64 || (strlen($raw) - 48) % 16 !== 0
        || base64_encode($raw) !== $token) {
        throw new RuntimeException('INVALID_LEGACY_ENVELOPE');
    }
    return hash('sha256', $token);
}

function groupedLegacyInventoryCompile($input, \Prisma\Sif\Http\PayWebRouter $router): array
{
    $hashes = [];
    $lineNumber = 0;
    $accepted = 0;
    while (($line = fgets($input, 8194)) !== false) {
        ++$lineNumber;
        $line = rtrim($line, "\r\n");
        if ($line === '') continue;
        try {
            $hash = groupedLegacyInventoryHash($line, $router);
        } catch (RuntimeException $error) {
            // Fixed reason + line number only; no URL, token or personal data.
            throw new RuntimeException('LINE_' . $lineNumber . '_' . $error->getMessage());
        }
        ++$accepted;
        $hashes[$hash] = true;
    }
    if (!feof($input) || !$hashes) {
        throw new RuntimeException('EMPTY_OR_UNREADABLE_INVENTORY');
    }
    $unique = array_keys($hashes);
    sort($unique, SORT_STRING);
    return ['hashes' => $unique, 'accepted' => $accepted];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($argc !== 1) {
        fwrite(STDERR, "Usage: php compile-grouped-legacy-link-inventory.php < private-verified-urls.txt\n");
        exit(2);
    }
    try {
        $router = new \Prisma\Sif\Http\PayWebRouter(require dirname(__DIR__) . '/config/pay-web-routes.php');
        $inventory = groupedLegacyInventoryCompile(STDIN, $router);
        // No partial stdout if any line failed. Output is private configuration, not a log.
        fwrite(STDOUT, implode(',', $inventory['hashes']) . PHP_EOL);
        fwrite(STDERR, 'Accepted rows: ' . $inventory['accepted'] . '; unique hashes: '
            . count($inventory['hashes']) . PHP_EOL);
    } catch (RuntimeException $error) {
        fwrite(STDERR, $error->getMessage() . PHP_EOL);
        exit(1);
    }
}
