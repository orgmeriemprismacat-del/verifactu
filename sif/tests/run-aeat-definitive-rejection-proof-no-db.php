<?php
declare(strict_types=1);

// Synthetic proof boundary. Real canonical terminalProof is covered by UC031;
// here it is replaced ONLY inside this isolated PHP process to verify the
// additional error/incident/alert bindings. No MySQL, SOAP or filesystem writes.
namespace Prisma\Sif\Service {
    final class FiscalSubsanationAeatState {
        public static array $result = [];
        public static bool $allowCancellation = false;
        public function terminalProof(\PDO $db, array $record, array $queue,
            bool $forUpdate = false, bool $allowRejectedCancellation = false): array {
            self::$allowCancellation = $allowRejectedCancellation;
            if ($forUpdate) throw new \LogicException('Proof must be read-only');
            return self::$result;
        }
    }
}
namespace {
    require dirname(__DIR__) . '/src/autoload.php';

    use Prisma\Sif\Service\AeatDefinitiveRejectionContinuationProof;
    use Prisma\Sif\Service\FiscalSubsanationAeatState;

    final class AeatDefinitiveStatement extends \PDOStatement {
        private array $params = [];
        public function __construct(private AeatDefinitivePdo $db, private string $query) {}
        public function execute(?array $params = null): bool {
            $this->params = $params ?? [];
            return true;
        }
        public function fetchColumn(int $column = 0): mixed {
            if (!str_contains($this->query, 'UUID_ATTEMPT <> ?')) {
                throw new \LogicException('Unexpected scalar query in proof fixture');
            }
            $v = $this->db->values;
            if ($this->params !== [4, $v['attempt_uuid']]) {
                throw new \LogicException('Prior-attempt binding incorrect');
            }
            return $v['ambiguous_previous'] ? '9' : false;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array {
            $q = $this->query;
            $v = $this->db->values;
            if (str_contains($q, 'FROM factura_registres')) {
                if ($this->params !== [$v['uuid'], 7]) throw new \LogicException('Record binding incorrect');
                return [[
                    'ESTAT_AEAT' => 'REJECTED',
                    'TIPUS_REGISTRE' => $v['record_type'],
                    'AEAT_RESPONSE_JSON' => json_encode([
                        'error_code' => $v['error_code'], 'estado_registro' => 'Incorrecto',
                        'duplicate' => $v['duplicate'],
                    ], JSON_THROW_ON_ERROR),
                ]];
            }
            if (str_contains($q, 'FROM aeat_submission_attempt')) {
                if ($this->params !== [$v['attempt_uuid'], 4]) throw new \LogicException('Attempt binding incorrect');
                return [['ERROR_CODE' => $v['attempt_error_code']]];
            }
            if (str_contains($q, 'FROM errors_verifactu')) {
                if ($this->params !== ['4', $v['uuid'], 'AEAT_REJECTED|QUEUE:4']) {
                    throw new \LogicException('Incident binding incorrect');
                }
                return $v['incident_exists'] ? [['ID' => 42]] : [];
            }
            if (str_contains($q, 'FROM sif_incident_action')) {
                if ($this->params !== [42]) throw new \LogicException('Journal binding incorrect');
                return $v['journal_exists'] ? [['ID' => 1]] : [];
            }
            if (str_contains($q, 'FROM operational_event')) {
                if ($this->params !== ['4']) throw new \LogicException('Alert binding incorrect');
                return $v['alert_exists'] ? [[
                    'AFTER_SNAPSHOT_JSON' => json_encode([
                        'incident_id' => $v['alert_incident_id'],
                        'type' => 'AEAT_REJECTED',
                    ], JSON_THROW_ON_ERROR),
                ]] : [];
            }
            throw new \LogicException('Unexpected SQL in definitive rejection fixture');
        }
    }
    final class AeatDefinitivePdo extends \PDO {
        public function __construct(public array $values) {}
        public function prepare(string $query, array $options = []): \PDOStatement|false {
            if (!preg_match('/^\\s*SELECT\\b/i', $query)) {
                throw new \LogicException('Proof must not write fiscal state');
            }
            return new AeatDefinitiveStatement($this, $query);
        }
    }

    putenv('SIF_AEAT_MODE=test');
    $uuid = '00000000-0000-4000-8000-000000000004';
    $base = [
        'uuid' => $uuid, 'record_type' => 'ALTA', 'error_code' => '1239',
        'attempt_error_code' => '1239', 'duplicate' => false,
        'attempt_uuid' => '00000000-0000-4000-8000-00000000000a',
        'incident_exists' => true, 'journal_exists' => true, 'alert_exists' => true,
        'alert_incident_id' => 42, 'ambiguous_previous' => false,
    ];
    $queue = [
        'ID' => '4', 'UUID_FACTURA' => $uuid, 'STATUS' => 'DEAD_LETTER',
        'ATTEMPTS' => 1, 'LOCKED_AT' => null, 'CLAIM_TOKEN' => null,
        'AEAT_ERROR_CODE' => '1239',
        'PAYLOAD_JSON' => json_encode([
            'fiscal_order' => 7, 'uuid_factura' => $uuid, 'aeat' => ['type' => 'RegistroAlta'],
        ], JSON_THROW_ON_ERROR),
    ];
    $proof = [
        'status' => 'REJECTED', 'queue_status' => 'DEAD_LETTER',
        'queue_id' => 4, 'environment' => 'preproduction', 'duplicate' => false,
        'attempt_uuid' => $base['attempt_uuid'],
    ];
    $cases = [
        'correct definitive rejection' => [[], [], [], true],
        'definitive rejected cancellation' => [['record_type' => 'ANULACIO'], [], [], true],
        'nonterminal queue review' => [[], ['STATUS' => 'REVIEW'], [], false],
        'claimed queue lock' => [[], ['CLAIM_TOKEN' => 'already-claimed'], [], false],
        'AEAT duplicate' => [['duplicate' => true], [], ['duplicate' => true], false],
        'remote status uncertain' => [[], [], ['status' => 'UNCERTAIN'], false],
        'wrong submission environment' => [[], [], ['environment' => 'production'], false],
        'different queue ID proof' => [[], [], ['queue_id' => 11], false],
        'mismatched attempt error' => [['attempt_error_code' => '9999'], [], [], false],
        'previous uncertain delivery cannot be skipped' => [['ambiguous_previous' => true], [], [], false],
        'missing fiscal incident' => [['incident_exists' => false], [], [], false],
        'missing incident opening journal' => [['journal_exists' => false], [], [], false],
        'missing operational alert' => [['alert_exists' => false], [], [], false],
        'alert belongs to other incident' => [['alert_incident_id' => 9], [], [], false],
    ];
    $passed = 0;
    foreach ($cases as $name => [$dataChanges, $queueChanges, $proofChanges, $expected]) {
        $fixture = array_replace($base, $dataChanges);
        FiscalSubsanationAeatState::$result = array_replace($proof, $proofChanges);
        FiscalSubsanationAeatState::$allowCancellation = false;
        $row = array_replace($queue, $queueChanges);
        $db = new AeatDefinitivePdo($fixture);
        $allowed = false;
        try {
            (new AeatDefinitiveRejectionContinuationProof())->assertContinuable($db, $row);
            $allowed = true;
        } catch (\Prisma\Sif\Exception\SifException) {}
        if ($allowed !== $expected
            || ($expected && !FiscalSubsanationAeatState::$allowCancellation)) {
            throw new \RuntimeException('AEAT definitive proof fixture failed: ' . $name);
        }
        $passed++;
    }
    echo "AEAT definitive rejection proof: {$passed} PASS; no DB or SOAP\n";
}
