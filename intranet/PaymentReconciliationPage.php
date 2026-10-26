<?php

declare(strict_types=1);

require_once __DIR__ . '/PaymentReconciliationContext.php';

final class PaymentReconciliationPage
{
    public static function render(string $mode): void
    {
        $isTpv = $mode === 'tpv';
        $route = $isTpv ? PaymentReconciliationContext::TPV_ROUTE : PaymentReconciliationContext::IDPAG_ROUTE;
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
        header('Content-Type: text/html; charset=utf-8');
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') throw new RuntimeException('Mètode no admès', 405);
            [$actorId] = PaymentReconciliationContext::actor($route, $isTpv);
            $csrf = htmlspecialchars(PaymentReconciliationContext::csrf(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $reviewId = $isTpv
                ? htmlspecialchars(PaymentReconciliationContext::reviewId($actorId), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                : null;
            $title = $isTpv ? 'Analitzar fitxer TPV' : 'Comprovar IDPAG compartits';
            echo '<!doctype html><html lang="ca"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
                . '<title>' . $title . '</title><link rel="stylesheet" href="/css/payment-reconciliation.css">'
                . '<script src="/js/payment-reconciliation.js" defer></script><body><main><h1>' . $title . '</h1>'
                . '<p>Consulta de diagnòstic. Els resultats no registren cobraments ni emeten factures.</p>'
                . '<form id="reconciliation-form" data-mode="' . $mode . '" method="post">'
                . '<input type="hidden" name="csrf_token" value="' . $csrf . '">';
            if ($isTpv) {
                echo '<p>Exportació TPV històrica de 13 columnes, separades per punt i coma; màxim 5 MB.</p>'
                    . '<label>Fitxer CSV <input type="file" name="fitxer-tpv" accept=".csv,text/csv" required></label>'
                    . '<input type="hidden" name="review_id" value="' . $reviewId . '">'
                    . '<button type="submit">Analitzar i conservar la revisió</button>'
                    . '<button type="button" id="new-review">Nova revisió d’evidències</button>'
                    . '<p>La revisió es conserva en aquesta sessió, fins i tot després de recarregar la pàgina. '
                    . 'Inicia’n una de nova quan hagin canviat les evidències del SIF.</p>';
            } else {
                echo '<p>Un IDPAG pot correspondre a diverses inscripcions o fraccions. Això no demostra un doble cobrament.</p>'
                    . '<input type="hidden" name="action" value="inspect_idpag">'
                    . '<label>IDPAG <input name="idpag" inputmode="numeric" pattern="[1-9][0-9]{0,19}" required></label>'
                    . '<button type="submit">Consultar evidències</button>'
                    . '<button type="button" id="search-candidates">Llistar identitats repetides</button>'
                    . '<button type="button" id="next-candidates" hidden>Següent pàgina</button>';
            }
            echo '</form><p id="request-status" role="status" aria-live="polite"></p><section id="results" aria-label="Resultats"></section></main></body></html>';
        } catch (Throwable $error) {
            $status = (int) $error->getCode();
            http_response_code(in_array($status, [401, 403, 405], true) ? $status : 503);
            echo '<!doctype html><html lang="ca"><meta charset="utf-8"><title>Consulta no disponible</title><body><p>Consulta no disponible o sessió no autoritzada.</p></body></html>';
        }
    }

}
