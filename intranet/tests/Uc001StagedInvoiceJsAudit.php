<?php

declare(strict_types=1);

/**
 * UC-001: read-only, pinned semantic-diff audit for an invoice UI staging file.
 * This does NOT prove that the new JS is served, authorized, functional, or safe
 * to deploy. Historical developed source remains immutable.
 */
final class Uc001StagedInvoiceJsAudit
{
    public const SOURCE_BLOB = '967395873d063b2b6564c331878c4b9e6a7a02bf';

    private const START = 'function mostrarModalAnulaFactura( id ) {';
    private const NEXT = 'function mostrarModalPrevisualitzaFactura( id ) {';
    private const REPLACEMENT = "// UC-001/UC-005: anul·lació llegada desactivada al candidat de cutover.\n"
        . "// El flux vàlid ha de passar per la rectificació SIF autoritzada i provada.\n\n";

    /** @return array<string,mixed> */
    public static function inspect(
        string $developed,
        string $staged,
        string $expectedSourceBlob = self::SOURCE_BLOB
    ): array
    {
        $checks = [];
        $blockers = [];
        $add = static function (string $id, bool $condition) use (&$checks, &$blockers): void {
            $checks[] = ['id' => $id, 'status' => $condition ? 'STATIC_PRESENT' : 'BLOCKER'];
            if (!$condition) {
                $blockers[] = $id;
            }
        };

        $sourceSha = sha1('blob ' . strlen($developed) . "\0" . $developed);
        $stagedSha = sha1('blob ' . strlen($staged) . "\0" . $staged);
        $add('STAGE-SOURCE-PINNED', $sourceSha === $expectedSourceBlob);
        $add('STAGE-SOURCE-LEGACY-PRESENT',
            str_contains($developed, 'anularFactura_Factures.php')
            && str_contains($developed, 'Factura anul·lada!'));
        $add('STAGE-SINGLE-START', substr_count($developed, self::START) === 1);
        $add('STAGE-SINGLE-END', substr_count($developed, self::NEXT) === 1);

        $expected = null;
        $start = strpos($developed, self::START);
        $end = strpos($developed, self::NEXT);
        if ($start !== false && $end !== false && $start < $end
            && substr_count($developed, self::START) === 1
            && substr_count($developed, self::NEXT) === 1) {
            $expected = substr($developed, 0, $start)
                . self::REPLACEMENT
                . substr($developed, $end);
        }

        // UC-001 reviewed follow-up: precise HTTP envelopes for the historic
        // search, invoice list, and the TWO modal response callbacks. These
        // are reviewed finite transforms, never arbitrary staged JS edits.
        $reviewed = $expected;
        if ($reviewed !== null) {
            $oldModal = 'if ( !res.toLowerCase().includes("error") ) {';
            // Tiny audit fixtures may contain a placeholder preview function
            // with no AJAX code. Full source and reviewed two-modal fixtures
            // contain >=2 occurrences before any transformation.
            $transformModals = substr_count($reviewed, $oldModal) >= 2;
            $changes = [
                [
                    'function cercarFacturesLlegat(',
                    "let vectDnies = dnies.split('#');",
                    "let vectDnies = typeof dnies === 'string' ? dnies.split('#') : [];",
                    850, true,
                ],
                [
                    'function cercarFacturesLlegat(',
                    'if (dnies.toLowerCase().includes("error")) {',
                    'if (typeof dnies !== \'string\' || dnies.startsWith("Error:")) {',
                    850, true,
                ],
                [
                    'function cercarUSuari(',
                    $oldModal,
                    'if (typeof res === \'string\' && res.includes(\'id="totes-factures" class="regCursos"\')) {',
                    500, true,
                ],
                [
                    'function mostrarModalConsultaInformacio( id ) {',
                    $oldModal,
                    'if (typeof res === \'string\' && res.includes(\'class="uc001-historical-readonly"\')) {',
                    500, $transformModals,
                ],
                [
                    'function mostrarModalPrevisualitzaFactura( id ) {',
                    $oldModal,
                    'if (typeof res === \'string\' && res.includes(\'class="uc001-historical-readonly"\')) {',
                    500, $transformModals,
                ],
            ];
            foreach ($changes as [$marker, $before, $after, $maxDistance, $required]) {
                $at = strpos($reviewed, $marker);
                if ($at === false || !$required) {
                    continue; // Fixture without that endpoint; source hash still pinned.
                }
                $guard = strpos($reviewed, $before, $at);
                if ($guard === false || $guard > $at + $maxDistance) {
                    $reviewed = null; // Fail closed if the reviewed source moved.
                    break;
                }
                $reviewed = substr_replace($reviewed, $after, $guard, strlen($before));
            }
        }

                $add('STAGE-EXACT-ONLY-LEGACY-BLOCK-REMOVED',
            $reviewed !== null && hash_equals($reviewed, $staged));

        foreach ([
            'anularFactura_Factures.php',
            'guardarDadesFactura_Factures.php',
            'mostrarModalAnulaFactura',
            'Factura anul·lada!',
        ] as $needle) {
            $add('STAGE-ABSENT-' . strtoupper(preg_replace('/[^a-z0-9]+/i', '-', $needle)),
                !str_contains($staged, $needle));
        }

        foreach ([
            'sifRectificarFactura.php',
            'X-CSRF-Token',
            'uc007SifSearch',
            'mostrarModalConsultaInformacio',
            'mostrarModalPrevisualitzaFactura',
            'mostrarTotesFacturesUsuari_Factures.php',
        ] as $needle) {
            $add('STAGE-PRESERVE-' . strtoupper(preg_replace('/[^a-z0-9]+/i', '-', $needle)),
                str_contains($staged, $needle));
        }

        return [
            'source_blob' => $sourceSha,
            'staged_blob' => $stagedSha,
            'source_expected_blob' => $expectedSourceBlob,
            'expected_staged_blob' => $reviewed === null ? null
                : sha1('blob ' . strlen($reviewed) . "\0" . $reviewed),
            'source_line_of_removal' => $start === false ? null
                : substr_count($developed, "\n", 0, $start) + 1,
            'removed_lines' => $expected === null ? null
                : substr_count(substr($developed, $start, $end - $start), "\n"),
            'checks' => $checks,
            'blockers' => $blockers,
            'status' => $blockers === [] ? 'NO_GO_PENDING_UI_E2E' : 'NO_GO_STATIC_BLOCKERS',
            'safe_to_deploy' => false,
            'limitations' => 'Exact diff and token checks only; no browser, HTTP, auth, UC-005/007, PHP runtime or production proof',
        ];
    }
}
