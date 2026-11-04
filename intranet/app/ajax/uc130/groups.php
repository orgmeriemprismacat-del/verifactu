<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
require_once dirname((dirname(__DIR__, 3) . '/ajax/uc130'), 2) . '/uc130/HttpBootstrap.php';
require_once dirname((dirname(__DIR__, 3) . '/ajax/uc130'), 2) . '/uc130/HttpController.php';
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($method, ['GET','POST'], true)) {
        header('Allow: GET, POST');
        throw new RuntimeException('UC130_METHOD', 405);
    }
    $identity = Uc130HttpBootstrap::authenticate();
    $body = null;
    if ($method === 'POST') {
        Uc130HttpBootstrap::assertPostRequest($_SERVER);
        if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json')
            throw new RuntimeException('UC130_JSON_REQUIRED', 422);
        $raw = file_get_contents('php://input', false, null, 0, 131073);
        if (!is_string($raw) || strlen($raw) > 131072) throw new RuntimeException('UC130_INPUT_TOO_LARGE', 422);
        try { $body = json_decode($raw, true, 24, JSON_THROW_ON_ERROR); }
        catch (JsonException) { throw new RuntimeException('UC130_JSON_REQUIRED', 422); }
        if (!is_array($body) || array_is_list($body)) throw new RuntimeException('UC130_JSON_REQUIRED', 422);
    }
    $runtime = Uc130HttpBootstrap::runtime($identity);
    $controller = new Uc130HttpController($runtime['service'], $runtime['sources'],
        $runtime['associations']??null,$runtime['handoffs']??null,$runtime['checkout']??null);
    $data = $controller->dispatch($method, $_GET, $body, $identity);
    echo json_encode(['data'=>$data], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (Throwable $error) {
    $status = in_array($error->getCode(), [401,403,405,409,422,503], true) ? $error->getCode() : 503;
    http_response_code($status);
    $code = $error instanceof \Prisma\Intranet\Uc130\Uc130Error ? $error->errorCode
        : (preg_match('/^UC130_[A-Z_]+$/D', $error->getMessage()) ? $error->getMessage() : 'UC130_UNAVAILABLE');
    $messages = [401=>'Cal una sessió vàlida.',403=>'No tens permís per fer aquesta operació.',
        405=>'Mètode no permès.',409=>'El grup ha canviat o està bloquejat. Revisa la versió actual.',
        422=>'Revisa les dades de la proposta.',503=>'No es pot verificar l’operació. Consulta l’estat abans de repetir-la.'];
    // Do not expose SQL, paths, exception messages or fiscal/personal data.
    echo json_encode(['error'=>['code'=>$code,'message'=>$messages[$status]]], JSON_UNESCAPED_UNICODE);
}
