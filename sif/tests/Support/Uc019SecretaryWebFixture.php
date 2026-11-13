<?php

declare(strict_types=1);

/** Deterministic transactional WEB model; no connection, SQL engine or SMTP. */
final class Uc019SecretaryWebFixture extends PDO
{
    public bool $transaction = false;
    public array $sql = [];
    public array $row;
    public string $engine = 'InnoDB';
    public bool $loseUpdate = false;
    public bool $failInsert = false;
    public array $rows = [];
    public array $snapshot = [];
    public array $quote = [];
    public array $course = ['ID_PREU' => 10, 'HORES' => 30];
    public array $affiliateTariffs = [['BASE_AMOUNT' => '100.00', 'NET_AMOUNT' => '80.00', 'DISCOUNT_REF_ID' => 11]];
    public array $fundedTariffs;
    public array $contribution = [['VALOR' => '10.00']];
    public int $catalogReads = 0;
    private array $backup = [];

    public function __construct(string $model = 'AFFILIATE_DISCOUNT')
    {
        $this->row = [
            'ID' => 101, 'TIPUS_DESC' => 4, 'VALID_DESC' => 0,
            'USOC_PAYMENT_MODEL' => $model,
            'ENTITAT' => $model === 'ENTITY_FINANCING' ? 'USOC' : '',
            'CONEGUT' => $model === 'ENTITY_FINANCING' ? 'Altres: Curs gratüit USOC' : 'Cercador',
            'NOM' => 'Persona', 'COGNOMS' => 'Exemple', 'CORREU' => 'student@example.test',
            'CURS' => 'UC019', 'MES' => '10', 'ANY' => 2026, 'IDPAG' => 202, 'DNI' => 'FIXTURE',
            'INSC CURS' => '0', 'TIPUS_INSC' => null, 'PAGAMENT' => '0.00',
            'FACTURA_RELACIONADA' => null, 'GENERAT' => 0,
            'A_PAGAR' => $model === 'ENTITY_FINANCING' ? '10.00' : '80.00',
        ];
        $this->fundedTariffs = [[
            'BASE_AMOUNT' => '100.00', 'CONTRACT_AMOUNT' => '80.00', 'DISCOUNT_REF_ID' => 21,
            'USOC_CONTRACT_REF' => 'TEST-CONTRACT', 'USOC_APPROVAL_REF' => 'TEST-AUTHORIZED',
            'USOC_APPROVED_BY' => 'fixture', 'APPROVED_AT_UNIX' => time() - 3600, 'VALID_UNTIL_UNIX' => null,
        ]];
    }

    public function beginTransaction(): bool
    {
        if ($this->transaction) throw new RuntimeException('Nested transaction');
        $this->backup = [$this->row, $this->snapshot, $this->quote];
        $this->transaction = true;
        return true;
    }
    public function inTransaction(): bool { return $this->transaction; }
    public function commit(): bool { $this->transaction = false; return true; }
    public function rollBack(): bool
    {
        [$this->row, $this->snapshot, $this->quote] = $this->backup;
        $this->transaction = false;
        return true;
    }
    public function query(string $query, ?int $fetchMode = null, mixed ...$args): PDOStatement|false
    {
        $this->sql[] = $query;
        if (!str_contains($query, 'information_schema.TABLES')) throw new RuntimeException('Unexpected SQL');
        return new Uc019SecretaryWebStatement($this, 'engine');
    }
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        $this->sql[] = $query;
        $kind = match (true) {
            str_starts_with($query, 'SELECT ID, TIPUS_DESC') => 'source',
            str_contains($query, 'information_schema.TABLES') => 'engines',
            str_starts_with($query, 'UPDATE inscripcions') => 'update',
            str_starts_with($query, 'INSERT INTO usoc_affiliate_enrollment_price_snapshot') => 'insert-snapshot',
            str_starts_with($query, 'INSERT INTO usoc_enrollment_contract_quote') => 'insert-quote',
            str_contains($query, 'FROM usoc_affiliate_enrollment_price_snapshot') => 'snapshot',
            str_contains($query, 'FROM usoc_enrollment_contract_quote') => 'quote',
            str_contains($query, 'FROM preu p INNER JOIN descomptes') => 'affiliate',
            str_contains($query, 'FROM descomptes d INNER JOIN preu') => 'funded',
            str_contains($query, 'FROM params') => 'contribution',
            str_contains($query, 'FROM curs') => 'course',
            default => throw new RuntimeException('Unexpected SQL: ' . $query),
        };
        return new Uc019SecretaryWebStatement($this, $kind);
    }
}
final class Uc019SecretaryWebStatement extends PDOStatement
{
    private int $changed = 0;
    private array $parameters = [];
    public function __construct(private Uc019SecretaryWebFixture $db, private string $kind) {}
    public function errorCode(): ?string { return '00000'; }
    public function fetchColumn(int $column = 0): mixed
    {
        return $this->kind === 'engine' ? $this->db->engine : false;
    }
    public function execute(?array $params = null): bool
    {
        $this->parameters = $params ?? [];
        if ($this->kind === 'update') {
            [$desired, $model, $entity, $payable, $id, $storedModel] = $params ?? [];
            if (!$this->db->loseUpdate && $id === 101
                && $this->db->row['TIPUS_DESC'] === 4 && $this->db->row['VALID_DESC'] === 0
                && $this->db->row['USOC_PAYMENT_MODEL'] === $storedModel) {
                $this->db->row = array_replace($this->db->row, [
                    'VALID_DESC' => $desired, 'USOC_PAYMENT_MODEL' => $model,
                    'ENTITAT' => $entity, 'A_PAGAR' => $payable,
                ]);
                $this->changed = 1;
            }
        }
        if (str_starts_with($this->kind, 'insert-')) {
            if (!$this->db->transaction) throw new RuntimeException('Snapshot outside transaction');
            if ($this->db->failInsert) throw new PDOException('Synthetic snapshot insert failure');
            $fields = $this->kind === 'insert-snapshot'
                ? ['ID_INSC','IDPAG','ID_PREU','COURSE_YEAR','COURSE_MONTH','COURSE_CODE','COURSE_HOURS',
                    'DISCOUNT_REF_ID','BASE_AMOUNT','DISCOUNT_AMOUNT','NET_AMOUNT']
                : ['ID_INSC','IDPAG','ID_PREU','COURSE_YEAR','COURSE_MONTH','COURSE_CODE',
                    'CONTRACT_REF','APPROVAL_REF','APPROVED_BY','APPROVED_AT','VALID_UNTIL',
                    'BASE_AMOUNT','DISCOUNT_AMOUNT','CONTRACT_AMOUNT','STUDENT_AMOUNT','ENTITY_AMOUNT'];
            $saved = array_combine($fields, $params);
            if ($this->kind === 'insert-snapshot') {
                if ($this->db->snapshot !== []) throw new RuntimeException('Duplicate snapshot insert');
                $this->db->snapshot = $saved;
            } else {
                if ($this->db->quote !== []) throw new RuntimeException('Duplicate quote insert');
                $this->db->quote = $saved + ['REVOKED_QUOTE_ID' => null];
            }
            $this->changed = 1;
        }
        if (in_array($this->kind, ['affiliate','funded'], true)) ++$this->db->catalogReads;
        return true;
    }
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return match ($this->kind) {
            'source' => $this->db->rows ?: [$this->db->row],
            'engines' => array_map(fn ($name) => ['TABLE_NAME' => $name, 'ENGINE' => $this->db->engine], $this->parameters),
            'course' => [$this->db->course],
            'snapshot' => $this->db->snapshot === [] ? [] : [$this->db->snapshot],
            'quote' => $this->db->quote === [] ? [] : [$this->db->quote],
            'affiliate' => $this->db->affiliateTariffs,
            'funded' => $this->db->fundedTariffs,
            'contribution' => $this->db->contribution,
            default => throw new RuntimeException('Unexpected fetchAll ' . $this->kind),
        };
    }
    public function rowCount(): int { return $this->changed; }
}

