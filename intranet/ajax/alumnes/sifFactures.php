<?php

$root = dirname(__DIR__, 2);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$uc007Enabled = getenv('SIF_UC007_QUERY_ENABLED') === '1';

if (!$uc007Enabled) {
    http_response_code(200);
    echo json_encode([
        'ok' => true,
        'resolution' => 'FEATURE_DISABLED',
        'results' => [],
        'count' => 0,
        'has_more' => false,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

require_once $root . '/SifInvoiceReadContext.php';
require_once $root . '/Uc001ReadChannelGate.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalApiClient.php';

try {
    Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    Uc001ReadChannelGate::assertSifTarget((string) getenv('SIF_INTERNAL_API_URL'),
        (string) (getenv('SIF_INTERNAL_API_SIGNED_PATH') ?: '/api/factures/query.php'));
    [$actorId, $roles] = SifInvoiceReadContext::authenticate();

    $rawBody = file_get_contents('php://input', false, null, 0, 131073);
    if (is_string($rawBody) && strlen($rawBody) > 131072) throw new RuntimeException('Request body too large', 413);
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $client = new SifInternalApiClient();
    if (!is_string($payload['action'] ?? null)) throw new InvalidArgumentException('Invalid query action', 422);
    $action = strtolower(trim($payload['action']));
    foreach (['uuid_factura', 'id_insc'] as $key) {
        if (isset($payload[$key]) && !is_string($payload[$key]) && !is_int($payload[$key])) {
            throw new InvalidArgumentException('Invalid query identifier', 422);
        }
    }

    if ($action === 'view') {
        $response = $client->viewInvoice(
            $actorId,
            $roles,
            (string) ($payload['uuid_factura'] ?? '')
        );
    } elseif ($action === 'view_by_enrollment') {
        $idInsc = (string) ($payload['id_insc'] ?? '');
        if (!ctype_digit($idInsc) || (int) $idInsc <= 0) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Invalid enrollment id']);
            return;
        }

        $matches = $client->searchInvoices(
            $actorId,
            $roles,
            ['source_ids' => [(int) $idInsc], 'source_type' => 'INSCRIPCIO'],
            20
        );

        assertUc007InvoiceSearchResponse($matches);
        $matchStatus = $matches['_http_status'];
        if ($matchStatus < 400 && ($matches['has_more'] ?? false) === true) {
            http_response_code(422);
            echo json_encode([
                'ok' => false,
                'error' => 'Massa factures coincideixen amb aquesta inscripció; cal revisar-ne les relacions',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }
        if ($matchStatus >= 400) {
            $response = $matches;
        } else {
            $results = is_array($matches['results'] ?? null) ? $matches['results'] : [];

            if (count($results) === 0) {
                $response = [
                    'ok' => true,
                    'resolution' => 'NO_SIF',
                    'results' => [],
                    '_http_status' => 200,
                ];
            } elseif (count($results) === 1) {
                $uuid = (string) ($results[0]['uuid_factura'] ?? '');
                $response = $client->viewInvoice($actorId, $roles, $uuid);
                $response['resolution'] = 'VIEW';
            } else {
                $response = [
                    'ok' => true,
                    'resolution' => 'MULTIPLE',
                    'results' => $results,
                    'count' => count($results),
                    '_http_status' => 200,
                ];
            }
        }
    } elseif ($action === 'search') {
        $criteria = $payload['criteria'] ?? [];
        if (!is_array($criteria)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Invalid invoice search criteria']);
            return;
        }

        $limit = $payload['limit'] ?? 50;
        if (!is_int($limit) || $limit < 1 || $limit > 100) throw new InvalidArgumentException('Invalid query limit', 422);
        foreach (['participant_document', 'participant_email'] as $key) {
            if (isset($criteria[$key]) && !is_string($criteria[$key])) throw new InvalidArgumentException('Invalid participant identity', 422);
        }
        $participantDocument = strtoupper(trim((string) ($criteria['participant_document'] ?? '')));
        $participantEmail = strtolower(trim((string) ($criteria['participant_email'] ?? '')));
        unset($criteria['participant_document'], $criteria['participant_email']);

        if ($participantDocument !== '' || $participantEmail !== '') {
            if (strlen($participantDocument) > 32 || strlen($participantEmail) > 190) {
                http_response_code(422);
                echo json_encode(['ok' => false, 'error' => 'Invalid participant identity']);
                return;
            }

            $receiverCriteria = $criteria;
            if ($participantDocument !== '') {
                $receiverCriteria['billing_nif'] = $participantDocument;
            }
            if ($participantEmail !== '') {
                $receiverCriteria['billing_email'] = $participantEmail;
            }

            $responses = [
                $client->searchInvoices($actorId, $roles, $receiverCriteria, $limit),
            ];

            $sourceIds = enrollmentIdsByIdentity($participantDocument, $participantEmail);
            if ($sourceIds !== []) {
                $participantCriteria = $criteria;
                $participantCriteria['source_ids'] = $sourceIds;
                $participantCriteria['source_type'] = 'INSCRIPCIO';
                $responses[] = $client->searchInvoices(
                    $actorId,
                    $roles,
                    $participantCriteria,
                    $limit
                );
            }

            $response = mergeInvoiceSearchResponses($responses, $limit);
        } else {
            $response = $client->searchInvoices(
                $actorId,
                $roles,
                $criteria,
                $limit
            );
            assertUc007InvoiceSearchResponse($response);
        }
    } else {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Unknown invoice query action']);
        return;
    }

    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status === 401 || $status >= 500 || $status === 0) {
        http_response_code(502);
        echo json_encode([
            'ok' => false,
            'error' => 'SIF internal service unavailable',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 502;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500 ? 'SIF invoice query failed' : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}


function enrollmentIdsByIdentity(string $document, string $email): array
{
    $connection = new ConnexioWeb();
    $ids = [];

    try {
        $connection->connectarBD();

        if ($document !== '' && $email !== '') {
            $stmt = $connection->prepare(
                'SELECT ID FROM inscripcions WHERE DNI = ? AND CORREU = ? ORDER BY ID DESC LIMIT 201'
            );
            $stmt->bind_param('ss', $document, $email);
        } elseif ($document !== '') {
            $stmt = $connection->prepare(
                'SELECT ID FROM inscripcions WHERE DNI = ? ORDER BY ID DESC LIMIT 201'
            );
            $stmt->bind_param('s', $document);
        } elseif ($email !== '') {
            $stmt = $connection->prepare(
                'SELECT ID FROM inscripcions WHERE CORREU = ? ORDER BY ID DESC LIMIT 201'
            );
            $stmt->bind_param('s', $email);
        } else {
            return [];
        }

        try {
            if (!$stmt->execute() || !$stmt->store_result() || !$stmt->bind_result($id)) {
                throw new RuntimeException('Could not read enrollment identity matches', 503);
            }

            while (($fetched = $stmt->fetch()) !== null) {
                if ($fetched !== true) {
                    throw new RuntimeException('Incomplete enrollment identity matches', 503);
                }
                $ids[(int) $id] = true;
                if (count($ids) > 200) {
                    throw new InvalidArgumentException(
                        'Massa inscripcions coincideixen amb la identitat; afegeix un filtre més específic',
                        422
                    );
                }
            }
        } finally {
            $connection->closeStmt();
        }
    } finally {
        if (isset($connection->connexio) && $connection->connexio instanceof mysqli) {
            $connection->desconectarBD();
        }
    }

    return array_keys($ids);
}

function mergeInvoiceSearchResponses(array $responses, int $limit): array
{
    $merged = [];
    $status = 200;
    $hasMore = false;

    foreach ($responses as $response) {
        assertUc007InvoiceSearchResponse($response);
        $responseStatus = $response['_http_status'];
        if ($responseStatus >= 400) {
            return $response;
        }
        if (($response['has_more'] ?? false) === true) {
            $hasMore = true;
        }

        foreach (($response['results'] ?? []) as $invoice) {
            if (!is_array($invoice)) {
                continue;
            }

            $uuid = trim((string) ($invoice['uuid_factura'] ?? ''));
            if ($uuid !== '') {
                $merged[$uuid] = $invoice;
            }
        }
    }

    $results = array_values($merged);
    usort($results, static function (array $a, array $b): int {
        $year = ((int) ($b['any_fact'] ?? 0)) <=> ((int) ($a['any_fact'] ?? 0));
        if ($year !== 0) {
            return $year;
        }

        $series = strcmp((string) ($a['tipus_serie'] ?? ''), (string) ($b['tipus_serie'] ?? ''));
        if ($series !== 0) {
            return $series;
        }

        return ((int) ($b['num_seq'] ?? 0)) <=> ((int) ($a['num_seq'] ?? 0));
    });

    $limit = max(1, min(100, $limit));
    if (count($results) > $limit) {
        $hasMore = true;
    }
    $results = array_slice($results, 0, $limit);

    return [
        'ok' => true,
        'results' => $results,
        'count' => count($results),
        'has_more' => $hasMore,
        '_http_status' => $status,
    ];
}

/** An incomplete upstream search is an error, never evidence that SIF has no invoice. */
function assertUc007InvoiceSearchResponse(array $response): void
{
    $status = $response['_http_status'] ?? null;
    if (!is_int($status) || ($status !== 200 && ($status < 400 || $status > 599))) {
        throw new RuntimeException('Invalid SIF invoice search status', 502);
    }
    // Keep upstream 4xx/5xx for the existing error mapping; never merge their results.
    if ($status >= 400) {
        return;
    }
    if (($response['ok'] ?? null) !== true
        || !is_array($response['results'] ?? null)
        || !array_is_list($response['results'])
        || !is_int($response['count'] ?? null)
        || $response['count'] !== count($response['results'])
        || !is_bool($response['has_more'] ?? null)
    ) {
        throw new RuntimeException('Invalid SIF invoice search response', 502);
    }
    $seen = [];
    foreach ($response['results'] as $invoice) {
        if (!is_array($invoice)
            || !is_string($invoice['uuid_factura'] ?? null)
            || trim($invoice['uuid_factura']) === ''
            || isset($seen[$invoice['uuid_factura']])
        ) {
            throw new RuntimeException('Invalid SIF invoice search result', 502);
        }
        $seen[$invoice['uuid_factura']] = true;
    }
}
