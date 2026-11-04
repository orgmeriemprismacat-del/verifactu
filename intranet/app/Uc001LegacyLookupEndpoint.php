<?php

declare(strict_types=1);

/** Common boundary for the three UC-001 legacy read adapters. */
final class Uc001LegacyLookupEndpoint
{
    public static function serve(string $action): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header('X-Content-Type-Options: nosniff');
        try {
            require_once dirname(__DIR__) . '/Uc001ReadChannelGate.php';
            require_once dirname(__DIR__) . '/SifInvoiceReadContext.php';
            require_once dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
            require_once dirname(__DIR__) . '/Uc001LegacyInvoiceLookup.php';
            if (getenv('SIF_UC001_INVOICE_PAGE_ENABLED') !== '1') throw new RuntimeException('Canal no preparat', 503);
            Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                header('Allow: POST'); throw new RuntimeException('Metode no permes', 405);
            }
            LegacyInvoiceMutationAuthorization::assertSameOrigin();
            [$actor, $roles] = SifInvoiceReadContext::authenticate();
            Uc001LegacyInvoiceLookup::assertFullReader($actor, $roles);
            $length = $_SERVER['CONTENT_LENGTH'] ?? '0';
            $type = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
            if (!ctype_digit((string) $length) || (int) $length > 131072) throw new RuntimeException('Cos massa gran', 413);
            if ($type !== 'application/x-www-form-urlencoded') throw new RuntimeException('Format no admes', 415);
            $body = file_get_contents('php://input', false, null, 0, 131073);
            if (!is_string($body)) throw new RuntimeException('Petició no disponible', 503);
            if (strlen($body) > 131072) throw new RuntimeException('Cos massa gran', 413);
            parse_str($body, $input);
            switch ($action) {
                case 'search':
                    $ids = Uc001LegacyInvoiceLookup::search($input);
                    echo $ids === [] ? "No s'han trobat resultats" : '#' . implode('|', $ids);
                    break;
                case 'candidates': echo Uc001LegacyInvoiceLookup::renderCandidates($input); break;
                case 'invoices': echo Uc001LegacyInvoiceLookup::renderInvoices($input); break;
                default: throw new RuntimeException('Accio no admesa', 503);
            }
        } catch (Throwable $error) {
            $code = (int) $error->getCode();
            http_response_code(in_array($code, [401, 403, 405, 413, 415, 422, 503], true) ? $code : 503);
            echo 'Error: no es pot completar la consulta';
        }
    }
}
