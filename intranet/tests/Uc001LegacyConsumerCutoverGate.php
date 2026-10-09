<?php

declare(strict_types=1);

/**
 * Static, read-only UC-001 UI cutover auditor. A green static scan is NEVER
 * proof of browser reachability, server routing, SIF correctness or deployment.
 */
final class Uc001LegacyConsumerCutoverGate
{
    /** @param array<string,string> $sources */
    public static function analyze(array $sources): array
    {
        foreach (['original_js', 'developed_js', 'student_js', 'developed_page', 'edit_tombstone', 'cancel_tombstone'] as $name) {
            if (!isset($sources[$name]) || !is_string($sources[$name]) || trim($sources[$name]) === '') {
                throw new InvalidArgumentException('Font de cutover absent: ' . $name);
            }
        }

        $original = $sources['original_js'];
        $developed = $sources['developed_js'];
        $student = $sources['student_js'];
        $page = $sources['developed_page'];
        $checks = [];
        $blockers = [];

        $add = static function (string $id, bool $present, bool $required, string $source)
            use (&$checks, &$blockers): void {
            $checks[] = [
                'id' => $id,
                'status' => $present === $required ? 'STATIC_PRESENT' : 'BLOCKER',
                'source' => $source,
            ];
            if ($present !== $required) {
                $blockers[] = $id;
            }
        };

        // The original is historical proof, not the deployed JavaScript.
        $originalEdit = self::find($original, 'guardarDadesFactura_Factures.php');
        $originalCancel = self::find($original, 'anularFactura_Factures.php');

        // No legacy fiscal writer should be requested by the candidate UI.
        $developedEdit = self::find($developed, 'guardarDadesFactura_Factures.php');
        $developedCancel = self::find($developed, 'anularFactura_Factures.php');
        $studentEdit = self::find($student, 'guardarDadesFactura_Factures.php');
        $studentCancel = self::find($student, 'anularFactura_Factures.php');

        $add('UI-CANCEL-LEGACY-JS', $developedCancel !== [], false, 'developed_js');
        $add('UI-EDIT-LEGACY-JS', $developedEdit !== [], false, 'developed_js');
        $add('UI-CANCEL-STUDENT-JS', $studentCancel !== [], false, 'student_js');
        $add('UI-EDIT-STUDENT-JS', $studentEdit !== [], false, 'student_js');

        // Residual handler is a future reactivation risk even when no click is
        // currently bound. This gate does not claim the modal is reachable.
        $add('UI-RESIDUAL-LEGACY-MODAL',
            self::find($developed, 'function mostrarModalAnulaFactura(') !== [], false, 'developed_js');

        $add('UI-LEGACY-SUCCESS-CALLBACK',
            self::find($developed, 'Factura anul·lada!') !== [], false, 'developed_js');

        // UI replacement still needs its own permission/CSRF/UC-005 review.
        $add('UI-UC005-PATH-DOCUMENTED',
            self::find($developed, 'sifRectificarFactura.php') !== [], true, 'developed_js');
        $add('UI-PAGE-LOADS-EXPECTED-JS',
            self::find($page, '/js/alumnes-factura.js') !== [], true, 'developed_page');

        foreach (['edit' => 'EDIT_LEGACY_INVOICE', 'cancel' => 'CANCEL_LEGACY_INVOICE'] as $kind => $action) {
            $code = $sources[$kind . '_tombstone'];
            $add('UI-410-' . strtoupper($kind),
                str_contains($code, 'http_response_code(410)')
                && str_contains($code, 'LEGACY_INVOICE_MUTATION_RETIRED')
                && str_contains($code, "'action' => '" . $action . "'")
                && str_contains($code, "'mutation_performed' => false"),
                true, $kind . '_tombstone');
        }

        $locations = [
            'original_js_edit' => $originalEdit,
            'original_js_cancel' => $originalCancel,
            'developed_js_edit' => $developedEdit,
            'developed_js_cancel' => $developedCancel,
            'student_js_edit' => $studentEdit,
            'student_js_cancel' => $studentCancel,
            'developed_modal_definition' => self::find($developed, 'function mostrarModalAnulaFactura('),
            'developed_success_text' => self::find($developed, 'Factura anul·lada!'),
        ];

        return [
            'uc' => 'UC-001',
            'source_blobs' => array_map(
                static fn (string $body): string => sha1('blob ' . strlen($body) . "\0" . $body),
                $sources
            ),
            'locations' => $locations,
            'checks' => $checks,
            'blockers' => $blockers,
            'status' => $blockers === [] ? 'NO_GO_PENDING_E2E_DEPLOY_EVIDENCE' : 'NO_GO_RESIDUAL_UI_PATHS',
            'safe_to_deploy' => false,
            'limits' => 'Literal static scan; cannot find computed URLs, minified/alternate scripts, dynamic handlers or verify UI reachability',
        ];
    }

    /** @return list<int> 1-based line numbers */
    private static function find(string $content, string $needle): array
    {
        $lines = [];
        $offset = 0;
        while (($at = strpos($content, $needle, $offset)) !== false) {
            $lines[] = substr_count($content, "\n", 0, $at) + 1;
            $offset = $at + strlen($needle);
        }

        return $lines;
    }
}
