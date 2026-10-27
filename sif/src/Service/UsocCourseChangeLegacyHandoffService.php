<?php

namespace Prisma\Sif\Service;

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\UsocLifecycleExecutionRepository;

final class UsocCourseChangeLegacyHandoffService
{
    public function __construct(
        private UsocLifecycleExecutionRepository $executions
    ) {
    }

    public function confirm(
        \PDO $sifDb,
        \PDO $legacyDb,
        string $requestId,
        string $actorId
    ): array {
        $requestId = trim($requestId);
        $actorId = trim($actorId);

        if (
            $requestId === ''
            || strlen($requestId) > 120
            || preg_match('/^[A-Za-z0-9._:-]+$/D', $requestId) !== 1
            || $actorId === ''
        ) {
            throw SifException::validation(
                'Invalid USOC course change legacy handoff identity'
            );
        }

        $sifDb->beginTransaction();
        try {
            $execution = $this->executions->findByRequestId(
                $sifDb,
                $requestId,
                true
            );

            if ($execution === null) {
                throw SifException::conflict(
                    'USOC course change preparation checkpoint not found'
                );
            }

            if (
                (string) ($execution['OPERATION'] ?? '') !== 'COURSE_CHANGE'
                || (string) ($execution['ACTOR_ID'] ?? '') !== $actorId
            ) {
                throw SifException::conflict(
                    'USOC course change legacy handoff identity does not match checkpoint'
                );
            }

            if ((string) ($execution['STATE'] ?? '') === 'REVIEW_REQUIRED') {
                throw SifException::conflict(
                    'USOC course change legacy handoff requires review: '
                    . (string) ($execution['REVIEW_REASON'] ?? 'UNKNOWN')
                );
            }

            if ((string) ($execution['STATE'] ?? '') === 'COMPLETED') {
                $result = $this->decode(
                    (string) ($execution['RESULT_JSON'] ?? ''),
                    'completed USOC course change result'
                );

                if (($result['legacy_handoff_completed'] ?? false) !== true) {
                    throw SifException::conflict(
                        'Completed USOC course change has no durable legacy handoff evidence'
                    );
                }

                $sifDb->commit();

                return [
                    'ok' => true,
                    'request_id' => $requestId,
                    'completed' => true,
                    'ready_for_legacy' => false,
                    'phase' => 'COMPLETED',
                    'idempotency_reused' => true,
                ];
            }

            if ((string) ($execution['STATE'] ?? '') !== 'REQUESTED') {
                throw SifException::conflict(
                    'USOC course change legacy handoff cannot be confirmed from current state'
                );
            }

            $bound = $this->decode(
                (string) ($execution['RESULT_JSON'] ?? ''),
                'bound USOC course change destination'
            );
            $phase = strtoupper(trim((string) ($bound['phase'] ?? '')));
            if (!in_array($phase, ['DESTINATION_RESERVED', 'LEGACY_COMPLETED'], true)) {
                throw SifException::conflict(
                    'USOC course change destination has not been durably bound'
                );
            }

            $request = $this->decode(
                (string) ($execution['REQUEST_JSON'] ?? ''),
                'USOC course change request'
            );
            $plan = $this->decode(
                (string) ($execution['PLAN_JSON'] ?? ''),
                'USOC course change plan'
            );

            $targetMeta = $request['target'] ?? null;
            $target = $plan['target'] ?? null;
            if (!is_array($targetMeta) || !is_array($target)) {
                throw SifException::conflict(
                    'Stored USOC course change target is incomplete'
                );
            }

            $sourceIdInsc = (int) ($execution['ID_INSC'] ?? 0);
            $sourceIdpag = (int) ($execution['IDPAG'] ?? 0);
            $destinationIdInsc = (int) ($bound['destination_id_insc'] ?? 0);
            $destinationIdpag = (int) ($bound['destination_idpag'] ?? 0);
            $marker = trim((string) ($bound['reservation_marker'] ?? ''));
            $expectedTotal = $this->money(
                $target['target_student_total'] ?? null
            );

            if (
                $sourceIdInsc <= 0
                || $sourceIdpag <= 0
                || $destinationIdInsc <= 0
                || $destinationIdpag <= 0
                || $destinationIdpag === $sourceIdpag
                || preg_match('/^SIF-USOC-CC:[a-f0-9]{32}$/D', $marker) !== 1
            ) {
                throw SifException::conflict(
                    'Stored USOC course change destination identity is invalid'
                );
            }

            $typedDocuments = $this->typedDocumentSchema($legacyDb);
            try {
                $source = $this->source($legacyDb, $sourceIdInsc, $typedDocuments);
            } catch (SifException $exception) {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_SOURCE_MISSING_OR_DUPLICATE',
                    $bound
                );
            }

            try {
                $destination = $this->destination($legacyDb, $destinationIdInsc, $typedDocuments);
            } catch (SifException $exception) {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_DESTINATION_MISSING_OR_DUPLICATE',
                    $bound
                );
            }

            // Academic classification is an immutable copy, not a new fiscal
            // identity. Reject incomplete/changed metadata before advancing a
            // checkpoint; never infer a missing declaration from the number.
            $academicDocument = $this->documentClassification($source, $typedDocuments);
            if ($academicDocument !== $this->documentClassification($destination, $typedDocuments)
                || (array_key_exists('academic_document', $bound)
                    && (!$typedDocuments || !$this->documentSnapshotMatches($bound['academic_document'], $academicDocument)))) {
                throw SifException::conflict('USOC academic document classification differs from reservation');
            }

            try {
                $this->assertSourceIdentity(
                    $source,
                    $sourceIdInsc,
                    $sourceIdpag
                );
            } catch (SifException $exception) {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_SOURCE_IDENTITY_MISMATCH',
                    $bound
                );
            }

            try {
                $this->assertDestination(
                    $destination,
                    $destinationIdInsc,
                    $destinationIdpag,
                    $marker,
                    $targetMeta,
                    $expectedTotal
                );
            } catch (SifException $exception) {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_DESTINATION_MISMATCH',
                    $bound
                );
            }

            $sourceDni = strtoupper(trim((string)($source['dni'] ?? '')));
            if ($sourceDni === '' || $sourceDni !== strtoupper(trim((string)($destination['dni'] ?? '')))
                || ($source['usoc_payment_model'] ?? '') !== 'ENTITY_FINANCING'
                || ($destination['usoc_payment_model'] ?? '') !== 'ENTITY_FINANCING') {
                $this->review($sifDb,$requestId,'LEGACY_USOC_PAYER_IDENTITY_MISMATCH',$bound);
            }
            try {
                $quote = (new \Prisma\Sif\Repository\UsocApprovedContractQuoteReader())->load($legacyDb,[
                    'ID'=>$destinationIdInsc,'IDPAG'=>$destinationIdpag,'ANY'=>$destination['year'],
                    'MES'=>$destination['month'],'CURS'=>$destination['course'],'TIPUS_DESC'=>4,'VALID_DESC'=>1,
                    'USOC_PAYMENT_MODEL'=>'ENTITY_FINANCING'],['ID_PREU'=>$targetMeta['price_id'] ?? null]);
                foreach (['base_amount','discount_amount','contract_amount','student_amount','entity_amount','contract_ref','approval_ref'] as $key) {
                    if (($quote[$key] ?? null) !== ($targetMeta['contract_quote'][$key] ?? null)) {
                        throw SifException::conflict('USOC destination frozen quote differs from prepared convention');
                    }
                }
            } catch (SifException $exception) {
                $this->review($sifDb,$requestId,'LEGACY_DESTINATION_CONTRACT_QUOTE_MISMATCH',$bound);
            }

            $sourceStatus = strtoupper(trim((string) ($source['status'] ?? '')));
            if (in_array($sourceStatus, ['0', '1', 'M'], true)) {
                if ($phase === 'LEGACY_COMPLETED') {
                    throw SifException::conflict(
                        'Durable USOC legacy handoff checkpoint contradicts current legacy state'
                    );
                }

                $sifDb->commit();

                return [
                    'ok' => true,
                    'request_id' => $requestId,
                    'completed' => false,
                    'ready_for_legacy' => true,
                    'phase' => 'DESTINATION_RESERVED',
                    'destination_id_insc' => $destinationIdInsc,
                    'destination_idpag' => $destinationIdpag,
                    'idempotency_reused' => false,
                ];
            }

            if ($sourceStatus !== 'C') {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_SOURCE_STATUS_' . ($sourceStatus !== '' ? $sourceStatus : 'EMPTY'),
                    $bound
                );
            }

            $markerHash = substr($marker, strlen('SIF-USOC-CC:'));
            if (
                trim((string) ($destination['academic_complete_hash'] ?? ''))
                !== $markerHash
            ) {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_ACADEMIC_COMPLETION_NOT_CONFIRMED',
                    $bound
                );
            }

            if (
                $this->money($source['pagament'] ?? null) !== '0.00'
                || trim((string) ($source['data_baixa'] ?? '')) === ''
            ) {
                $this->review(
                    $sifDb,
                    $requestId,
                    'LEGACY_SOURCE_NOT_CLOSED_CLEANLY',
                    $bound
                );
            }

            $confirmed = $bound;
            $confirmed['phase'] = 'LEGACY_COMPLETED';
            $confirmed['source_closed'] = true;
            $confirmed['legacy_handoff_completed'] = true;
            $confirmed['legacy_source_status'] = 'C';
            $confirmed['legacy_source_closed_at'] = (string) $source['data_baixa'];
            $confirmed['effects_applied'] = false;
            if ($typedDocuments && $phase !== 'LEGACY_COMPLETED') {
                // Freeze only a new handoff. Historical completed checkpoints
                // lacking this field retain their previous replay contract.
                $confirmed['academic_document'] = $academicDocument;
            }

            if ($phase === 'LEGACY_COMPLETED') {
                if ($confirmed != $bound) {
                    throw SifException::conflict(
                        'Stored USOC legacy handoff checkpoint differs from verified legacy state'
                    );
                }

                $sifDb->commit();

                return [
                    'ok' => true,
                    'request_id' => $requestId,
                    'completed' => true,
                    'ready_for_legacy' => false,
                    'phase' => 'LEGACY_COMPLETED',
                    'destination_id_insc' => $destinationIdInsc,
                    'destination_idpag' => $destinationIdpag,
                    'idempotency_reused' => true,
                ];
            }

            $stored = $this->executions->advanceRequestedResult(
                $sifDb,
                $requestId,
                'DESTINATION_RESERVED',
                $confirmed
            );

            $sifDb->commit();

            return [
                'ok' => true,
                'request_id' => $requestId,
                'uuid_execution' => (string) $stored['UUID_EXECUTION'],
                'completed' => true,
                'ready_for_legacy' => false,
                'phase' => 'LEGACY_COMPLETED',
                'destination_id_insc' => $destinationIdInsc,
                'destination_idpag' => $destinationIdpag,
                'idempotency_reused' => false,
            ];
        } catch (\Throwable $exception) {
            if ($sifDb->inTransaction()) {
                $sifDb->rollBack();
            }
            throw $exception;
        }
    }

    /** Read only the two optional UC087 columns; an incomplete upgrade is unsafe. */
    private function typedDocumentSchema(\PDO $db): bool
    {
        $stmt = $db->prepare(
            "SELECT COLUMN_NAME, DATA_TYPE, CHARACTER_MAXIMUM_LENGTH, IS_NULLABLE, EXTRA
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='inscripcions'
               AND COLUMN_NAME IN ('TIPUS_DOCUMENT','PAIS_EMISSOR_DOCUMENT')"
        );
        if ($stmt === false) {
            throw SifException::unavailable('Academic document schema is unavailable');
        }
        try {
            if ($stmt->execute() !== true) {
                throw SifException::unavailable('Academic document schema read failed');
            }
            $this->documentReadSucceeded($stmt);
            $columns = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->documentReadSucceeded($stmt);
        } finally {
            $closed = $stmt->closeCursor();
        }
        if ($closed !== true) {
            throw SifException::unavailable('Academic document schema read did not close');
        }
        return $this->documentSchemaFromColumns($columns);
    }

    private function documentReadSucceeded(\PDOStatement $stmt): void
    {
        $info = $stmt->errorInfo();
        if ($stmt->errorCode() !== '00000'
            || !is_array($info) || ($info[0] ?? null) !== '00000'
            || !in_array($info[1] ?? null, [null, 0, '0'], true)
            || !in_array($info[2] ?? null, [null, ''], true)) {
            throw SifException::unavailable('Academic document schema read is incomplete');
        }
    }

    private function documentSchemaFromColumns(array $columns): bool
    {
        if ($columns === []) return false; // Pre-UC087 schema, unchanged legacy copy.
        if (count($columns) !== 2) {
            throw SifException::unavailable('Academic document schema is only partially available');
        }
        $seen = [];
        foreach ($columns as $column) {
            $name = strtoupper((string) ($column['COLUMN_NAME'] ?? ''));
            $kind = strtolower((string) ($column['DATA_TYPE'] ?? ''));
            $length = $column['CHARACTER_MAXIMUM_LENGTH'] ?? null;
            $validType = $name === 'TIPUS_DOCUMENT' ? $kind === 'varchar'
                : ($name === 'PAIS_EMISSOR_DOCUMENT' && in_array($kind, ['char', 'varchar'], true));
            $minimum = $name === 'TIPUS_DOCUMENT' ? 24 : 2;
            if (!$validType || isset($seen[$name])
                || (!is_int($length) && !is_string($length)) || !ctype_digit((string) $length)
                || (int) $length < $minimum || ($column['IS_NULLABLE'] ?? null) !== 'YES'
                || ($column['EXTRA'] ?? null) !== '') {
                throw SifException::unavailable('Academic document columns require schema review');
            }
            $seen[$name] = true;
        }
        return true;
    }

    /** Preserve the declared values exactly; never classify a legacy number. */
    private function documentClassification(array $row, bool $typedDocuments): array
    {
        $row = array_change_key_case($row, CASE_UPPER);
        $hasType = array_key_exists('TIPUS_DOCUMENT', $row);
        $hasCountry = array_key_exists('PAIS_EMISSOR_DOCUMENT', $row);
        if (!$typedDocuments) {
            if ($hasType || $hasCountry) {
                throw SifException::conflict('Academic document schema changed during the operation');
            }
            return ['type' => null, 'country' => null];
        }
        if (!$hasType || !$hasCountry) {
            throw SifException::conflict('Academic document classification is incomplete');
        }
        $type = $row['TIPUS_DOCUMENT'];
        $country = $row['PAIS_EMISSOR_DOCUMENT'];
        if ($type === null && $country === null) return ['type' => null, 'country' => null];
        if (!is_string($type) || !in_array($type, ['DNI', 'NIE', 'PASSAPORT', 'DOC_ID_ESTRANGER', 'ALTRE_ACREDITATIU'], true)
            || !is_string($country) || preg_match('/^[A-Z]{2}$/D', $country) !== 1
            || (in_array($type, ['DNI', 'NIE'], true) && $country !== 'ES')) {
            throw SifException::conflict('Academic document classification is incomplete');
        }
        return ['type' => $type, 'country' => $country];
    }

    /** Native JSON storage may reorder object keys; values remain exact. */
    private function documentSnapshotMatches(mixed $stored, array $current): bool
    {
        return is_array($stored) && count($stored) === 2
            && array_key_exists('type', $stored) && array_key_exists('country', $stored)
            && $stored['type'] === $current['type']
            && $stored['country'] === $current['country'];
    }

    private function source(\PDO $db, int $idInsc, bool $typedDocuments): array
    {
        $documentColumns = $typedDocuments ? ', TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT' : '';
        $stmt = $db->prepare(
            "SELECT ID, IDPAG, DNI{$documentColumns}, USOC_PAYMENT_MODEL, TIPUS_DESC, VALID_DESC, `INSC CURS`,
                    PAGAMENT, DATA_BAIXA
             FROM inscripcions
             WHERE ID = ?
             LIMIT 2"
        );
        $stmt->execute([$idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) !== 1) {
            throw SifException::conflict(
                'A single legacy USOC source enrollment is required'
            );
        }

        return $this->normalizeKeys($rows[0]);
    }

    private function destination(\PDO $db, int $idInsc, bool $typedDocuments): array
    {
        $documentColumns = $typedDocuments ? ', TIPUS_DOCUMENT, PAIS_EMISSOR_DOCUMENT' : '';
        $stmt = $db->prepare(
            "SELECT ID, IDPAG, DNI{$documentColumns}, USOC_PAYMENT_MODEL, `ANY`, MES, CURS, A_PAGAR, PAGAMENT,
                    TIPUS_DESC, VALID_DESC, `INSC CURS`, OBSERVACIONS
             FROM inscripcions
             WHERE ID = ?
             LIMIT 2"
        );
        $stmt->execute([$idInsc]);
        $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        if (count($rows) !== 1) {
            throw SifException::conflict(
                'A single legacy USOC destination enrollment is required'
            );
        }

        return $this->normalizeKeys($rows[0]);
    }

    private function assertSourceIdentity(
        array $source,
        int $idInsc,
        int $idpag
    ): void {
        if (
            (int) ($source['id'] ?? 0) !== $idInsc
            || (int) ($source['idpag'] ?? 0) !== $idpag
            || (int) ($source['tipus_desc'] ?? 0) !== 4
            || (int) ($source['valid_desc'] ?? 0) !== 1
        ) {
            throw SifException::conflict(
                'Legacy USOC source no longer matches prepared course change'
            );
        }
    }

    private function assertDestination(
        array $destination,
        int $idInsc,
        int $idpag,
        string $marker,
        array $target,
        string $expectedTotal
    ): void {
        $checks = [
            'ID_INSC' => (int) ($destination['id'] ?? 0) === $idInsc,
            'IDPAG' => (int) ($destination['idpag'] ?? 0) === $idpag,
            'YEAR' => (string) ($destination['year'] ?? '')
                === (string) ($target['year'] ?? ''),
            'MONTH' => (string) ($destination['month'] ?? '')
                === (string) ($target['month'] ?? ''),
            'COURSE' => (string) ($destination['course'] ?? '')
                === (string) ($target['course'] ?? ''),
            'A_PAGAR' => $this->money($destination['a_pagar'] ?? null)
                === $expectedTotal,
            'PAGAMENT' => $this->money($destination['pagament'] ?? null)
                === '0.00',
            'TIPUS_DESC' => (int) ($destination['tipus_desc'] ?? 0) === 4,
            'VALID_DESC' => (int) ($destination['valid_desc'] ?? 0) === 1,
            'INSC_CURS' => (string) ($destination['status'] ?? '') === '0',
            'RESERVATION_MARKER' => (string) ($destination['marker'] ?? '')
                === $marker,
        ];

        foreach ($checks as $field => $matches) {
            if (!$matches) {
                throw SifException::conflict(
                    'Legacy USOC destination no longer matches bound reservation: '
                    . $field
                );
            }
        }
    }

    private function review(
        \PDO $db,
        string $requestId,
        string $reason,
        array $bound
    ): never {
        $result = $bound;
        $result['phase'] = 'LEGACY_REVIEW_REQUIRED';
        $result['source_closed'] = false;
        $result['legacy_handoff_completed'] = false;
        $this->executions->markReviewRequired(
            $db,
            $requestId,
            $reason,
            $result
        );

        // REVIEW_REQUIRED is itself durable evidence. Commit it before
        // surfacing the conflict so the outer error path cannot roll it back.
        if ($db->inTransaction()) {
            $db->commit();
        }

        throw SifException::conflict(
            'USOC legacy course change requires review: ' . $reason
        );
    }

    private function normalizeKeys(array $row): array
    {
        $normalized = [];
        foreach ($row as $key => $value) {
            $normalized[strtolower((string) $key)] = $value;
        }

        if (array_key_exists('insc curs', $normalized)) {
            $normalized['status'] = $normalized['insc curs'];
        }
        if (array_key_exists('any', $normalized)) {
            $normalized['year'] = $normalized['any'];
        }
        if (array_key_exists('mes', $normalized)) {
            $normalized['month'] = $normalized['mes'];
        }
        if (array_key_exists('curs', $normalized)) {
            $normalized['course'] = $normalized['curs'];
        }
        if (array_key_exists('observacions', $normalized)) {
            $obs = (string) $normalized['observacions'];
            $normalized['marker'] = preg_match(
                '/SIF-USOC-CC:[a-f0-9]{32}/D',
                $obs,
                $match
            ) === 1 ? $match[0] : '';
            $normalized['academic_complete_hash'] = preg_match(
                '/SIF_USOC_CC_ACADEMIC_COMPLETE:([a-f0-9]{32})/D',
                $obs,
                $academicMatch
            ) === 1 ? $academicMatch[1] : '';
        }

        return $normalized;
    }

    private function money(mixed $value): string
    {
        $text = str_replace(',', '.', trim((string) $value));
        if (preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $text) !== 1) {
            throw SifException::conflict(
                'Invalid stored USOC course change monetary value'
            );
        }

        [$whole, $decimals] = array_pad(explode('.', $text, 2), 2, '');
        $cents = ((int) $whole * 100)
            + (int) substr(str_pad($decimals, 2, '0'), 0, 2);

        return intdiv($cents, 100)
            . '.'
            . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function decode(string $json, string $label): array
    {
        $decoded = json_decode($json, true);
        if (!is_array($decoded)) {
            throw SifException::conflict('Invalid ' . $label);
        }

        return $decoded;
    }
}
