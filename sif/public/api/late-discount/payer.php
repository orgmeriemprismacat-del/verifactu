<?php

declare(strict_types=1);

require dirname(__DIR__, 3) . '/src/autoload.php';

use Prisma\Sif\Database\ConnectionFactory;
use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Http\JsonResponse;
use Prisma\Sif\Repository\InternalApiRequestRepository;
use Prisma\Sif\Service\InternalApiAuthenticator;
use Prisma\Sif\Service\LateDiscountPayerHttpPolicy;
use Prisma\Sif\Service\LateDiscountPayerRuntime;

header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    JsonResponse::send(['ok' => false, 'status' => 'UNAVAILABLE'], 405);
    return;
}

try {
    if (!in_array(getenv('SIF_ENV'), ['development', 'preproduction'], true)
        || getenv('SIF_UC090_PAYER_DEV_ENABLED') !== '1') {
        throw SifException::unavailable('UC090 payer channel disabled.');
    }

    $raw = file_get_contents('php://input', false, null, 0, 8193);
    if (!is_string($raw) || strlen($raw) > 8192) {
        throw SifException::validation('UC090 customer request is too large.');
    }
    $config = require dirname(__DIR__, 3) . '/config/sif.php';
    $key = (string) (getenv('SIF_UC090_PORTAL_KEY_ID') ?: '');
    $secret = (string) (getenv('SIF_UC090_PORTAL_HMAC_SECRET') ?: '');
    $origin = (string) (getenv('SIF_UC090_CAMPUS_ORIGIN') ?: '');
    if (preg_match('/^[A-Za-z0-9._:-]{1,64}$/D', $key) !== 1
        || strlen($secret) < 32
        || preg_match('/^https:\/\/[a-z0-9.-]{3,150}$/D', $origin) !== 1
        || hash_equals($key, (string)($config['internal_api']['key_id'] ?? ''))
        || hash_equals($secret, (string)($config['internal_api']['secret'] ?? ''))) {
        throw SifException::unavailable('UC090 campus credentials must be isolated from staff.');
    }

    $db = ConnectionFactory::make($config);
    if ($db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION
        || $db->query('SELECT DATABASE()')->fetchColumn() !== (getenv('SIF_ENV') === 'preproduction' ? 'sif_pre' : 'sif_dev')) {
        throw SifException::unavailable('UC090 payer channel requires strict isolated SIF DEV.');
    }
    $actor = (new InternalApiAuthenticator(
        $db, new InternalApiRequestRepository(), $key, $secret, 300
    ))->authenticate($_SERVER, $raw, 'POST', '/api/late-discount/payer.php');

    $input = LateDiscountPayerHttpPolicy::parse($raw);
    if (($actor['roles'] ?? null) !== ['EXTERNAL_CAMPUS']
        || ($actor['actor_id'] ?? null) !== 'MOODLE:' . $input['identity']['provider_subject_id']
        || $input['identity']['origin'] !== $origin) {
        throw SifException::forbidden('UC090 authenticated campus source mismatch.');
    }
    $identity = LateDiscountPayerRuntime::identityForCase(
        $db, $input['case_id'], $input['identity']
    );
    $app = LateDiscountPayerRuntime::make(
        $db, $config, $input['case_id'], $identity, LateDiscountPayerRuntime::storage()
    );
    $result = $input['action'] === 'view'
        ? $app->view($input['case_id'])
        : $app->choose(
            $input['case_id'], $input['request_id'], $input['choice'],
            $input['expected_fingerprint'], $input['terms_version'], $actor['request_id']
        );
    JsonResponse::send(['ok' => true, 'result' => $result]);
} catch (SifException $e) {
    $code = (int) $e->getCode();
    JsonResponse::send(['ok' => false, 'status' => 'PAYER_CASE_UNAVAILABLE'],
        in_array($code, [401, 403, 409, 422, 503], true) ? $code : 503);
} catch (InvalidArgumentException|JsonException) {
    JsonResponse::send(['ok' => false, 'status' => 'INVALID_PAYER_COMMAND'], 422);
} catch (DomainException) {
    JsonResponse::send(['ok' => false, 'status' => 'PAYER_CASE_REVIEW_REQUIRED'], 409);
} catch (Throwable) {
    // In particular, a lost DB COMMIT acknowledgment is not success.
    JsonResponse::send(['ok' => false, 'status' => 'PAYER_RESPONSE_ACK_UNKNOWN'], 503);
}
