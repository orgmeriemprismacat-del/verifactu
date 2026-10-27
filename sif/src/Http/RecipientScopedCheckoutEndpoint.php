<?php

declare(strict_types=1);

namespace Prisma\Sif\Http;

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Repository\LegacyGroupSnapshotRepository;
use Prisma\Sif\Repository\LegacyPackSnapshotRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\RecipientScopedPaymentRuntimePolicy;
use Prisma\Sif\Service\SharedRecipientPaymentIntentService;
use Prisma\Sif\Service\SharedRecipientPaymentStatusService;
use Prisma\Sif\Service\Uc130LegacyCheckoutOwnershipGuard;

/** One authenticated PAY/SIF boundary for scope, intent and receipt queries. */
final class RecipientScopedCheckoutEndpoint
{
    public static function run(string $action): void
    {
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            JsonResponse::send(['ok' => false, 'error' => 'METHOD_NOT_ALLOWED'], 405);
            return;
        }
        $limit = $action === 'intent' ? 16384 : 4096;
        if (isset($_SERVER['CONTENT_LENGTH']) && is_numeric($_SERVER['CONTENT_LENGTH'])
            && (float) $_SERVER['CONTENT_LENGTH'] > $limit) {
            JsonResponse::send(['ok' => false, 'error' => 'REQUEST_TOO_LARGE'], 413);
            return;
        }
        $raw = file_get_contents('php://input', false, null, 0, $limit + 1);
        if (!is_string($raw) || strlen($raw) > $limit) {
            JsonResponse::send(['ok' => false, 'error' => 'INVALID_REQUEST'], 413);
            return;
        }
        try {
            $policy = new RecipientScopedPaymentRuntimePolicy();
            $policy->assertEnabled(); // OFF rejects before DB or nonce writes.
            $config = require dirname(__DIR__, 2) . '/config/sif.php';
            $db = ConnectionFactory::make($config);
            $policy->assertDatabase($db);
            $auth = $config['internal_api'] ?? [];
            $actor = (new InternalApiAuthenticator($db, new InternalApiRequestRepository(),
                (string) ($auth['key_id'] ?? ''), (string) ($auth['secret'] ?? ''),
                (int) ($auth['max_clock_skew_seconds'] ?? 300)))->authenticate(
                    $_SERVER, $raw, 'POST', self::path($action)
                );
            if (!in_array('PAYMENT_CHANNEL', (array) ($actor['roles'] ?? []), true)) {
                throw SifException::forbidden('PAYMENT_CHANNEL role is required');
            }
            try { $payload = json_decode($raw, true, 32, JSON_THROW_ON_ERROR); }
            catch (\JsonException) { throw SifException::validation('Invalid JSON request'); }
            if (!is_array($payload)) throw SifException::validation('Invalid checkout request');
            self::validateRequest($action, $payload);
            $payload['created_by'] = (string) ($actor['actor_id'] ?? '');
            if ($action === 'status') {
                $result = (new SharedRecipientPaymentStatusService())->status($db,
                    $payload['ds_order'], $payload['idpag'], $payload['uuid_intent'], $payload['source_type']);
                JsonResponse::send(['ok' => true, 'payment' => $result]);
                return;
            }
            $legacy = ConnectionFactory::makeLegacy($config);
            $result = Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(
                $db, $legacy, $payload['idpag'], static function () use ($action, $db, $legacy, $payload): array {
                    $snapshot = $payload['source_type'] === 'PACK'
                        ? (new LegacyPackSnapshotRepository())->loadCommercialByIdpag($legacy, $payload['idpag'])
                        : (new LegacyGroupSnapshotRepository())->loadCommercialByIdpag($legacy, $payload['idpag']);
                    $service = new SharedRecipientPaymentIntentService();
                    return $action === 'scope' ? $service->preview($db, $payload, $snapshot)
                        : $service->create($db, $payload, $snapshot);
                }
            );
            JsonResponse::send(['ok' => true, $action === 'scope' ? 'scope' : 'intent' => $result]);
        } catch (\Throwable $error) {
            $status = $error instanceof SifException ? $error->getCode() : 503;
            if (!in_array($status, [401, 403, 404, 409, 422, 429], true)) $status = 503;
            error_log('RECIPIENT_CHECKOUT_API_FAIL action=' . $action . ' http=' . $status);
            JsonResponse::send(['ok' => false, 'error' => match ($status) {
                401, 403 => 'ACCESS_DENIED', 404 => 'CHECKOUT_NOT_FOUND',
                422 => 'INVALID_CHECKOUT_REQUEST', 409 => 'CHECKOUT_REVIEW_REQUIRED',
                default => 'CHECKOUT_UNAVAILABLE',
            }], $status);
        }
    }

    public static function validateRequest(string $action, array $payload): void
    {
        $allowed = match ($action) {
            'scope' => ['source_type', 'idpag'],
            'intent' => ['source_type', 'idpag', 'requested_amount', 'selected_inscription_ids',
                'billing_confirmation', 'request_key', 'scope_sha256', 'terminal', 'expires_at'],
            'status' => ['source_type', 'idpag', 'ds_order', 'uuid_intent'],
            default => throw SifException::validation('Unknown checkout action'),
        };
        if (array_diff(array_keys($payload), $allowed) !== []
            || !in_array($payload['source_type'] ?? null, ['PACK', 'GRUP'], true)
            || !is_int($payload['idpag'] ?? null) || $payload['idpag'] <= 0) {
            throw SifException::validation('Invalid recipient checkout identity or untrusted snapshot fields');
        }
        if ($action === 'status' && (!is_string($payload['ds_order'] ?? null)
            || preg_match('/^[0-9]{4}[A-Za-z0-9]{0,8}$/D', $payload['ds_order']) !== 1
            || !is_string($payload['uuid_intent'] ?? null)
            || preg_match('/^[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}$/D', $payload['uuid_intent']) !== 1)) {
            throw SifException::validation('Invalid recipient receipt selector');
        }
    }

    private static function path(string $action): string
    {
        if (!in_array($action, ['scope', 'intent', 'status'], true)) {
            throw SifException::validation('Unknown recipient checkout action');
        }
        return '/api/redsys/recipient-' . $action . '.php';
    }
}
