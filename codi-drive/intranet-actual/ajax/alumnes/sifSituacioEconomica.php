<?php

$root = dirname(__DIR__, 2);
chdir($root);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$enabled = filter_var(
    getenv('SIF_UC042_ECONOMIC_READ_ENABLED') ?: '0',
    FILTER_VALIDATE_BOOLEAN
);

if (!$enabled) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'SIF economic read model is disabled']);
    return;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

require_once $root . '/LegacyInvoiceReadContext.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifAuthenticatedActor.php';
require_once $root . '/SifInternalApiClient.php';

$usuariObject = null;
$intranetObject = null;

try {
    [$usuariObject, $intranetObject] = LegacyInvoiceReadContext::open();
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    [$actorId, $roles] = SifAuthenticatedActor::fromUser($usuariObject);

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        throw new InvalidArgumentException('Invalid JSON', 400);
    }

    $document = strtoupper(trim((string) ($payload['student_document'] ?? '')));
    if ($document === '' || strlen($document) > 32) {
        throw new InvalidArgumentException('Invalid student document', 422);
    }

    $enrollmentIds = uc042EnrollmentIdsByDocument($document);
    if ($enrollmentIds === []) {
        echo json_encode([
            'ok' => true,
            'enrollment_ids' => [],
            'summary' => [
                'facturat' => '0.00',
                'cobrat_assignat' => '0.00',
                'pendent_calculat' => '0.00',
                'saldo_disponible' => '0.00',
                'invoice_count' => 0,
                'credit_count' => 0,
            ],
            'invoices' => [],
            'payments' => [],
            'allocations' => [],
            'fund_movements' => [],
            'credits' => [],
            'incidents' => [],
            'resolution' => 'NO_ENROLLMENTS',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    $response = (new SifInternalApiClient())->viewStudentEconomicPosition(
        $actorId,
        $roles,
        $enrollmentIds
    );

    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status === 401 || $status >= 500 || $status === 0) {
        http_response_code(502);
        echo json_encode(['ok' => false, 'error' => 'SIF internal service unavailable']);
        return;
    }

    http_response_code($status >= 100 && $status <= 599 ? $status : 502);
    echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500 ? 'SIF economic query failed' : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($usuariObject, $intranetObject);
}

function uc042EnrollmentIdsByDocument(string $document): array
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
                    'Massa inscripcions coincideixen amb l’alumne; cal revisar la identitat',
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
