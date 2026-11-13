<?php

declare(strict_types=1);

/**
 * Offline SQL/read-only and pure fiscal warning gate test. The existing
 * terminalProof crypto verifier is replaced by a deterministic fixture in
 * this process ONLY. Production always uses the real terminalProof.
 */
namespace Prisma\Sif\Service {
    final class FiscalSubsanationAeatState
    {
        public static array $terminal = [];
        public function terminalProof(\PDO $db, array $record, array $queue,
            bool $forUpdate = false, bool $allowRejectedCancellation = false): array
        {
            if ($forUpdate || $allowRejectedCancellation) {
                throw new \LogicException('Mail verification must remain read-only ALTA');
            }
            return self::$terminal;
        }
    }
}

namespace {
    require dirname(__DIR__) . '/src/autoload.php';

    use Prisma\Sif\Service\AeatTimeWarningMailEligibility;
    use Prisma\Sif\Service\FiscalSubsanationAeatState;

    final class Uc0582004Statement extends \PDOStatement
    {
        private array $params = [];
        public function __construct(private Uc0582004Db $db, private string $sql) {}
        public function execute(?array $params = null): bool
        {
            $this->params = $params ?? [];
            return true;
        }
        public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
        {
            $v = $this->db->values;
            if (str_contains($this->sql, 'FROM fiscal_queue')) {
                if ($this->params !== [$v['uuid']]) throw new \LogicException('Queue UUID not bound');
                return [[
                    'ID' => '7', 'UUID_FACTURA' => $v['uuid'],
                    'STATUS' => $v['queue_status'],
                    'AEAT_ERROR_CODE' => $v['queue_error'],
                    'LOCKED_AT' => null, 'CLAIM_TOKEN' => null,
                    'PAYLOAD_JSON' => json_encode([
                        'uuid_factura' => $v['uuid'],
                        'fiscal_order' => 12,
                        'record_type' => 'ALTA',
                        'aeat' => ['type' => 'RegistroAlta'],
                    ], JSON_THROW_ON_ERROR),
                ]];
            }
            if (str_contains($this->sql, 'FROM factura_registres')) {
                if ($this->params !== [$v['uuid'], 12]) {
                    throw new \LogicException('Record identity wrong');
                }
                return [[
                    'TIPUS_REGISTRE' => 'ALTA',
                    'ESTAT_AEAT' => $v['record_status'],
                ]];
            }
            if (str_contains($this->sql, 'FROM aeat_submission_attempt')
                && str_contains($this->sql, 'RESPONSE_JSON')) {
                if ($this->params !== [$v['attempt_uuid'], '7']) {
                    throw new \LogicException('Attempt binding wrong');
                }
                return [[
                    'STATUS' => $v['attempt_status'],
                    'ERROR_CODE' => $v['attempt_error'],
                    'RESPONSE_CODE' => 'AceptadoConErrores',
                    'RESPONSE_CSV' => $v['csv'],
                    'RESPONSE_JSON' => json_encode([
                        'estado_registro' => 'AceptadoConErrores',
                        'error_code' => $v['response_error'],
                        'csv' => $v['csv'],
                        'duplicate' => $v['duplicate'],
                    ], JSON_THROW_ON_ERROR),
                ]];
            }
            throw new \LogicException('Unexpected query in 2004 mail fake PDO');
        }
        public function fetchColumn(int $column = 0): mixed
        {
            if (!str_contains($this->sql, 'UUID_ATTEMPT <> ?')) {
                throw new \LogicException('Unexpected prior-attempt query');
            }
            if ($this->params !== ['7', $this->db->values['attempt_uuid']]) {
                throw new \LogicException('Prior attempt binding wrong');
            }
            return $this->db->values['ambiguous_prior'] ? 22 : false;
        }
    }

    final class Uc0582004Db extends \PDO
    {
        public array $queried = [];
        public function __construct(public array $values) {}
        public function inTransaction(): bool { return false; }
        public function prepare(string $query, array $options = []): \PDOStatement|false
        {
            if (!str_starts_with(trim($query), 'SELECT ')) {
                throw new \LogicException('Mail evidence inspection must be READ_ONLY');
            }
            $this->queried[] = $query;
            return new Uc0582004Statement($this, $query);
        }
    }
    $uuid = '00000000-0000-4000-8000-000000000007';
    $base = [
        'uuid' => $uuid, 'queue_status' => 'SENT',
        'queue_error' => '2004', 'record_status' => 'ACCEPTED_WITH_ERRORS',
        'attempt_status' => 'ACCEPTED_WITH_ERRORS',
        'attempt_uuid' => '00000000-0000-4000-8000-00000000000a',
        'attempt_error' => '2004', 'response_error' => '2004',
        'csv' => 'A-VERIFIED-TEST', 'duplicate' => false,
        'ambiguous_prior' => false,
    ];
    $proof = [
        'record_type' => 'ALTA', 'status' => 'ACCEPTED_WITH_ERRORS',
        'queue_status' => 'SENT', 'duplicate' => false,
        'queue_id' => 7, 'attempt_uuid' => $base['attempt_uuid'],
    ];
    $cases = [
        'valid 2004-only acknowledged ALTA' => [[], [], true],
        'other AEAT warning 2000' => [['queue_error' => '2000'], [], false],
        'unconfirmed AEAT response' => [['queue_status' => 'PENDING'], [], false],
        'rejected original' => [['record_status' => 'REJECTED'], [], false],
        'mismatched attempt error' => [['attempt_error' => '2001'], [], false],
        'mismatched response error' => [['response_error' => '2001'], [], false],
        'missing AEAT CSV' => [['csv' => ''], [], false],
        'duplicate remote result' => [['duplicate' => true], [], false],
        'uncertain earlier attempt' => [['ambiguous_prior' => true], [], false],
        'invalid terminal proof' => [[], ['status' => 'REJECTED'], false],
        'wrong proof queue identity' => [[], ['queue_id' => 8], false],
        'terminal duplication' => [[], ['duplicate' => true], false],
    ];
    $count = 0;
    foreach ($cases as $name => [$change, $terminalChange, $expected]) {
        $db = new Uc0582004Db(array_replace($base, $change));
        FiscalSubsanationAeatState::$terminal = array_replace($proof, $terminalChange);
        $actual = (new AeatTimeWarningMailEligibility())->allows($db, $uuid);
        if ($actual !== $expected) {
            throw new \RuntimeException('2004 mail eligibility fixture failed: ' . $name);
        }
        if ($db->queried === []) {
            throw new \RuntimeException('Fixture did not inspect persisted evidence');
        }
        echo '[PASS] ' . $name . PHP_EOL;
        $count++;
    }

    $attachment = (string) file_get_contents(
        dirname(__DIR__) . '/src/Service/CoursePaymentFiscalMailAttachment.php'
    );
    $source = (string) file_get_contents(
        dirname(__DIR__) . '/src/Service/AeatTimeWarningMailEligibility.php'
    );
    token_get_all($attachment, TOKEN_PARSE);
    token_get_all($source, TOKEN_PARSE);
    if (!str_contains($attachment, "SIF_UC058_AEAT_2004_COURSE_MAIL_ENABLED")
        || !str_contains($attachment, "'ACCEPTED_WITH_ERRORS'")
        || !str_contains($attachment, "AeatTimeWarningMailEligibility")
        || !str_contains($attachment, "Uc049FiscalAttachmentRecipientGuard")
        || !str_contains($attachment, "PrivateDocumentStore")
        || !str_contains($source, "FiscalSubsanationAeatState")
        || !str_contains($source, "terminalProof(")) {
        throw new \RuntimeException('Course 2004 mail authorization gate is incomplete');
    }
    echo '[PASS] independent opt-in, fiscal PDF and recipient guards preserved' . PHP_EOL;
    $count++;
    echo "AEAT 2004 course-mail: {$count} PASS / 0 FAIL (NO DB, SMTP, SOAP)\n";
}
