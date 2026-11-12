<?php
declare(strict_types=1);
use Prisma\Sif\Service\UsocSecretaryNotificationPlan;

final class Uc019DeliveryFixture extends PDO
{
    public array $row;
    public array $notice;
    public array $offer = [];
    public array $journal;
    public bool $duplicate = false;
    public bool $revoked = false;
    public int $quoteReads = 0;
    public array $queries = [];
    public ?int $noviceStatus = null;
    public bool $tx = false;
    public function __construct(string $model = 'AFFILIATE_DISCOUNT', int $decision = 1, string $recipient = 'ALUMNE')
    {
        $this->row = ['ID' => 101, 'IDPAG' => 201, 'ANY' => 2026, 'MES' => '10', 'CURS' => 'EX',
            'TIPUS_DESC' => 4, 'VALID_DESC' => $decision, 'USOC_PAYMENT_MODEL' => $model,
            'ENTITAT' => $model === 'ENTITY_FINANCING' ? 'USOC' : '',
            'A_PAGAR' => $model === 'ENTITY_FINANCING' ? '10.00' : '80.00',
            'INSC CURS' => '0', 'TIPUS_INSC' => null, 'NOM' => 'Persona', 'COGNOMS' => 'Prova', 'CORREU' => 'student@example.test',
            'DNI' => 'TEST-ID', 'TELEFON' => '600000000', 'ADRECA' => 'Carrer Prova 1', 'Codi_Postal' => '08001',
            'Poblacio' => 'Barcelona', 'PERFIL' => 'Docent', 'Titulacio' => 'Grau de mestre',
            'FRACCIONAT' => '0', 'INSC_MAILING' => '1', 'PAGAMENT' => '0.00'];
        $request = '123e4567-e89b-42d3-a456-426614174000';
        $this->journal = ['REQUEST_ID' => $request, 'ACTOR_ID' => 'secretaria.1',
            'ID_INSC' => 101, 'DESIRED_VALID_DESC' => $decision, 'STATE' => 'COMMITTED'];
        $denialOffer = null;
        if ($decision === 2) {
            $this->row = array_replace($this->row, ['TIPUS_DESC' => 0, 'USOC_PAYMENT_MODEL' => null, 'ENTITAT' => null, 'A_PAGAR' => '100.00']);
            $this->offer = ['ID_INSC' => 101, 'IDPAG' => 201, 'REQUEST_ID' => $request, 'ORIGINAL_MODEL' => $model,
                'COURSE_YEAR' => 2026, 'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX', 'TARGET_TYPE' => 0,
                'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '0.00', 'NET_AMOUNT' => '100.00', 'ID_PREU' => 10];
            $denialOffer = (new \Prisma\Sif\Service\UsocSecretaryDenialOffer())->validate($this, $this->row);
        }
        $plan = (new UsocSecretaryNotificationPlan())->buildAll(101, 201, $model, $decision, 'student@example.test', $request, $denialOffer)[$recipient];
        $this->notice = ['UUID_NOTIFICATION' => 'fixture', 'STATUS' => 'PENDING',
            'UUID_FACTURA' => null, 'UUID_PAYMENT' => null, 'PAYLOAD_JSON' => json_encode($plan['payload'])];
        foreach (['IDEMPOTENCY_KEY','TEMPLATE_CODE','TEMPLATE_VERSION','RECIPIENT_TYPE','RECIPIENT_HASH','CORRELATION_ID'] as $field) {
            $this->notice[$field] = $plan[strtolower($field)];
        }
    }
    public function getAttribute(int $attribute): mixed { return PDO::ERRMODE_EXCEPTION; }
    public function inTransaction(): bool { return $this->tx; }
    public function beginTransaction(): bool { $this->tx = true; return true; }
    public function commit(): bool { $this->tx = false; return true; }
    public function rollBack(): bool { $this->tx = false; return true; }
    public function prepare(string $sql, array $options = []): PDOStatement|false
    {
        if (!str_starts_with($sql, 'SELECT ')) throw new RuntimeException('Unexpected write');
        $this->queries[] = $sql;
        if (str_contains($sql, 'FROM usoc_secretary_denial_offer')) return new Uc019DeliveryStmt($this->offer ? [$this->offer] : []);
        if (str_contains($sql, 'FROM notification_outbox')) return new Uc019DeliveryStmt([$this->notice]);
        if (str_contains($sql, 'FROM usoc_validation_decision')) return new Uc019DeliveryStmt([$this->journal]);
        if (str_contains($sql, 'FROM recent_titulat')) return new Uc019DeliveryStmt($this->noviceStatus === null
            ? [] : [['ID' => 301, 'VALIDAT' => $this->noviceStatus]]);
        if (str_contains($sql, 'FROM usoc_affiliate_enrollment_price_snapshot')) return new Uc019DeliveryStmt([[
            'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 10, 'COURSE_YEAR' => 2026,
            'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX', 'COURSE_HOURS' => 30, 'DISCOUNT_REF_ID' => 11,
            'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00', 'NET_AMOUNT' => '80.00',
        ]]);
        if (str_contains($sql, 'usoc_enrollment_contract_quote')) {
            ++$this->quoteReads;
            return new Uc019DeliveryStmt([[
                'ID_INSC' => 101, 'IDPAG' => 201, 'ID_PREU' => 10, 'COURSE_YEAR' => 2026,
                'COURSE_MONTH' => '10', 'COURSE_CODE' => 'EX',
                'CONTRACT_REF' => 'TEST-CONTRACT', 'APPROVAL_REF' => 'TEST-APPROVAL', 'APPROVED_BY' => 'fixture',
                'APPROVED_AT' => gmdate('Y-m-d H:i:s', time() - 3600), 'VALID_UNTIL' => null,
                'BASE_AMOUNT' => '100.00', 'DISCOUNT_AMOUNT' => '20.00', 'CONTRACT_AMOUNT' => '80.00',
                'STUDENT_AMOUNT' => '10.00', 'ENTITY_AMOUNT' => '70.00', 'REVOKED_QUOTE_ID' => $this->revoked ? 1 : null,
            ]]);
        }
        if (str_contains($sql, 'FROM preu ')) return new Uc019DeliveryStmt([['IMPORT' => '100.00']]);
        if (str_contains($sql, 'FROM params')) return new Uc019DeliveryStmt([]);
        if (str_contains($sql, 'FROM inscripcions')) return new Uc019DeliveryStmt($this->duplicate ? [$this->row, $this->row] : [$this->row]);
        if (str_contains($sql, 'FROM curs')) return new Uc019DeliveryStmt([['ID_PREU' => 10, 'NOM_CURS' => 'Curs prova',
            'DATAI' => '2026-12-01', 'DATAF' => '2026-12-31', 'HORES' => 30,
            'DATA_RESOL' => '2026-01-01', 'CURS_ESCOLAR' => '2026-2027']]);
        throw new RuntimeException('Unrecognized SELECT fixture');
    }
}
final class Uc019DeliveryStmt extends PDOStatement
{
    public function __construct(private array $rows) {}
    public function execute(?array $params = null): bool { return true; }
    public function errorCode(): ?string { return '00000'; }
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $orientation = PDO::FETCH_ORI_NEXT, int $offset = 0): mixed { return $this->rows[0] ?? false; }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array { return $this->rows; }
}

