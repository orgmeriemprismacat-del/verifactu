<?php
declare(strict_types=1);

/** Session-bound navigation context only. Never classifies, approves or writes to SIF. */
final class Uc076InvoiceSelection
{
    private const KEY = '_uc076_invoice_selections';
    private const TTL = 1800;

    public static function create(array &$session, array $config, array $actor, array $request, callable $view, ?int $now = null): array
    {
        Uc076SubsanationConfig::assertReady($config);
        if (!is_string($actor['actor_id'] ?? null) || $actor['actor_id'] === '' || !is_array($actor['roles'] ?? null)
            || array_intersect($actor['roles'], $config['approval_roles']) === []) {
            throw new RuntimeException('Cal permís d’aprovació per revisar una subsanació', 403);
        }
        if (array_keys($request) !== ['uuid_factura']) throw new RuntimeException('La selecció només admet la factura', 422);
        $uuid = $request['uuid_factura'];
        if (!is_string($uuid) || preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-[1-5][a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/Di', $uuid) !== 1) {
            throw new RuntimeException('Factura invàlida', 422);
        }
        $uuid = strtolower($uuid);
        // Shared common-screen state is actor + invoice scoped. A navigation
        // token must not bypass its pending fiscal execution.
        $common = $session['invoice_treatment_workflow'][$actor['actor_id']][$uuid] ?? null;
        if (is_array($common) && ($common['phase'] ?? null) === 'UNKNOWN') {
            throw new RuntimeException('Cal recuperar el resultat fiscal pendent de la pantalla comuna', 409);
        }
        $work = $session[Uc076SubsanationWorkflow::SESSION_KEY] ?? null;
        if (is_array($work) && ($work['actor_id'] ?? null) !== $actor['actor_id']) throw new RuntimeException('Operació d’un altre usuari', 403);
        if (is_array($work) && ($work['uuid_factura'] ?? null) !== $uuid
            && in_array($work['state'] ?? null, ['APPROVAL_UNKNOWN', 'EXECUTION_UNKNOWN', 'APPROVED_PENDING_EXECUTION'], true)) {
            throw new RuntimeException('Cal recuperar o completar l’operació fiscal pendent abans de canviar de factura', 409);
        }
        $result = $view($actor['actor_id'], $actor['roles'], $uuid);
        $status = $result['_http_status'] ?? 0;
        if ($status !== 200 || ($result['ok'] ?? null) !== true) {
            throw new RuntimeException('No es pot consultar aquesta factura', in_array($status, [401, 403, 404], true) ? $status : 503);
        }
        $invoice = $result['invoice'] ?? null;
        if (!is_array($invoice) || ($invoice['uuid_factura'] ?? null) !== $uuid
            || !is_string($invoice['num_visible'] ?? null) || trim($invoice['num_visible']) === ''
            || strlen($invoice['num_visible']) > 100 || preg_match('//u', $invoice['num_visible']) !== 1) {
            throw new RuntimeException('La consulta no identifica una factura coherent', 503);
        }
        $now ??= time();
        $entries = $session[self::KEY] ?? [];
        if (!is_array($entries)) $entries = [];
        $entries = array_filter($entries, static fn ($entry): bool => is_array($entry)
            && ($entry['actor_id'] ?? null) === $actor['actor_id'] && is_int($entry['created_at'] ?? null)
            && $entry['created_at'] <= $now && $entry['created_at'] > $now - self::TTL);
        $entries = array_slice($entries, -7, null, true);
        $id = bin2hex(random_bytes(16));
        $entries[$id] = ['actor_id' => $actor['actor_id'], 'uuid_factura' => $uuid,
            'num_visible' => $invoice['num_visible'], 'created_at' => $now];
        $session[self::KEY] = $entries;
        return ['ok' => true, 'selection_id' => $id, 'uuid_factura' => $uuid];
    }

    public static function resolve(array $session, array $actor, mixed $id, ?int $now = null): array
    {
        if (!is_string($id) || preg_match('/^[a-f0-9]{32}$/D', $id) !== 1) throw new RuntimeException('Selecció invàlida', 422);
        $entry = $session[self::KEY][$id] ?? null;
        if (!is_array($entry) || ($entry['actor_id'] ?? null) !== ($actor['actor_id'] ?? null)) {
            throw new RuntimeException('Selecció no disponible per a aquesta sessió', 403);
        }
        $now ??= time();
        if (!is_int($entry['created_at'] ?? null) || $entry['created_at'] > $now || $entry['created_at'] <= $now - self::TTL) {
            throw new RuntimeException('La selecció ha caducat; torna a consultar la factura', 409);
        }
        return $entry;
    }
}
