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
        $phase = 'BOOTSTRAP';
        try {
            // Native recipient API entrypoints bypass pay-web.php: load the
            // trusted private SIF INI before checking the UC-088 feature flag.
            // OFF still rejects before DB, authentication nonce or any write.
            require_once dirname(__DIR__, 2) . '/config/load-runtime-secrets.php';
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
                JsonResponse::send(['ok' => true, 'payment' => \Prisma\Sif\Service\RedsysReturnOutcome::decorate($db,$result)]);
                return;
            }
            // New scopes/intents require the channel opt-in. Status and settlement
            // of a frozen receipt do not depend on the SMTP service being up.
            if (getenv('SIF_ENV') === 'production'
                && !\Prisma\Sif\Service\GroupedPaymentAccessOtpService::productionSource($payload['source_type'])) {
                throw SifException::unavailable('Grouped payment access unavailable');
            }
            $phase = 'CONNECT_WEB_DB';
            $legacy = ConnectionFactory::makePayCheckoutWebReader($config, $actor, $payload['source_type'], $action);
            $phase = 'CHECKOUT';
            $access=$payload['payment_access']??null;
            unset($payload['payment_access']);
            $result = \Prisma\Sif\Service\GroupedPaymentAccessOtpService::withCheckoutProof(
                $db,$legacy,$payload['source_type'],$payload['idpag'],$access,
                static fn() => Uc130LegacyCheckoutOwnershipGuard::withLegacyIdpag(
                $db, $legacy, $payload['idpag'], static function () use ($action, $db, $legacy, $payload): array {
                    $snapshot = $payload['source_type'] === 'PACK'
                        ? (new LegacyPackSnapshotRepository())->loadCommercialByIdpag($legacy, $payload['idpag'])
                        : (new LegacyGroupSnapshotRepository())->loadCommercialByIdpag($legacy, $payload['idpag']);
                    $service = new SharedRecipientPaymentIntentService();
                    return $action === 'scope' ? $service->preview($db, $payload, $snapshot)
                        : $service->create($db, $payload, $snapshot);
                }
            ));
            if ($action === 'intent') {
                \Prisma\Sif\Service\RedsysDeferredLaunchEgress::assertLegacyResponse($db,$result);
            }
            JsonResponse::send(['ok' => true, $action === 'scope' ? 'scope' : 'intent' => $result]);
        } catch (\Throwable $error) {
            $status = $error instanceof SifException ? $error->getCode() : 503;
            if (!in_array($status, [401, 403, 404, 409, 422, 429], true)) $status = 503;
            // Keep checkout conflicts fail-closed, but make the actual SIF guard
            // identifiable in private logs without names, NIFs, tokens or SQL.
            $source = is_array($payload ?? null) && in_array($payload['source_type'] ?? null, ['PACK', 'GRUP'], true)
                ? $payload['source_type'] : '-';
            $idpag = is_array($payload ?? null) && is_int($payload['idpag'] ?? null) && $payload['idpag'] > 0
                ? (string) $payload['idpag'] : '-';
            error_log('RECIPIENT_CHECKOUT_API_FAIL action=' . $action . ' http=' . $status . ' phase=' . $phase
                . ' reason=' . self::diagnosticReason($error) . ' source=' . $source . ' idpag=' . $idpag);
            JsonResponse::send(['ok' => false, 'error' => match ($status) {
                401, 403 => 'ACCESS_DENIED', 404 => 'CHECKOUT_NOT_FOUND',
                422 => 'INVALID_CHECKOUT_REQUEST', 409 => 'CHECKOUT_REVIEW_REQUIRED',
                default => 'CHECKOUT_UNAVAILABLE',
            }], $status);
        }
    }

    /**
     * Server-log taxonomy only: never return raw exception messages to PAY
     * or to the browser. Unknown messages have a stable opaque fingerprint.
     * An outstanding bank order is a genuine blocker, not an unpaid balance.
     */
    public static function diagnosticReason(\Throwable $error): string
    {
        if (!$error instanceof SifException) {
            return 'UNEXPECTED_' . strtoupper((new \ReflectionClass($error))->getShortName());
        }
        return [
            'Transitional database privilege boundary not verified' => 'WEB_GRANT_BOUNDARY',
            'Cross-channel fence not qualified; retry original operation' => 'FENCE_NOT_QUALIFIED',
            'PAY_ACCESS_WEB_READER_CONTEXT' => 'WEB_READER_CONTEXT',
            'PAY_ACCESS_WEB_READER_CONFIG' => 'WEB_READER_CONFIG',
            'PAY_ACCESS_WEB_READER_CONNECTION' => 'WEB_READER_CONNECTION',
            'PAY_ACCESS_WEB_READER_READ_ONLY' => 'WEB_READER_READ_ONLY',
            'PAY_CHECKOUT_WEB_READER_CONTEXT' => 'WEB_READER_CONTEXT',
            'PAY_CHECKOUT_WEB_READER_CONFIG' => 'WEB_READER_CONFIG',
            'PAY_CHECKOUT_WEB_READER_CONNECTION' => 'WEB_READER_CONNECTION',
            'PAY_CHECKOUT_WEB_READER_SESSION' => 'WEB_READER_SESSION',
            'PAY_CHECKOUT_WEB_READER_SQL_DENIED' => 'WEB_READER_SQL_DENIED',
            'Recipient-scoped checkout is not enabled in this environment' => 'FEATURE_DISABLED',
            'Recipient-scoped checkout requires a development/test SIF database' => 'SIF_DATABASE_NOT_ALLOWED',
            'Legacy pack inscriptions not found for IDPAG' => 'PACK_INSCRIPTIONS_MISSING',
            'Legacy pack not found' => 'PACK_PRODUCT_MISSING',
            'Legacy course not found for pack inscription' => 'PACK_COURSE_MISSING',
            'Legacy pack inscription has no complete commercial snapshot' => 'PACK_SNAPSHOT_INCOMPLETE',
            'Pack commercial snapshot amounts are inconsistent' => 'PACK_SNAPSHOT_AMOUNTS',
            'Legacy pack inscriptions reference different PACK identifiers' => 'PACK_FAMILY_MIXED',
            'PACK scoped checkout requires accepted commercial ordinals' => 'PACK_ORDINALS_MISSING',
            'Shared commercial family has incomplete ordinals' => 'COMMERCIAL_ORDINALS_INCOMPLETE',
            'Shared commercial enrollment family differs from IDPAG' => 'COMMERCIAL_IDPAG_MISMATCH',
            'Authoritative commercial family changed after staging' => 'COMMERCIAL_OPERATION_CHANGED',
            'Shared accepted enrollment line changed after staging' => 'COMMERCIAL_LINE_CHANGED',
            'Duplicate shared commercial source requires reconciliation' => 'COMMERCIAL_SOURCE_DUPLICATE',
            'Shared commercial scope contains additional unconfirmed lines' => 'COMMERCIAL_EXTRA_LINES',
            'Recipient payment requires an active qualified PACK/GRUP obligation' => 'COMMERCIAL_OPERATION_INACTIVE',
            'Recipient payment operation does not belong to this IDPAG' => 'COMMERCIAL_OPERATION_IDPAG_MISMATCH',
            'Recipient payment operation has an incomplete commercial family' => 'COMMERCIAL_FAMILY_INCOMPLETE',
            'Recipient payment has an ambiguous frozen enrollment or tax scope' => 'COMMERCIAL_FROZEN_SCOPE_AMBIGUOUS',
            'Recipient operation total or binding membership differs from frozen lines' => 'COMMERCIAL_TOTAL_OR_BINDING_MISMATCH',
            'Recipient money history includes an unreconciled adjustment' => 'MONEY_HISTORY_REVIEW',
            'Recipient operation contains an orphan or adjusted fund movement' => 'MONEY_FUND_ORPHAN',
            'IDPAG contains a different bank source family' => 'BANK_SOURCE_FAMILY_MISMATCH',
            'Recipient bank evidence belongs to another commercial operation' => 'BANK_OPERATION_MISMATCH',
            'Another recipient bank intent is outstanding; reconcile it before a new payment' => 'BANK_INTENT_UNRESOLVED',
            'Recipient scope has orphan bank evidence' => 'BANK_EVIDENCE_ORPHAN',
            'This enrollment belongs to UC130; use its confirmed commercial checkout' => 'UC130_OWNS_ENROLLMENT',
            'Legacy original IDPAG source is missing or ambiguous' => 'UC130_IDPAG_MISSING',
        ][$error->getMessage()] ?? ('OTHER_' . substr(hash('sha256', $error->getMessage()), 0, 12));
    }

    public static function validateRequest(string $action, array $payload): void
    {
        $allowed = match ($action) {
            'scope' => ['source_type', 'idpag','payment_access'],
            'intent' => ['source_type', 'idpag', 'requested_amount', 'selected_inscription_ids',
                'billing_confirmation', 'request_key', 'scope_sha256', 'terminal', 'expires_at','payment_access'],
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
