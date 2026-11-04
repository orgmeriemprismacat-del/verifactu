<?php
declare(strict_types=1);

/**
 * Read-only presentation of historical GESTIO metadata. This is NOT a fiscal
 * PDF renderer, mutation endpoint, or substitute for the SIF document store.
 */
final class Uc001LegacyInvoiceDetail
{
    public static function serve(string $mode): void
    {
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        header('X-Content-Type-Options: nosniff');

        try {
            if (!in_array($mode, ['detail', 'summary'], true)) {
                throw new RuntimeException('Tipus de consulta no admès', 503);
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
                header('Allow: GET');
                throw new RuntimeException('Mètode no permès', 405);
            }
            if (getenv('SIF_UC001_INVOICE_PAGE_ENABLED') !== '1') {
                throw new RuntimeException('Consulta no activada', 503);
            }

            require_once dirname(__DIR__) . '/Uc001ReadChannelGate.php';
            require_once dirname(__DIR__) . '/LegacyInvoiceMutationAuthorization.php';
            require_once dirname(__DIR__) . '/SifInvoiceReadContext.php';
            require_once dirname(__DIR__) . '/Uc001LegacyInvoiceLookup.php';
            require_once dirname(__DIR__) . '/ConnexioGestio.php';

            Uc001ReadChannelGate::assertReady('SIF_UC007_QUERY_ENABLED');
            LegacyInvoiceMutationAuthorization::assertSameOrigin();
            [$actor, $roles] = SifInvoiceReadContext::authenticate();
            Uc001LegacyInvoiceLookup::assertFullReader($actor, $roles);

            $raw = $_GET['id'] ?? null;
            if (!is_string($raw) || preg_match('/^[1-9][0-9]{0,9}$/D', $raw) !== 1
                || (strlen($raw) === 10 && strcmp($raw, '2147483647') > 0)) {
                throw new InvalidArgumentException('Identificador de factura invàlid', 422);
            }
            echo self::render((int) $raw, $mode);
        } catch (Throwable $error) {
            $status = (int) $error->getCode();
            if (!in_array($status, [401, 403, 404, 405, 422, 503], true)) {
                $status = 503;
            }
            http_response_code($status);
            // The browser uses an HTTP status for failure; no raw SQL/stack trace.
            echo 'Error: la consulta de la factura històrica no està disponible';
        }
    }

    public static function render(int $id, string $mode): string
    {
        if ($id < 1 || !in_array($mode, ['detail', 'summary'], true)) {
            throw new InvalidArgumentException('Consulta històrica invàlida', 422);
        }
        require_once dirname(__DIR__) . '/ConnexioGestio.php';
        $connection = new ConnexioGestio();
        $connection->connectarBD();
        try {
            $stmt = $connection->prepare(
                'SELECT ID, factura_relacionada, any, num, rao, cif, curs
                 FROM factures WHERE ID = ? LIMIT 1'
            );
            $stmt->bind_param('i', $id);
            if (!$stmt->execute() || !$stmt->store_result()) {
                throw new RuntimeException('No es pot llegir la factura històrica', 503);
            }
            if ($stmt->num_rows !== 1) {
                throw new RuntimeException('Factura històrica no trobada', 404);
            }
            $stmt->bind_result($foundId, $group, $year, $number, $recipient, $nif, $course);
            if ($stmt->fetch() !== true || (int) $foundId !== $id) {
                throw new RuntimeException('Lectura històrica inconsistent', 503);
            }
            $fields = [
                'Núm. factura' => $number,
                'Any' => $year,
                'Receptor' => $recipient,
                'NIF/CIF' => $nif,
                'Curs' => $course,
                'Factura relacionada' => $group,
            ];
        } finally {
            $connection->desconectarBD();
        }

        $title = $mode === 'detail' ? 'Detall de factura històrica' : 'Resum de factura històrica';
        $html = '<section class="uc001-historical-readonly" aria-label="' . self::escape($title) . '">';
        $html .= '<h4>' . self::escape($title) . '</h4>';
        $html .= '<p class="alert alert-info">Registre històric de només lectura. '
            . 'No és un PDF fiscal nou ni acredita el seu estat a l’AEAT.</p><dl>';
        foreach ($fields as $label => $value) {
            $html .= '<dt>' . self::escape($label) . '</dt><dd>'
                . self::escape($value === null ? '—' : (string) $value) . '</dd>';
        }
        return $html . '</dl></section>';
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
