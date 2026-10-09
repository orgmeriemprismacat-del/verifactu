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
    LegacyInvoiceMutationAuthorization::assertCanEdit(
        $user,
        $intranet,
        '/alumnes/pagaments/'
    );
    // A TPV reconciliation may persist SIF reconciliation state. Require
    // the same workspace CSRF boundary as the payment mutation endpoint.
    $csrfSession = trim((string) ($_SESSION['csrf_alumnes_pagaments'] ?? ''));
    $csrfReceived = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($csrfSession === ''
        || $csrfReceived === ''
        || !hash_equals($csrfSession, $csrfReceived)
    ) {
        throw new RuntimeException('Token CSRF de pagaments no vàlid', 403);
    }

    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $file = $_FILES['fitxer-tpv'] ?? null;
    if (!is_array($file)
        || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    ) {
        throw new InvalidArgumentException('No s’ha rebut un CSV TPV vàlid', 422);
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 5 * 1024 * 1024) {
        throw new InvalidArgumentException(
            'El CSV TPV ha de tenir entre 1 byte i 5 MB',
            422
        );
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new InvalidArgumentException('Fitxer TPV temporal no vàlid', 422);
    }

    $inputHash = hash_file('sha256', $tmpName);
    if (!is_string($inputHash)) {
        throw new RuntimeException('No s’ha pogut calcular el hash del CSV');
    }

    $handle = fopen($tmpName, 'rb');
    if ($handle === false) {
        throw new RuntimeException('No s’ha pogut obrir el CSV TPV');
    }

    $rows = [];
    $ignored = [];
    $lineNumber = 0;
    $headerValidated = false;

    try {
        while (($line = fgets($handle)) !== false) {
            $lineNumber++;
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $columns = str_getcsv($line, ';', '"', '\\');
            $columns = array_map('paymentTpvUtf8', $columns);

            if (!$headerValidated) {
                if (count($columns) !== 13) {
                    throw new InvalidArgumentException(
                        'El CSV TPV no té les 13 columnes esperades',
                        422
                    );
                }
                $headerValidated = true;
                continue;
            }

            if (count($columns) < 12) {
                $ignored[] = [
                    'source_line' => $lineNumber,
                    'reason' => 'COLUMN_COUNT',
                ];
                continue;
            }

            $transaction = trim((string) ($columns[3] ?? ''));
            $status = trim((string) ($columns[5] ?? ''));
            $dsOrder = trim((string) ($columns[4] ?? ''));
            $movementDate = trim((string) ($columns[0] ?? ''));

            if (stripos($status, 'Autorizada') === false) {
                $ignored[] = [
                    'source_line' => $lineNumber,
                    'reason' => 'NOT_AUTHORIZED',
                    'ds_order' => $dsOrder,
                ];
                continue;
            }

            if (paymentTpvContains($transaction, 'Devoluci')) {
                $movementType = 'REFUND';
            } elseif (paymentTpvContains($transaction, 'Autorizaci')) {
                $movementType = 'CHARGE';
            } else {
                $ignored[] = [
                    'source_line' => $lineNumber,
                    'reason' => 'UNSUPPORTED_TRANSACTION',
                    'ds_order' => $dsOrder,
                ];
                continue;
            }

            if ($dsOrder === '' || strlen($dsOrder) > 40) {
                $ignored[] = [
                    'source_line' => $lineNumber,
                    'reason' => 'INVALID_DS_ORDER',
                ];
                continue;
            }

            $amount = paymentTpvMoney($columns[8] ?? null);
            if ($amount === null) {
                $ignored[] = [
                    'source_line' => $lineNumber,
                    'reason' => 'INVALID_AMOUNT',
                    'ds_order' => $dsOrder,
                ];
                continue;
            }

            $rows[] = [
                'source_line' => $lineNumber,
                'ds_order' => $dsOrder,
                'movement_type' => $movementType,
                'amount' => $amount,
                'movement_date' => $movementDate,
            ];

            if (count($rows) > 5000) {
                throw new InvalidArgumentException(
                    'El CSV TPV supera el màxim de 5.000 moviments conciliables',
                    422
                );
            }
        }
    } finally {
        fclose($handle);
    }

    if (!$headerValidated || $rows === []) {
        throw new InvalidArgumentException(
            'El CSV TPV no conté moviments autoritzats conciliables',
            422
        );
    }

    $correlationId = 'TPV|' . substr($inputHash, 0, 48);
    $response = (new SifInternalApiClient())->reconcileTpvFile(
        $actorId,
        $roles,
        [
            'action' => 'reconcile_tpv_file',
            'input_hash' => $inputHash,
            'idempotency_key' => 'TPV_RECONCILE|' . $inputHash,
            'correlation_id' => $correlationId,
            'rows' => $rows,
        ]
    );

    $status = (int) ($response['_http_status'] ?? 200);
    unset($response['_http_status']);

    if ($status >= 400 || $status === 0) {
        http_response_code($status >= 400 && $status <= 599 ? $status : 502);
        echo json_encode(
            $response + ['ok' => false],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return;
    }

    $response['ignored_rows'] = $ignored;
    $response['input_hash'] = $inputHash;
    $response['creates_payments'] = false;
    $response['creates_invoices'] = false;
    $response['legacy_txt_written'] = false;
    $response['next_step'] = 'Resolve pending/conflict items through SIF; never create payments from the CSV';

    http_response_code(200);
    echo json_encode(
        $response,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    );
} catch (Throwable $exception) {
    $code = (int) $exception->getCode();
    $status = $code >= 400 && $code <= 599 ? $code : 500;
    http_response_code($status);
    echo json_encode([
        'ok' => false,
        'error' => $status >= 500
            ? 'No s’ha pogut conciliar el CSV TPV'
            : $exception->getMessage(),
        'creates_payments' => false,
        'creates_invoices' => false,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}

function paymentTpvUtf8(string $value): string
{
    if (mb_check_encoding($value, 'UTF-8')) {
        return $value;
    }

    return mb_convert_encoding($value, 'UTF-8', 'Windows-1252');
}

function paymentTpvContains(string $value, string $needle): bool
{
    $normalized = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value);
    if (!is_string($normalized)) {
        $normalized = $value;
    }

    return stripos($normalized, $needle) !== false;
}

function paymentTpvMoney(mixed $value): ?string
{
    if (!is_scalar($value)) {
        return null;
    }

    $raw = trim((string) $value);
    $raw = str_replace([' ', '€'], '', $raw);

    if (str_contains($raw, ',') && str_contains($raw, '.')) {
        if (strrpos($raw, ',') > strrpos($raw, '.')) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '', $raw);
        }
    } else {
        $raw = str_replace(',', '.', $raw);
    }

    if (preg_match('/^\d+(?:\.\d{1,2})?$/D', $raw) !== 1) {
        return null;
    }

    $amount = (float) $raw;
    if ($amount <= 0) {
        return null;
    }

    return number_format($amount, 2, '.', '');
}
