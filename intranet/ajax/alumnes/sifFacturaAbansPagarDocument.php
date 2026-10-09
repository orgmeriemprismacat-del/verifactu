<?php

$root = dirname(__DIR__, 2);
chdir($root);

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? '')) !== 'POST') {
    http_response_code(405);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    return;
}

ob_start();
require_once $root . '/inc/comprovarSessio.php';
ob_end_clean();

if (!isset($configOk) || !$configOk || !isset($_SESSION['usuari'], $_SESSION['intranet'])) {
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Session not authorized']);
    return;
}

require_once $root . '/SifInvoiceBeforePaymentAccess.php';
require_once $root . '/SifInternalDocumentClient.php';

$user = null;
$intranet = null;

try {
    $user = is_string($_SESSION['usuari'])
        ? unserialize($_SESSION['usuari'])
        : $_SESSION['usuari'];
    $intranet = is_string($_SESSION['intranet'])
        ? unserialize($_SESSION['intranet'])
        : $_SESSION['intranet'];

    if (!is_object($user) || !is_object($intranet)) {
        throw new RuntimeException('Invalid authenticated session', 401);
    }

    $actor = SifInvoiceBeforePaymentAccess::resolve($user, $intranet);
    SifInvoiceBeforePaymentAccess::assertCsrf($_SERVER);

    $contentType = strtolower(trim((string) ($_SERVER['CONTENT_TYPE'] ?? '')));
    if (!str_starts_with($contentType, 'application/json')) {
        http_response_code(415);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Content-Type must be application/json']);
        return;
    }

    $rawBody = file_get_contents('php://input');
    $payload = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($payload)) {
        http_response_code(400);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid JSON']);
        return;
    }

    $action = strtolower(trim((string) ($payload['action'] ?? '')));
    $uuidFactura = strtolower(trim((string) ($payload['uuid_factura'] ?? '')));
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/D', $uuidFactura) !== 1) {
        http_response_code(422);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Invalid invoice UUID']);
        return;
    }

    $client = uc004DocumentClient();

    if ($action === 'status') {
        $response = $client->beforePaymentStatus(
            $actor['actor_id'],
            $actor['roles'],
            $uuidFactura
        );

        $status = (int) ($response['status'] ?? 0);
        $decoded = json_decode((string) ($response['bytes'] ?? ''), true);
        if (!is_array($decoded)) {
            $decoded = ['ok' => false, 'error' => 'Invalid SIF UC-004 document response'];
        }

        if ($status === 0 || $status === 401 || $status >= 500) {
            $status = 502;
            $decoded = ['ok' => false, 'error' => 'SIF UC-004 document service unavailable'];
        } elseif ($status < 100 || $status > 599) {
            $status = 502;
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return;
    }

    if ($action === 'download') {
        $documentId = (int) ($payload['document_id'] ?? 0);
        if ($documentId <= 0) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Invalid document id']);
            return;
        }

        $response = $client->downloadBeforePayment(
            $actor['actor_id'],
            $actor['roles'],
            $uuidFactura,
            $documentId
        );

        $status = (int) ($response['status'] ?? 0);
        $headers = is_array($response['headers'] ?? null) ? $response['headers'] : [];
        $bytes = (string) ($response['bytes'] ?? '');

        if ($status !== 200) {
            forwardBinaryFailure($status);
            return;
        }

        $upstreamUuid = strtolower(trim((string) ($headers['x-sif-invoice-uuid'] ?? '')));
        if ($upstreamUuid === '' || !hash_equals($uuidFactura, $upstreamUuid)) {
            http_response_code(409);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => 'Document does not belong to the requested UC-004 invoice',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $contentType = strtolower(trim((string) ($headers['content-type'] ?? 'application/pdf')));
        if (!str_starts_with($contentType, 'application/pdf')) {
            http_response_code(409);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok' => false,
                'error' => 'UC-004 document endpoint returned a non-PDF representation',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        $filename = 'factura-' . $documentId . '.pdf';
        $upstreamDisposition = trim((string) ($headers['content-disposition'] ?? ''));
        if ($upstreamDisposition !== ''
            && preg_match('/filename="?([^";]+)"?/i', $upstreamDisposition, $matches) === 1
        ) {
            $candidate = preg_replace('/[^A-Za-z0-9._-]+/', '-', basename((string) $matches[1]));
            if (is_string($candidate) && $candidate !== '' && strlen($candidate) <= 180) {
                $filename = $candidate;
            }
        }

        http_response_code(200);
        header('Content-Type: application/pdf');
        header('X-SIF-Invoice-UUID: ' . $uuidFactura);
        header('Content-Length: ' . strlen($bytes));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo $bytes;
        return;
    }

    http_response_code(422);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Unknown UC-004 document action']);
} catch (Throwable $exception) {
    $status = (int) $exception->getCode();
    if ($status < 400 || $status > 599) {
        $status = 500;
    }

    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'SIF UC-004 document proxy failed'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    if (is_object($user)) {
        $_SESSION['usuari'] = serialize($user);
    }
    if (is_object($intranet)) {
        $_SESSION['intranet'] = serialize($intranet);
    }
}

function uc004DocumentClient(): SifInternalDocumentClient
{
    $signedPath = trim((string) (
        getenv('SIF_INTERNAL_UC004_DOCUMENT_SIGNED_PATH')
        ?: '/api/factures/before-payment-document.php'
    ));
    $url = trim((string) (getenv('SIF_INTERNAL_UC004_DOCUMENT_API_URL') ?: ''));

    if ($url === '') {
        $sourceUrl = trim((string) (getenv('SIF_INTERNAL_UC004_URL') ?: ''));
        $sourceSignedPath = trim((string) (
            getenv('SIF_INTERNAL_UC004_SIGNED_PATH')
            ?: '/api/factures/before-payment.php'
        ));
        $url = siblingInternalApiUrl($sourceUrl, $sourceSignedPath, $signedPath);
    }

    return new SifInternalDocumentClient($url, $signedPath);
}

function siblingInternalApiUrl(
    string $sourceUrl,
    string $sourceSignedPath,
    string $targetSignedPath
): string {
    $parts = parse_url($sourceUrl);
    if (!is_array($parts)
        || !isset($parts['scheme'], $parts['host'])
        || trim($targetSignedPath) === ''
    ) {
        throw new RuntimeException('Could not derive UC-004 document API URL');
    }

    $authority = $parts['scheme'] . '://' . $parts['host'];
    if (isset($parts['port'])) {
        $authority .= ':' . $parts['port'];
    }

    $sourcePath = (string) ($parts['path'] ?? '');
    $canonicalSource = '/' . ltrim(trim($sourceSignedPath), '/');
    if ($sourcePath === '' || $canonicalSource === '' || !str_ends_with($sourcePath, $canonicalSource)) {
        throw new RuntimeException('Could not derive UC-004 document API URL from configured endpoint');
    }

    $prefix = substr($sourcePath, 0, -strlen($canonicalSource));

    return rtrim($authority . $prefix, '/') . '/' . ltrim($targetSignedPath, '/');
}

function forwardBinaryFailure(int $status): void
{
    $mapped = match ($status) {
        403 => [403, 'Document access denied'],
        404 => [404, 'Document not found'],
        409 => [409, 'Document integrity check failed'],
        503 => [503, 'Document unavailable'],
        default => [502, 'SIF UC-004 document service unavailable'],
    };

    http_response_code($mapped[0]);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => false,
        'error' => $mapped[1],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
