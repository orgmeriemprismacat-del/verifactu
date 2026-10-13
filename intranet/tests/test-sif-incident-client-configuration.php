<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/SifInternalApiClient.php';

// No network calls: all cases must fail before HTTP transport.
putenv('SIF_INTERNAL_API_URL=https://pay-dev.prisma.cat/api/factures/query.php');
putenv('SIF_INTERNAL_INCIDENT_SIGNED_PATH=/api/incidents/manage.php');
$client = new SifInternalApiClient(
    'https://pay-dev.prisma.cat/api/factures/query.php',
    '/api/factures/query.php',
    'test-key-id',
    'test-only-secret'
);
function mustReject(callable $callback): void {
    try {
        $callback();
    } catch (InvalidArgumentException|RuntimeException $expected) {
        return;
    }
    throw new RuntimeException('Invalid incident client configuration was accepted');
}
mustReject(static fn () => $client->incidentSyncPage('test', ['SIF_READ'], -1, 1));
mustReject(static fn () => $client->incidentSyncPage('test', ['SIF_READ'], 0, 0));
mustReject(static fn () => $client->incidentSyncPage('test', ['SIF_READ'], 0, 101));
putenv('SIF_INTERNAL_INCIDENTS_URL=https://someone:password@pay-dev.prisma.cat/api/incidents/manage.php');
mustReject(static fn () => $client->incidentSyncPage('test', ['SIF_READ'], 0, 1));
putenv('SIF_INTERNAL_INCIDENTS_URL=https://pay-dev.prisma.cat/api/incidents/manage.php?unsafe=1');
mustReject(static fn () => $client->incidentSyncPage('test', ['SIF_READ'], 0, 1));
putenv('SIF_INTERNAL_INCIDENTS_URL=http://pay-dev.prisma.cat/api/incidents/manage.php');
mustReject(static fn () => $client->incidentSyncPage('test', ['SIF_READ'], 0, 1));
echo "PASS: invalid incident HMAC client settings rejected without HTTP\n";
