<?php
declare(strict_types=1);

$root = dirname((dirname(__DIR__, 3) . '/ajax/alumnes'), 2);
chdir($root);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
require_once $root . '/Uc002PaymentAccess.php';
require_once $root . '/IntranetMutationCsrf.php';
require_once $root . '/LegacyInvoiceMutationAuthorization.php';
require_once $root . '/SifInternalApiClient.php';
require_once $root . '/Uc029aCompensationWorkflow.php';
try {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new RuntimeException('Mètode no permès', 405);
    [$actorId, $roles] = Uc002PaymentAccess::open(true);
    LegacyInvoiceMutationAuthorization::assertSameOrigin();
    IntranetMutationCsrf::assertValid('uc029a_compensation', $_SERVER);
    $input = Uc002PaymentAccess::readJson((string) file_get_contents('php://input', false, null, 0, 16385), (string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    $key = hash('sha256', $actorId);
    $_SESSION['_uc029a_orders'][$key] ??= [];
    $persist = static function (array $state) use ($key): void {
        // Flush the exact order before remote dispatch, then regain the session lock.
        $current = $_SESSION['_uc029a_orders'][$key] ?? [];
        if (($current['id'] ?? null) !== $state['id']) throw new RuntimeException('Ordre concurrent diferent', 409);
        $_SESSION['_uc029a_orders'][$key] = $state;
        if (!session_write_close() || !session_start()) throw new RuntimeException('No es pot conservar l’ordre', 503);
        if (($_SESSION['_uc029a_orders'][$key]['id'] ?? null) !== $state['id']) throw new RuntimeException('Ordre concurrent diferent', 409);
    };
    $workflow = new Uc029aCompensationWorkflow(new SifInternalApiClient(), $actorId, $roles, $_SESSION['_uc029a_orders'][$key], $persist);
    $action = $input['action'] ?? null;
    $result = match ($action) {
        'current' => $workflow->current(),
        'prepare' => $workflow->prepare($input),
        'reset' => $workflow->reset(),
        'confirm' => (static function () use ($workflow, $input): array {
            if (($input['confirmed'] ?? null) !== true || !is_string($input['draft_id'] ?? null)
                || !is_bool($input['review_confirmed'] ?? null)) throw new InvalidArgumentException('Confirmació no vàlida', 422);
            return $workflow->confirm($input['draft_id'], $input['review_confirmed']);
        })(),
        default => throw new InvalidArgumentException('Acció no vàlida', 422),
    };
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    $code = (int) $error->getCode();
    http_response_code(in_array($code, [400, 401, 403, 405, 409, 413, 415, 422, 503], true) ? $code : 503);
    echo json_encode(['ok' => false, 'error' => 'No s’ha pogut completar la petició. Reviseu les dades i conserveu l’ordre pendent.']);
}
