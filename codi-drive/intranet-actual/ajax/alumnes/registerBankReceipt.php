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

    $csrfSession = trim((string) ($_SESSION['csrf_alumnes_pagaments'] ?? ''));
    $csrfReceived = trim((string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if ($csrfSession === ''
        || $csrfReceived === ''
        || !hash_equals($csrfSession, $csrfReceived)
    ) {
        throw new RuntimeException('Token CSRF de pagaments no vàlid', 403);
    }

    [$actorId, $roles] = SifAuthenticatedActor::fromUser($user);

    $rawBody = file_get_contents('php://input');
    $input = json_decode($rawBody === false ? '' : $rawBody, true);
    if (!is_array($input)) {
        throw new InvalidArgumentException('JSON no vàlid', 400);
    }

    $receiptType = strtoupper(trim((string) (
        $input['external_receipt_type'] ?? 'BANK_REFERENCE'
    )));
    if (!in_array($receiptType, ['BANK_REFERENCE', 'PROVIDER_REF'], true)) {
        throw new InvalidArgumentException(
            'Tipus d’identificador bancari no admès',
            422
        );
    }

    $receiptId = trim((string) ($input['external_receipt_id'] ?? ''));
    if ($receiptId === '' || mb_strlen($receiptId, 'UTF-8') > 120) {
        throw new InvalidArgumentException(
            'Cal un identificador extern bancari estable',
            422
        );
    }

    $allocations = $input['allocations'] ?? null;
    if (!is_array($allocations) || count($allocations) < 2) {
        throw new InvalidArgumentException(
            'UC-105 requereix almenys dues factures per al repartiment',
            422
        );
    }

    $normalizedAllocations = [];
    $seen = [];
    foreach ($allocations as $index => $allocation) {
        if (!is_array($allocation)) {
            throw new InvalidArgumentException(
                'Assignació UC-105 no vàlida',
                422
            );
        }

        $uuid = strtolower(trim((string) ($allocation['uuid_factura'] ?? '')));
        if (preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D',
            $uuid
        ) !== 1) {
            throw new InvalidArgumentException(
                'Factura SIF no vàlida a l’assignació ' . ($index + 1),
                422
            );
        }
        if (isset($seen[$uuid])) {
            throw new InvalidArgumentException(
                'Una factura no es pot repetir al mateix repartiment',
                422
            );
        }
        $seen[$uuid] = true;

        $amount = trim(str_replace(',', '.', (string) ($allocation['amount'] ?? '')));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount) !== 1
            || (float) $amount <= 0
        ) {
            throw new InvalidArgumentException(
                'Import no vàlid a l’assignació ' . ($index + 1),
                422
            );
        }

        $normalizedAllocations[] = [
            'uuid_factura' => $uuid,
            'amount' => number_format((float) $amount, 2, '.', ''),
        ];
    }

    $amount = trim(str_replace(',', '.', (string) ($input['amount'] ?? '')));
    if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $amount) !== 1
        || (float) $amount <= 0
    ) {
        throw new InvalidArgumentException('Import total bancari no vàlid', 422);
    }

    $payload = [
        'external_receipt_type' => $receiptType,
        'external_receipt_id' => $receiptId,
        'amount' => number_format((float) $amount, 2, '.', ''),
        'movement_date' => trim((string) ($input['movement_date'] ?? '')),
        'bank' => trim((string) ($input['bank'] ?? '')),
        'notes' => trim((string) ($input['notes'] ?? '')),
        'allocations' => $normalizedAllocations,
    ];

    $response = (new SifInternalApiClient())->registerBankReceipt(
        $actorId,
        $roles,
        $payload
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

    $response['mutation_performed'] = true;
    $response['route'] = 'UC-105';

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
        'mutation_performed' => false,
        'route' => 'UC-105',
        'error' => $status >= 500
            ? 'No s’ha pogut registrar el repartiment bancari SIF'
            : $exception->getMessage(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} finally {
    LegacyInvoiceReadContext::persist($user, $intranet);
}
