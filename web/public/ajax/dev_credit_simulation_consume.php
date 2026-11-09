<?php
declare(strict_types=1);

// DEV QA ONLY: isolated PHP-session ledger. This endpoint DOES NOT call SIF,
// create WEB registrations, generate Redsys intents or alter fiscal data.
require_once (is_file(__DIR__ . '/../../app/PrismaWebLayout.php')
    ? __DIR__ . '/../../app/PrismaWebLayout.php' : __DIR__ . '/../PrismaWebLayout.php');
require_once PrismaWebLayout::path('inc/CourseRegistrationDevActivation.php');
require_once PrismaWebLayout::path('inc/PublicWebMutationAuthorization.php');
require_once PrismaWebLayout::path('inc/DevCreditSimulationLedger.php');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$send = static function (int $status, array $response): void {
    http_response_code($status);
    echo json_encode($response, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    $send(405, ['ok' => false, 'error' => 'SIM_METHOD_NOT_ALLOWED']);
    return;
}

$secret = getenv('WEB_DEV_CREDIT_SIMULATION_TEST_KEY');
if (getenv('WEB_DEV_CREDIT_SIMULATION_CONSUME_ENABLED') !== '1'
    || CourseRegistrationDevActivation::creditBalanceModeFromEnvironment() !== 'simulation'
    || !is_string($secret) || strlen($secret) < 24) {
    $send(404, ['ok' => false, 'error' => 'SIM_DISABLED']);
    return;
}

try {
    PublicWebMutationAuthorization::assertSameOriginAjax();
    // A same-origin browser POST must carry Origin. Header-only CSRF checks
    // are not sufficient authorization: this additionally needs QA secret.
    if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://web-dev.prisma.cat'
        || (($_SERVER['HTTPS'] ?? '') !== 'on'
            && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') !== 'https')) {
        throw new RuntimeException('SIM_ORIGIN_REJECTED', 403);
    }

    if (session_status() !== PHP_SESSION_ACTIVE) {
        if (headers_sent()) {
            throw new RuntimeException('SIM_SESSION_UNAVAILABLE', 503);
        }
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'lifetime' => 0, 'path' => '/', 'secure' => true,
            'httponly' => true, 'samesite' => 'Lax',
        ]);
        if (!session_start()) {
            throw new RuntimeException('SIM_SESSION_UNAVAILABLE', 503);
        }
    }

    $action = $_POST['action'] ?? null;
    if (!is_string($action) || !in_array($action, ['authorize', 'status', 'reset', 'consume'], true)) {
        throw new DomainException('SIM_ACTION_UNKNOWN');
    }

    if ($action === 'authorize') {
        $supplied = $_POST['test_key'] ?? null;
        if (!is_string($supplied) || !hash_equals($secret, $supplied)) {
            throw new RuntimeException('SIM_AUTH_DENIED', 403);
        }
        $_SESSION['dev_credit_sim_authorized_until'] = time() + 1800;
        if (!is_array($_SESSION['dev_credit_sim_ledger'] ?? null)) {
            $_SESSION['dev_credit_sim_ledger'] = [];
            DevCreditSimulationLedger::reset(
                $_SESSION['dev_credit_sim_ledger'],
                is_string($_POST['initial_balance'] ?? null)
                    ? $_POST['initial_balance'] : '35.00'
            );
        }
        $send(200, DevCreditSimulationLedger::status($_SESSION['dev_credit_sim_ledger']));
        return;
    }

    if (!is_int($_SESSION['dev_credit_sim_authorized_until'] ?? null)
        || $_SESSION['dev_credit_sim_authorized_until'] < time()) {
        throw new RuntimeException('SIM_AUTH_REQUIRED', 403);
    }

    if (!is_array($_SESSION['dev_credit_sim_ledger'] ?? null)) {
        throw new DomainException('SIM_SESSION_NOT_INITIALIZED');
    }
    $ledger = &$_SESSION['dev_credit_sim_ledger'];

    if ($action === 'status') {
        $result = DevCreditSimulationLedger::status($ledger);
    } elseif ($action === 'reset') {
        if (!is_string($_POST['initial_balance'] ?? null)) {
            throw new DomainException('SIM_MONEY_INVALID');
        }
        $result = DevCreditSimulationLedger::reset($ledger, $_POST['initial_balance']);
    } else {
        foreach (['operation_id', 'amount', 'net', 'expected_available'] as $field) {
            if (!is_string($_POST[$field] ?? null)) {
                throw new DomainException('SIM_INPUT_INVALID');
            }
        }
        $result = DevCreditSimulationLedger::consume(
            $ledger, $_POST['operation_id'], $_POST['amount'],
            $_POST['net'], $_POST['expected_available']
        );
    }

    $send(200, $result);
} catch (DomainException $exception) {
    $send(409, ['ok' => false, 'error' => $exception->getMessage()]);
} catch (RuntimeException $exception) {
    $send(in_array($exception->getCode(), [403, 503], true) ? $exception->getCode() : 403,
        ['ok' => false, 'error' => $exception->getMessage()]);
} catch (Throwable $exception) {
    // No exception internals or identifiers in public response.
    $send(503, ['ok' => false, 'error' => 'SIM_INTERNAL_ERROR']);
}
