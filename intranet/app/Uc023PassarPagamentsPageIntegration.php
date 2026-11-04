<?php
declare(strict_types=1);

/**
 * UC-023 staged UI only; never grants a payment, fiscal or bank-review action.
 *
 * The canonical Intranet page is still unconditionally 503. When a separate
 * release review eventually opens it, this fragment ALSO requires an
 * independent opt-in and current edit permission for /alumnes/pagaments/.
 */
final class Uc023PassarPagamentsPageIntegration
{
    public static function render(): string
    {
        if (getenv('SIF_UC023_PASSAR_PAGAMENTS_UI_ENABLED') !== '1'
            || !in_array(getenv('SIF_ENV'), ['development', 'test', 'preproduction'], true)) {
            return '';
        }
        try {
            require_once dirname(__DIR__) . '/Uc002PaymentAccess.php';
            Uc002PaymentAccess::open(true);
        } catch (Throwable) {
            return '';
        }

        $root = realpath(dirname(__DIR__));
        $templateRoot = realpath(dirname(__DIR__) . '/templates');
        $file = dirname(__DIR__) . '/templates/inscripcions/pagaments/uc023-passar-pagaments-form.fragment.html';
        $resolved = realpath($file);
        if (!is_string($root) || !is_string($templateRoot) || !is_string($resolved)
            || $templateRoot !== $root . DIRECTORY_SEPARATOR . 'templates'
            || !str_starts_with($resolved, $templateRoot . DIRECTORY_SEPARATOR)
            || !is_file($file) || is_link($file)) {
            return '';
        }
        $fragment = file_get_contents($file);
        if (!is_string($fragment)
            || !str_contains($fragment, 'id="uc023-passar-pagaments"')
            || !str_contains($fragment, 'data-uc023-fiscal-confirmation')) {
            return '';
        }

        // No submit action, browser POST, dynamic entity data or signed SIF
        // scope is connected here. Fiscal receiver and bank review still
        // require the separate server-authorized UC023 consumer.
        return $fragment . "\n"
            . '<p role="status" class="form-text">Preparació de la revisió: '
            . 'la confirmació del receptor fiscal i el registre del cobrament '
            . 'no estan habilitats en aquesta pantalla.</p>';
    }
}
