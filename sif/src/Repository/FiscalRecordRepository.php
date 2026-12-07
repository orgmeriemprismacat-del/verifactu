<?php

namespace Prisma\Sif\Repository;

use Prisma\Sif\Domain\HashCalculator;

final class FiscalRecordRepository
{
    public function __construct(private HashCalculator $hashCalculator)
    {
    }

    public function findQueuedResult(
        \PDO $db,
        string $idempotencyKey,
        bool $forUpdate = false,
        ?string $requestHash = null,
        ?string $approvedEventUuid = null
    ): ?array {
        $sql = 'SELECT * FROM fiscal_queue WHERE IDEMPOTENCY_KEY = ?';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute(['AEAT|' . $idempotencyKey]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }

        $payload = json_decode((string) $row['PAYLOAD_JSON'], true);
        if (!is_array($payload)) {
            throw new \RuntimeException('Could not decode queued fiscal payload.');
        }
        if ($requestHash !== null && (!isset($payload['request_hash'])
            || !hash_equals($payload['request_hash'], $requestHash))) {
            throw \Prisma\Sif\Exception\SifException::conflict('Fiscal reference reused with different input');
        }
        if ($approvedEventUuid !== null) {
            $recordedApproval = strtolower(trim((string) (
                $payload['uc074_classification_event_uuid'] ?? ''
            )));
            if ($recordedApproval === ''
                || !hash_equals(strtolower(trim($approvedEventUuid)), $recordedApproval)
            ) {
                throw \Prisma\Sif\Exception\SifException::conflict(
                    'Queued fiscal record has no matching immutable UC-074 approval'
                );
            }
            // An exact business request/approval UUID alone does not prove that
            // the mutable queue copy still describes the immutable result.
            // Reuse the worker's existing payload/chain validator before
            // returning an approved replay as a successful fiscal operation.
            (new FiscalQueueRepository())->assertImmutablePayload(
                $db,
                $row,
                new \Prisma\Sif\Service\PayloadIdempotencyValidator()
            );
            $terminal = $payload['subsanation_state']['latest_terminal'] ?? null;
            if (($payload['record_type'] ?? null) === 'SUBSANACIO'
                && ($payload['subsanation_state']['protocol_version'] ?? null)
                    === \Prisma\Sif\Service\FiscalSubsanationAeatState::PROTOCOL_VERSION
                && is_array($terminal) && ($terminal['status'] ?? null) === 'REJECTED'
                && ($terminal['queue_status'] ?? null) === 'DEAD_LETTER') {
                // A replay never manufactures a missing certificate. An exact
                // new command is successful only with its atomic recovery proof.
                $predecessor = $db->prepare('SELECT * FROM fiscal_queue WHERE ID = ?');
                $predecessor->execute([$terminal['queue_id'] ?? null]);
                $held = $predecessor->fetch(\PDO::FETCH_ASSOC);
                if (!is_array($held)) {
                    throw \Prisma\Sif\Exception\SifException::conflict('Correction terminal predecessor is unavailable');
                }
                (new FiscalQueueTerminalResolutionRepository())->assertForQueue($db, $held);
            }
        }

        $record = $db->prepare(
            'SELECT HASH_FACT FROM factura_registres WHERE UUID_FACTURA = ? AND FISCAL_ORDER = ?'
        );
        $record->execute([$row['UUID_FACTURA'], $payload['fiscal_order'] ?? 0]);
        $hash = $record->fetchColumn();
        if ($hash === false) {
            throw new \RuntimeException('Queued fiscal record has no immutable registration record.');
        }

        return $this->result($payload, (string) $hash, $idempotencyKey, true);
    }

    public function latestForInvoice(\PDO $db, string $uuidFactura, bool $forUpdate = false): ?array
    {
        $sql = 'SELECT * FROM factura_registres WHERE UUID_FACTURA = ? ORDER BY FISCAL_ORDER DESC LIMIT 1';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidFactura]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    public function queueStateForRecord(
        \PDO $db,
        string $uuidFactura,
        int $fiscalOrder,
        bool $forUpdate = false
    ): ?array {
        $sql = 'SELECT ID, STATUS, ATTEMPTS, PAYLOAD_JSON
                FROM fiscal_queue
                WHERE UUID_FACTURA = ?
                ORDER BY ID DESC';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $stmt = $db->prepare($sql);
        $stmt->execute([$uuidFactura]);
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $payload = json_decode((string) $row['PAYLOAD_JSON'], true);
            if (!is_array($payload) || (int) ($payload['fiscal_order'] ?? 0) !== $fiscalOrder) {
                continue;
            }

            return [
                'id' => (int) $row['ID'],
                'status' => strtoupper((string) $row['STATUS']),
                'attempts' => (int) $row['ATTEMPTS'],
            ];
        }

        return null;
    }

    public function create(
        \PDO $db,
        array $invoice,
        string $recordType,
        string $idempotencyKey,
        array $payload,
        bool $markCancelled
    ): array {
        $chain = $this->lockChainState($db);
        $fiscalOrder = (int) $chain['LAST_FISCAL_ORDER'] + 1;
        $previousHash = $chain['LAST_HASH'] ?? null;
        $payload = $this->preparePayload($db, $recordType, $payload, $chain);
        $hash = $this->hashCalculator->calculate($payload, $previousHash);
        $json = $this->encode($payload);

        $db->prepare(
            'INSERT INTO factura_registres (
                UUID_FACTURA, FISCAL_ORDER, TIPUS_REGISTRE, HASH_FACT, HASH_FACT_ANT, PAYLOAD_JSON
            ) VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$invoice['UUID_FACTURA'], $fiscalOrder, $recordType, $hash, $previousHash, $json]);

        if ($recordType === 'SUBSANACIO') {
            $recordId = (int) $db->lastInsertId();
            if ($recordId < 1) {
                throw new \RuntimeException('Subsanation registration ID unavailable.');
            }
            $previous = $db->prepare('SELECT ID FROM factura_registres WHERE FISCAL_ORDER = ? LIMIT 1');
            $previous->execute([(int) $chain['LAST_FISCAL_ORDER']]);
            $previousId = $previous->fetchColumn();
            if ($previousId === false) {
                throw new \RuntimeException('Previous global fiscal record unavailable for subsanation control.');
            }
            $kind = $payload['subsanation_kind'];
            $correlation = (string) ($payload['reference'] ?? $idempotencyKey);
            if (preg_match('//u', $correlation) !== 1) {
                throw \Prisma\Sif\Exception\SifException::validation('Invalid subsanation correlation encoding');
            }
            if (function_exists('mb_substr')) {
                $correlation = mb_substr($correlation, 0, 120, 'UTF-8');
            } else {
                preg_match_all('/./us', $correlation, $characters);
                $correlation = implode('', array_slice($characters[0], 0, 120));
            }
            $db->prepare(
                'INSERT INTO factura_registre_control (
                    FACTURA_REGISTRE_ID, PREVIOUS_REGISTRE_ID, RECORD_ACTION,
                    CORRECTION_KIND, REJECTION_PREVIOUS, WITHOUT_PREVIOUS_RECORD,
                    XML_HASH, GENERATOR_VERSION, CORRELATION_ID
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$recordId, (int) $previousId, 'SUBSANACIO', $kind,
                ($payload['previous_record']['estat_aeat'] ?? null) === 'REJECTED' ? 1 : 0,
                isset($payload['aeat'])
                    ? (($payload['aeat']['record']['RechazoPrevio'] ?? null) === 'X' ? 1 : 0)
                    : ($kind === 'SIN_REGISTRO_PREVIO' ? 1 : 0),
                isset($payload['aeat']) ? hash('sha256', (new \Prisma\Sif\Aeat\XmlCodec())->request($payload['aeat'])) : null,
                ($payload['subsanation_state']['protocol_version'] ?? null)
                    === \Prisma\Sif\Service\FiscalSubsanationAeatState::PROTOCOL_VERSION
                    ? 'uc031-aeat-state-v2' : 'uc076-frozen-invoice-v1', $correlation]);
        }

        $db->prepare('UPDATE fiscal_chain_state SET LAST_FISCAL_ORDER = ?, LAST_HASH = ? WHERE ID = 1')
            ->execute([$fiscalOrder, $hash]);

        $db->prepare('INSERT INTO fiscal_queue (UUID_FACTURA, IDEMPOTENCY_KEY, PAYLOAD_JSON) VALUES (?, ?, ?)')
            ->execute([$invoice['UUID_FACTURA'], 'AEAT|' . $idempotencyKey, $json]);

        if ($markCancelled) {
            $db->prepare('UPDATE factura SET ESTAT_FACTURA = ? WHERE UUID_FACTURA = ?')
                ->execute(['CANCELLED', $invoice['UUID_FACTURA']]);
        }

        return $this->result($payload, $hash, $idempotencyKey, false);
    }

    /** Read-only and advisory: order/time are regenerated under lock at confirmation. */
    public function previewPayload(\PDO $db, string $recordType, array $payload): array
    {
        $chain = $db->query('SELECT * FROM fiscal_chain_state WHERE ID = 1')->fetch(\PDO::FETCH_ASSOC);
        if (!$chain) {
            throw new \RuntimeException('Missing fiscal chain state.');
        }
        return $this->preparePayload($db, $recordType, $payload, $chain);
    }

    private function preparePayload(\PDO $db, string $recordType, array $payload, array $chain): array
    {
        $payload['fiscal_order'] = (int) $chain['LAST_FISCAL_ORDER'] + 1;
        $requested = isset($payload['aeat_original']);
        $previous = (new \Prisma\Sif\Aeat\RegistrationSnapshot())->previous($db, $chain, $requested);
        if ($requested) {
            $factory = new \Prisma\Sif\Aeat\RecordFactory();
            $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Madrid'));
            $payload['aeat'] = $recordType === 'ANULACIO'
                ? $factory->cancel($payload['aeat_original'], $previous, $payload['cancellation_mode'], $now)
                : $factory->correct($payload['aeat_original'], $payload['corrected_fields'], $previous,
                    $payload['subsanation_kind'], $now);
        }
        return $payload;
    }

    private function lockChainState(\PDO $db): array
    {
        $row = $db->query('SELECT * FROM fiscal_chain_state WHERE ID = 1 FOR UPDATE')->fetch(\PDO::FETCH_ASSOC);
        if ($row !== false) {
            return $row;
        }

        $db->exec('INSERT INTO fiscal_chain_state (ID, LAST_FISCAL_ORDER, LAST_HASH) VALUES (1, 0, NULL)');

        return ['LAST_FISCAL_ORDER' => 0, 'LAST_HASH' => null];
    }

    private function result(array $payload, string $hash, string $idempotencyKey, bool $reused): array
    {
        return [
            'ok' => true,
            'idempotency_reused' => $reused,
            'uuid_factura' => $payload['uuid_factura'],
            'num_visible' => $payload['num_visible'],
            'record_type' => $payload['record_type'],
            'fiscal_order' => (int) $payload['fiscal_order'],
            'hash' => $hash,
            'queue_idempotency_key' => 'AEAT|' . $idempotencyKey,
        ];
    }

    private function encode(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Could not encode fiscal payload.');
        }

        return $json;
    }
}
