<?php
declare(strict_types=1);

/**
 * Static, read-only UC-001 legacy writer audit. This is NOT a runtime safety
 * verifier: a clean static result still requires real MySQL/SIF/E2E evidence.
 */
final class Uc001LegacyWriterStaticAudit
{
    /**
     * @param array{writer:string,connection:string,edit_ajax:string,cancel_ajax:string} $sources
     * @return array<string,mixed>
     */
    public static function analyze(array $sources): array
    {
        foreach (['writer', 'connection', 'edit_ajax', 'cancel_ajax'] as $name) {
            if (!isset($sources[$name]) || !is_string($sources[$name]) || $sources[$name] === '') {
                throw new InvalidArgumentException('Falta la font obligatòria: ' . $name);
            }
        }

        $edit = self::method($sources['writer'], 'guardarDadesFactura_Factures');
        $cancel = self::method($sources['writer'], 'anularFactura');
        if ($edit === null || $cancel === null) {
            throw new RuntimeException('No es poden localitzar els dos writers llegats');
        }

        $checks = [];
        $check = static function (string $id, bool $safe, string $evidence) use (&$checks): void {
            $checks[] = ['id' => $id, 'status' => $safe ? 'STATIC_PRESENT' : 'BLOCKER', 'evidence' => $evidence];
        };

        $hasTransaction = static fn (string $code): bool =>
            preg_match('/(?:->begin_transaction\s*\(|->autocommit\s*\(\s*false|START\s+TRANSACTION|->beginTransaction\s*\()/i', $code) === 1;
        $check('G-003-EDIT-TX', $hasTransaction($edit),
            'El writer editar ha de declarar control transaccional sobre la mateixa connexió que el lock');
        $check('G-003-CANCEL-TX', $hasTransaction($cancel),
            'El writer anul·lar ha de declarar un rollback atòmic per totes les mutacions');
        $check('G-003-CANCEL-CONNECTIONS', substr_count($cancel, 'new ConnexioWeb(') <= 1,
            'No es poden garantir els updates d una segona connexió mitjançant el commit de la primera');
        $check('G-003-SEQUENCE', !str_contains($cancel, 'buscarLastOrdreFact'),
            'SELECT últim ordre + 1 no és una reserva fiscal segura sota concurrència');
        $check('G-003-REPLAY', str_contains($cancel, 'idempotency')
                || str_contains($cancel, 'IDEMPOTENCY')
                || str_contains($cancel, 'uuid_operation'),
            'Cal deduplicació durable per evitar dues rectificatives i dos ajustos de cobrament');
        $check('G-001-EDIT-CSRF', str_contains($sources['edit_ajax'], 'IntranetMutationCsrf::assertValid('),
            'Endpoint editar ha de comprovar token de sessió abans del writer');
        $check('G-001-CANCEL-CSRF', str_contains($sources['cancel_ajax'], 'IntranetMutationCsrf::assertValid('),
            'Endpoint anul·lar ha de comprovar token de sessió abans del writer');
        $check('G-004-EDIT-SIF-GUARD', str_contains($sources['edit_ajax'], 'assertLegacyMutationAllowed('),
            'Endpoint editar ha de consultar protecció SIF');
        $check('G-004-CANCEL-SIF-GUARD', str_contains($sources['cancel_ajax'], 'assertLegacyMutationAllowed('),
            'Endpoint anul·lar ha de consultar protecció SIF');

        $blockers = array_values(array_map(
            static fn (array $item): string => $item['id'],
            array_filter($checks, static fn (array $item): bool => $item['status'] === 'BLOCKER')
        ));
        return [
            'uc' => 'UC-001',
            'source_blobs' => [
                'writer' => self::gitBlobSha($sources['writer']),
                'connection' => self::gitBlobSha($sources['connection']),
                'edit_ajax' => self::gitBlobSha($sources['edit_ajax']),
                'cancel_ajax' => self::gitBlobSha($sources['cancel_ajax']),
            ],
            'checks' => $checks,
            'blockers' => $blockers,
            'status' => $blockers !== [] ? 'NO_GO_STATIC_BLOCKERS' : 'NO_GO_PENDING_RUNTIME_VALIDATION',
            'limits' => 'Static source inspection: not an atomicity proof or production deployment attestation',
        ];
    }

    public static function gitBlobSha(string $source): string
    {
        return sha1('blob ' . strlen($source) . "\0" . $source);
    }

    private static function method(string $source, string $name): ?string
    {
        if (preg_match('/\bpublic\s+function\s+' . preg_quote($name, '/') . '\s*\(/', $source, $start, PREG_OFFSET_CAPTURE) !== 1) {
            return null;
        }
        $offset = $start[0][1];
        $nextOffset = $offset + strlen($start[0][0]);
        $tail = substr($source, $nextOffset);
        if (preg_match('/\n\s*(?:public|private|protected)\s+(?:static\s+)?function\s+/', $tail, $next, PREG_OFFSET_CAPTURE) === 1) {
            return substr($source, $offset, $nextOffset - $offset + $next[0][1]);
        }
        return substr($source, $offset);
    }
}
