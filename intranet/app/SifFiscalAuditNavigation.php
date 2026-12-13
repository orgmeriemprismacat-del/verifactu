<?php

declare(strict_types=1);

/** UC035 discovery at the existing authorized menu URL; no UC009 cutover. */
final class SifFiscalAuditNavigation
{
    public static function render(): bool
    {
        if (getenv('SIF_UC035_READ_ENABLED') !== '1'
            || !in_array(strtolower(trim((string) getenv('SIF_ENV'))), ['development', 'test', 'dev', 'preproduction'], true)
            || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
            return false;
        }
        $context = null;
        $failure = null;
        try {
            require_once __DIR__ . '/SifFiscalAuditRuntimeGate.php';
            SifFiscalAuditRuntimeGate::assertEnabled();
            require_once __DIR__ . '/SifFiscalAuditAccess.php';
            $context = SifFiscalAuditAccess::open();
        } catch (Throwable $error) {
            $failure = $error;
        } finally {
            if ($context !== null) {
                try { SifFiscalAuditAccess::persist($context); } catch (Throwable $error) { $failure = $error; }
            }
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        }
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        if ($failure !== null) {
            $code = in_array($failure->getCode(), [401, 403], true) ? $failure->getCode() : 503;
            http_response_code($code);
            header('Content-Type: application/json; charset=utf-8');
            echo '{"ok":false,"error":"Consulta fiscal no disponible."}';
            return true;
        }
        http_response_code(200);
        header('Content-Type: text/html; charset=utf-8');
        $presenceTag = '';
        if (class_exists('IntranetDevPresence', false) && IntranetDevPresence::enabled()) {
            try {
                $nonce = base64_encode(random_bytes(18));
                $presenceTag = IntranetDevPresence::pageTag($nonce);
            } catch (Throwable) { $presenceTag = ''; }
        }
        if ($presenceTag !== '') {
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; frame-ancestors 'self'; script-src 'nonce-$nonce'; connect-src 'self'");
        } else {
            header("Content-Security-Policy: default-src 'none'; style-src 'self'; base-uri 'none'; frame-ancestors 'self'");
        }
        echo '<!doctype html><html lang="ca"><head><meta charset="utf-8">'
            . '<meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Consultes fiscals | Intranet</title><link rel="stylesheet" href="/css/sif-registre-fiscal.css">' . $presenceTag . '</head>'
            . '<body><main><h1>Consultes fiscals</h1><p><a href="/sif-registre-fiscal.php">'
            . 'Consultar registres, cadena i estat AEAT</a></p>'
            . (($context['can_manage'] ?? false) ? '<p><a href="/sif-acces-auditor.php">Administrar accessos temporals d’auditor</a></p>' : '')
            . '<p>Consulta i exportació dels camps autoritzats, sense operacions fiscals.</p>'
            . '<p>El panell operatiu de remissió AEAT continua pendent d’activació.</p>'
            . '<nav aria-label="Navegació"><a href="/">Inici de la intranet</a></nav></main></body></html>';
        return true;
    }
}
