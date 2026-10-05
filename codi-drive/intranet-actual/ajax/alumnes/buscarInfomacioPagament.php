<?php

$root = dirname(__DIR__, 2);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalApiClient.php';

$user = null;
$intranet = null;

try {
    [$user, $intranet] = LegacyInvoiceReadContext::open('/alumnes/pagaments/');
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw new InvalidArgumentException('JSON no vàlid', 400);
    }

    $dni = strtoupper(trim((string) ($payload['dni'] ?? '')));
    $giftCode = strtoupper(trim((string) ($payload['codi_regal'] ?? $payload['codiRegal'] ?? '')));
    $invoiceNumber = strtoupper(trim((string) ($payload['num_fact'] ?? $payload['numFact'] ?? '')));

    $provided = array_filter([
        'dni' => $dni,
        'gift' => $giftCode,
        'invoice' => $invoiceNumber,
    ], static fn (string $value): bool => $value !== '');

    if (count($provided) !== 1) {
        throw new InvalidArgumentException(
            'Indica exactament un criteri: DNI/NIF, codi regal o número de factura',
            422
        );
    }

    $client = new SifInternalApiClient();
    $responses = [];
    $legacyContext = [
        'enrollment_ids' => [],
        'gift_factura_relacionada' => null,
    ];

    if ($dni !== '') {
        if (strlen($dni) > 32) {
            throw new InvalidArgumentException('DNI/NIF massa llarg', 422);
        }

        $responses[] = $client->searchInvoices(
            $actorId,
            $roles,
            ['billing_nif' => $dni],
            100
        );

        $legacyContext['enrollment_ids'] = paymentEnrollmentIdsByDocument($dni);
        if ($legacyContext['enrollment_ids'] !== []) {
            $responses[] = $client->searchInvoices(
                $actorId,
                $roles,
                [
                    'source_type' => 'INSCRIPCIO',
                    'source_ids' => $legacyContext['enrollment_ids'],
                ],
                100
            );
        }
    } elseif ($giftCode !== '') {
        if (strlen($giftCode) > 80) {
            throw new InvalidArgumentException('Codi regal massa llarg', 422);
        }

        $gift = paymentGiftLookup($giftCode);
        $facturaRelacionada = $gift['factura_relacionada'] ?? null;
        $giftId = (int) ($gift['id'] ?? 0);
        $legacyContext['gift_id'] = $giftId > 0 ? $giftId : null;
        $legacyContext['gift_factura_relacionada'] = $facturaRelacionada;

        if ($giftId > 0) {
            $responses[] = $client->searchInvoices(
                $actorId,
                $roles,
                [
                    'source_type' => 'REGAL',
                    'source_ids' => [$giftId],
                ],
                100
            );
        }

        if ($facturaRelacionada !== null) {
            $responses[] = $client->searchInvoices(
                $actorId,
                $roles,
                ['factura_relacionada' => $facturaRelacionada],
                100
            );
        }
    } else {
        if (strlen($invoiceNumber) > 40) {
            throw new InvalidArgumentException('Número de factura massa llarg', 422);
        }

        $responses[] = $client->searchInvoices(
            $actorId,
            $roles,
            ['num_visible' => $invoiceNumber],
            100
        );

        if (ctype_digit($invoiceNumber) && (int) $invoiceNumber > 0) {
            $responses[] = $client->searchInvoices(
                $actorId,
                $roles,
                ['factura_relacionada' => (int) $invoiceNumber],
                100
            );
        }
    }

    $merged = paymentMergeInvoiceResponses($responses);
    $merged['resolution'] = $merged['results'] === []
        ? 'NO_SIF_INVOICE'
        : 'SIF_INVOICES';
    $merged['legacy_context'] = $legacyContext;
    $merged['must_use_sif_for_mutation'] = true;
    $merged['legacy_payment_mutation_allowed'] = false;

    http_response_code(200);
    echo json_encode(
        $merged,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut consultar el SIF'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}

function paymentEnrollmentIdsByDocument(string $document): array
{
    $connection = new ConnexioWeb();
    $ids = [];

    try {
        $connection->connectarBD();
        $stmt = $connection->prepare(
            'SELECT ID FROM inscripcions WHERE DNI = ? ORDER BY ID DESC LIMIT 201'
        );
        $stmt->bind_param('s', $document);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($id);

        while ($stmt->fetch()) {
            $ids[(int) $id] = true;
            if (count($ids) > 200) {
                $connection->closeStmt();
                throw new InvalidArgumentException(
                    'Massa inscripcions coincideixen amb el document',
                    422
                );
            }
        }
        $connection->closeStmt();
    } finally {
        if (isset($connection->connexio) && $connection->connexio instanceof mysqli) {
            $connection->desconectarBD();
        }
    }

    return array_keys($ids);
}

function paymentGiftLookup(string $giftCode): array
{
    $connection = new ConnexioWeb();

    try {
        $connection->connectarBD();
        $stmt = $connection->prepare(
            'SELECT ID, FACT_REL FROM regal WHERE CODI = ? LIMIT 1'
        );
        $stmt->bind_param('s', $giftCode);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows() === 0) {
            $connection->closeStmt();
            return [
                'id' => null,
                'factura_relacionada' => null,
            ];
        }

        $stmt->bind_result($giftId, $facturaRelacionada);
        $stmt->fetch();
        $connection->closeStmt();

        $giftId = (int) $giftId;
        $facturaRelacionada = (int) $facturaRelacionada;

        return [
            'id' => $giftId > 0 ? $giftId : null,
            'factura_relacionada' => $facturaRelacionada > 0
                ? $facturaRelacionada
                : null,
        ];
    } finally {
        if (isset($connection->connexio) && $connection->connexio instanceof mysqli) {
            $connection->desconectarBD();
        }
    }
}

function paymentMergeInvoiceResponses(array $responses): array
{
    $merged = [];
    $hasMore = false;

    foreach ($responses as $response) {
        $status = (int) ($response['_http_status'] ?? 200);
        if ($status >= 400 || $status === 0) {
            throw new RuntimeException('SIF internal service unavailable', 502);
        }

        $hasMore = $hasMore || (($response['has_more'] ?? false) === true);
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
    usort($results, static function (array $left, array $right): int {
        return strcmp(
            (string) ($right['data_emissio'] ?? ''),
            (string) ($left['data_emissio'] ?? '')
        );
    });

    return [
        'ok' => true,
        'results' => $results,
        'count' => count($results),
        'has_more' => $hasMore,
    ];
}
