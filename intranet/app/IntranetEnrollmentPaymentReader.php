<?php
declare(strict_types=1);

/**
 * Transitional #2006. Selected enrollment WEB projection and positive SIF
 * charge evidence only. Not a ledger, reconciliation or payment command.
 */
final class IntranetEnrollmentPaymentReader
{
    public const SQL = 'SELECT A_PAGAR, PAGAMENT, `DATA PAG` AS DATA_PAG, IDPAG,
        pag_observacions AS PAG_OBSERVACIONS, FRACCIONAT, FRACCIO,
        FACTURA_RELACIONADA, data_reclamacio AS DATA_RECLAMACIO, reclamat AS RECLAMAT
        FROM inscripcions WHERE ID = ? AND DNI = ? LIMIT 2';

    public static function read(int $id, string $dni, Usuari $user, ?callable $onProjection = null): string
    {
        try {
            // The existing signed DEV-only #2005 reader enforces FULL
            // economic scope. Do not bypass it with WEB data on denial/error.
            require_once __DIR__ . '/SifInternalApiClient.php';
            [$actor, $roles] = SifAuthenticatedActor::fromUser($user);
            $methods = (new SifInternalApiClient())->readEnrollmentDirectChargeMethods($actor, $roles, [$id]);

            // Revalidate the selected academic enrollment AFTER the SIF read;
            // never read the whole IDPAG family or use a client-supplied IDPAG.
            $web = new LegacyConnexioWeb();
            $web->connectarBD();
            try {
                $stmt = $web->prepare(self::SQL);
                if (!$stmt instanceof mysqli_stmt) throw new RuntimeException('WEB payment read unavailable');
                try {
                    if (!$stmt->bind_param('is', $id, $dni) || !$stmt->execute() || !$stmt->store_result()
                        || $stmt->num_rows !== 1) {
                        throw new RuntimeException('WEB payment scope unavailable');
                    }
                    $row = [];
                    $bindings = [];
                    $metadata = $stmt->result_metadata();
                    if ($metadata === false) throw new RuntimeException('WEB payment metadata unavailable');
                    try {
                        foreach ($metadata->fetch_fields() as $field) {
                            $row[$field->name] = null;
                            $bindings[] = &$row[$field->name];
                        }
                    } finally {
                        $metadata->free();
                    }
                    if (!$stmt->bind_result(...$bindings) || $stmt->fetch() !== true || $stmt->errno !== 0) {
                        throw new RuntimeException('WEB payment read incomplete');
                    }
                    $html = self::render($row, $methods, $id);
                    if ($onProjection !== null && $html !== self::unavailable()) {
                        $onProjection(array_intersect_key($row, array_flip(['A_PAGAR','PAGAMENT','FACTURA_RELACIONADA'])));
                    }
                    return $html;
                } finally {
                    $stmt->close();
                }
            } finally {
                if ($web->connexio instanceof mysqli) $web->desconectarBD();
            }
        } catch (Throwable $error) {
            // Academic details remain available; no fallback to legacy
            // payment data, no exception messages, identifiers or links.
            error_log('INTRA_DEV_ENROLLMENT_PAYMENT_READ_UNAVAILABLE class=' . get_class($error));
            return self::unavailable();
        }
    }

    private static function escape(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function unavailable(): string
    {
        return '<section id="prisma-academic-payment" class="my-3 border rounded p-3 text-start">'
            . '<p class="titol-apartat">Dades pagament</p><p class="mb-0" role="status">'
            . 'Dades de pagament no disponibles o sense permís de consulta econòmica. '
            . 'No es pot confirmar l’estat del pagament.</p></section>';
    }

    public static function render(array $row, array $methods, int $id): string
    {
        $labels = [
            'A_PAGAR' => 'A PAGAR', 'PAGAMENT' => 'PAGAT', 'DATA_PAG' => 'DATA PAGAMENT',
            'IDPAG' => 'IDPAG', 'PAG_OBSERVACIONS' => 'OBS. PAGAMENT',
            'FRACCIONAT' => 'FRACCIONAT', 'FRACCIO' => 'COM HA FRACCIONAT',
            'FACTURA_RELACIONADA' => 'REFERÈNCIA FACTURA WEB',
            'DATA_RECLAMACIO' => 'DATA RECLAMACIÓ', 'RECLAMAT' => 'RECLAMAT',
        ];
        $names = [];
        foreach ($methods as $method) {
            if (!is_array($method) || ($method['enrollment_id'] ?? null) !== $id
                || !is_string($method['method'] ?? null)) {
                return self::unavailable();
            }
            $name = match ($method['method']) {
                'REDSYS' => 'TPV (Redsys)',
                'TRANSFERENCIA' => 'Transferència',
                'MANUAL' => 'Manual',
                default => $method['method'],
            };
            $names[$name] = true;
        }
        $html = '<section id="prisma-academic-payment" class="d-flex flex-column align-items-center my-2">'
            . '<p class="titol-apartat">Dades pagament</p>'
            . '<p class="small text-muted text-start w-100">Projecció WEB de la matrícula seleccionada. '
            . 'Els imports, la data i la referència històrica no acrediten per si sols el saldo, '
            . 'un cobrament confirmat ni una factura emesa al SIF.</p>'
            . '<div class="apartat row w-100 text-start">';
        foreach (array_chunk($labels, 5, true) as $column) {
            $html .= '<div class="col-12 col-md-6">';
            foreach ($column as $field => $label) {
                if (!array_key_exists($field, $row)) return self::unavailable();
                $value = $row[$field];
                // Preserve zeros, historical amounts and long notes; never
                // calculate monetary state from these projected fields.
                $html .= '<div class="form-group field-wrap mb-2 p-1 w-100"><p class="small text-muted mb-0">'
                    . self::escape($label) . '</p><p class="form-control no-edit mb-0 text-break" style="white-space:pre-wrap">'
                    . self::escape($value) . '</p></div>';
            }
            $html .= '</div>';
        }
        $html .= '</div><div class="w-100 text-start mt-2"><p class="small text-muted mb-0">'
            . 'MÈTODES DE COBRAMENT DIRECTE CONFIRMAT — EVIDÈNCIA SIF</p><p class="mb-1 text-break">'
            . self::escape($names === [] ? 'Sense evidència directa disponible' : implode(' · ', array_keys($names)))
            . '</p><p class="small text-muted mb-2">Aquesta consulta no acredita l’absència de cobraments, '
            . 'ni reconstrueix l’històric, les compensacions, les devolucions o els saldos.</p>'
            . '<p class="small mb-0" role="status">Edició, desar i enviar, recordatoris, enllaços i cobrament '
            . 'continuen bloquejats fins a l’acceptació del circuit transitori.</p></div></section>';
        return $html;
    }
}
